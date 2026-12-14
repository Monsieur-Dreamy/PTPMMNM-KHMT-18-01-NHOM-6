"""Kiểm thử tích hợp HTTP cho FastAPI (/health, /v1/analyze, mã lỗi 422/503/504)."""

from __future__ import annotations

from typing import Sequence

import pytest
from fastapi.testclient import TestClient

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult
from adapters.errors import ProviderOutputError, ProviderTimeoutError
from config import get_settings, load_settings
from main import create_app
from schemas import TopicIn


class _TimeoutAdapter(AnalyzerAdapter):
    name = "fake-timeout"
    model = "timeout-v1"

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        raise ProviderTimeoutError("Quá hạn 60s")


class _PartialOutputErrorAdapter(AnalyzerAdapter):
    name = "fake-partial"
    model = "partial-v1"

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        out: dict[int, RawResult] = {}
        for item in items:
            if item.id == 2:
                out[item.id] = ProviderOutputError("JSON hỏng sau khi sửa")
            else:
                out[item.id] = [
                    {"topic": topics[0].name, "sentiment": "Positive", "evidence": item.text}
                ]
        return out


def test_health_endpoint_mock(client: TestClient) -> None:
    resp = client.get("/health", headers={"X-Request-Id": "health-check-01"})
    assert resp.status_code == 200
    assert resp.headers.get("X-Request-Id") == "health-check-01"
    body = resp.json()
    assert body["status"] == "ok"
    assert body["provider"] == "mock"
    assert body["ready"] is True
    assert body["error"] is None


def test_mandatory_case_may_chay_nhanh_nhung_pin_yeu(
    client: TestClient,
    phone_topics: list[dict[str, str]],
) -> None:
    text = "Máy chạy nhanh nhưng pin yếu"
    resp = client.post(
        "/v1/analyze",
        headers={"X-Request-Id": "run-1-chunk-1"},
        json={
            "domain": "Điện thoại",
            "topics": phone_topics,
            "reviews": [{"id": 101, "text": text}],
        },
    )
    assert resp.status_code == 200
    assert resp.headers.get("X-Request-Id") == "run-1-chunk-1"

    data = resp.json()
    assert data["provider"] == "mock"
    assert len(data["results"]) == 1

    item = data["results"][0]
    assert item["id"] == 101
    assert item["status"] == "ok"

    sentiments = {lb["sentiment"] for lb in item["labels"]}
    assert "Neutral" not in sentiments

    simplified = [
        (lb["topic"], lb["sentiment"], lb["evidence"], lb["start"], lb["end"])
        for lb in item["labels"]
    ]
    assert simplified == [
        ("Hiệu năng", "Positive", "Máy chạy nhanh", 0, 14),
        ("Pin", "Negative", "pin yếu", 21, 28),
    ]
    for lb in item["labels"]:
        assert lb["evidence_found"] is True
        assert text[lb["start"] : lb["end"]] == lb["evidence"]


def test_same_topic_positive_and_negative_food_domain(client: TestClient) -> None:
    text = "vị đậm đà nhưng ăn hơi ghê"
    resp = client.post(
        "/v1/analyze",
        json={
            "domain": "Đồ ăn",
            "topics": [{"name": "Hương vị", "description": "vị, ngon, đậm đà, ăn"}],
            "reviews": [{"id": 1, "text": text}],
        },
    )
    assert resp.status_code == 200
    labels = resp.json()["results"][0]["labels"]
    pairs = {(lb["topic"], lb["sentiment"]) for lb in labels}
    assert pairs == {("Hương vị", "Positive"), ("Hương vị", "Negative")}


def test_complex_multi_sentiment_and_analyze_alias(client: TestClient) -> None:
    text = (
        "Pin trâu nhưng sạc hơi chậm, camera chụp bình thường nhma sp thiết kế đẹp, "
        "cần hỗ trợ gọi 0912 345 678"
    )
    resp = client.post(
        "/analyze",
        json={
            "domain": "Điện thoại",
            "topics": [
                {"name": "Pin", "description": "pin, sạc, thời lượng"},
                {"name": "Camera", "description": "camera, chụp ảnh, chụp"},
                {"name": "Thiết kế", "description": "thiết kế, ngoại hình, mỏng"},
                {"name": "Hiệu năng", "description": "chạy, mượt, lag"},
            ],
            "reviews": [{"id": 202, "text": text}],
        },
    )
    assert resp.status_code == 200
    item = resp.json()["results"][0]
    assert item["status"] == "ok"

    got = [(lb["topic"], lb["sentiment"], lb["evidence"]) for lb in item["labels"]]
    assert got == [
        ("Pin", "Positive", "Pin trâu"),
        ("Pin", "Negative", "sạc hơi chậm"),
        ("Camera", "Neutral", "camera chụp bình thường"),
        ("Thiết kế", "Positive", "sp thiết kế đẹp"),
    ]
    for lb in item["labels"]:
        assert lb["evidence_found"] is True
        assert text[lb["start"] : lb["end"]] == lb["evidence"]


