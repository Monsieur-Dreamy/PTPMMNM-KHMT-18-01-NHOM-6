"""Module Cache-First + Streaming Pipeline cho Google Maps Direct RPC Dual-Stream.
- GET  /api/places/{place_id}/status   : Cache-Aside check TTL + trả known_review_ids cho Incremental Sync
- POST /api/reviews/chunk              : Bulk INSERT ... ON DUPLICATE KEY UPDATE + kích hoạt Batch Inference ngầm (batch_size=48)
- POST /api/places/{place_id}/finalize : Xử lý nốt lô cuối, cập nhật place_summary_cache (kèm phân bố sao gốc) và trả redirect_url
"""

from __future__ import annotations

import hashlib
import json
import logging
import uuid
from datetime import datetime
from typing import Any

from adapters.base import AnalyzerAdapter
from config import Settings
from gmaps_service import (
    DASHBOARD_BASE_URL,
    _compute_dedup_hash,
    _connect_db,
    _fetch_topic_set_by_id,
    _get_place_bg_lock,
    _resolve_db_topic_set,
    _run_dual_model_and_save_labels,
    extract_place_code_and_coords,
    parse_relative_time_vi,
    refresh_place_summary_cache,
)
from preprocessor import clean_gmaps_translation, is_star_only_or_meaningless
from schemas import (
    PlaceCacheStatusResponse,
    PlaceFinalizeRequest,
    PlaceFinalizeResponse,
    ReviewsChunkRequest,
    ReviewsChunkResponse,
)

logger = logging.getLogger("cfa.streaming")

STREAMING_BATCH_SIZE = 48  # Nằm trong khoảng tối ưu 32–64 cho Batch Inference PhoBERT + Bi-Encoder


def _normalize_place_id(raw_place_id: str) -> str:
    return raw_place_id.strip()[:120]


def _derive_product_code(place_id: str, source_url: str) -> str:
    clean_pid = _normalize_place_id(place_id)
    if clean_pid.startswith("GM_") and len(clean_pid) <= 64:
        return clean_pid
    if clean_pid:
        if len(clean_pid) <= 58 and ":" not in clean_pid:
            return f"GM_{clean_pid}"
        h = hashlib.md5(clean_pid.lower().encode("utf-8")).hexdigest()[:16].upper()
        return f"GM_{h}"
    code, _, _, _ = extract_place_code_and_coords(source_url)
    return code


def check_place_cache_status(place_id: str, settings: Settings) -> PlaceCacheStatusResponse:
    """Cache-Aside: kiểm tra place_id trong DB & TTL; trả known_review_ids để Incremental Sync dừng sớm."""
    clean_pid = _normalize_place_id(place_id)
    derived_code = _derive_product_code(clean_pid, "")

    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute(
                """SELECT p.product_code, p.place_id, p.last_synced_at,
                          TIMESTAMPDIFF(SECOND, p.last_synced_at, NOW()) AS age_seconds,
                          COALESCE(p.cache_ttl_seconds, 86400) AS ttl_sec,
                          c.total_reviews AS cache_total
                     FROM products p
                     LEFT JOIN place_summary_cache c ON c.product_code = p.product_code
                    WHERE p.place_id = %s OR p.product_code = %s OR p.product_code = %s
                    LIMIT 1""",
                (clean_pid, clean_pid, derived_code),
            )
            prod = cur.fetchone()
            if not prod:
                return PlaceCacheStatusResponse(
                    status="missing",
                    cached=False,
                    place_id=clean_pid,
                    product_code=derived_code,
                    total_reviews=0,
                    pending_reviews=0,
                    ttl_remaining_seconds=0,
                    redirect_url=f"{DASHBOARD_BASE_URL}?product_code={derived_code}",
                    known_review_ids=[],
                )

            pcode = str(prod["product_code"])
            ttl_sec = int(prod.get("ttl_sec") or 86400)
            last_synced = prod.get("last_synced_at")

            cur.execute(
                """SELECT COUNT(*) AS total_cnt,
                          SUM(CASE WHEN ai_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt
                     FROM reviews
                    WHERE product_code = %s""",
                (pcode,),
            )
            rc = cur.fetchone() or {}
            total_reviews = int(rc.get("total_cnt") or 0)
            pending_reviews = int(rc.get("pending_cnt") or 0)

            # Lấy tối đa 200 external_review_id mới nhất phục vụ Incremental Sync dừng sớm
            cur.execute(
                """SELECT external_review_id
                     FROM reviews
                    WHERE product_code = %s
                      AND external_review_id IS NOT NULL
                    ORDER BY COALESCE(review_time, created_at) DESC, id DESC
                    LIMIT 200""",
                (pcode,),
            )
            known_ids = [str(r["external_review_id"]) for r in cur.fetchall() if r.get("external_review_id")]

            ttl_remaining = 0
            if prod.get("age_seconds") is not None:
                age_sec = max(0, int(prod["age_seconds"]))
                ttl_remaining = max(0, ttl_sec - age_sec)

            is_fresh = total_reviews > 0 and pending_reviews == 0 and ttl_remaining > 0 and prod.get("cache_total") is not None
            return PlaceCacheStatusResponse(
                status="fresh" if is_fresh else "stale",
                cached=is_fresh,
                place_id=clean_pid,
                product_code=pcode,
                total_reviews=total_reviews,
                pending_reviews=pending_reviews,
                ttl_remaining_seconds=ttl_remaining,
                redirect_url=f"{DASHBOARD_BASE_URL}?product_code={pcode}",
                known_review_ids=known_ids,
            )
    finally:
        conn.close()


