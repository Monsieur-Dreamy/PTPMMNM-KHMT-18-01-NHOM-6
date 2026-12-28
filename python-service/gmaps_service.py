"""Điều phối nạp dữ liệu trực tiếp từ Chrome Extension -> MySQL 8.4 -> Dual-Model AI (PhoBERT + Bi-Encoder).
Không sử dụng Playwright hay headless browser.
"""

from __future__ import annotations

import hashlib
import json
import logging
import re
import threading
import uuid
from datetime import datetime, timedelta
from typing import Any
from urllib.parse import parse_qs, unquote_plus, urlparse, urlunparse

import pymysql
from pymysql.cursors import DictCursor

from adapters.base import AnalyzerAdapter
from category_router import TOPIC_SET_UNIVERSAL, resolve_topic_set_name
from config import Settings
from preprocessor import clean_gmaps_translation, is_star_only_or_meaningless
from schemas import (
    AnalyzeRequest,
    GmapsIngestAndAnalyzeRequest,
    GmapsIngestAndAnalyzeResponse,
    GmapsIngestAndAnalyzeStats,
    GmapsIngestChunkRequest,
    GmapsIngestChunkResponse,
    GmapsReanalyzeRequest,
    GmapsReanalyzeResponse,
    GmapsStatusResponse,
    ReviewIn,
    TopicIn,
)
from service import analyze as run_absa_analyze

logger = logging.getLogger("cfa.gmaps")

_COORD_EXACT_RE = re.compile(r"!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)")
_COORD_VIEWPORT_RE = re.compile(r"@(-?\d+\.\d+),(-?\d+\.\d+)")
_CID_HEX_RE = re.compile(r"!1s(0x[0-9a-fA-F]+:0x[0-9a-fA-F]+)")
_PLACE_PATH_NAME_RE = re.compile(r"/maps/place/([^/@?]+)")

DASHBOARD_BASE_URL = "http://127.0.0.1:8080/admin.php"

_BG_LOCKS_GUARD = threading.Lock()
_BG_PLACE_LOCKS: dict[str, threading.Lock] = {}


def _get_place_bg_lock(product_code: str) -> threading.Lock:
    with _BG_LOCKS_GUARD:
        lock = _BG_PLACE_LOCKS.get(product_code)
        if lock is None:
            lock = threading.Lock()
            _BG_PLACE_LOCKS[product_code] = lock
        return lock


def extract_place_code_and_coords(url: str) -> tuple[str, float | None, float | None, str]:
    """Tạo product_code ổn định (<= 64 ký tự) từ place_id / CID trong URL hoặc MD5 chuẩn hóa URL."""
    lat: float | None = None
    lng: float | None = None

    m_exact = _COORD_EXACT_RE.search(url)
    if m_exact:
        lat, lng = float(m_exact.group(1)), float(m_exact.group(2))
    else:
        m_vp = _COORD_VIEWPORT_RE.search(url)
        if m_vp:
            lat, lng = float(m_vp.group(1)), float(m_vp.group(2))

    fallback_name = ""
    m_name = _PLACE_PATH_NAME_RE.search(url)
    if m_name:
        fallback_name = unquote_plus(m_name.group(1)).strip()

    parsed = urlparse(url.strip())
    qs = parse_qs(parsed.query)
    if "query_place_id" in qs and qs["query_place_id"]:
        raw_id = qs["query_place_id"][0].strip()
        product_code = f"GM_{raw_id[:58]}"
    elif "place_id" in qs and qs["place_id"]:
        raw_id = qs["place_id"][0].strip()
        product_code = f"GM_{raw_id[:58]}"
    else:
        m_cid = _CID_HEX_RE.search(url)
        if m_cid:
            cid_hash = hashlib.md5(m_cid.group(1).lower().encode("utf-8")).hexdigest()[:16]
            product_code = f"GM_{cid_hash.upper()}"
        elif fallback_name and lat is not None and lng is not None:
            sig = f"{fallback_name.lower()}|{lat:.4f}|{lng:.4f}"
            product_code = f"GM_{hashlib.md5(sig.encode('utf-8')).hexdigest()[:16].upper()}"
        else:
            canonical = urlunparse(parsed._replace(query="", fragment="")).rstrip("/").lower()
            product_code = f"GM_{hashlib.md5(canonical.encode('utf-8')).hexdigest()[:16].upper()}"

    return product_code, lat, lng, fallback_name


def parse_relative_time_vi(raw_time: str, now: datetime | None = None) -> datetime:
    """Quy đổi chuỗi thời gian tương đối Google Maps ('2 tuần trước', '3 days ago'...) về DATETIME."""
    ref = now or datetime.now()
    if not raw_time:
        return ref
    s = raw_time.strip().lower()
    m_num = re.search(r"(\d+)", s)
    qty = int(m_num.group(1)) if m_num else 1

    if any(u in s for u in ("giây", "second")):
        return ref - timedelta(seconds=qty)
    if any(u in s for u in ("phút", "minute")):
        return ref - timedelta(minutes=qty)
    if any(u in s for u in ("giờ", "tiếng", "hour")):
        return ref - timedelta(hours=qty)
    if any(u in s for u in ("ngày", "day")):
        return ref - timedelta(days=qty)
    if any(u in s for u in ("tuần", "week")):
        return ref - timedelta(days=qty * 7)
    if any(u in s for u in ("tháng", "month")):
        return ref - timedelta(days=qty * 30)
    if any(u in s for u in ("năm", "year")):
        return ref - timedelta(days=qty * 365)
    return ref


