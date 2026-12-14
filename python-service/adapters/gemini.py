"""GeminiAdapter kết nối Google Gemini API (mặc định gemini-2.5-flash) qua SDK google-genai."""

from __future__ import annotations

from typing import Sequence

import httpx
from google import genai
from google.genai import errors as genai_errors
from google.genai import types
from pydantic import BaseModel

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult, extract_json
from adapters.errors import (
    ProviderOutputError,
    ProviderTimeoutError,
    ProviderUnavailableError,
)
from config import Settings
from prompt_builder import build_batch_user_prompt, build_system_prompt
from schemas import TopicIn


class _GLabel(BaseModel):
    topic: str
    sentiment: str
    evidence: str


class _GItem(BaseModel):
    id: int
    labels: list[_GLabel]


class GeminiAdapter(AnalyzerAdapter):
    """Adapter gọi Gemini API theo lô với đầu ra ép kiểu JSON chuẩn."""

    name = "gemini"

    def __init__(self, settings: Settings) -> None:
        self._settings = settings
        self.model = settings.gemini_model
        self._client: genai.Client | None = None
        self._load_error: str | None = None

    def load(self) -> None:
        if not self._settings.gemini_api_key:
            self._load_error = "Thiếu GEMINI_API_KEY trong cấu hình môi trường."
            self._client = None
            return
        try:
            self._client = genai.Client(
                api_key=self._settings.gemini_api_key,
                http_options=types.HttpOptions(timeout=self._settings.gemini_timeout_s * 1000),
            )
            self._load_error = None
        except Exception as exc:  # pragma: no cover - phòng vệ lỗi khởi tạo SDK
            self._load_error = f"Không khởi tạo được Gemini client: {exc}"
            self._client = None

    def is_ready(self) -> bool:
        return self._client is not None and self._load_error is None

    @property
    def load_error(self) -> str | None:
        return self._load_error

    def _analyze_group(
        self,
        system_prompt: str,
        group: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        assert self._client is not None
        user_prompt = build_batch_user_prompt([(it.id, it.text) for it in group])
        try:
            response = self._client.models.generate_content(
                model=self.model,
                contents=user_prompt,
                config=types.GenerateContentConfig(
                    system_instruction=system_prompt,
                    temperature=0,
                    response_mime_type="application/json",
                    response_schema=list[_GItem],
                ),
            )
        except (httpx.TimeoutException, TimeoutError) as exc:
            raise ProviderTimeoutError(
                f"Gemini quá thời gian phản hồi ({self._settings.gemini_timeout_s}s)."
            ) from exc
        except genai_errors.APIError as exc:
            code = getattr(exc, "code", "API")
            msg = getattr(exc, "message", str(exc))
            raise ProviderUnavailableError(f"Gemini lỗi {code}: {msg}") from exc
        except httpx.HTTPError as exc:
            raise ProviderUnavailableError(f"Lỗi kết nối mạng tới Gemini: {exc}") from exc

        raw_text = getattr(response, "text", None) or ""
        try:
            parsed = extract_json(raw_text)
        except ProviderOutputError as exc:
            return {it.id: exc for it in group}

        if not isinstance(parsed, list):
            err = ProviderOutputError("Gemini không trả về mảng JSON như yêu cầu.")
            return {it.id: err for it in group}

        by_id: dict[int, list[dict[str, object]]] = {}
        for entry in parsed:
            if not isinstance(entry, dict):
                continue
            entry_id = entry.get("id")
            labels = entry.get("labels")
            if isinstance(entry_id, int) and isinstance(labels, list):
                by_id[entry_id] = [lb for lb in labels if isinstance(lb, dict)]

        group_results: dict[int, RawResult] = {}
        for it in group:
            if it.id in by_id:
                group_results[it.id] = by_id[it.id]
            else:
                group_results[it.id] = ProviderOutputError(
                    "Mô hình không trả kết quả cho câu này."
                )
        return group_results

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        if not self.is_ready():
            raise ProviderUnavailableError(
                self._load_error or "GeminiAdapter chưa sẵn sàng xử lý yêu cầu."
            )

        system_prompt = build_system_prompt(domain, topics, batch_mode=True)
        batch_size = max(1, self._settings.gemini_batch_size)
        merged: dict[int, RawResult] = {}

        for offset in range(0, len(items), batch_size):
            group = items[offset : offset + batch_size]
            merged.update(self._analyze_group(system_prompt, group))

        return merged
