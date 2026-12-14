"""Quản lý cấu hình dịch vụ AI Python từ biến môi trường và file .env ở gốc repo."""

from __future__ import annotations

import os
from dataclasses import dataclass
from functools import lru_cache
from pathlib import Path

from dotenv import load_dotenv

ROOT_DIR = Path(__file__).resolve().parent.parent
load_dotenv(ROOT_DIR / ".env", override=False)

VALID_PROVIDERS = {"local", "gemini", "mock"}


def _parse_bool(raw: str | None, default: bool) -> bool:
    """Chuyển chuỗi cấu hình thành kiểu boolean."""
    if raw is None:
        return default
    return raw.strip().lower() in {"true", "1", "yes", "on"}


def _parse_int(raw: str | None, default: int, minimum: int = 1) -> int:
    """Chuyển chuỗi cấu hình thành số nguyên dương có cận dưới."""
    if raw is None or not raw.strip():
        return default
    value = int(raw.strip())
    if value < minimum:
        raise ValueError(f"Giá trị cấu hình phải >= {minimum}, nhận được: {value}")
    return value


@dataclass(frozen=True)
class Settings:
    """Tập hợp cấu hình bất biến cho dịch vụ phân tích phản hồi."""

    provider: str
    local_model_id: str
    local_load_in_4bit: bool
    local_max_new_tokens: int
    local_preload: bool
    gemini_api_key: str
    gemini_model: str
    gemini_batch_size: int
    gemini_timeout_s: int
    max_reviews_per_request: int
    max_text_length: int
    log_level: str


def load_settings() -> Settings:
    """Đọc trực tiếp cấu hình hiện hành từ os.environ."""
    provider = os.environ.get("PROVIDER", "local").strip().lower()
    if provider not in VALID_PROVIDERS:
        raise ValueError(
            f"PROVIDER không hợp lệ: '{provider}'. Chỉ chấp nhận: {sorted(VALID_PROVIDERS)}"
        )

    return Settings(
        provider=provider,
        local_model_id=os.environ.get("LOCAL_MODEL_ID", "Qwen/Qwen2.5-3B-Instruct").strip()
        or "Qwen/Qwen2.5-3B-Instruct",
        local_load_in_4bit=_parse_bool(os.environ.get("LOCAL_LOAD_IN_4BIT"), True),
        local_max_new_tokens=_parse_int(os.environ.get("LOCAL_MAX_NEW_TOKENS"), 256, minimum=16),
        local_preload=_parse_bool(os.environ.get("LOCAL_PRELOAD"), True),
        gemini_api_key=os.environ.get("GEMINI_API_KEY", "").strip(),
        gemini_model=os.environ.get("GEMINI_MODEL", "gemini-2.5-flash").strip()
        or "gemini-2.5-flash",
        gemini_batch_size=_parse_int(os.environ.get("GEMINI_BATCH_SIZE"), 10, minimum=1),
        gemini_timeout_s=_parse_int(os.environ.get("GEMINI_TIMEOUT_S"), 60, minimum=1),
        max_reviews_per_request=_parse_int(
            os.environ.get("MAX_REVIEWS_PER_REQUEST"), 20, minimum=1
        ),
        max_text_length=_parse_int(os.environ.get("MAX_TEXT_LENGTH"), 2000, minimum=1),
        log_level=os.environ.get("LOG_LEVEL", "INFO").strip().upper() or "INFO",
    )


@lru_cache
def get_settings() -> Settings:
    """Trả về cấu hình đã lưu đệm (gọi get_settings.cache_clear() trong kiểm thử)."""
    return load_settings()