def _compute_dedup_hash(
    product_code: str,
    content: str,
    is_star_only: bool = False,
    author_name: str = "",
    rating: int = 5,
    relative_time: str = "",
) -> str:
    """Tính SHA-256 chống trùng; riêng bài star_only ghép tác giả + sao + thời gian để không ghi đè nhau."""
    norm_code = product_code.strip()
    collapsed = re.sub(r"\s+", " ", content, flags=re.UNICODE).strip().lower()
    if is_star_only:
        raw = f"{norm_code}|star_only|{author_name.strip().lower()}|{rating}|{relative_time.strip().lower()}|{collapsed}"
    else:
        raw = f"{norm_code}|{collapsed}"
    return hashlib.sha256(raw.encode("utf-8")).hexdigest()


def _connect_db(settings: Settings) -> pymysql.connections.Connection:
    return pymysql.connect(
        host=settings.db_host,
        port=settings.db_port,
        user=settings.db_user,
        password=settings.db_pass,
        database=settings.db_name,
        charset="utf8mb4",
        cursorclass=DictCursor,
        autocommit=False,
    )


def _fetch_topic_set_by_id(
    conn: pymysql.connections.Connection, topic_set_id: int
) -> tuple[int, str, str, list[dict[str, Any]]] | None:
    with conn.cursor() as cur:
        cur.execute("SELECT id, name, domain FROM topic_sets WHERE id = %s LIMIT 1", (topic_set_id,))
        row = cur.fetchone()
        if not row:
            return None
        cur.execute(
            "SELECT id, name, description FROM topics WHERE topic_set_id = %s AND is_active = 1 ORDER BY sort_order ASC, id ASC",
            (int(row["id"]),),
        )
        topics = list(cur.fetchall())
        return int(row["id"]), str(row["name"]), str(row["domain"]), topics


def _fetch_topic_set_by_name(
    conn: pymysql.connections.Connection, name: str
) -> tuple[int, str, str, list[dict[str, Any]]] | None:
    with conn.cursor() as cur:
        cur.execute("SELECT id, name, domain FROM topic_sets WHERE name = %s LIMIT 1", (name,))
        row = cur.fetchone()
        if not row:
            return None
        cur.execute(
            "SELECT id, name, description FROM topics WHERE topic_set_id = %s AND is_active = 1 ORDER BY sort_order ASC, id ASC",
            (int(row["id"]),),
        )
        topics = list(cur.fetchall())
        return int(row["id"]), str(row["name"]), str(row["domain"]), topics


def _resolve_db_topic_set(
    conn: pymysql.connections.Connection, place_category: str | None
) -> tuple[int, str, str, list[dict[str, Any]]]:
    target_name = resolve_topic_set_name(place_category)
    found = _fetch_topic_set_by_name(conn, target_name)
    if found is not None and found[3]:
        return found
    fallback = _fetch_topic_set_by_name(conn, TOPIC_SET_UNIVERSAL)
    if fallback is not None and fallback[3]:
        return fallback
    with conn.cursor() as cur:
        cur.execute("SELECT id, name, domain FROM topic_sets ORDER BY id ASC LIMIT 1")
        row = cur.fetchone()
        if row:
            res = _fetch_topic_set_by_id(conn, int(row["id"]))
            if res is not None:
                return res
    raise RuntimeError(
        "Chưa có bộ chủ đề nào trong CSDL. Hãy chạy `database/migrate_multidomain_gmaps.sql`."
    )


def _run_dual_model_and_save_labels(
    conn: pymysql.connections.Connection,
    reviews_to_analyze: list[tuple[int, str]],
    domain: str,
    db_topics: list[dict[str, Any]],
    adapter: AnalyzerAdapter,
    request_prefix: str,
    chunk_size: int = 32,
) -> tuple[int, int]:
    """Chạy Dual-Model AI theo lô (batch_size=32) và lưu review_labels (tuyệt đối bảo vệ is_verified=1)."""
    if not reviews_to_analyze or not db_topics:
        return 0, 0

    topic_id_by_lower = {str(t["name"]).strip().lower(): int(t["id"]) for t in db_topics}
    topic_models = [
        TopicIn(name=str(t["name"]), description=str(t["description"])) for t in db_topics
    ]

    analyzed_count = 0
    labels_created = 0

    with conn.cursor() as cur:
        for offset in range(0, len(reviews_to_analyze), chunk_size):
            chunk = reviews_to_analyze[offset : offset + chunk_size]
            req_obj = AnalyzeRequest(
                domain=domain or "Universal",
                topics=topic_models,
                reviews=[ReviewIn(id=rid, text=txt) for rid, txt in chunk],
            )
            resp = run_absa_analyze(req_obj, adapter, request_id=f"{request_prefix}-{offset}")

            # Tìm các review đã có nhãn is_verified=1 để không ghi đè nhãn đã được Admin duyệt
            chunk_ids = [rid for rid, _ in chunk]
            verified_review_ids: set[int] = set()
            if chunk_ids:
                ph = ",".join(["%s"] * len(chunk_ids))
                cur.execute(
                    f"SELECT DISTINCT review_id FROM review_labels WHERE review_id IN ({ph}) AND is_verified = 1",
                    chunk_ids,
                )
                verified_review_ids = {int(r["review_id"]) for r in cur.fetchall()}

            for item in resp.results:
                analyzed_count += 1
                if item.id in verified_review_ids:
                    cur.execute(
                        """UPDATE reviews
                              SET ai_status = 'done',
                                  analysis_status = IF(analysis_status = 'pending', 'done', analysis_status),
                                  analyzed_at = COALESCE(analyzed_at, NOW())
                            WHERE id = %s""",
                        (item.id,),
                    )
                    continue

                if item.status == "ok" and item.labels:
                    for lb in item.labels:
                        tid = topic_id_by_lower.get(lb.topic.strip().lower())
                        if tid is None:
                            continue
                        start_val = lb.start if lb.evidence_found else None
                        end_val = lb.end if lb.evidence_found else None
                        if start_val is not None and (end_val is None or end_val <= start_val):
                            start_val, end_val = None, None

                        cur.execute(
                            """INSERT INTO review_labels
                                 (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, is_verified)
                               VALUES (%s, %s, %s, %s, %s, %s, 'ai', 0, 0) AS new
                               ON DUPLICATE KEY UPDATE
                                 evidence       = IF(review_labels.is_verified = 1 OR review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
                                 evidence_start = IF(review_labels.is_verified = 1 OR review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
                                 evidence_end   = IF(review_labels.is_verified = 1 OR review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end)""",
                            (
                                item.id,
                                tid,
                                lb.sentiment,
                                lb.evidence,
                                start_val,
                                end_val,
                            ),
                        )
                        labels_created += 1

                    cur.execute(
                        """UPDATE reviews
                              SET analysis_status = 'done',
                                  ai_status = 'done',
                                  provider = %s,
                                  model = %s,
                                  analyzed_at = NOW(),
                                  attempt_count = attempt_count + 1,
                                  error_message = NULL
                            WHERE id = %s""",
                        (resp.provider, resp.model, item.id),
                    )
                else:
                    cur.execute(
                        """UPDATE reviews
                              SET analysis_status = 'unclassified',
                                  ai_status = 'done',
                                  provider = %s,
                                  model = %s,
                                  analyzed_at = NOW(),
                                  attempt_count = attempt_count + 1
                            WHERE id = %s""",
                        (resp.provider, resp.model, item.id),
                    )
            conn.commit()

    return analyzed_count, labels_created


