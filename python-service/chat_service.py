"""Dịch vụ Chatbot LLM (Ollama Qwen2.5) kết hợp RAG trực tiếp từ MySQL (feedback_db) cho trang Quản trị."""

from __future__ import annotations

import json
import logging
import re
from typing import Any

import httpx
import pymysql
from pymysql.cursors import DictCursor

from adapters.errors import ProviderTimeoutError, ProviderUnavailableError
from config import Settings

logger = logging.getLogger("cfa.chat")

SYSTEM_PROMPT_TEMPLATE = """Bạn là **Trợ lý AI feedia** — chuyên gia phân tích trải nghiệm khách hàng (ABSA) tích hợp trên trang Quản trị Google Maps.

NGUYÊN TẮC BẮT BUỘC:
1. Hiểu đúng ý định câu hỏi của người dùng và trả lời trực diện, tự nhiên bằng tiếng Việt rõ ràng, súc tích.
2. KHI NGƯỜI DÙNG HỎI ĐIỂM CHÊ / ĐIỂM KHEN / TÓM TẮT / VẤN ĐỀ:
   - PHẢI **tổng hợp và khái quát hóa thành các luận điểm cụ thể** (ví dụ: món ăn bị mặn/nguội, phục vụ chậm, chỗ để xe hẹp, giá hơi cao...), kèm số liệu chính xác từ ngữ cảnh.
   - TUYỆT ĐỐI KHÔNG chỉ chép nguyên văn các đoạn đánh giá dài rồi ném ra cho người dùng. Chỉ trích dẫn 1 cụm từ thật ngắn trong ngoặc kép nếu cần minh họa.
3. Mọi con số (số bài, điểm sao, số lượt khen/chê, số bài lệch pha) phải trung thực 100% theo DỮ LIỆU THỰC TẾ bên dưới; không tự bịa thêm thông tin không có trong dữ liệu.
4. Nếu người dùng hỏi về cách dùng hệ thống (Chrome Extension đọc DOM, đổi bộ chủ đề, xuất CSV UTF-8, Dual-Model PhoBERT + Bi-Encoder), hãy hướng dẫn ngắn gọn, chính xác.
5. Trình bày gọn gàng bằng gạch đầu dòng và in đậm (**...**) các ý chính.

=== DỮ LIỆU THỰC TẾ CỦA ĐỊA ĐIỂM ĐANG XEM ===
{context_block}
"""


def _connect_db(settings: Settings) -> pymysql.connections.Connection:
    return pymysql.connect(
        host=settings.db_host,
        port=settings.db_port,
        user=settings.db_user,
        password=settings.db_pass,
        database=settings.db_name,
        charset="utf8mb4",
        cursorclass=DictCursor,
        autocommit=True,
    )


def _truncate(text: str, limit: int = 170) -> str:
    clean = re.sub(r"\s+", " ", text or "").strip()
    if len(clean) <= limit:
        return clean
    return clean[: limit - 1].rstrip() + "…"


def _extract_query_keywords(message: str) -> list[str]:
    stop = {
        "có", "không", "là", "gì", "nào", "thế", "ra", "sao", "về", "của", "cho", "tôi", "mình", "bạn",
        "hãy", "xem", "hỏi", "với", "trong", "này", "kia", "đây", "đó", "khách", "hàng", "nói", "bài",
        "đánh", "giá", "ở", "tại", "địa", "điểm", "quán", "ăn", "bao", "nhiêu", "ai", "được", "bị",
        "những", "chê", "khen", "tốt", "xấu", "nhất", "làm", "như",
    }
    tokens = re.findall(r"[A-Za-z0-9\u00C0-\u1EF9]{2,}", message.lower())
    return [t for t in tokens if t not in stop][:6]


