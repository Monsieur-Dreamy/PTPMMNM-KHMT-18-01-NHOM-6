"""Kiểm thử bộ hậu xử lý nhãn, ánh xạ bằng chứng và các luật R1-R4."""

from __future__ import annotations

from adapters.base import extract_json
from postprocessor import postprocess
from preprocessor import preprocess
from rules import has_severe_defect
from schemas import TopicIn


def _topics(*names: str) -> list[TopicIn]:
    return [TopicIn(name=n, description="") for n in names]


def test_drop_unknown_topic() -> None:
    pre = preprocess("Giao hàng nhanh, pin trâu")
    raw = [
        {"topic": "Giao hàng", "sentiment": "Positive", "evidence": "Giao hàng nhanh"},
        {"topic": "Pin", "sentiment": "Positive", "evidence": "pin trâu"},
    ]
    labels, dropped = postprocess(raw, _topics("Pin"), pre)

    assert len(labels) == 1
    assert labels[0].topic == "Pin"
    assert len(dropped) == 1
    assert dropped[0].reason == "unknown_topic"
    assert dropped[0].topic == "Giao hàng"


def test_canonicalize_topic_case_insensitive() -> None:
    pre = preprocess("pin rất trâu")
    raw = [{"topic": "  pin ", "sentiment": "Positive", "evidence": "pin rất trâu"}]
    labels, dropped = postprocess(raw, _topics("Pin"), pre)

    assert not dropped
    assert len(labels) == 1
    assert labels[0].topic == "Pin"


def test_sentiment_aliases_and_invalid_sentiment() -> None:
    pre = preprocess("Máy chạy mượt, pin yếu")
    raw = [
        {"topic": "Hiệu năng", "sentiment": "tích cực", "evidence": "Máy chạy mượt"},
        {"topic": "Pin", "sentiment": "vui vẻ", "evidence": "pin yếu"},
    ]
    labels, dropped = postprocess(raw, _topics("Hiệu năng", "Pin"), pre)

    assert len(labels) == 1
    assert labels[0].sentiment == "Positive"
    assert len(dropped) == 1
    assert dropped[0].reason == "invalid_sentiment"


def test_severe_defect_forces_neutral_to_negative() -> None:
    pre = preprocess("Đồ ăn có mùi thum thủm")
    raw = [{"topic": "Vệ sinh & Độ tươi", "sentiment": "Neutral", "evidence": "mùi thum thủm"}]
    labels, _ = postprocess(raw, _topics("Vệ sinh & Độ tươi"), pre)

    assert len(labels) == 1
    assert labels[0].sentiment == "Negative"
    assert labels[0].evidence == "mùi thum thủm"


def test_severe_defect_respects_negation_except_fixed_phrases() -> None:
    assert has_severe_defect("máy dùng bền chưa hỏng") is False
    assert has_severe_defect("không bị hư") is False
    assert has_severe_defect("bật không lên nguồn") is True
    assert has_severe_defect("mới mua đã sập nguồn") is True


def test_neutral_conflict_dropped_when_polar_exists_on_same_topic() -> None:
    pre = preprocess("Pin trâu nhưng dùng bình thường")
    raw = [
        {"topic": "Pin", "sentiment": "Positive", "evidence": "Pin trâu"},
        {"topic": "Pin", "sentiment": "Neutral", "evidence": "dùng bình thường"},
    ]
    labels, dropped = postprocess(raw, _topics("Pin"), pre)

    assert len(labels) == 1
    assert labels[0].sentiment == "Positive"
    assert len(dropped) == 1
    assert dropped[0].reason == "neutral_conflict"


def test_keep_positive_and_negative_on_same_topic() -> None:
    pre = preprocess("vị đậm đà nhưng ăn hơi ghê")
    raw = [
        {"topic": "Hương vị", "sentiment": "Positive", "evidence": "vị đậm đà"},
        {"topic": "Hương vị", "sentiment": "Negative", "evidence": "ăn hơi ghê"},
    ]
    labels, dropped = postprocess(raw, _topics("Hương vị"), pre)

    assert not dropped
    assert [(lb.topic, lb.sentiment, lb.evidence) for lb in labels] == [
        ("Hương vị", "Positive", "vị đậm đà"),
        ("Hương vị", "Negative", "ăn hơi ghê"),
    ]


def test_deduplicate_same_topic_and_sentiment() -> None:
    pre = preprocess("Pin yếu quá, sạc chậm")
    raw = [
        {"topic": "Pin", "sentiment": "Negative", "evidence": "Pin yếu quá"},
        {"topic": "Pin", "sentiment": "Negative", "evidence": "sạc chậm"},
    ]
    labels, dropped = postprocess(raw, _topics("Pin"), pre)

    assert len(labels) == 1
    assert labels[0].evidence == "Pin yếu quá"
    assert len(dropped) == 1
    assert dropped[0].reason == "duplicate"


def test_locate_evidence_maps_normalized_teencode_to_original() -> None:
    pre = preprocess("sp ko đc")
    raw = {"labels": [{"topic": "Chung", "sentiment": "Negative", "evidence": "không được"}]}
    labels, _ = postprocess(raw, _topics("Chung"), pre)

    assert len(labels) == 1
    assert labels[0].evidence == "ko đc"
    assert labels[0].evidence_found is True
    assert pre.original[labels[0].start : labels[0].end] == "ko đc"


def test_locate_evidence_with_leading_emojis_and_repeated_phrases() -> None:
    text = "😍😍 Máy đẹp, hộp cũng đẹp"
    pre = preprocess(text)
    raw = [
        {"topic": "Thiết kế", "sentiment": "Positive", "evidence": "đẹp"},
        {"topic": "Bao bì", "sentiment": "Positive", "evidence": "đẹp"},
    ]
    labels, _ = postprocess(raw, _topics("Thiết kế", "Bao bì"), pre)

    assert len(labels) == 2
    assert labels[0].start != labels[1].start
    for lb in labels:
        assert lb.start is not None and lb.end is not None
        assert text[lb.start : lb.end] == "đẹp"


def test_unmatched_evidence_sets_found_false() -> None:
    pre = preprocess("Máy chạy mượt")
    raw = [{"topic": "Hiệu năng", "sentiment": "Positive", "evidence": "cụm không tồn tại"}]
    labels, _ = postprocess(raw, _topics("Hiệu năng"), pre)

    assert len(labels) == 1
    assert labels[0].evidence_found is False
    assert labels[0].start is None
    assert labels[0].end is None


def test_malformed_raw_labels_never_crashes() -> None:
    pre = preprocess("Máy chạy mượt")
    labels, dropped = postprocess("chuỗi hỏng không phải list", _topics("Hiệu năng"), pre)

    assert labels == []
    assert len(dropped) == 1
    assert dropped[0].reason == "malformed"


def test_extract_json_handles_markdown_fence_and_trailing_notes() -> None:
    fenced = 'Kết quả:\n```json\n{"labels": [{"topic": "Pin", "sentiment": "Positive", "evidence": "pin trâu"}]}\n```\nHết.'
    parsed = extract_json(fenced)
    assert isinstance(parsed, dict)
    assert len(parsed["labels"]) == 1