def _polish_narrative(text: str) -> str:
    s = re.sub(r"\s+", " ", text or "").strip()
    if not s:
        return ""
    if len(s) > 125:
        first_sent = re.split(r"(?<=[.!?])\s+", s, maxsplit=1)[0]
        if 16 <= len(first_sent) <= 125:
            s = first_sent
        else:
            cut = s[:122]
            last_sp = cut.rfind(" ")
            s = (cut[:last_sp] if last_sp > 40 else cut) + "…"
    s = re.sub(
        r"^(nhưng mà|nhưng|tuy nhiên|mỗi tội|chỉ có điều|còn lại|ngoài ra|và|mà)\s+",
        "",
        s,
        flags=re.IGNORECASE,
    )
    s = s.strip(" ,;:-–—\t\n\r")
    if len(s) < 8:
        return ""
    s = s[0].upper() + s[1:]
    if not re.search(r"[.!?…]$", s):
        s += "."
    return s


def refresh_place_summary_cache(conn: pymysql.connections.Connection, product_code: str) -> dict[str, Any]:
    """Tính lại số liệu tổng hợp và UPSERT vào bảng place_summary_cache để Dashboard đọc <10ms."""
    code = product_code.strip()
    with conn.cursor() as cur:
        cur.execute(
            "SELECT product_code, topic_set_id, external_rating FROM products WHERE product_code = %s LIMIT 1",
            (code,),
        )
        prod = cur.fetchone()
        if not prod:
            return {}

        sent_expr = """
            CASE
                WHEN COALESCE(lbl_agg.neg_cnt, 0) > COALESCE(lbl_agg.pos_cnt, 0) THEN 'Negative'
                WHEN COALESCE(lbl_agg.pos_cnt, 0) > COALESCE(lbl_agg.neg_cnt, 0) THEN 'Positive'
                WHEN COALESCE(lbl_agg.pos_cnt, 0) > 0 AND COALESCE(lbl_agg.pos_cnt, 0) = COALESCE(lbl_agg.neg_cnt, 0) THEN
                    CASE WHEN COALESCE(rm.rating, 5) <= 3 THEN 'Negative' ELSE 'Neutral' END
                WHEN COALESCE(lbl_agg.neu_cnt, 0) > 0 THEN 'Neutral'
                WHEN COALESCE(rm.rating, 5) >= 4 THEN 'Positive'
                WHEN COALESCE(rm.rating, 5) <= 2 THEN 'Negative'
                ELSE 'Neutral'
            END
        """
        cur.execute(
            f"""
            SELECT COUNT(*) AS total_reviews,
                   COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                   SUM(CASE WHEN ({sent_expr}) = 'Positive' THEN 1 ELSE 0 END) AS pos_count,
                   SUM(CASE WHEN ({sent_expr}) = 'Negative' THEN 1 ELSE 0 END) AS neg_count,
                   SUM(CASE WHEN ({sent_expr}) = 'Neutral'  THEN 1 ELSE 0 END) AS neu_count
              FROM reviews r
              LEFT JOIN review_meta rm ON rm.review_id = r.id
              LEFT JOIN (
                  SELECT review_id,
                         SUM(CASE WHEN sentiment = 'Positive' THEN 1 ELSE 0 END) AS pos_cnt,
                         SUM(CASE WHEN sentiment = 'Negative' THEN 1 ELSE 0 END) AS neg_cnt,
                         SUM(CASE WHEN sentiment = 'Neutral'  THEN 1 ELSE 0 END) AS neu_cnt
                    FROM review_labels
                   GROUP BY review_id
              ) lbl_agg ON lbl_agg.review_id = r.id
             WHERE r.product_code = %s
            """,
            (code,),
        )
        st = cur.fetchone() or {}
        total_reviews = int(st.get("total_reviews") or 0)
        pos_count = int(st.get("pos_count") or 0)
        neg_count = int(st.get("neg_count") or 0)
        neu_count = int(st.get("neu_count") or 0)
        sample_avg = round(float(st.get("avg_rating") or 0.0), 2) if total_reviews > 0 else 0.0
        ext_rating = round(float(prod["external_rating"]), 2) if prod.get("external_rating") is not None else 0.0
        avg_rating = sample_avg if sample_avg > 0 else ext_rating

        ts_id = int(prod.get("topic_set_id") or 0)
        topics: list[dict[str, Any]] = []
        if ts_id > 0:
            cur.execute(
                "SELECT id, name FROM topics WHERE topic_set_id = %s AND is_active = 1 ORDER BY sort_order ASC, id ASC",
                (ts_id,),
            )
            topics = list(cur.fetchall())

        by_topic: dict[int, dict[str, Any]] = {
            int(t["id"]): {
                "topic_id": int(t["id"]),
                "topic_name": str(t["name"]),
                "positive": 0,
                "neutral": 0,
                "negative": 0,
                "total": 0,
                "positive_rate": 0,
                "aspect_score": None,
            }
            for t in topics
        }

        cur.execute(
            """SELECT rl.topic_id, rl.sentiment, COUNT(DISTINCT r.id) AS cnt
                 FROM review_labels rl
                 JOIN reviews r ON r.id = rl.review_id
                WHERE r.product_code = %s
                GROUP BY rl.topic_id, rl.sentiment""",
            (code,),
        )
        for lr in cur.fetchall():
            tid = int(lr["topic_id"])
            if tid not in by_topic:
                continue
            s_val = str(lr["sentiment"])
            cnt = int(lr["cnt"])
            if s_val == "Positive":
                by_topic[tid]["positive"] = cnt
            elif s_val == "Negative":
                by_topic[tid]["negative"] = cnt
            else:
                by_topic[tid]["neutral"] = cnt

        criteria: list[dict[str, Any]] = []
        for item in by_topic.values():
            tot = item["positive"] + item["neutral"] + item["negative"]
            item["total"] = tot
            item["positive_rate"] = int(round((item["positive"] / tot) * 100)) if tot > 0 else 0
            item["aspect_score"] = (
                round(min(5.0, max(1.0, 1.5 + 3.5 * ((item["positive"] + 0.55 * item["neutral"]) / tot))), 1)
                if tot > 0
                else None
            )
            criteria.append(item)

        def _extract_bullets(sent_name: str, lim: int) -> list[str]:
            cur.execute(
                """SELECT rl.evidence, t.name AS topic_name, r.content
                     FROM review_labels rl
                     JOIN reviews r ON r.id = rl.review_id
                     JOIN topics t ON t.id = rl.topic_id
                    WHERE r.product_code = %s
                      AND rl.sentiment = %s
                      AND r.analysis_status <> 'star_only'
                      AND r.content <> '[Chỉ đánh giá sao]'
                    ORDER BY (LOWER(t.name) = 'đánh giá chung') ASC,
                             (CHAR_LENGTH(COALESCE(rl.evidence, '')) BETWEEN 18 AND 130) DESC,
                             CHAR_LENGTH(COALESCE(rl.evidence, '')) DESC,
                             r.id DESC
                    LIMIT 30""",
                (code, sent_name),
            )
            rows = cur.fetchall()
            out: list[str] = []
            used_topics: set[str] = set()
            seen_norm: set[str] = set()
            for r_item in rows:
                if len(out) >= lim:
                    break
                raw = (r_item.get("evidence") or "").strip()
                if len(raw) < 10:
                    raw = (r_item.get("content") or "").strip()
                polished = _polish_narrative(raw)
                if not polished:
                    continue
                norm = re.sub(r"[^\w]+", "", polished.lower())
                if not norm or norm in seen_norm:
                    continue
                t_key = str(r_item.get("topic_name") or "").strip().lower()
                if t_key in used_topics and len(rows) > lim:
                    continue
                used_topics.add(t_key)
                seen_norm.add(norm)
                out.append(polished)
            return out

        strengths = _extract_bullets("Positive", 3)
        weaknesses = _extract_bullets("Negative", 2)

        pct_pos = round((pos_count / total_reviews) * 100, 1) if total_reviews > 0 else 0.0
        pct_neg = round((neg_count / total_reviews) * 100, 1) if total_reviews > 0 else 0.0
        pct_neu = round(max(0.0, 100.0 - pct_pos - pct_neg), 1) if total_reviews > 0 else 0.0

        summary_obj = {
            "sentiments": {
                "positive": pos_count,
                "neutral": neu_count,
                "negative": neg_count,
                "pct_positive": pct_pos,
                "pct_neutral": pct_neu,
                "pct_negative": pct_neg,
            },
            "highlights": {
                "bullets": strengths,
                "strengths": strengths,
                "weaknesses": weaknesses,
            },
            "criteria": criteria,
        }
        summary_json_str = json.dumps(summary_obj, ensure_ascii=False)

        cur.execute(
            """INSERT INTO place_summary_cache
                 (product_code, total_reviews, pos_count, neg_count, neu_count, avg_rating, summary_json, updated_at)
               VALUES (%s, %s, %s, %s, %s, %s, %s, NOW())
               ON DUPLICATE KEY UPDATE
                 total_reviews = VALUES(total_reviews),
                 pos_count     = VALUES(pos_count),
                 neg_count     = VALUES(neg_count),
                 neu_count     = VALUES(neu_count),
                 avg_rating    = VALUES(avg_rating),
                 summary_json  = VALUES(summary_json),
                 updated_at    = NOW()""",
            (code, total_reviews, pos_count, neg_count, neu_count, avg_rating, summary_json_str),
        )
        conn.commit()
        return summary_obj