def ingest_streaming_chunk(
    payload: ReviewsChunkRequest,
    settings: Settings,
) -> ReviewsChunkResponse:
    """Tiếp nhận chunk ~150 bình luận từ Dual-Stream Scraper, Bulk Upsert MySQL và trả 200 OK tức thì."""
    place = payload.place
    clean_pid = _normalize_place_id(payload.place_id)
    product_code = _derive_product_code(clean_pid, place.source_url)
    _, url_lat, url_lng, url_name = extract_place_code_and_coords(place.source_url)

    clean_name = (place.name or "").strip()
    if clean_name.lower() in {"", "kết quả", "results", "google maps"}:
        clean_name = url_name or f"Địa điểm {product_code}"
    clean_name = clean_name[:250]

    clean_category = (place.category or "").strip()[:145]
    clean_address = (place.address or "").strip()[:490]
    lat = place.latitude if place.latitude is not None else url_lat
    lng = place.longitude if place.longitude is not None else url_lng
    ext_rating = round(place.external_rating, 2) if place.external_rating is not None else None
    total_ext = place.total_reviews_external
    image_url = place.image_url.strip()[:490] if place.image_url else None
    star_dist_json = (
        json.dumps(payload.star_distribution, ensure_ascii=False)
        if payload.star_distribution
        else None
    )

    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT topic_set_id, topic_set_locked FROM products WHERE product_code = %s LIMIT 1",
                (product_code,),
            )
            existing_prod = cur.fetchone()

        ts_info = None
        if existing_prod and int(existing_prod.get("topic_set_locked") or 0) == 1 and existing_prod.get("topic_set_id"):
            ts_info = _fetch_topic_set_by_id(conn, int(existing_prod["topic_set_id"]))
        if ts_info is None:
            ts_info = _resolve_db_topic_set(conn, clean_category)
        ts_id, ts_name, ts_domain, _db_topics = ts_info

        now_dt = datetime.now()
        prepared: list[dict[str, Any]] = []
        seen_keys: set[str] = set()

        for item in payload.reviews:
            author = (item.author_name or "Khách Google Maps").strip()[:115] or "Khách Google Maps"
            rating = max(1, min(5, int(item.rating)))
            rev_dt = parse_relative_time_vi(item.relative_time, now=now_dt)
            cleaned_text = clean_gmaps_translation(item.content or "")
            is_star_only = is_star_only_or_meaningless(cleaned_text)
            content_final = (
                (cleaned_text[:1990] if cleaned_text else "[Chỉ đánh giá sao]")
                if is_star_only
                else cleaned_text[:1990]
            )
            ext_rev_id = (item.review_id or "").strip()[:120] or None
            dhash = _compute_dedup_hash(
                product_code=product_code,
                content=content_final,
                is_star_only=is_star_only,
                author_name=author,
                rating=rating,
                relative_time=item.relative_time or "",
            )
            dedup_key = ext_rev_id or dhash
            if dedup_key in seen_keys:
                continue
            seen_keys.add(dedup_key)

            prepared.append(
                {
                    "external_review_id": ext_rev_id,
                    "author_name": author,
                    "rating": rating,
                    "review_time": rev_dt.strftime("%Y-%m-%d %H:%M:%S"),
                    "content": content_final,
                    "dedup_hash": dhash,
                    "variant_label": (item.variant_label or "Khách Google Maps").strip()[:115] or "Khách Google Maps",
                    "is_star_only": is_star_only,
                }
            )

        upserted_count = 0
        with conn.cursor() as cur:
            # 1. Upsert products (lưu kèm place_id & phân bố sao gốc star_distribution_json)
            cur.execute(
                """INSERT INTO products
                     (product_code, place_id, name, domain, place_category, description, price, image_url,
                      topic_set_id, latitude, longitude, address, source_url,
                      external_rating, total_reviews_external, star_distribution_json, last_viewed_at)
                   VALUES (%s, %s, %s, %s, %s, %s, 0.00, %s, %s, %s, %s, %s, %s, %s, %s, %s, NOW()) AS new
                   ON DUPLICATE KEY UPDATE
                     place_id               = COALESCE(NULLIF(new.place_id, ''), products.place_id),
                     name                   = new.name,
                     domain                 = IF(products.topic_set_locked = 1, products.domain, new.domain),
                     place_category         = COALESCE(NULLIF(new.place_category, ''), products.place_category),
                     image_url              = COALESCE(new.image_url, products.image_url),
                     topic_set_id           = IF(products.topic_set_locked = 1, products.topic_set_id, new.topic_set_id),
                     latitude               = COALESCE(new.latitude, products.latitude),
                     longitude              = COALESCE(new.longitude, products.longitude),
                     address                = COALESCE(NULLIF(new.address, ''), products.address),
                     source_url             = new.source_url,
                     external_rating        = COALESCE(new.external_rating, products.external_rating),
                     total_reviews_external = COALESCE(new.total_reviews_external, products.total_reviews_external),
                     star_distribution_json = COALESCE(new.star_distribution_json, products.star_distribution_json),
                     last_viewed_at         = NOW()""",
                (
                    product_code,
                    clean_pid or None,
                    clean_name,
                    ts_domain,
                    clean_category or None,
                    clean_address or f"Địa điểm Google Maps ({clean_category or ts_name})",
                    image_url,
                    ts_id,
                    lat,
                    lng,
                    clean_address or None,
                    place.source_url.strip()[:990],
                    ext_rating,
                    total_ext,
                    star_dist_json,
                ),
            )

            # 2. Đảm bảo batch
            batch_name = f"Google Maps — {clean_name}"[:250]
            cur.execute("SELECT id FROM batches WHERE note = %s ORDER BY id ASC LIMIT 1", (product_code,))
            b_row = cur.fetchone()
            if b_row:
                batch_id = int(b_row["id"])
                cur.execute(
                    "UPDATE batches SET name = %s, domain = %s, topic_set_id = %s, status = 'analyzing' WHERE id = %s",
                    (batch_name, ts_domain, ts_id, batch_id),
                )
            else:
                cur.execute(
                    "INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES (%s, %s, %s, 'analyzing', %s)",
                    (batch_name, ts_domain, ts_id, product_code),
                )
                batch_id = int(cur.lastrowid)

            # 3. Bulk INSERT ... ON DUPLICATE KEY UPDATE vào reviews + review_meta
            if prepared:
                rev_rows = [
                    (
                        batch_id,
                        product_code,
                        rv["review_time"],
                        rv["content"],
                        rv["dedup_hash"],
                        rv["external_review_id"],
                        "star_only" if rv["is_star_only"] else "pending",
                        "done" if rv["is_star_only"] else "pending",
                        rv["review_time"],
                    )
                    for rv in prepared
                ]
                cur.executemany(
                    """INSERT INTO reviews
                         (batch_id, product_code, review_time, content, dedup_hash, external_review_id,
                          source, analysis_status, ai_status, attempt_count, created_at)
                       VALUES (%s, %s, %s, %s, %s, %s, 'csv', %s, %s, 0, %s)
                       ON DUPLICATE KEY UPDATE
                         external_review_id = COALESCE(VALUES(external_review_id), reviews.external_review_id),
                         review_time        = VALUES(review_time)""",
                    rev_rows,
                )
                upserted_count = len(prepared)

                # Map review_id bằng dedup_hash để Bulk Upsert review_meta
                hashes = [rv["dedup_hash"] for rv in prepared]
                ph = ",".join(["%s"] * len(hashes))
                cur.execute(
                    f"SELECT id, dedup_hash FROM reviews WHERE batch_id = %s AND dedup_hash IN ({ph})",
                    [batch_id, *hashes],
                )
                id_by_hash = {str(r["dedup_hash"]): int(r["id"]) for r in cur.fetchall()}

                meta_rows = [
                    (
                        id_by_hash[rv["dedup_hash"]],
                        rv["author_name"],
                        rv["rating"],
                        rv["variant_label"],
                        "Pending" if rv["rating"] <= 2 else "Resolved",
                    )
                    for rv in prepared
                    if rv["dedup_hash"] in id_by_hash
                ]
                if meta_rows:
                    cur.executemany(
                        """INSERT INTO review_meta
                             (review_id, author_name, rating, variant_label, images_json, workflow_status)
                           VALUES (%s, %s, %s, %s, '[]', %s)
                           ON DUPLICATE KEY UPDATE
                             author_name   = VALUES(author_name),
                             rating        = VALUES(rating),
                             variant_label = VALUES(variant_label)""",
                        meta_rows,
                    )

            cur.execute(
                "SELECT COUNT(*) AS cnt FROM reviews WHERE product_code = %s AND ai_status = 'pending'",
                (product_code,),
            )
            pending_count = int((cur.fetchone() or {}).get("cnt") or 0)
            conn.commit()

        return ReviewsChunkResponse(
            status="ok",
            place_id=clean_pid,
            product_code=product_code,
            chunk_index=payload.chunk_index,
            received_count=len(payload.reviews),
            upserted_count=upserted_count,
            pending_count=pending_count,
            redirect_url=f"{DASHBOARD_BASE_URL}?product_code={product_code}",
        )
    finally:
        conn.close()


