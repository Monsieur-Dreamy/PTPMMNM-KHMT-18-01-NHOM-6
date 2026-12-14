"""Kiểm thử bộ tiền xử lý: ẩn danh PII, chuẩn hóa teencode và bảng ánh xạ char_map."""

from __future__ import annotations

import pytest

from preprocessor import map_span, preprocess


def test_mask_phone_and_email() -> None:
    text = "Liên hệ 0912 345 678 hoặc abc@gmail.com nhé"
    res = preprocess(text)

    assert "[SĐT]" in res.normalized
    assert "[EMAIL]" in res.normalized
    assert "0912" not in res.normalized
    assert "@" not in res.normalized
    assert res.pii_counts == {"email": 1, "phone": 1}


def test_normalize_teencode_exact_sentence() -> None:
    res = preprocess("sp ko đc như mô tả")
    assert res.normalized == "sản phẩm không được như mô tả"


def test_map_span_reverses_teencode_to_original() -> None:
    res = preprocess("sp ko đc như mô tả")
    target = "không được"
    norm_start = res.normalized.index(target)
    norm_end = norm_start + len(target)

    orig_start, orig_end = map_span(res, norm_start, norm_end)
    assert (orig_start, orig_end) == (3, 8)
    assert res.original[orig_start:orig_end] == "ko đc"


def test_keep_50k_price_token_intact() -> None:
    res = preprocess("Giá 50k rất rẻ")
    assert "50k" in res.normalized
    assert "50không" not in res.normalized


@pytest.mark.parametrize(
    "sample",
    [
        "sp dùng bt nhma pin yếu, gọi +84987654321",
        "😍😍 đt ms mua dùng okela lun, mail test.user@domain.vn",
        "nv tư vấn nhiệt tình, giao hàng nhanh 0901.222.333!",
        "ko có j để chê, mik rất thik sp này",
        "   Khoảng trắng đầu cuối   và 2 email a@b.co, c@d.org  ",
    ],
)
def test_char_map_length_matches_normalized(sample: str) -> None:
    res = preprocess(sample)
    assert len(res.char_map) == len(res.normalized)
    if res.normalized:
        s, e = map_span(res, 0, len(res.normalized))
        assert 0 <= s < e <= len(res.original)


def test_map_span_invalid_bounds_raises() -> None:
    res = preprocess("Máy tốt")
    with pytest.raises(ValueError):
        map_span(res, 3, 3)
    with pytest.raises(ValueError):
        map_span(res, -1, 2)
    with pytest.raises(ValueError):
        map_span(res, 0, len(res.normalized) + 1)