def ingest_and_analyze_place(
    payload: GmapsIngestAndAnalyzeRequest,
    settings: Settings,
    adapter: AnalyzerAdapter,
) -> GmapsIngestAndAnalyzeResponse:
    """Tiếp nhận JSON địa điểm + danh sách đánh giá trực tiếp từ Chrome Extension, lưu MySQL và chạy Dual-Model AI."""
    place = payload.place
    product_code, url_lat, url_lng, url_name = extract_place_code_and_coords(place.source_url)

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

    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            # Kiểm tra xem địa điểm đã tồn tại và có bị người dùng chỉnh tay bộ chủ đề trước đó không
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

        ts_id, ts_name, ts_domain, db_topics = ts_info

        # Tiền xử lý danh sách đánh giá (lọc Google dịch + tách star_only)
        now_dt = datetime.now()
        prepared_reviews: list[dict[str, Any]] = []
        seen_hashes: set[str] = set()
        star_only_count = 0
        text_count = 0

        for item in payload.reviews:
            author = (item.author_name or "Khách Google Maps").strip()[:115] or "Khách Google Maps"
            rating = max(1, min(5, int(item.rating)))
            rev_dt = parse_relative_time_vi(item.relative_time, now=now_dt)
            cleaned_text = clean_gmaps_translation(item.content or "")
            is_star_only = is_star_only_or_meaningless(cleaned_text)

            if is_star_only:
                content_final = cleaned_text[:1990] if cleaned_text else "[Chỉ đánh giá sao]"
                star_only_count += 1
            else:
                content_final = cleaned_text[:1990]
                text_count += 1

            dhash = _compute_dedup_hash(
                product_code=product_code,
                content=content_final,
                is_star_only=is_star_only,
                author_name=author,
                rating=rating,
                relative_time=item.relative_time or "",
            )
            if dhash in seen_hashes:
                continue
            seen_hashes.add(dhash)

            prepared_reviews.append(
                {
                    "author_name": author,
                    "rating": rating,
                    "review_time": rev_dt,
                    "content": content_final,
                    "dedup_hash": dhash,
                    "variant_label": (item.variant_label or "Khách Google Maps").strip()[:115] or "Khách Google Maps",
                    "is_star_only": is_star_only,
                }
            )

        sample_scope_payload = dict(payload.sample_scope or {})
        sample_scope_payload.update(
            {
                "fetched_count": len(prepared_reviews),
                "text_count": text_count,
                "star_only_count": star_only_count,
                "synced_at": now_dt.strftime("%Y-%m-%d %H:%M:%S"),
            }
        )
        sample_scope_json = json.dumps(sample_scope_payload, ensure_ascii=False)

        with conn.cursor() as cur:
            # 1. Upsert products
            cur.execute(
                """INSERT INTO products
                     (product_code, name, domain, place_category, description, price, image_url,
                      topic_set_id, latitude, longitude, address, source_url,
                      external_rating, total_reviews_external, last_synced_at, last_viewed_at, last_sample_scope_json)
                   VALUES (%s, %s, %s, %s, %s, 0.00, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW(), %s) AS new
                   ON DUPLICATE KEY UPDATE
                     name                   = new.name,
                     domain                 = IF(products.topic_set_locked = 1, products.domain, new.domain),
                     place_category         = COALESCE(NULLIF(new.place_category, ''), products.place_category),
                     description            = COALESCE(NULLIF(new.description, ''), products.description),
                     image_url              = COALESCE(new.image_url, products.image_url),
                     topic_set_id           = IF(products.topic_set_locked = 1, products.topic_set_id, new.topic_set_id),
                     latitude               = COALESCE(new.latitude, products.latitude),
                     longitude              = COALESCE(new.longitude, products.longitude),
                     address                = COALESCE(NULLIF(new.address, ''), products.address),
                     source_url             = new.source_url,
                     external_rating        = COALESCE(new.external_rating, products.external_rating),
                     total_reviews_external = COALESCE(new.total_reviews_external, products.total_reviews_external),
                     last_synced_at         = NOW(),
                     last_viewed_at         = NOW(),
                     last_sample_scope_json = new.last_sample_scope_json""",
                (
                    product_code,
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
                    sample_scope_json,
                ),
            )

            # 2. Đảm bảo batch cho địa điểm này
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
                    """INSERT INTO batches (name, domain, topic_set_id, status, note)
                       VALUES (%s, %s, %s, 'analyzing', %s)""",
                    (batch_name, ts_domain, ts_id, product_code),
                )
                batch_id = int(cur.lastrowid)

            # 3. Lưu reviews & review_meta (chống trùng bằng dedup_hash)
            reviews_to_analyze: list[tuple[int, str]] = []
            for rv in prepared_reviews:
                init_status = "star_only" if rv["is_star_only"] else "pending"
                cur.execute(
                    "SELECT id, analysis_status FROM reviews WHERE batch_id = %s AND dedup_hash = %s LIMIT 1",
                    (batch_id, rv["dedup_hash"]),
                )
                existing_rev = cur.fetchone()
                if existing_rev:
                    rev_id = int(existing_rev["id"])
                    cur.execute(
                        """INSERT INTO review_meta (review_id, author_name, rating, variant_label, workflow_status)
                           VALUES (%s, %s, %s, %s, %s)
                           ON DUPLICATE KEY UPDATE
                             author_name = VALUES(author_name),
                             rating = VALUES(rating),
                             variant_label = VALUES(variant_label)""",
                        (
                            rev_id,
                            rv["author_name"],
                            rv["rating"],
                            rv["variant_label"],
                            "Pending" if rv["rating"] <= 2 else "Resolved",
                        ),
                    )
                    if rv["is_star_only"]:
                        cur.execute(
                            "UPDATE reviews SET analysis_status = 'star_only' WHERE id = %s",
                            (rev_id,),
                        )
                    elif str(existing_rev["analysis_status"]) in {"pending", "error", "unclassified"}:
                        reviews_to_analyze.append((rev_id, rv["content"]))
                else:
                    dt_str = rv["review_time"].strftime("%Y-%m-%d %H:%M:%S")
                    cur.execute(
                        """INSERT INTO reviews
                             (batch_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, created_at)
                           VALUES (%s, %s, %s, %s, %s, 'csv', %s, 0, %s)""",
                        (
                            batch_id,
                            product_code,
                            dt_str,
                            rv["content"],
                            rv["dedup_hash"],
                            init_status,
                            dt_str,
                        ),
                    )
                    rev_id = int(cur.lastrowid)
                    cur.execute(
                        """INSERT INTO review_meta
                             (review_id, author_name, rating, variant_label, images_json, workflow_status)
                           VALUES (%s, %s, %s, %s, '[]', %s)""",
                        (
                            rev_id,
                            rv["author_name"],
                            rv["rating"],
                            rv["variant_label"],
                            "Pending" if rv["rating"] <= 2 else "Resolved",
                        ),
                    )
                    if not rv["is_star_only"]:
                        reviews_to_analyze.append((rev_id, rv["content"]))

            conn.commit()

        # 4. Chạy Dual-Model AI trên các bài có nội dung chữ chưa phân tích
        text_analyzed, labels_created = _run_dual_model_and_save_labels(
            conn=conn,
            reviews_to_analyze=reviews_to_analyze,
            domain=ts_domain,
            db_topics=db_topics,
            adapter=adapter,
            request_prefix=f"ext-{uuid.uuid4().hex[:8]}",
        )

        with conn.cursor() as cur:
            cur.execute("UPDATE batches SET status = 'analyzed' WHERE id = %s", (batch_id,))
            cur.execute(
                """UPDATE products
                      SET last_synced_at = NOW(),
                          last_viewed_at = NOW(),
                          last_sample_scope_json = %s
                    WHERE product_code = %s""",
                (sample_scope_json, product_code),
            )
            conn.commit()

        refresh_place_summary_cache(conn, product_code)

        return GmapsIngestAndAnalyzeResponse(
            status="ok",
            product_code=product_code,
            topic_set_name=ts_name,
            stats=GmapsIngestAndAnalyzeStats(
                total_fetched=len(prepared_reviews),
                text_analyzed=text_analyzed,
                star_only=star_only_count,
                labels_created=labels_created,
            ),
            redirect_url=f"{DASHBOARD_BASE_URL}?product_code={product_code}",
        )
    finally:
        conn.close()


