"""Gói adapters cung cấp các bộ kết nối mô hình AI theo mẫu thiết kế Adapter Pattern."""

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult, extract_json
from adapters.errors import (
    ProviderError,
    ProviderOutputError,
    ProviderTimeoutError,
    ProviderUnavailableError,
)
from adapters.factory import create_adapter

__all__ = [
    "AnalyzerAdapter",
    "PreparedItem",
    "ProviderError",
    "ProviderOutputError",
    "ProviderTimeoutError",
    "ProviderUnavailableError",
    "RawResult",
    "create_adapter",
    "extract_json",
]
