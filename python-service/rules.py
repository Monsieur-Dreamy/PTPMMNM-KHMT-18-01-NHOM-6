"""Tập luật chuẩn hóa cảm xúc và nhận diện lỗi nghiêm trọng (luật R2)."""

from __future__ import annotations

import re
import unicodedata

SEVERE_KEYWORDS: tuple[str, ...] = (
    "không lên nguồn",
    "mùi thum thủm",
    "thum thủm",
    "sập nguồn",
    "tắt nguồn",
    "phồng pin",
    "chết máy",
    "treo máy",
    "hết hạn",
    "ôi thiu",
    "có dòi",
    "có sâu",
    "rò rỉ",
    "thiu",
    "hỏng",
    "cháy",
    "liệt",
    "mốc",
    "hư",
    "nổ",
    "vỡ",
)

NEGATIONS: frozenset[str] = frozenset(
    {"không", "chưa", "chẳng", "chả", "ko", "k", "kh", "hok", "khum"}
)

SENTIMENT_ALIASES: dict[str, str] = {
    "positive": "Positive",
    "pos": "Positive",
    "tích cực": "Positive",
    "khen": "Positive",
    "tot": "Positive",
    "tốt": "Positive",
    "negative": "Negative",
    "neg": "Negative",
    "tiêu cực": "Negative",
    "chê": "Negative",
    "xấu": "Negative",
    "neutral": "Neutral",
    "neu": "Neutral",
    "trung tính": "Neutral",
    "trung lập": "Neutral",
    "bình thường": "Neutral",
}

_SORTED_SEVERE = tuple(sorted(SEVERE_KEYWORDS, key=len, reverse=True))
_SEVERE_PATTERNS = tuple(
    (
        kw,
        any(kw.startswith(neg + " ") for neg in NEGATIONS),
        re.compile(rf"(?<!\w){re.escape(kw)}(?!\w)", flags=re.IGNORECASE | re.UNICODE),
    )
    for kw in _SORTED_SEVERE
)
_WORD_RE = re.compile(r"[\w\u0300-\u036f]+", flags=re.UNICODE)


def normalize_sentiment(value: object) -> str | None:
    """Chuẩn hóa nhãn cảm xúc thô về Positive | Negative | Neutral, trả None nếu sai."""
    if not isinstance(value, str):
        return None
    cleaned = unicodedata.normalize("NFC", value).strip().casefold()
    cleaned = re.sub(r"\s+", " ", cleaned)
    return SENTIMENT_ALIASES.get(cleaned)


def has_severe_defect(evidence: str) -> bool:
    """Kiểm tra evidence có chứa từ khóa lỗi nghiêm trọng không bị phủ định hay không."""
    if not evidence or not evidence.strip():
        return False
    norm = unicodedata.normalize("NFC", evidence)
    for _kw, starts_with_negation, pattern in _SEVERE_PATTERNS:
        for match in pattern.finditer(norm):
            if starts_with_negation:
                return True
            prefix = norm[: match.start()].lower()
            prev_words = _WORD_RE.findall(prefix)
            if any(w in NEGATIONS for w in prev_words[-2:]):
                continue
            return True
    return False
