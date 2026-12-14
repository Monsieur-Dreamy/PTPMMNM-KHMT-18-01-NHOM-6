"""Tầng điều phối nghiệp vụ phân tích phản hồi: tiền xử lý -> AI Adapter -> hậu kiểm."""

from __future__ import annotations

import logging
import time

from adapters.base import AnalyzerAdapter, PreparedItem
from adapters.errors import ProviderOutputError, ProviderUnavailableError
from postprocessor import postprocess
from preprocessor import PreprocessResult, preprocess
from prompt_builder import PROMPT_VERSION
from schemas import AnalyzeRequest, AnalyzeResponse, ReviewResult

logger = logging.getLogger("cfa.service")


def analyze(
    req: AnalyzeRequest,
    adapter: AnalyzerAdapter,
    request_id: str = "-",
) -> AnalyzeResponse:
    """Thực thi trọn vẹn pipeline phân tích ABSA cho một lô câu nhận xét."""
    if not adapter.is_ready():
        raise ProviderUnavailableError(
            adapter.load_error or "Mô hình đang được nạp, vui lòng thử lại sau."
        )

    started = time.perf_counter()

    preprocessed: dict[int, PreprocessResult] = {}
    prepared_items: list[PreparedItem] = []
    total_emails = 0
    total_phones = 0

    for review in req.reviews:
        pre = preprocess(review.text)
        preprocessed[review.id] = pre
        prepared_items.append(PreparedItem(id=review.id, text=pre.normalized))
        total_emails += pre.pii_counts["email"]
        total_phones += pre.pii_counts["phone"]

    raw_map = adapter.analyze_batch(req.domain, req.topics, prepared_items)

    results: list[ReviewResult] = []
    ok_count = 0
    unclassified_count = 0
    error_count = 0

    for review in req.reviews:
        if review.id not in raw_map:
            error_count += 1
            results.append(
                ReviewResult(
                    id=review.id,
                    status="error",
                    error="Mô hình không trả kết quả cho câu này.",
                )
            )
            continue

        raw_item = raw_map[review.id]
        if isinstance(raw_item, ProviderOutputError):
            error_count += 1
            results.append(
                ReviewResult(
                    id=review.id,
                    status="error",
                    error=str(raw_item),
                )
            )
            continue

        labels, dropped = postprocess(raw_item, req.topics, preprocessed[review.id])
        if labels:
            status = "ok"
            ok_count += 1
        else:
            status = "unclassified"
            unclassified_count += 1

        results.append(
            ReviewResult(
                id=review.id,
                status=status,  # type: ignore[arg-type]
                labels=labels,
                dropped_labels=dropped,
                error=None,
            )
        )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    logger.info(
        "analyze request_id=%s provider=%s model=%s total=%d ok=%d unclassified=%d error=%d "
        "pii_email=%d pii_phone=%d elapsed_ms=%d",
        request_id,
        adapter.name,
        adapter.model,
        len(req.reviews),
        ok_count,
        unclassified_count,
        error_count,
        total_emails,
        total_phones,
        elapsed_ms,
    )

    return AnalyzeResponse(
        provider=adapter.name,
        model=adapter.model,
        prompt_version=PROMPT_VERSION,
        elapsed_ms=elapsed_ms,
        results=results,
    )
