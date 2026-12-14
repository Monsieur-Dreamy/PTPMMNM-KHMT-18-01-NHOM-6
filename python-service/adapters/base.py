"""Lớp trừu tượng cơ sở cho các AI Adapter và hàm trích xuất JSON an toàn."""

from __future__ import annotations

import json
import re
from abc import ABC, abstractmethod
from dataclasses import dataclass
from typing import Sequence

from adapters.errors import ProviderOutputError
from schemas import TopicIn

_FENCE_RE = re.compile(r"```(?:json)?\s*(.*?)```", flags=re.IGNORECASE | re.DOTALL)


@dataclass(frozen=True)
class PreparedItem:
    """Câu nhận xét đã qua bước tiền xử lý để đưa vào mô hình."""

    id: int
    text: str


RawResult = list[dict[str, object]] | dict[str, object] | ProviderOutputError


class AnalyzerAdapter(ABC):
    """Giao diện chung cho mọi bộ phân tích cảm xúc theo khía cạnh (local, gemini, mock)."""

    name: str
    model: str

    def load(self) -> None:
        """Nạp tài nguyên/mô hình khi khởi động dịch vụ (mặc định không làm gì)."""

    def is_ready(self) -> bool:
        """Cho biết adapter đã sẵn sàng xử lý yêu cầu phân tích hay chưa."""
        return True

    @property
    def load_error(self) -> str | None:
        """Thông báo lỗi nếu quá trình nạp mô hình/cấu hình thất bại."""
        return None

    @abstractmethod
    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        """Phân tích một danh sách câu đã tiền xử lý và trả kết quả thô theo từng id."""


def extract_json(text: str) -> object:
    """Bóc tách đối tượng hoặc mảng JSON đầu tiên hợp lệ từ chuỗi văn bản của LLM."""
    if not isinstance(text, str) or not text.strip():
        raise ProviderOutputError("Mô hình trả về chuỗi rỗng.")

    fence_match = _FENCE_RE.search(text)
    candidate = fence_match.group(1).strip() if fence_match else text.strip()

    decoder = json.JSONDecoder()
    for idx, ch in enumerate(candidate):
        if ch in ("{", "["):
            try:
                obj, _ = decoder.raw_decode(candidate, idx)
                return obj
            except json.JSONDecodeError:
                continue

    raise ProviderOutputError("Không tìm thấy cấu trúc JSON hợp lệ trong phản hồi của mô hình.")
