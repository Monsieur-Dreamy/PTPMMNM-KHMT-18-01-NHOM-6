"""Tiền xử lý nhận xét: ẩn danh PII (email, SĐT), chuẩn hóa teencode và dựng bảng char_map."""

from __future__ import annotations

import json
import re
import unicodedata
from dataclasses import dataclass
from functools import lru_cache
from pathlib import Path

PII_EMAIL = r"[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}"
PII_PHONE = r"(?<!\d)(?:\+?84|0)(?:[\s.\-]?\d){8,10}(?!\d)"
TOKEN_RE = re.compile(
    rf"(?P<email>{PII_EMAIL})|(?P<phone>{PII_PHONE})|(?P<word>[\w\u0300-\u036f]+)",
    flags=re.UNICODE,
)

DEFAULT_TEENCODE_PATH = Path(__file__).resolve().parent / "resources" / "teencode.json"


@dataclass
class PreprocessResult:
    """Kết quả tiền xử lý một câu nhận xét kèm ánh xạ ký tự về chuỗi gốc."""

    original: str
    normalized: str
    char_map: list[tuple[int, int]]
    pii_counts: dict[str, int]


@lru_cache
def load_teencode(path: str | None = None) -> dict[str, str]:
    """Đọc từ điển teencode, chuẩn hóa khóa về dạng NFC chữ thường."""
    target = Path(path) if path else DEFAULT_TEENCODE_PATH
    with target.open("r", encoding="utf-8") as fh:
        raw: dict[str, str] = json.load(fh)
    return {
        unicodedata.normalize("NFC", k).strip().lower(): unicodedata.normalize("NFC", v).strip()
        for k, v in raw.items()
    }


def preprocess(text: str, teencode_path: str | None = None) -> PreprocessResult:
    """Ẩn PII, thay từ teencode nguyên từ và tạo char_map cho mọi ký tự đầu ra."""
    teencode = load_teencode(teencode_path)
    out_chars: list[str] = []
    char_map: list[tuple[int, int]] = []
    pii_counts = {"email": 0, "phone": 0}
    cursor = 0

    for match in TOKEN_RE.finditer(text):
        start, end = match.start(), match.end()
        if cursor < start:
            for idx in range(cursor, start):
                out_chars.append(text[idx])
                char_map.append((idx, idx + 1))

        if match.group("email") is not None:
            replacement = "[EMAIL]"
            pii_counts["email"] += 1
        elif match.group("phone") is not None:
            replacement = "[SĐT]"
            pii_counts["phone"] += 1
        else:
            word = match.group("word")
            word_nfc = unicodedata.normalize("NFC", word)
            lookup = word_nfc.lower()
            if lookup in teencode:
                replacement = teencode[lookup]
            elif len(word_nfc) == len(word):
                # Giữ ánh xạ từng ký tự khi từ không đổi độ dài
                for offset, ch in enumerate(word_nfc):
                    out_chars.append(ch)
                    char_map.append((start + offset, start + offset + 1))
                cursor = end
                continue
            else:
                replacement = word_nfc

        for ch in replacement:
            out_chars.append(ch)
            char_map.append((start, end))
        cursor = end

    if cursor < len(text):
        for idx in range(cursor, len(text)):
            out_chars.append(text[idx])
            char_map.append((idx, idx + 1))

    normalized = "".join(out_chars)
    return PreprocessResult(
        original=text,
        normalized=normalized,
        char_map=char_map,
        pii_counts=pii_counts,
    )


def map_span(pre: PreprocessResult, start: int, end: int) -> tuple[int, int]:
    """Ánh xạ đoạn nửa mở [start, end) trên chuỗi normalized về chuỗi original."""
    if start < 0 or end <= start or end > len(pre.char_map):
        raise ValueError(
            f"Span [{start}, {end}) nằm ngoài phạm vi chuỗi normalized (độ dài {len(pre.char_map)})."
        )
    orig_start = pre.char_map[start][0]
    orig_end = pre.char_map[end - 1][1]
    return orig_start, orig_end