def reanalyze_place(
    payload: GmapsReanalyzeRequest,
    settings: Settings,
    adapter: AnalyzerAdapter,
) -> GmapsReanalyzeResponse:
    """Đổi topic_set_id cho địa điểm, xóa review_labels AI chưa khóa duyệt và chạy lại Dual-Model AI."""
    product_code = payload.product_code.strip()
    conn = _connect_db(settings)
    try:
        ts_info = _fetch_topic_set_by_id(conn, payload.topic_set_id)
        if ts_info is None:
            raise ValueError(f"Không tìm thấy bộ chủ đề id={payload.topic_set_id}.")
        ts_id, ts_name, ts_domain, db_topics = ts_info

        with conn.cursor() as cur:
            cur.execute("SELECT id FROM products WHERE product_code = %s LIMIT 1", (product_code,))
            if not cur.fetchone():
                raise ValueError(f"Không tìm thấy địa điểm với product_code='{product_code}'.")

            # Cập nhật bộ chủ đề mới & khóa lựa chọn thủ công của người dùng
            cur.execute(
                """UPDATE products
                      SET topic_set_id = %s,
                          domain = %s,
                          topic_set_locked = 1,
                          last_synced_at = NOW(),
                          last_viewed_at = NOW()
                    WHERE product_code = %s""",
                (ts_id, ts_domain, product_code),
            )
            cur.execute(
                "UPDATE batches SET topic_set_id = %s, domain = %s WHERE note = %s",
                (ts_id, ts_domain, product_code),
            )

            # Xóa nhãn AI chưa khóa duyệt (giữ nguyên tuyệt đối nhãn is_verified=1, is_confirmed=1 hoặc manual)
            cur.execute(
                """DELETE rl
                     FROM review_labels rl
                     JOIN reviews r ON r.id = rl.review_id
                    WHERE r.product_code = %s
                      AND rl.source = 'ai'
                      AND rl.is_confirmed = 0
                      AND rl.is_verified = 0""",
                (product_code,),
            )
            deleted_labels = cur.rowcount

            # Lấy toàn bộ bài đánh giá có nội dung chữ để phân tích lại
            cur.execute(
                """SELECT id, content
                     FROM reviews
                    WHERE product_code = %s
                      AND analysis_status <> 'star_only'
                      AND content <> '[Chỉ đánh giá sao]'
                    ORDER BY id ASC""",
                (product_code,),
            )
            rows = list(cur.fetchall())
            conn.commit()

        reviews_to_analyze = [
            (int(r["id"]), str(r["content"]))
            for r in rows
            if not is_star_only_or_meaningless(str(r["content"]))
        ]

        text_analyzed, labels_created = _run_dual_model_and_save_labels(
            conn=conn,
            reviews_to_analyze=reviews_to_analyze,
            domain=ts_domain,
            db_topics=db_topics,
            adapter=adapter,
            request_prefix=f"reanalyze-{uuid.uuid4().hex[:8]}",
        )

        refresh_place_summary_cache(conn, product_code)

        return GmapsReanalyzeResponse(
            status="ok",
            product_code=product_code,
            topic_set_id=ts_id,
            topic_set_name=ts_name,
            stats={
                "deleted_unconfirmed_labels": deleted_labels,
                "text_reanalyzed": text_analyzed,
                "labels_created": labels_created,
            },
        )
    finally:
        conn.close()


