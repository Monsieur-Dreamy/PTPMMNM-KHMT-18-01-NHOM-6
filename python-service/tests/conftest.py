"""Cấu hình dùng chung cho pytest, đảm bảo chạy với PROVIDER=mock không cần GPU/API."""

from __future__ import annotations

import os
import sys
from pathlib import Path
from typing import Iterator

import pytest

SERVICE_DIR = Path(__file__).resolve().parent.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))

os.environ["PROVIDER"] = "mock"

from fastapi.testclient import TestClient  # noqa: E402

from config import get_settings, load_settings  # noqa: E402
from main import create_app  # noqa: E402


@pytest.fixture()
def client(monkeypatch: pytest.MonkeyPatch) -> Iterator[TestClient]:
    """Khởi tạo TestClient gắn với MockAdapter mặc định."""
    monkeypatch.setenv("PROVIDER", "mock")
    get_settings.cache_clear()
    app = create_app(load_settings())
    with TestClient(app) as test_client:
        yield test_client


@pytest.fixture()
def phone_topics() -> list[dict[str, str]]:
    """Bộ chủ đề Điện thoại dùng trong các ca kiểm thử chuẩn."""
    return [
        {
            "name": "Hiệu năng",
            "description": "tốc độ, chạy, mượt, lag, giật, chip, chơi game",
        },
        {
            "name": "Pin",
            "description": "pin, sạc, thời lượng sử dụng",
        },
    ]