def test_unclassified_review(
    client: TestClient,
    phone_topics: list[dict[str, str]],
) -> None:
    resp = client.post(
        "/v1/analyze",
        json={
            "domain": "Điện thoại",
            "topics": phone_topics,
            "reviews": [{"id": 7, "text": "Đã nhận hàng hôm qua"}],
        },
    )
    assert resp.status_code == 200
    res = resp.json()["results"][0]
    assert res["status"] == "unclassified"
    assert res["labels"] == []


@pytest.mark.parametrize(
    "payload",
    [
        # topics rỗng
        {"domain": "Điện thoại", "topics": [], "reviews": [{"id": 1, "text": "Pin tốt"}]},
        # tên topic trùng khác hoa thường
        {
            "domain": "Điện thoại",
            "topics": [{"name": "Pin"}, {"name": "pin"}],
            "reviews": [{"id": 1, "text": "Pin tốt"}],
        },
        # id review trùng
        {
            "domain": "Điện thoại",
            "topics": [{"name": "Pin"}],
            "reviews": [{"id": 5, "text": "Pin tốt"}, {"id": 5, "text": "Pin yếu"}],
        },
        # text toàn khoảng trắng
        {
            "domain": "Điện thoại",
            "topics": [{"name": "Pin"}],
            "reviews": [{"id": 1, "text": "   \t\n  "}],
        },
        # quá 20 reviews
        {
            "domain": "Điện thoại",
            "topics": [{"name": "Pin"}],
            "reviews": [{"id": idx, "text": "Pin tốt"} for idx in range(1, 22)],
        },
        # text vượt quá 2000 ký tự
        {
            "domain": "Điện thoại",
            "topics": [{"name": "Pin"}],
            "reviews": [{"id": 1, "text": "a" * 2001}],
        },
    ],
)
def test_validation_errors_return_422(client: TestClient, payload: dict[str, object]) -> None:
    resp = client.post("/v1/analyze", json=payload)
    assert resp.status_code == 422


def test_gemini_missing_api_key_returns_503(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", "")
    get_settings.cache_clear()

    app = create_app(load_settings())
    with TestClient(app) as tc:
        health = tc.get("/health").json()
        assert health["provider"] == "gemini"
        assert health["ready"] is False
        assert health["error"]

        resp = tc.post(
            "/v1/analyze",
            json={
                "domain": "Điện thoại",
                "topics": [{"name": "Pin"}],
                "reviews": [{"id": 1, "text": "Pin yếu"}],
            },
        )
        assert resp.status_code == 503
        assert resp.json()["detail"]["code"] == "PROVIDER_UNAVAILABLE"


def test_provider_timeout_returns_504(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("PROVIDER", "mock")
    get_settings.cache_clear()

    app = create_app(load_settings(), adapter=_TimeoutAdapter())
    with TestClient(app) as tc:
        resp = tc.post(
            "/v1/analyze",
            json={
                "domain": "Điện thoại",
                "topics": [{"name": "Pin"}],
                "reviews": [{"id": 1, "text": "Pin yếu"}],
            },
        )
        assert resp.status_code == 504
        assert resp.json()["detail"]["code"] == "PROVIDER_TIMEOUT"


def test_partial_item_output_error_and_preserve_order(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("PROVIDER", "mock")
    get_settings.cache_clear()

    app = create_app(load_settings(), adapter=_PartialOutputErrorAdapter())
    with TestClient(app) as tc:
        resp = tc.post(
            "/v1/analyze",
            json={
                "domain": "Điện thoại",
                "topics": [{"name": "Pin"}],
                "reviews": [
                    {"id": 30, "text": "Pin tốt"},
                    {"id": 2, "text": "Pin hỏng"},
                    {"id": 15, "text": "Pin ổn"},
                ],
            },
        )
        assert resp.status_code == 200
        results = resp.json()["results"]
        assert [r["id"] for r in results] == [30, 2, 15]
        assert results[0]["status"] == "ok"
        assert results[1]["status"] == "error"
        assert results[1]["error"]
        assert results[2]["status"] == "ok"