def build_place_rag_context(
    settings: Settings, product_code: str, user_message: str
) -> tuple[str, list[str]]:
    """Truy vấn dữ liệu thực tế từ MySQL để dựng ngữ cảnh RAG ngắn gọn, đầy đủ cho Qwen2.5 LLM."""
    conn = _connect_db(settings)
    try:
        with conn.cursor() as cur:
            code = product_code.strip()
            if not code:
                cur.execute(
                    """SELECT product_code FROM products
                        WHERE source_url IS NOT NULL AND last_viewed_at IS NOT NULL
                        ORDER BY last_viewed_at DESC LIMIT 1"""
                )
                first = cur.fetchone()
                code = str(first["product_code"]) if first else ""

            if not code:
                return (
                    "Hiện chưa có địa điểm Google Maps nào được nạp vào CSDL. "
                    "Hệ thống hỗ trợ Chrome Extension đọc DOM Google Maps (0 Playwright), "
                    "Dual-Model AI (PhoBERT + Bi-Encoder), 5 bộ chủ đề đa lĩnh vực và xuất CSV UTF-8.",
                    [
                        "Hướng dẫn cách dùng Chrome Extension",
                        "Hệ thống phân tích bằng những mô hình AI nào?",
                        "Hệ thống có những bộ chủ đề nào?",
                    ],
                )

            cur.execute(
                """SELECT p.*, ts.name AS topic_set_name
                     FROM products p
                     LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
                    WHERE p.product_code = %s LIMIT 1""",
                (code,),
            )
            place = cur.fetchone()
            if not place:
                return (
                    f"Không tìm thấy địa điểm mã {code} trong CSDL.",
                    ["Hướng dẫn cách dùng Chrome Extension"],
                )

            # 1. Thống kê sao & tổng mẫu
            cur.execute(
                """SELECT COUNT(*) AS total_reviews,
                          COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                          SUM(CASE WHEN COALESCE(rm.rating, 5) = 5 THEN 1 ELSE 0 END) AS s5,
                          SUM(CASE WHEN COALESCE(rm.rating, 5) = 4 THEN 1 ELSE 0 END) AS s4,
                          SUM(CASE WHEN COALESCE(rm.rating, 5) = 3 THEN 1 ELSE 0 END) AS s3,
                          SUM(CASE WHEN COALESCE(rm.rating, 5) = 2 THEN 1 ELSE 0 END) AS s2,
                          SUM(CASE WHEN COALESCE(rm.rating, 5) = 1 THEN 1 ELSE 0 END) AS s1,
                          SUM(CASE WHEN r.analysis_status = 'star_only' OR r.content = '[Chỉ đánh giá sao]' THEN 1 ELSE 0 END) AS star_only_cnt
                     FROM reviews r
                     LEFT JOIN review_meta rm ON rm.review_id = r.id
                    WHERE r.product_code = %s""",
                (code,),
            )
            st = cur.fetchone() or {}
            total_rev = int(st.get("total_reviews") or 0)
            star_only = int(st.get("star_only_cnt") or 0)
            text_cnt = max(0, total_rev - star_only)
            avg_rating = round(float(st.get("avg_rating") or 0.0), 1)

            # 2. Ma trận Chủ đề × Cảm xúc AI
            cur.execute(
                """SELECT t.name AS topic_name, rl.sentiment, COUNT(DISTINCT r.id) AS cnt
                     FROM review_labels rl
                     JOIN reviews r ON r.id = rl.review_id
                     JOIN topics t ON t.id = rl.topic_id
                    WHERE r.product_code = %s
                    GROUP BY t.id, t.name, rl.sentiment
                    ORDER BY t.sort_order ASC, t.id ASC""",
                (code,),
            )
            topic_stats: dict[str, dict[str, int]] = {}
            tot_pos = tot_neu = tot_neg = 0
            for row in cur.fetchall():
                tname = str(row["topic_name"])
                sent = str(row["sentiment"])
                cnt = int(row["cnt"])
                bucket = topic_stats.setdefault(tname, {"Positive": 0, "Neutral": 0, "Negative": 0})
                bucket[sent] = cnt
                if sent == "Positive":
                    tot_pos += cnt
                elif sent == "Negative":
                    tot_neg += cnt
                else:
                    tot_neu += cnt

            # 3. Các bài đánh giá kèm nhãn để LLM tổng hợp luận điểm (không trả nguyên văn thô)
            cur.execute(
                """SELECT r.id, r.content, r.analysis_status,
                          COALESCE(rm.author_name, 'Khách') AS author_name,
                          COALESCE(rm.rating, 5) AS rating,
                          GROUP_CONCAT(CONCAT(t.name, ':', rl.sentiment, '(', COALESCE(rl.evidence, ''), ')') SEPARATOR ' | ') AS labels_str,
                          MAX(CASE WHEN rl.sentiment = 'Negative' THEN 1 ELSE 0 END) AS has_neg,
                          MAX(CASE WHEN rl.sentiment = 'Positive' THEN 1 ELSE 0 END) AS has_pos
                     FROM reviews r
                     LEFT JOIN review_meta rm ON rm.review_id = r.id
                     LEFT JOIN review_labels rl ON rl.review_id = r.id
                     LEFT JOIN topics t ON t.id = rl.topic_id
                    WHERE r.product_code = %s
                      AND r.analysis_status <> 'star_only'
                      AND r.content <> '[Chỉ đánh giá sao]'
                    GROUP BY r.id, r.content, r.analysis_status, rm.author_name, rm.rating
                    ORDER BY r.id DESC
                    LIMIT 60""",
                (code,),
            )
            text_reviews = list(cur.fetchall())

            neg_samples: list[str] = []
            pos_samples: list[str] = []
            mismatch_samples: list[str] = []
            keyword_samples: list[str] = []
            kws = _extract_query_keywords(user_message)

            mismatch_count = 0
            for rv in text_reviews:
                rating = int(rv.get("rating") or 5)
                has_neg = int(rv.get("has_neg") or 0) == 1
                has_pos = int(rv.get("has_pos") or 0) == 1
                content = _truncate(str(rv.get("content") or ""), 170)
                labels_str = _truncate(str(rv.get("labels_str") or ""), 160)
                author = str(rv.get("author_name") or "Khách")

                if (rating >= 4 and has_neg) or (rating <= 2 and has_pos):
                    mismatch_count += 1
                    if len(mismatch_samples) < 5:
                        mismatch_samples.append(f"- {author} ({rating}★): \"{content}\" [Nhãn: {labels_str}]")

                if has_neg and len(neg_samples) < 12:
                    neg_samples.append(f"- ({rating}★) \"{content}\" [Nhãn: {labels_str}]")
                elif has_pos and len(pos_samples) < 8:
                    pos_samples.append(f"- ({rating}★) \"{content}\" [Nhãn: {labels_str}]")

                if kws and len(keyword_samples) < 6:
                    low_c = content.lower()
                    if any(k in low_c for k in kws):
                        keyword_samples.append(f"- {author} ({rating}★): \"{content}\" [Nhãn: {labels_str}]")

            lines = [
                f"Tên địa điểm: {place['name']}",
                f"Danh mục Google Maps: {place.get('place_category') or place.get('domain') or 'Chưa rõ'}",
                f"Bộ chủ đề đang áp dụng: {place.get('topic_set_name') or 'Toàn năng (Google Maps)'}",
                f"Địa chỉ: {place.get('address') or 'Chưa rõ'}",
                f"Quy mô mẫu đã thu thập: {total_rev} bài ({text_cnt} bài có nội dung phân tích AI, {star_only} bài chỉ chấm sao)",
                f"Điểm sao TB của mẫu: {avg_rating}/5.0★ | Điểm tổng Google Maps: {place.get('external_rating') or 'Chưa rõ'}★ | Tổng đánh giá trên Maps: {place.get('total_reviews_external') or 'Chưa rõ'}",
                f"Phân bố sao: 5★={int(st.get('s5') or 0)}, 4★={int(st.get('s4') or 0)}, 3★={int(st.get('s3') or 0)}, 2★={int(st.get('s2') or 0)}, 1★={int(st.get('s1') or 0)}",
                f"Tổng cảm xúc AI (PhoBERT): Tích cực={tot_pos}, Trung lập={tot_neu}, Tiêu cực={tot_neg}",
                f"Số bài lệch pha sao & chữ (4–5★ có chê hoặc 1–2★ có khen): {mismatch_count}",
                "",
                "THỐNG KÊ THEO TỪNG CHỦ ĐỀ:",
            ]
            for tname, counts in topic_stats.items():
                lines.append(
                    f"- {tname}: Tích cực={counts['Positive']}, Trung lập={counts['Neutral']}, Tiêu cực={counts['Negative']}"
                )

            if neg_samples:
                lines.append("\nDỮ LIỆU CÁC Ý KIẾN TIÊU CỰC (dùng để tổng hợp nguyên nhân chê):")
                lines.extend(neg_samples)

            if pos_samples:
                lines.append("\nDỮ LIỆU CÁC Ý KIẾN TÍCH CỰC (dùng để tổng hợp điểm khen):")
                lines.extend(pos_samples)

            if mismatch_samples:
                lines.append("\nDỮ LIỆU CÁC BÀI LỆCH PHA SAO & CHỮ:")
                lines.extend(mismatch_samples)

            if keyword_samples:
                lines.append("\nCÁC BÀI LIÊN QUAN TRỰC TIẾP TỪ KHÓA CÂU HỎI:")
                lines.extend(keyword_samples)

            suggestions = [
                "Quán này bị khách chê những điểm gì?",
                "Tóm tắt điểm mạnh & điểm yếu nổi bật nhất",
                "Có bao nhiêu bài lệch pha sao và chữ?",
                "Đề xuất 3 việc cần cải thiện ngay",
            ]
            return "\n".join(lines), suggestions
    finally:
        conn.close()


