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
    sentiment_model: str | None = None
    bi_encoder_model: str | None = None
    bi_encoder_ready: bool | None = None
    models: dict[str, object] = Field(default_factory=dict)
    device: str | None = None
    ready: bool
    error: str | None = None
    prompt_version: str


class GmapsPlaceIn(BaseModel):
    """Thông tin địa điểm đọc trực tiếp từ DOM Google Maps qua Chrome Extension."""

    name: str = Field(default="", max_length=255)
    category: str = Field(default="", max_length=150)
    address: str = Field(default="", max_length=500)
    source_url: str = Field(..., min_length=8, max_length=2000)
    external_rating: float | None = Field(default=None, ge=0.0, le=5.0)
    total_reviews_external: int | None = Field(default=None, ge=0)
    latitude: float | None = Field(default=None, ge=-90.0, le=90.0)
    longitude: float | None = Field(default=None, ge=-180.0, le=180.0)
    image_url: str | None = Field(default=None, max_length=500)


class GmapsReviewItemIn(BaseModel):
    """Một bài đánh giá đọc trực tiếp từ DOM Google Maps."""

    author_name: str = Field(default="Khách Google Maps", max_length=120)
    rating: int = Field(default=5, ge=1, le=5)
    relative_time: str = Field(default="", max_length=120)
    content: str = Field(default="", max_length=4000)
    likes: int = Field(default=0, ge=0)
    variant_label: str = Field(default="Khách Google Maps", max_length=120)


class GmapsIngestAndAnalyzeRequest(BaseModel):
    """Payload JSON trực tiếp từ Chrome Extension gửi tới POST /v1/gmaps/ingest-and-analyze."""

    place: GmapsPlaceIn
    sample_scope: dict[str, object] = Field(default_factory=dict)
    reviews: list[GmapsReviewItemIn] = Field(default_factory=list, max_length=400)


class GmapsIngestAndAnalyzeStats(BaseModel):
    """Thống kê kết quả xử lý minh bạch cho POST /v1/gmaps/ingest-and-analyze."""

    total_fetched: int
    text_analyzed: int
    star_only: int
    labels_created: int


class GmapsIngestAndAnalyzeResponse(BaseModel):
    """Phản hồi chuẩn cho POST /v1/gmaps/ingest-and-analyze."""

    status: Literal["ok"] = "ok"
    product_code: str
    topic_set_name: str
    stats: GmapsIngestAndAnalyzeStats
    redirect_url: str


class GmapsIngestChunkRequest(BaseModel):
    """Payload JSON cho từng đợt 50–100 bài gửi cuốn chiếu tới POST /v1/gmaps/ingest-chunk."""

    place: GmapsPlaceIn
    sample_scope: dict[str, object] = Field(default_factory=dict)
    reviews: list[GmapsReviewItemIn] = Field(default_factory=list, max_length=250)


class GmapsIngestChunkResponse(BaseModel):
    """Phản hồi tức thì cho POST /v1/gmaps/ingest-chunk (trước khi AI chạy ngầm xong)."""

    status: Literal["ok"] = "ok"
    product_code: str
    topic_set_name: str
    received_count: int
    inserted_count: int
    pending_count: int
    redirect_url: str


class GmapsStatusResponse(BaseModel):
    """Trạng thái tiến độ phân tích AI ngầm GET /v1/gmaps/status/{product_code}."""

    status: Literal["ok"] = "ok"
    product_code: str
    total: int
    done: int
    pending: int
    failed: int = 0


class StreamingReviewIn(BaseModel):
    """Một bài đánh giá từ Direct RPC listugcposts (có review_id duy nhất)."""

    review_id: str | None = Field(default=None, max_length=128)
    author_name: str = Field(default="Khách Google Maps", max_length=120)
    rating: int = Field(default=5, ge=1, le=5)
    relative_time: str = Field(default="", max_length=120)
    content: str = Field(default="", max_length=4000)
    likes: int = Field(default=0, ge=0)
    variant_label: str = Field(default="Khách Google Maps", max_length=120)


class PlaceCacheStatusResponse(BaseModel):
    """Phản hồi Cache-Aside cho GET /api/places/{place_id}/status."""

    status: Literal["fresh", "stale", "missing"]
    cached: bool
    place_id: str
    product_code: str
    total_reviews: int
    pending_reviews: int
    ttl_remaining_seconds: int
    redirect_url: str
    known_review_ids: list[str] = Field(default_factory=list)


class ReviewsChunkRequest(BaseModel):
    """Payload chunk ~150 bình luận gửi tới POST /api/reviews/chunk."""

    place_id: str = Field(..., min_length=1, max_length=128)
    place: GmapsPlaceIn
    star_distribution: dict[str, int] | None = Field(default=None)
    chunk_index: int = Field(default=0, ge=0)
    reviews: list[StreamingReviewIn] = Field(default_factory=list, max_length=300)


class ReviewsChunkResponse(BaseModel):
    """Phản hồi tức thì cho POST /api/reviews/chunk."""

    status: Literal["ok"] = "ok"
    place_id: str
    product_code: str
    chunk_index: int
    received_count: int
    upserted_count: int
    pending_count: int
    redirect_url: str


class PlaceFinalizeRequest(BaseModel):
    """Yêu cầu chốt pipeline POST /api/places/{place_id}/finalize."""

    star_distribution: dict[str, int] | None = Field(default=None)
    sample_scope: dict[str, object] = Field(default_factory=dict)


class PlaceFinalizeResponse(BaseModel):
    """Phản hồi cho POST /api/places/{place_id}/finalize."""

    status: Literal["ok"] = "ok"
    place_id: str
    product_code: str
    redirect_url: str
    stats: dict[str, int] = Field(default_factory=dict)


class GmapsReanalyzeRequest(BaseModel):
    """Yêu cầu đổi bộ chủ đề và phân tích lại địa điểm POST /v1/gmaps/reanalyze."""

    product_code: str = Field(..., min_length=1, max_length=64)
    topic_set_id: int = Field(..., ge=1)


class GmapsReanalyzeResponse(BaseModel):
    """Phản hồi cho POST /v1/gmaps/reanalyze."""

    status: Literal["ok"] = "ok"
    product_code: str
    topic_set_id: int
    topic_set_name: str
    stats: dict[str, object] = Field(default_factory=dict)


class ChatTurnIn(BaseModel):
    """Một lượt hội thoại trong lịch sử chat."""

    role: Literal["user", "assistant"]
    content: str = Field(..., min_length=1, max_length=2000)


class AdminChatRequest(BaseModel):
    """Yêu cầu hỏi đáp Trợ lý LLM (Ollama Qwen2.5 + RAG MySQL) từ trang admin.php."""

    message: str = Field(..., min_length=1, max_length=2000)
    product_code: str = Field(default="", max_length=64)
    history: list[ChatTurnIn] = Field(default_factory=list, max_length=12)


class AdminChatResponse(BaseModel):
    """Phản hồi của Trợ lý LLM POST /v1/chat."""

    status: Literal["ok"] = "ok"
    reply: str
    provider: str
    model: str
    suggestions: list[str] = Field(default_factory=list)
