"""Hậu xử lý nhãn từ mô hình: chuẩn hóa chủ đề, định vị bằng chứng trên câu gốc và áp luật R1-R4."""

from __future__ import annotations

import re
import unicodedata
from typing import Sequence

from preprocessor import PreprocessResult, map_span
from rules import has_severe_defect, normalize_sentiment
from schemas import DroppedLabel, Label, TopicIn

_TOKEN_RE = re.compile(r"[\w\u0300-\u036f]+", flags=re.UNICODE)


def _topic_key(name: str) -> str:
    norm = unicodedata.normalize("NFC", name)
    norm = re.sub(r"\s+", " ", norm).strip()
    return norm.casefold()


def build_topic_index(topics: Sequence[TopicIn]) -> dict[str, str]:
    """Tạo từ điển tra cứu tên chủ đề chuẩn hóa -> tên chủ đề nguyên văn."""
    return {_topic_key(topic.name): topic.name for topic in topics}


def canonicalize_topic(name: object, index: dict[str, str]) -> str | None:
    """Ánh xạ tên chủ đề mô hình sinh ra về đúng tên chủ đề trong danh sách hợp lệ."""
    if not isinstance(name, str) or not name.strip():
        return None
    return index.get(_topic_key(name))


def _pick_unoccupied(
    spans: list[tuple[int, int]], occupied: set[tuple[int, int]]
) -> tuple[int, int] | None:
    if not spans:
        return None
    for span in spans:
        if span not in occupied:
            return span
    return spans[0]


def locate_evidence(
    evidence: str,
    pre: PreprocessResult,
    occupied: set[tuple[int, int]] | None = None,
) -> tuple[str, int | None, int | None, bool]:
    """Tìm vị trí [start, end) của evidence trên câu gốc theo 5 bước (a)->(e)."""
    cleaned = evidence.strip()
    if not cleaned:
        return "", None, None, False

    taken = occupied if occupied is not None else set()

    # (a) Khớp chính xác trên chuỗi đã chuẩn hóa -> map ngược về câu gốc
    if pre.normalized:
        norm_exact = [
            map_span(pre, m.start(), m.end())
            for m in re.finditer(re.escape(cleaned), pre.normalized)
        ]
        chosen = _pick_unoccupied(norm_exact, taken)
        if chosen is not None:
            s, e = chosen
            return pre.original[s:e], s, e, True

        # (b) Khớp không phân biệt hoa thường trên chuỗi đã chuẩn hóa
        norm_ci = [
            map_span(pre, m.start(), m.end())
            for m in re.finditer(re.escape(cleaned), pre.normalized, flags=re.IGNORECASE)
        ]
        chosen = _pick_unoccupied(norm_ci, taken)
        if chosen is not None:
            s, e = chosen
            return pre.original[s:e], s, e, True

    # (c) Khớp trực tiếp trên câu gốc (chính xác trước, không phân biệt hoa thường sau)
    if pre.original:
        orig_exact = [(m.start(), m.end()) for m in re.finditer(re.escape(cleaned), pre.original)]
        chosen = _pick_unoccupied(orig_exact, taken)
        if chosen is not None:
            s, e = chosen
            return pre.original[s:e], s, e, True

        orig_ci = [
            (m.start(), m.end())
            for m in re.finditer(re.escape(cleaned), pre.original, flags=re.IGNORECASE)
        ]
        chosen = _pick_unoccupied(orig_ci, taken)
        if chosen is not None:
            s, e = chosen
            return pre.original[s:e], s, e, True

    # (d) Khớp mềm nối các từ bằng khoảng trắng/dấu câu
    tokens = _TOKEN_RE.findall(unicodedata.normalize("NFC", cleaned))
    if tokens:
        flex_pattern = r"[^\w\u0300-\u036f]+".join(re.escape(tok) for tok in tokens)
        if pre.normalized:
            norm_flex = [
                map_span(pre, m.start(), m.end())
                for m in re.finditer(flex_pattern, pre.normalized, flags=re.IGNORECASE)
            ]
            chosen = _pick_unoccupied(norm_flex, taken)
            if chosen is not None:
                s, e = chosen
                return pre.original[s:e], s, e, True

        if pre.original:
            orig_flex = [
                (m.start(), m.end())
                for m in re.finditer(flex_pattern, pre.original, flags=re.IGNORECASE)
            ]
            chosen = _pick_unoccupied(orig_flex, taken)
            if chosen is not None:
                s, e = chosen
                return pre.original[s:e], s, e, True

    # (e) Không tìm thấy trên câu gốc -> giữ chuỗi nhưng không đánh dấu vị trí
    return cleaned, None, None, False


