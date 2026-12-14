"""MockAdapter dựa trên luật tất định phục vụ kiểm thử đơn vị, E2E và CI không cần GPU/API."""

from __future__ import annotations

import re
import unicodedata
from typing import Sequence

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult
from schemas import TopicIn

_CLAUSE_SPLIT_RE = re.compile(
    r"\s*(?:[,.;!?]+|\bnhưng mà\b|\bnhưng\b|\btuy nhiên\b|\bmà\b)\s*",
    flags=re.IGNORECASE | re.UNICODE,
)
_DESC_SPLIT_RE = re.compile(r"[,;/]|\bhay\b|\bhoặc\b", flags=re.IGNORECASE | re.UNICODE)
_WORD_RE = re.compile(r"[\w\u0300-\u036f]+", flags=re.UNICODE)

# Từ khóa gợi ý bổ trợ chỉ kích hoạt khi tên chủ đề tương ứng xuất hiện trong request
_TOPIC_NAME_HINTS: dict[str, tuple[str, ...]] = {
    "hiệu năng": ("chạy", "mượt", "lag", "giật", "tốc độ", "chơi game", "chip", "nóng"),
    "pin": ("pin", "sạc"),
    "camera": ("camera", "chụp ảnh", "chụp", "quay video", "selfie"),
    "màn hình": ("màn hình", "hiển thị", "cảm ứng"),
    "hương vị": ("vị", "ăn", "ngon", "dở", "đậm đà"),
    "vệ sinh & độ tươi": ("mùi", "thum thủm", "ôi thiu", "thiu", "tươi", "vệ sinh"),
}

_NEUTRAL_TERMS: tuple[str, ...] = ("bình thường", "tạm ổn", "tạm được")

_NEGATIVE_TERMS: tuple[str, ...] = (
    "không lên nguồn",
    "không được mượt",
    "không được",
    "không mượt",
    "không tốt",
    "không ổn",
    "mùi thum thủm",
    "thum thủm",
    "sập nguồn",
    "tắt nguồn",
    "ôi thiu",
    "chậm",
    "yếu",
    "kém",
    "tệ",
    "lag",
    "giật",
    "nóng",
    "hỏng",
    "hư",
    "lỗi",
    "ghê",
    "thiu",
    "dở",
    "đắt",
    "trôi",
    "phai",
    "nguội",
)

_POSITIVE_TERMS: tuple[str, ...] = (
    "xuất sắc",
    "đáng tiền",
    "chuẩn màu",
    "đậm đà",
    "cẩn thận",
    "nhiệt tình",
    "nhanh",
    "tốt",
    "đẹp",
    "ngon",
    "mượt",
    "thích",
    "ổn",
    "trâu",
    "rẻ",
    "xịn",
    "tuyệt",
    "bền",
    "chuẩn",
    "mềm",
    "mịn",
    "thơm",
    "sạch",
    "no",
    "lớn",
    "sang",
    "kỹ",
)

_NEGATION_WORDS = frozenset({"không", "chưa", "chẳng", "chả"})


def _compile_phrase(phrase: str) -> re.Pattern[str]:
    return re.compile(rf"(?<!\w){re.escape(phrase)}(?!\w)", flags=re.IGNORECASE | re.UNICODE)


_NEUTRAL_PATTERNS = tuple((term, _compile_phrase(term)) for term in _NEUTRAL_TERMS)
_NEGATIVE_PATTERNS = tuple((term, _compile_phrase(term)) for term in _NEGATIVE_TERMS)
_POSITIVE_PATTERNS = tuple((term, _compile_phrase(term)) for term in _POSITIVE_TERMS)


def _extract_topic_patterns(topic: TopicIn) -> list[re.Pattern[str]]:
    raw_terms: list[str] = [topic.name]
    if topic.description:
        raw_terms.extend(_DESC_SPLIT_RE.split(topic.description))
    canon_name = unicodedata.normalize("NFC", topic.name).strip().casefold()
    raw_terms.extend(_TOPIC_NAME_HINTS.get(canon_name, ()))

    seen: set[str] = set()
    patterns: list[re.Pattern[str]] = []
    for item in raw_terms:
        cleaned = unicodedata.normalize("NFC", item).strip().lower()
        if not cleaned or cleaned in seen:
            continue
        seen.add(cleaned)
        patterns.append(_compile_phrase(cleaned))
    return patterns


def _detect_clause_sentiment(clause: str) -> str | None:
    norm = unicodedata.normalize("NFC", clause)
    for _term, pat in _NEUTRAL_PATTERNS:
        if pat.search(norm):
            return "Neutral"

    for term, pat in _NEGATIVE_PATTERNS:
        for match in pat.finditer(norm):
            if any(term.startswith(neg + " ") for neg in _NEGATION_WORDS):
                return "Negative"
            prev_words = _WORD_RE.findall(norm[: match.start()].lower())
            if any(w in _NEGATION_WORDS for w in prev_words[-2:]):
                continue
            return "Negative"

    for _term, pat in _POSITIVE_PATTERNS:
        for match in pat.finditer(norm):
            prev_words = _WORD_RE.findall(norm[: match.start()].lower())
            if any(w in _NEGATION_WORDS for w in prev_words[-1:]):
                continue
            return "Positive"

    return None


class MockAdapter(AnalyzerAdapter):
    """Bộ phân tích giả lập theo từ khóa và mệnh đề, đảm bảo kết quả tất định 100%."""

    name = "mock"
    model = "rule-based-v1"

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        topic_matchers = [(topic.name, _extract_topic_patterns(topic)) for topic in topics]
        results: dict[int, RawResult] = {}

        for item in items:
            clauses = [c.strip() for c in _CLAUSE_SPLIT_RE.split(item.text) if c and c.strip()]
            item_labels: list[dict[str, object]] = []
            for clause in clauses:
                sentiment = _detect_clause_sentiment(clause)
                if sentiment is None:
                    continue
                for topic_name, patterns in topic_matchers:
                    if any(pat.search(clause) for pat in patterns):
                        item_labels.append(
                            {
                                "topic": topic_name,
                                "sentiment": sentiment,
                                "evidence": clause,
                            }
                        )
            results[item.id] = item_labels

        return results
