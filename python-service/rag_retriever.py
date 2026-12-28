"""Bộ truy xuất tri thức RAG (Retrieval-Augmented Generation) từ data/rag_knowledge.json."""

from __future__ import annotations

import json
import re
from functools import lru_cache
from pathlib import Path
from typing import Any, Sequence

from schemas import TopicIn

RAG_FILE = Path(__file__).resolve().parent / "data" / "rag_knowledge.json"
_TOKEN_RE = re.compile(r"[\w\u00C0-\u1EF9]+", flags=re.UNICODE)


@lru_cache(maxsize=1)
def load_rag_knowledge() -> dict[str, Any]:
    """Đọc và lưu đệm cơ sở tri thức RAG từ ổ cứng."""
    if not RAG_FILE.is_file():
        return {
            "products": [],
            "topics_by_domain": [],
            "slang_and_typos": [],
            "golden_examples": [],
        }
    try:
        return json.loads(RAG_FILE.read_text(encoding="utf-8"))
    except Exception:
        return {
            "products": [],
            "topics_by_domain": [],
            "slang_and_typos": [],
            "golden_examples": [],
        }


def _tokenize(text: str) -> set[str]:
    words = [w.lower() for w in _TOKEN_RE.findall(text) if len(w) >= 2]
    bigrams = {f"{words[i]}_{words[i + 1]}" for i in range(len(words) - 1)}
    return set(words) | bigrams


def build_rag_context(domain: str, topics: Sequence[TopicIn], review_text: str) -> str:
    """Truy xuất ngữ cảnh RAG (từ lóng, thông số sản phẩm, mẫu chuẩn vàng gần nhất) cho câu nhận xét."""
    kb = load_rag_knowledge()
    lower_text = review_text.lower()
    query_tokens = _tokenize(review_text)
    valid_topic_map = {t.name.strip().lower(): t.name for t in topics}

    sections: list[str] = []

    # 1. Tra cứu từ lóng, lỗi gõ phím & từ khóa lỗi nghiêm trọng xuất hiện trong câu
    matched_slang: list[str] = []
    for item in kb.get("slang_and_typos", []):
        raw = str(item.get("raw", "")).strip().lower()
        if not raw:
            continue
        pattern = rf"(?<!\w){re.escape(raw)}(?!\w)"
        if re.search(pattern, lower_text):
            norm = item.get("normalized", "")
            hint = item.get("sentiment_hint", "")
            matched_slang.append(f'- "{raw}" nghĩa là "{norm}" (gợi ý: {hint})')
    if matched_slang:
        sections.append(
            "TRI THỨC TỪ LÓNG & LỖI GÕ PHÍM (RAG):\n" + "\n".join(matched_slang[:6])
        )

    # 2. Truy xuất thông số kỹ thuật sản phẩm cùng ngành có từ khóa liên quan
    best_prod: tuple[int, dict[str, Any]] | None = None
    for prod in kb.get("products", []):
        if str(prod.get("domain", "")).strip().lower() != domain.strip().lower():
            continue
        prod_tokens = _tokenize(
            f"{prod.get('name', '')} {prod.get('specifications_and_context', '')}"
        )
        overlap = len(query_tokens & prod_tokens)
        if overlap >= 2 and (best_prod is None or overlap > best_prod[0]):
            best_prod = (overlap, prod)
    if best_prod is not None:
        p = best_prod[1]
        sections.append(
            f"NGỮ CẢNH SẢN PHẨM THAM CHIẾU ({p.get('name')}):\n"
            f"- Thông số chuẩn: {p.get('specifications_and_context')}"
        )

    # 3. Truy xuất Top-3 mẫu chuẩn vàng (Golden Few-Shot Examples) gần nghĩa nhất trong cùng ngành
    scored_examples: list[tuple[float, dict[str, Any], list[dict[str, str]]]] = []
    for ex in kb.get("golden_examples", []):
        raw_pairs = ex.get("pairs", [])
        mapped_pairs: list[dict[str, str]] = []
        all_valid = True
        for pr in raw_pairs:
            t_key = str(pr.get("topic", "")).strip().lower()
            if t_key in valid_topic_map:
                mapped_pairs.append(
                    {
                        "topic": valid_topic_map[t_key],
                        "sentiment": str(pr.get("sentiment", "Neutral")),
                        "evidence": str(pr.get("evidence", "")),
                    }
                )
            else:
                all_valid = False
                break
        if not all_valid:
            continue

        ex_tokens = _tokenize(str(ex.get("review", "")))
        if not ex_tokens:
            continue
        score = len(query_tokens & ex_tokens) / max(1.0, len(query_tokens) ** 0.5)
        if str(ex.get("domain", "")).strip().lower() == domain.strip().lower():
            score += 1.5
        if "sarcasm" in str(ex.get("case_type", "")) and any(
            cue in lower_text for cue in ("thật đấy", "quá cơ", "ghê cơ", "thần tốc", "lâu trôi ghê")
        ):
            score += 2.0
        if score > 0.5:
            scored_examples.append((score, ex, mapped_pairs))

    scored_examples.sort(key=lambda x: x[0], reverse=True)
    if scored_examples:
        ex_lines: list[str] = []
        for _, ex, mpairs in scored_examples[:3]:
            out_json = json.dumps({"labels": mpairs}, ensure_ascii=False)
            ex_lines.append(f'Nhận xét mẫu: "{ex.get("review")}"\nKết quả mẫu: {out_json}')
        sections.append("CÁC MẪU CHUẨN VÀNG TƯƠNG TỰ TỪ CƠ SỞ TRI THỨC RAG:\n" + "\n".join(ex_lines))

    return "\n\n".join(sections)