def run_batch_inference_worker(
    product_code: str,
    settings: Settings,
    adapter: AnalyzerAdapter,
) -> dict[str, int]:
    """Worker chạy ngầm Batch Inference (batch_size=48, torch.inference_mode) và cập nhật place_summary_cache."""
    code = product_code.strip()
    if not code or not adapter.is_ready():
        return {"analyzed": 0, "labels": 0}

    place_lock = _get_place_bg_lock(code)
    if not place_lock.acquire(blocking=False):
        return {"analyzed": 0, "labels": 0}

    total_analyzed = 0
    total_labels = 0
    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT topic_set_id, place_category FROM products WHERE product_code = %s LIMIT 1", (code,))
            prod = cur.fetchone()
            if not prod:
                return {"analyzed": 0, "labels": 0}

        ts_info = _fetch_topic_set_by_id(conn, int(prod["topic_set_id"])) if prod.get("topic_set_id") else None
        if ts_info is None:
            ts_info = _resolve_db_topic_set(conn, prod.get("place_category"))
        _ts_id, _ts_name, ts_domain, db_topics = ts_info

        while True:
            with conn.cursor() as cur:
                cur.execute(
                    """SELECT id, content
                         FROM reviews
                        WHERE product_code = %s
                          AND ai_status = 'pending'
                        ORDER BY id ASC
                        LIMIT %s""",
                    (code, STREAMING_BATCH_SIZE),
                )
                rows = list(cur.fetchall())

            if not rows:
                break

            star_ids: list[int] = []
            text_batch: list[tuple[int, str]] = []
            for r in rows:
                rid = int(r["id"])
                txt = str(r["content"] or "")
                if txt == "[Chỉ đánh giá sao]" or is_star_only_or_meaningless(txt):
                    star_ids.append(rid)
                else:
                    text_batch.append((rid, txt))

            if star_ids:
                with conn.cursor() as cur:
                    ph = ",".join(["%s"] * len(star_ids))
                    cur.execute(
                        f"UPDATE reviews SET analysis_status = 'star_only', ai_status = 'done' WHERE id IN ({ph})",
                        star_ids,
                    )
                    conn.commit()

            if text_batch:
                try:
                    a_cnt, l_cnt = _run_dual_model_and_save_labels(
                        conn=conn,
                        reviews_to_analyze=text_batch,
                        domain=ts_domain,
                        db_topics=db_topics,
                        adapter=adapter,
                        request_prefix=f"stream-{uuid.uuid4().hex[:8]}",
                        chunk_size=STREAMING_BATCH_SIZE,
                    )
                    total_analyzed += a_cnt
                    total_labels += l_cnt
                except Exception as exc:
                    logger.exception("Batch inference lỗi cho %s: %s", code, exc)
                    with conn.cursor() as cur:
                        err_ids = [rid for rid, _ in text_batch]
                        ph = ",".join(["%s"] * len(err_ids))
                        cur.execute(
                            f"UPDATE reviews SET ai_status = 'failed', error_message = %s WHERE id IN ({ph})",
                            [str(exc)[:240], *err_ids],
                        )
                        conn.commit()
                    break

            refresh_place_summary_cache(conn, code)

        with conn.cursor() as cur:
            cur.execute("UPDATE batches SET status = 'analyzed' WHERE note = %s", (code,))
            conn.commit()
        refresh_place_summary_cache(conn, code)
        return {"analyzed": total_analyzed, "labels": total_labels}
    finally:
        conn.close()
        place_lock.release()


