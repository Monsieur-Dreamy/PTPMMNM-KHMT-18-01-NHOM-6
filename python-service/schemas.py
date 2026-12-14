"""Định nghĩa lược đồ dữ liệu đầu vào/đầu ra (Pydantic v2) cho API phân tích ABSA."""

from __future__ import annotations

import re
import unicodedata
from typing import Literal

from pydantic import BaseModel, Field, field_validator, model_validator

SentimentLiteral = Literal["Positive", "Negative", "Neutral"]
StatusLiteral = Literal["ok", "unclassified", "error"]
DropReasonLiteral = Literal[
    "unknown_topic",
    "invalid_sentiment",
    "duplicate",
    "neutral_conflict",
    "malformed",
]


def _canonical_key(text: str) -> str:
    """Chuẩn hóa chuỗi để kiểm tra trùng tên chủ đề không phân biệt hoa thường."""
    norm = unicodedata.normalize("NFC", text)
    norm = re.sub(r"\s+", " ", norm).strip()
    return norm.casefold()


class TopicIn(BaseModel):
    """Chủ đề động do tầng PHP gửi sang."""

    name: str = Field(..., description="Tên chủ đề hiển thị")
    description: str = Field(default="", description="Mô tả / từ khóa gợi ý cho chủ đề")

    @field_validator("name")
    @classmethod
    def _validate_name(cls, value: str) -> str:
        cleaned = unicodedata.normalize("NFC", value).strip()
        if not (1 <= len(cleaned) <= 100):
            raise ValueError("Tên chủ đề phải dài từ 1 đến 100 ký tự.")
        return cleaned

    @field_validator("description")
    @classmethod
    def _validate_description(cls, value: str) -> str:
        cleaned = unicodedata.normalize("NFC", value).strip()
        if len(cleaned) > 500:
            raise ValueError("Mô tả chủ đề tối đa 500 ký tự.")
        return cleaned


class ReviewIn(BaseModel):
    """Một câu nhận xét cần phân tích (giữ nguyên chuỗi gốc để bảo toàn offset)."""

    id: int = Field(..., ge=1, description="Định danh câu nhận xét")
    text: str = Field(..., min_length=1, description="Nội dung nguyên văn câu nhận xét")

    @field_validator("text")
    @classmethod
    def _validate_non_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Nội dung nhận xét không được chỉ chứa khoảng trắng.")
        return value


class AnalyzeRequest(BaseModel):
    """Yêu cầu phân tích một lô câu nhận xét theo ngành hàng và bộ chủ đề động."""

    domain: str = Field(..., description="Tên ngành hàng (VD: Điện thoại, Son môi, Đồ ăn)")
    topics: list[TopicIn] = Field(..., min_length=1, max_length=30)
    reviews: list[ReviewIn] = Field(..., min_length=1)

    @field_validator("domain")
    @classmethod
    def _validate_domain(cls, value: str) -> str:
        cleaned = unicodedata.normalize("NFC", value).strip()
        if not (1 <= len(cleaned) <= 100):
            raise ValueError("Tên ngành hàng phải dài từ 1 đến 100 ký tự.")
        return cleaned

    @model_validator(mode="after")
    def _validate_uniqueness(self) -> AnalyzeRequest:
        seen_topics: set[str] = set()
        for topic in self.topics:
            key = _canonical_key(topic.name)
            if key in seen_topics:
                raise ValueError(f"Tên chủ đề bị trùng: {topic.name}")
            seen_topics.add(key)

        seen_ids: set[int] = set()
        for review in self.reviews:
            if review.id in seen_ids:
                raise ValueError(f"ID nhận xét bị trùng trong cùng request: {review.id}")
            seen_ids.add(review.id)

        return self


class Label(BaseModel):
    """Một cặp nhãn chủ đề - cảm xúc kèm bằng chứng và vị trí ký tự trên câu gốc."""

    topic: str
    sentiment: SentimentLiteral
    evidence: str
    start: int | None = None
    end: int | None = None
    evidence_found: bool = True


class DroppedLabel(BaseModel):
    """Nhãn thô bị bộ hậu kiểm loại bỏ kèm lý do phục vụ đối chiếu và gỡ lỗi."""

    topic: str | None = None
    sentiment: str | None = None
    evidence: str | None = None
    reason: DropReasonLiteral


class ReviewResult(BaseModel):
    """Kết quả phân tích cho một câu nhận xét."""

    id: int
    status: StatusLiteral
    labels: list[Label] = Field(default_factory=list)
    dropped_labels: list[DroppedLabel] = Field(default_factory=list)
    error: str | None = None


class AnalyzeResponse(BaseModel):
    """Phản hồi chuẩn cho POST /v1/analyze."""

    provider: str
    model: str
    prompt_version: str
    elapsed_ms: int
    results: list[ReviewResult]


class HealthResponse(BaseModel):
    """Phản hồi kiểm tra trạng thái dịch vụ GET /health."""

    status: Literal["ok"] = "ok"
    provider: str
    model: str
    ready: bool
    error: str | None = None
    prompt_version: str
