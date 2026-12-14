"""Điểm vào ứng dụng FastAPI cung cấp GET /health và POST /v1/analyze."""

from __future__ import annotations

import logging
import threading
import uuid
from contextlib import asynccontextmanager
from typing import AsyncIterator

from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import JSONResponse

from adapters.base import AnalyzerAdapter
from adapters.errors import ProviderTimeoutError, ProviderUnavailableError
from adapters.factory import create_adapter
from config import Settings, get_settings
from prompt_builder import PROMPT_VERSION
from schemas import AnalyzeRequest, AnalyzeResponse, HealthResponse
from service import analyze as run_analyze

logger = logging.getLogger("cfa.api")


def _configure_logging(level_name: str) -> None:
    level = getattr(logging, level_name.upper(), logging.INFO)
    logging.basicConfig(
        level=level,
        format="%(asctime)s %(levelname)s [%(name)s] %(message)s",
    )


def create_app(
    settings: Settings | None = None,
    adapter: AnalyzerAdapter | None = None,
) -> FastAPI:
    """Khởi tạo ứng dụng FastAPI với cấu hình và AI adapter tùy chỉnh."""
    resolved_settings = settings if settings is not None else get_settings()
    _configure_logging(resolved_settings.log_level)
    resolved_adapter = adapter if adapter is not None else create_adapter(resolved_settings)
    injected_adapter = adapter is not None

    @asynccontextmanager
    async def lifespan(app_instance: FastAPI) -> AsyncIterator[None]:
        app_instance.state.settings = resolved_settings
        app_instance.state.adapter = resolved_adapter
        if not injected_adapter:
            if resolved_settings.provider == "local":
                if resolved_settings.local_preload:
                    loader = threading.Thread(
                        target=resolved_adapter.load,
                        name="local-hf-preloader",
                        daemon=True,
                    )
                    loader.start()
            else:
                resolved_adapter.load()
        yield

    app_instance = FastAPI(
        title="Customer Feedback Analyzer – AI Service",
        version="0.1.0",
        description="Dịch vụ phân tích phản hồi khách hàng theo chủ đề & cảm xúc (ABSA).",
        lifespan=lifespan,
    )
    app_instance.state.settings = resolved_settings
    app_instance.state.adapter = resolved_adapter

    @app_instance.middleware("http")
    async def request_id_middleware(request: Request, call_next):  # type: ignore[no-untyped-def]
        req_id = request.headers.get("X-Request-Id", "").strip() or uuid.uuid4().hex[:12]
        request.state.request_id = req_id
        response = await call_next(request)
        response.headers["X-Request-Id"] = req_id
        return response

    def _error_headers(request: Request) -> dict[str, str]:
        req_id = getattr(request.state, "request_id", "")
        return {"X-Request-Id": req_id} if req_id else {}

    @app_instance.exception_handler(ProviderUnavailableError)
    async def handle_unavailable(
        request: Request, exc: ProviderUnavailableError
    ) -> JSONResponse:
        return JSONResponse(
            status_code=503,
            content={"detail": {"code": "PROVIDER_UNAVAILABLE", "message": str(exc)}},
            headers=_error_headers(request),
        )

    @app_instance.exception_handler(ProviderTimeoutError)
    async def handle_timeout(request: Request, exc: ProviderTimeoutError) -> JSONResponse:
        return JSONResponse(
            status_code=504,
            content={"detail": {"code": "PROVIDER_TIMEOUT", "message": str(exc)}},
            headers=_error_headers(request),
        )

    @app_instance.exception_handler(Exception)
    async def handle_unexpected(request: Request, exc: Exception) -> JSONResponse:
        logger.exception("Unhandled error request_id=%s", getattr(request.state, "request_id", "-"))
        return JSONResponse(
            status_code=500,
            content={
                "detail": {
                    "code": "INTERNAL_ERROR",
                    "message": "Dịch vụ AI gặp lỗi nội bộ không mong muốn.",
                }
            },
            headers=_error_headers(request),
        )

    @app_instance.get("/health", response_model=HealthResponse)
    def health(request: Request) -> HealthResponse:
        active_adapter: AnalyzerAdapter = request.app.state.adapter
        return HealthResponse(
            status="ok",
            provider=active_adapter.name,
            model=active_adapter.model,
            ready=active_adapter.is_ready(),
            error=active_adapter.load_error,
            prompt_version=PROMPT_VERSION,
        )

    @app_instance.post("/v1/analyze", response_model=AnalyzeResponse)
    @app_instance.post("/analyze", response_model=AnalyzeResponse, include_in_schema=False)
    def analyze_endpoint(payload: AnalyzeRequest, request: Request) -> AnalyzeResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter

        if len(payload.reviews) > cfg.max_reviews_per_request:
            raise HTTPException(
                status_code=422,
                detail={
                    "code": "TOO_MANY_REVIEWS",
                    "message": (
                        f"Số lượng nhận xét vượt giới hạn cho phép "
                        f"({len(payload.reviews)} > {cfg.max_reviews_per_request})."
                    ),
                },
            )

        for review in payload.reviews:
            if len(review.text) > cfg.max_text_length:
                raise HTTPException(
                    status_code=422,
                    detail={
                        "code": "TEXT_TOO_LONG",
                        "message": (
                            f"Nhận xét id={review.id} dài quá giới hạn "
                            f"({len(review.text)} > {cfg.max_text_length} ký tự)."
                        ),
                    },
                )

        req_id = getattr(request.state, "request_id", "-")
        return run_analyze(payload, active_adapter, request_id=req_id)

    return app_instance


def _create_default_app() -> FastAPI | None:
    """Khởi tạo app mặc định khi chạy qua uvicorn main:app."""
    try:
        return create_app()
    except ValueError:
        return None


app = _create_default_app()