def ingest_chunk_place(
    payload: GmapsIngestChunkRequest,
    settings: Settings,
) -> GmapsIngestChunkResponse:
    """Tiếp nhận từng đợt 50–100 review cuốn chiếu, chèn hàng loạt executemany với ai_status='pending' và trả 200 OK ngay."""
    place = payload.place
    product_code, url_lat, url_lng, url_name = extract_place_code_and_coords(place.source_url)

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
        seen_hashes: set[str] = set()
        for item in payload.reviews:
            author = (item.author_name or "Khách Google Maps").strip()[:115] or "Khách Google Maps"
            rating = max(1, min(5, int(item.rating)))
            rev_dt = parse_relative_time_vi(item.relative_time, now=now_dt)
            cleaned_text = clean_gmaps_translation(item.content or "")
            is_star_only = is_star_only_or_meaningless(cleaned_text)
            content_final = (cleaned_text[:1990] if cleaned_text else "[Chỉ đánh giá sao]") if is_star_only else cleaned_text[:1990]
            dhash = _compute_dedup_hash(
                product_code=product_code,
                content=content_final,
                is_star_only=is_star_only,
                author_name=author,
                rating=rating,
                relative_time=item.relative_time or "",
            )
            if dhash in seen_hashes:
                continue
            seen_hashes.add(dhash)
            prepared.append(
                {
                    "author_name": author,
                    "rating": rating,
                    "review_time": rev_dt.strftime("%Y-%m-%d %H:%M:%S"),
                    "content": content_final,
                    "dedup_hash": dhash,
                    "variant_label": (item.variant_label or "Khách Google Maps").strip()[:115] or "Khách Google Maps",
                    "is_star_only": is_star_only,
                }
            )

        sample_scope_json = json.dumps(
            dict(payload.sample_scope or {}, synced_at=now_dt.strftime("%Y-%m-%d %H:%M:%S")),
            ensure_ascii=False,
        )

        inserted_count = 0
        with conn.cursor() as cur:
            # 1. Upsert products
            cur.execute(
                """INSERT INTO products
                     (product_code, name, domain, place_category, description, price, image_url,
                      topic_set_id, latitude, longitude, address, source_url,
                      external_rating, total_reviews_external, last_synced_at, last_viewed_at, last_sample_scope_json)
                   VALUES (%s, %s, %s, %s, %s, 0.00, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW(), %s) AS new
                   ON DUPLICATE KEY UPDATE
                     name                   = new.name,
                     domain                 = IF(products.topic_set_locked = 1, products.domain, new.domain),
                     place_category         = COALESCE(NULLIF(new.place_category, ''), products.place_category),
                     description            = COALESCE(NULLIF(new.description, ''), products.description),
                     image_url              = COALESCE(new.image_url, products.image_url),
                     topic_set_id           = IF(products.topic_set_locked = 1, products.topic_set_id, new.topic_set_id),
                     latitude               = COALESCE(new.latitude, products.latitude),
                     longitude              = COALESCE(new.longitude, products.longitude),
                     address                = COALESCE(NULLIF(new.address, ''), products.address),
                     source_url             = new.source_url,
                     external_rating        = COALESCE(new.external_rating, products.external_rating),
                     total_reviews_external = COALESCE(new.total_reviews_external, products.total_reviews_external),
                     last_synced_at         = NOW(),
                     last_viewed_at         = NOW(),
                     last_sample_scope_json = new.last_sample_scope_json""",
                (
                    product_code,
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
                    sample_scope_json,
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

            # 3. Lọc trùng bằng dedup_hash & chèn hàng loạt executemany
            if prepared:
                all_hashes = [r["dedup_hash"] for r in prepared]
                ph = ",".join(["%s"] * len(all_hashes))
                cur.execute(
                    f"SELECT dedup_hash FROM reviews WHERE batch_id = %s AND dedup_hash IN ({ph})",
                    [batch_id, *all_hashes],
                )
                existing_hashes = {str(x["dedup_hash"]) for x in cur.fetchall()}
                new_items = [r for r in prepared if r["dedup_hash"] not in existing_hashes]

                if new_items:
                    rev_tuples = [
                        (
                            batch_id,
                            product_code,
                            rv["review_time"],
                            rv["content"],
                            rv["dedup_hash"],
                            "star_only" if rv["is_star_only"] else "pending",
                            "done" if rv["is_star_only"] else "pending",
                            rv["review_time"],
                        )
                        for rv in new_items
                    ]
                    cur.executemany(
                        """INSERT INTO reviews
                             (batch_id, product_code, review_time, content, dedup_hash, source, analysis_status, ai_status, attempt_count, created_at)
                           VALUES (%s, %s, %s, %s, %s, 'csv', %s, %s, 0, %s)""",
                        rev_tuples,
                    )
                    inserted_count = len(new_items)

                    new_hashes = [rv["dedup_hash"] for rv in new_items]
                    ph2 = ",".join(["%s"] * len(new_hashes))
                    cur.execute(
                        f"SELECT id, dedup_hash FROM reviews WHERE batch_id = %s AND dedup_hash IN ({ph2})",
                        [batch_id, *new_hashes],
                    )
                    id_by_hash = {str(x["dedup_hash"]): int(x["id"]) for x in cur.fetchall()}

                    meta_tuples = [
                        (
                            id_by_hash[rv["dedup_hash"]],
                            rv["author_name"],
                            rv["rating"],
                            rv["variant_label"],
                            "Pending" if rv["rating"] <= 2 else "Resolved",
                        )
                        for rv in new_items
                        if rv["dedup_hash"] in id_by_hash
                    ]
                    if meta_tuples:
                        cur.executemany(
                            """INSERT INTO review_meta
                                 (review_id, author_name, rating, variant_label, images_json, workflow_status)
                               VALUES (%s, %s, %s, %s, '[]', %s)
                               ON DUPLICATE KEY UPDATE
                                 author_name = VALUES(author_name),
                                 rating = VALUES(rating),
                                 variant_label = VALUES(variant_label)""",
                            meta_tuples,
                        )

            cur.execute(
                "SELECT COUNT(*) AS cnt FROM reviews WHERE product_code = %s AND ai_status = 'pending'",
                (product_code,),
            )
            pending_count = int((cur.fetchone() or {}).get("cnt") or 0)
            conn.commit()

        refresh_place_summary_cache(conn, product_code)

        return GmapsIngestChunkResponse(
            status="ok",
            product_code=product_code,
            topic_set_name=ts_name,
            received_count=len(payload.reviews),
            inserted_count=inserted_count,
            pending_count=pending_count,
            redirect_url=f"{DASHBOARD_BASE_URL}?product_code={product_code}",
        )
    finally:
        conn.close()


def process_pending_reviews_background(
    product_code: str,
    settings: Settings,
    adapter: AnalyzerAdapter,
) -> None:
    """Chạy ngầm Batch Inference (batch_size=32) cho các review ai_status='pending' rồi cập nhật place_summary_cache."""
    code = product_code.strip()
    if not code or not adapter.is_ready():
        return

    place_lock = _get_place_bg_lock(code)
    if not place_lock.acquire(blocking=False):
        return

    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT topic_set_id, place_category FROM products WHERE product_code = %s LIMIT 1", (code,))
            prod = cur.fetchone()
            if not prod:
                return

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
                        LIMIT 32""",
                    (code,),
                )
                batch_rows = list(cur.fetchall())

            if not batch_rows:
                break

            star_only_ids: list[int] = []
            text_batch: list[tuple[int, str]] = []
            for row in batch_rows:
                rid = int(row["id"])
                txt = str(row["content"] or "")
                if txt == "[Chỉ đánh giá sao]" or is_star_only_or_meaningless(txt):
                    star_only_ids.append(rid)
                else:
                    text_batch.append((rid, txt))

            if star_only_ids:
                with conn.cursor() as cur:
                    ph = ",".join(["%s"] * len(star_only_ids))
                    cur.execute(
                        f"UPDATE reviews SET analysis_status = 'star_only', ai_status = 'done' WHERE id IN ({ph})",
                        star_only_ids,
                    )
                    conn.commit()

            if text_batch:
                try:
                    _run_dual_model_and_save_labels(
                        conn=conn,
                        reviews_to_analyze=text_batch,
                        domain=ts_domain,
                        db_topics=db_topics,
                        adapter=adapter,
                        request_prefix=f"bg-{uuid.uuid4().hex[:8]}",
                        chunk_size=32,
                    )
                except Exception as exc:
                    logger.exception("Lỗi chạy AI ngầm cho %s: %s", code, exc)
                    with conn.cursor() as cur:
                        ids_err = [rid for rid, _ in text_batch]
                        ph = ",".join(["%s"] * len(ids_err))
                        cur.execute(
                            f"UPDATE reviews SET ai_status = 'failed', error_message = %s WHERE id IN ({ph})",
                            [str(exc)[:240], *ids_err],
                        )
                        conn.commit()
                    break

            refresh_place_summary_cache(conn, code)

        with conn.cursor() as cur:
            cur.execute("UPDATE batches SET status = 'analyzed' WHERE note = %s", (code,))
            conn.commit()
        refresh_place_summary_cache(conn, code)
    finally:
        conn.close()
        place_lock.release()


def get_place_ai_status(product_code: str, settings: Settings) -> GmapsStatusResponse:
    """Trả về {total, done, pending, failed} phục vụ thanh tiến độ chạy AI ngầm trên Dashboard."""
    code = product_code.strip()
    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            cur.execute(
                """SELECT COUNT(*) AS total,
                          SUM(CASE WHEN ai_status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
                          SUM(CASE WHEN ai_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
                          SUM(CASE WHEN ai_status = 'failed' THEN 1 ELSE 0 END) AS failed_cnt
                     FROM reviews
                    WHERE product_code = %s""",
                (code,),
            )
            row = cur.fetchone() or {}
        return GmapsStatusResponse(
            status="ok",
            product_code=code,
            total=int(row.get("total") or 0),
            done=int(row.get("done_cnt") or 0),
            pending=int(row.get("pending_cnt") or 0),
            failed=int(row.get("failed_cnt") or 0),
        )
    finally:
        conn.close()