def _resolve_ollama_model(settings: Settings) -> str:
    """Chọn model Qwen2.5 khả dụng trên Ollama (ưu tiên settings.ollama_model, sau đó bản 3b)."""
    base_url = settings.ollama_url.rstrip("/")
    try:
        resp = httpx.get(f"{base_url}/api/tags", timeout=2.5)
        if resp.status_code != 200:
            raise ProviderUnavailableError(f"Ollama không phản hồi HTTP 200 tại {base_url}.")
        models = [
            str(m.get("name", ""))
            for m in resp.json().get("models", [])
            if isinstance(m, dict) and m.get("name")
        ]
        if not models:
            raise ProviderUnavailableError("Ollama chưa cài mô hình Qwen2.5 nào.")
        if settings.ollama_model in models:
            return settings.ollama_model
        preferred = next((m for m in models if "3b" in m.lower()), models[0])
        return preferred
    except ProviderUnavailableError:
        raise
    except Exception as exc:
        raise ProviderUnavailableError(f"Không kết nối được Ollama tại {base_url}: {exc}") from exc


def answer_admin_chat(
    message: str,
    product_code: str,
    history: list[dict[str, str]],
    settings: Settings,
) -> dict[str, Any]:
    """Gọi LLM Qwen2.5 qua Ollama (/api/chat) kèm ngữ cảnh RAG MySQL để trả lời tự nhiên."""
    model_name = _resolve_ollama_model(settings)
    context_block, suggestions = build_place_rag_context(settings, product_code, message)

    messages: list[dict[str, str]] = [
        {"role": "system", "content": SYSTEM_PROMPT_TEMPLATE.format(context_block=context_block)}
    ]

    # Nạp tối đa 6 lượt hội thoại gần nhất để hiểu ngữ cảnh hỏi tiếp
    for turn in history[-6:]:
        role = turn.get("role", "")
        content = (turn.get("content") or "").strip()
        if role in {"user", "assistant"} and content:
            messages.append({"role": role, "content": content[:800]})

    messages.append({"role": "user", "content": message.strip()})

    url = f"{settings.ollama_url.rstrip('/')}/api/chat"
    payload = {
        "model": model_name,
        "messages": messages,
        "stream": False,
        "keep_alive": "30m",
        "options": {
            "temperature": 0.3,
            "num_predict": 512,
        },
    }

    try:
        resp = httpx.post(
            url,
            content=json.dumps(payload, ensure_ascii=False).encode("utf-8"),
            headers={"Content-Type": "application/json; charset=utf-8"},
            timeout=float(settings.ollama_timeout_s),
        )
        if resp.status_code != 200:
            raise ProviderUnavailableError(f"Ollama trả lỗi HTTP {resp.status_code}: {resp.text[:200]}")
        body = resp.json()
        reply = str(body.get("message", {}).get("content", "")).strip()
        if not reply:
            raise ProviderUnavailableError("Ollama trả về câu trả lời rỗng.")
    except httpx.TimeoutException as exc:
        raise ProviderTimeoutError(f"LLM ({model_name}) phản hồi quá {settings.ollama_timeout_s}s.") from exc
    except (ProviderUnavailableError, ProviderTimeoutError):
        raise
    except Exception as exc:
        raise ProviderUnavailableError(f"Lỗi khi gọi Ollama LLM: {exc}") from exc

    return {
        "status": "ok",
        "reply": reply,
        "provider": "ollama",
        "model": model_name,
        "suggestions": suggestions,
    }