def finalize_streaming_place(
    place_id: str,
    payload: PlaceFinalizeRequest,
    settings: Settings,
    adapter: AnalyzerAdapter,
) -> PlaceFinalizeResponse:
    """Hoàn tất pipeline: chờ worker hiện tại (nếu đang chạy) xử lý nốt lô cuối, cập nhật cache & last_synced_at."""
    clean_pid = _normalize_place_id(place_id)
    product_code = _derive_product_code(clean_pid, "")

    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT product_code FROM products WHERE place_id = %s OR product_code = %s OR product_code = %s LIMIT 1",
                (clean_pid, clean_pid, product_code),
            )
            row = cur.fetchone()
            if row:
                product_code = str(row["product_code"])

            if payload.star_distribution:
                cur.execute(
                    "UPDATE products SET star_distribution_json = %s WHERE product_code = %s",
                    (json.dumps(payload.star_distribution, ensure_ascii=False), product_code),
                )
            if payload.sample_scope:
                cur.execute(
                    "UPDATE products SET last_sample_scope_json = %s WHERE product_code = %s",
                    (json.dumps(payload.sample_scope, ensure_ascii=False), product_code),
                )
            conn.commit()
    finally:
        conn.close()

    # Chờ lock nếu background worker đang chạy dở lô trước, rồi xử lý nốt các bài pending còn lại
    place_lock = _get_place_bg_lock(product_code)
    with place_lock:
        pass
    run_batch_inference_worker(product_code, settings, adapter)

    conn2 = _connect_db(settings)
    try:
        with conn2.cursor() as cur:
            cur.execute(
                "UPDATE products SET last_synced_at = NOW(), last_viewed_at = NOW() WHERE product_code = %s",
                (product_code,),
            )
            cur.execute(
                """SELECT COUNT(*) AS total_cnt,
                          SUM(CASE WHEN ai_status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
                          SUM(CASE WHEN ai_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt
                     FROM reviews
                    WHERE product_code = %s""",
                (product_code,),
            )
            st = cur.fetchone() or {}
            conn2.commit()

        refresh_place_summary_cache(conn2, product_code)

        return PlaceFinalizeResponse(
            status="ok",
            place_id=clean_pid,
            product_code=product_code,
            redirect_url=f"{DASHBOARD_BASE_URL}?product_code={product_code}",
            stats={
                "total_reviews": int(st.get("total_cnt") or 0),
                "done_reviews": int(st.get("done_cnt") or 0),
                "pending_reviews": int(st.get("pending_cnt") or 0),
            },
        )
    finally:
        conn2.close()