def _extract_raw_list(raw_labels: object) -> tuple[list[object], list[DroppedLabel]]:
    dropped: list[DroppedLabel] = []
    if raw_labels is None:
        return [], dropped
    if isinstance(raw_labels, dict):
        items = raw_labels.get("labels")
        if isinstance(items, list):
            return items, dropped
        dropped.append(DroppedLabel(reason="malformed"))
        return [], dropped
    if isinstance(raw_labels, list):
        return raw_labels, dropped
    dropped.append(DroppedLabel(reason="malformed"))
    return [], dropped


def postprocess(
    raw_labels: object,
    topics: Sequence[TopicIn],
    pre: PreprocessResult,
) -> tuple[list[Label], list[DroppedLabel]]:
    """Chuẩn hóa, định vị bằng chứng và cưỡng chế luật R1-R4 trên danh sách nhãn thô."""
    items, dropped = _extract_raw_list(raw_labels)
    topic_index = build_topic_index(topics)
    occupied: set[tuple[int, int]] = set()
    candidates: list[Label] = []

    for item in items:
        if not isinstance(item, dict):
            dropped.append(DroppedLabel(reason="malformed"))
            continue

        raw_topic = item.get("topic")
        raw_sentiment = item.get("sentiment")
        raw_evidence = item.get("evidence")

        if not isinstance(raw_evidence, str) or not raw_evidence.strip():
            dropped.append(
                DroppedLabel(
                    topic=str(raw_topic) if raw_topic is not None else None,
                    sentiment=str(raw_sentiment) if raw_sentiment is not None else None,
                    evidence=str(raw_evidence) if raw_evidence is not None else None,
                    reason="malformed",
                )
            )
            continue

        canon_topic = canonicalize_topic(raw_topic, topic_index)
        if canon_topic is None:
            dropped.append(
                DroppedLabel(
                    topic=str(raw_topic) if raw_topic is not None else None,
                    sentiment=str(raw_sentiment) if raw_sentiment is not None else None,
                    evidence=raw_evidence.strip(),
                    reason="unknown_topic",
                )
            )
            continue

        canon_sentiment = normalize_sentiment(raw_sentiment)
        if canon_sentiment is None:
            dropped.append(
                DroppedLabel(
                    topic=canon_topic,
                    sentiment=str(raw_sentiment) if raw_sentiment is not None else None,
                    evidence=raw_evidence.strip(),
                    reason="invalid_sentiment",
                )
            )
            continue

        ev_text, start, end, found = locate_evidence(raw_evidence, pre, occupied)
        if found and start is not None and end is not None:
            occupied.add((start, end))

        # Luật R2: Lỗi nghiêm trọng bắt buộc chuyển Neutral -> Negative
        if canon_sentiment == "Neutral" and (
            has_severe_defect(ev_text) or has_severe_defect(raw_evidence)
        ):
            canon_sentiment = "Negative"

        candidates.append(
            Label(
                topic=canon_topic,
                sentiment=canon_sentiment,  # type: ignore[arg-type]
                evidence=ev_text,
                start=start,
                end=end,
                evidence_found=found,
            )
        )

    # Khử trùng theo cặp (topic, sentiment): ưu tiên nhãn có evidence_found=True
    deduped_map: dict[tuple[str, str], Label] = {}
    for label in candidates:
        key = (label.topic, label.sentiment)
        if key not in deduped_map:
            deduped_map[key] = label
        else:
            existing = deduped_map[key]
            if not existing.evidence_found and label.evidence_found:
                dropped.append(
                    DroppedLabel(
                        topic=existing.topic,
                        sentiment=existing.sentiment,
                        evidence=existing.evidence,
                        reason="duplicate",
                    )
                )
                deduped_map[key] = label
            else:
                dropped.append(
                    DroppedLabel(
                        topic=label.topic,
                        sentiment=label.sentiment,
                        evidence=label.evidence,
                        reason="duplicate",
                    )
                )

    # Luật R1: Nếu một topic đã có Positive hoặc Negative thì loại bỏ Neutral của cùng topic
    polar_topics = {
        label.topic
        for label in deduped_map.values()
        if label.sentiment in ("Positive", "Negative")
    }
    final_labels: list[Label] = []
    for label in deduped_map.values():
        if label.sentiment == "Neutral" and label.topic in polar_topics:
            dropped.append(
                DroppedLabel(
                    topic=label.topic,
                    sentiment=label.sentiment,
                    evidence=label.evidence,
                    reason="neutral_conflict",
                )
            )
            continue
        final_labels.append(label)

    # Sắp xếp nhãn theo vị trí xuất hiện trong câu gốc (None xếp cuối)
    final_labels.sort(key=lambda lb: (lb.start is None, lb.start if lb.start is not None else 0))
    return final_labels, dropped
