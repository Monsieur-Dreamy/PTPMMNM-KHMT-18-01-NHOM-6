"""Factory khởi tạo AI Adapter tương ứng với biến cấu hình PROVIDER."""

from __future__ import annotations

from adapters.base import AnalyzerAdapter
from adapters.gemini import GeminiAdapter
from adapters.local_hf import LocalHFAdapter
from adapters.mock import MockAdapter
from config import Settings


def create_adapter(settings: Settings) -> AnalyzerAdapter:
    """Tạo thể hiện Adapter phù hợp với settings.provider."""
    provider = settings.provider.strip().lower()
    if provider == "mock":
        return MockAdapter()
    if provider == "gemini":
        return GeminiAdapter(settings)
    if provider == "local":
        return LocalHFAdapter(settings)
    raise ValueError(f"Không hỗ trợ PROVIDER='{settings.provider}'.")
