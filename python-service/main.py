"""Điểm vào ứng dụng FastAPI: Dual-Model AI (PhoBERT + Bi-Encoder) & Google Maps Extension Ingestion."""

from __future__ import annotations

import logging
import threading
import uuid
from contextlib import asynccontextmanager
from typing import AsyncIterator

from fastapi import BackgroundTasks, FastAPI, HTTPException, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from adapters.base import AnalyzerAdapter
from adapters.errors import ProviderTimeoutError, ProviderUnavailableError
from adapters.factory import create_adapter
from chat_service import answer_admin_chat
from config import Settings, get_settings
from gmaps_service import (
    get_place_ai_status,
    ingest_and_analyze_place,
    ingest_chunk_place,
    process_pending_reviews_background,
    reanalyze_place,
)
from prompt_builder import PROMPT_VERSION
from schemas import (
    AdminChatRequest,
    AdminChatResponse,
    AnalyzeRequest,
    AnalyzeResponse,
    GmapsIngestAndAnalyzeRequest,
    GmapsIngestAndAnalyzeResponse,
    GmapsIngestChunkRequest,
    GmapsIngestChunkResponse,
    GmapsReanalyzeRequest,
    GmapsReanalyzeResponse,
    GmapsStatusResponse,
    HealthResponse,
    PlaceCacheStatusResponse,
    PlaceFinalizeRequest,
    PlaceFinalizeResponse,
    ReviewsChunkRequest,
    ReviewsChunkResponse,
)
from streaming_service import (
    check_place_cache_status,
    finalize_streaming_place,
    ingest_streaming_chunk,
    run_batch_inference_worker,
)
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
    """Khởi tạo ứng dụng FastAPI với cấu hình và Dual-Model AI adapter."""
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
        title="Customer Feedback Analyzer – Dual-Model AI Service",
        version="3.0.0",
        description="Chrome Extension DOM -> FastAPI Dual-Model AI (PhoBERT + Vietnamese Bi-Encoder) -> Multi-domain ABSA.",
        lifespan=lifespan,
    )
    app_instance.add_middleware(
        CORSMiddleware,
        allow_origins=["http://127.0.0.1:8080", "http://localhost:8080"],
        allow_origin_regex=r"^chrome-extension://.*$",
        allow_credentials=True,
        allow_methods=["*"],
        allow_headers=["*"],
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
        sentiment_model = getattr(active_adapter, "sentiment_model", active_adapter.model)
        bi_encoder_model = getattr(active_adapter, "bi_encoder_model", None)
        bi_encoder_ready = getattr(active_adapter, "bi_encoder_ready", None)
        models_info: dict[str, object] = {
            "sentiment": {
                "model": sentiment_model,
                "ready": active_adapter.is_ready(),
            }
        }
        if bi_encoder_model is not None:
            models_info["bi_encoder"] = {
                "model": bi_encoder_model,
                "ready": bool(bi_encoder_ready),
                "error": getattr(active_adapter, "bi_encoder_error", None),
            }
        return HealthResponse(
            status="ok",
            provider=active_adapter.name,
            model=active_adapter.model,
            sentiment_model=sentiment_model,
            bi_encoder_model=bi_encoder_model,
            bi_encoder_ready=bi_encoder_ready,
            models=models_info,
            device=active_adapter.device,
            ready=active_adapter.is_ready(),
            error=active_adapter.load_error,
            prompt_version=PROMPT_VERSION,
        )

    @app_instance.post("/v1/gmaps/ingest-and-analyze", response_model=GmapsIngestAndAnalyzeResponse)
    def ingest_and_analyze_endpoint(
        payload: GmapsIngestAndAnalyzeRequest,
        request: Request,
    ) -> GmapsIngestAndAnalyzeResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter

        if not active_adapter.is_ready():
            raise ProviderUnavailableError(
                active_adapter.load_error or "Dual-Model AI (PhoBERT + Bi-Encoder) chưa sẵn sàng."
            )

        return ingest_and_analyze_place(payload, cfg, active_adapter)

    @app_instance.post("/v1/gmaps/ingest-chunk", response_model=GmapsIngestChunkResponse)
    def ingest_chunk_endpoint(
        payload: GmapsIngestChunkRequest,
        background_tasks: BackgroundTasks,
        request: Request,
    ) -> GmapsIngestChunkResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter

        result = ingest_chunk_place(payload, cfg)
        if result.pending_count > 0 and active_adapter.is_ready():
            background_tasks.add_task(
                process_pending_reviews_background,
                result.product_code,
                cfg,
                active_adapter,
            )
        return result

    @app_instance.get("/v1/gmaps/status/{product_code}", response_model=GmapsStatusResponse)
    def gmaps_status_endpoint(
        product_code: str,
        request: Request,
    ) -> GmapsStatusResponse:
        cfg: Settings = request.app.state.settings
        return get_place_ai_status(product_code, cfg)

    # =========================================================================
    # CACHE-FIRST + STREAMING PIPELINE ENDPOINTS (/api/places/..., /api/reviews/chunk)
    # =========================================================================

    @app_instance.get("/api/places/{place_id}/status", response_model=PlaceCacheStatusResponse)
    def api_place_status_endpoint(
        place_id: str,
        request: Request,
    ) -> PlaceCacheStatusResponse:
        cfg: Settings = request.app.state.settings
        return check_place_cache_status(place_id, cfg)

    @app_instance.post("/api/reviews/chunk", response_model=ReviewsChunkResponse)
    def api_reviews_chunk_endpoint(
        payload: ReviewsChunkRequest,
        background_tasks: BackgroundTasks,
        request: Request,
    ) -> ReviewsChunkResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter

        result = ingest_streaming_chunk(payload, cfg)
        if result.pending_count > 0 and active_adapter.is_ready():
            background_tasks.add_task(
                run_batch_inference_worker,
                result.product_code,
                cfg,
                active_adapter,
            )
        return result

    @app_instance.post("/api/places/{place_id}/finalize", response_model=PlaceFinalizeResponse)
    def api_place_finalize_endpoint(
        place_id: str,
        payload: PlaceFinalizeRequest,
        request: Request,
    ) -> PlaceFinalizeResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter
        return finalize_streaming_place(place_id, payload, cfg, active_adapter)

    @app_instance.post("/v1/gmaps/reanalyze", response_model=GmapsReanalyzeResponse)
    def reanalyze_endpoint(
        payload: GmapsReanalyzeRequest,
        request: Request,
    ) -> GmapsReanalyzeResponse:
        cfg: Settings = request.app.state.settings
        active_adapter: AnalyzerAdapter = request.app.state.adapter

        if not active_adapter.is_ready():
            raise ProviderUnavailableError(
                active_adapter.load_error or "Dual-Model AI (PhoBERT + Bi-Encoder) chưa sẵn sàng."
            )

        try:
            return reanalyze_place(payload, cfg, active_adapter)
        except ValueError as exc:
            raise HTTPException(
                status_code=404,
                detail={"code": "NOT_FOUND", "message": str(exc)},
            ) from exc

    @app_instance.post("/v1/chat", response_model=AdminChatResponse)
    def admin_chat_endpoint(
        payload: AdminChatRequest,
        request: Request,
    ) -> AdminChatResponse:
        cfg: Settings = request.app.state.settings
        history_dicts = [{"role": t.role, "content": t.content} for t in payload.history]
        result = answer_admin_chat(
            message=payload.message,
            product_code=payload.product_code,
            history=history_dicts,
            settings=cfg,
        )
        return AdminChatResponse(**result)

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
