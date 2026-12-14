"""Các lớp ngoại lệ chuẩn hóa cho tầng Adapter AI."""

from __future__ import annotations


class ProviderError(Exception):
    """Ngoại lệ cơ sở cho mọi sự cố từ phía nhà cung cấp mô hình AI."""


class ProviderUnavailableError(ProviderError):
    """Mô hình chưa sẵn sàng, thiếu khóa API, thiếu thư viện hoặc lỗi 4xx/5xx từ upstream."""


class ProviderTimeoutError(ProviderError):
    """Quá thời gian chờ phản hồi từ nhà cung cấp mô hình AI."""


class ProviderOutputError(ProviderError):
    """Mô hình trả về dữ liệu không phải JSON hợp lệ hoặc thiếu kết quả cho câu nhận xét."""
