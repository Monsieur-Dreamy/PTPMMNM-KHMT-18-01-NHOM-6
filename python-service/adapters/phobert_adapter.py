"""PhoBERTAdapter (Dual-Model Pipeline):
- Mô hình 1 (Cảm xúc): vinai/phobert-base (MIT) + sentiment head (Positive / Neutral / Negative)
- Mô hình 2 (Định tuyến chủ đề động): bkai-foundation-models/vietnamese-bi-encoder (cosine similarity + từ khóa bổ trợ)
- Chống lọt câu bằng nhãn "Đánh giá chung" khi có cảm xúc rõ ràng nhưng không khớp chủ đề cụ thể nào.
"""

from __future__ import annotations

import logging
import re
import threading
import unicodedata
from pathlib import Path
from typing import Any, Sequence

import numpy as np

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult
from adapters.errors import ProviderUnavailableError
from config import Settings
from rules import has_severe_defect
from schemas import TopicIn

logger = logging.getLogger("cfa.phobert")

GENERAL_TOPIC_KEY = "đánh giá chung"

# Tách mệnh đề theo dấu câu và các liên từ đối lập / bổ sung phổ biến tiếng Việt
_CLAUSE_SPLIT_RE = re.compile(
    r"\s*(?:[,.;!?\n]+|\bnhưng mà\b|\bnhưng\b|\btuy nhiên\b|\bmỗi tội\b|"
    r"\bchỉ có điều\b|\btuy vậy\b|\bcơ mà\b|\bmà lại\b|\bnhma\b|\bnma\b|\bmà\b)\s*",
    flags=re.IGNORECASE | re.UNICODE,
)

# Các câu thuần thông báo nhận hàng / chưa sử dụng / ngoài lề (phải trả về unclassified)
_NOISE_PATTERNS: tuple[re.Pattern[str], ...] = (
    re.compile(r"\bchưa\s+(?:mở\s+hộp|khui|dùng|sử\s+dụng|thử|xem|bóc)\b", flags=re.IGNORECASE | re.UNICODE),
    re.compile(r"\bđã\s+nhận\s+(?:được\s+)?(?:hàng|kiện\s+hàng)\b", flags=re.IGNORECASE | re.UNICODE),
    re.compile(r"\b(?:trời\s+mưa|thời\s+tiết|mua\s+tặng|mua\s+giùm|test\s+thử)\b", flags=re.IGNORECASE | re.UNICODE),
)

_TRUE_NEUTRAL_RE = re.compile(
    r"\b(?:bình\s+thường|tạm\s+ổn|tạm\s+được|cũng\s+được|vô\s+thưởng\s+vô\s+phạt|không\s+quá\s+đặc\s+sắc)\b",
    flags=re.IGNORECASE | re.UNICODE,
)

_STRONG_NEG_RE = re.compile(
    r"\b(?:yếu|chậm|quá\s+chậm|kém|tệ|quá\s+tệ|lag|giật|đơ|nóng\s+ran|sập\s+nguồn|ôi\s+thiu|thum\s+thủm|"
    r"móp|vỡ|gãy|hỏng|rít|chật|bí\s+nóng|xù\s+lông|trôi|khô\s+môi|rò\s+rỉ|đổ|"
    r"nguội|trương\s+phềnh|ỉu|mặn|nhạt|ngọt\s+gắt|đắt|chát|hơi\s+lâu|quá\s+lâu|"
    r"đợi\s+lâu|chờ\s+lâu|hơi\s+ghê|ngứa|rát|sưng|kích\s+ứng|nổi\s+mụn|bong|dão|ẩu|thiếu|"
    r"bẩn|dơ|hôi|thất\s+vọng|cọc\s+cằn|khó\s+chịu|thô\s+lỗ|thờ\s+ơ|lạnh\s+nhạt|chặt\s+chém|"
    r"không\s+quay\s+lại|né\s+gấp)\b",
    flags=re.IGNORECASE | re.UNICODE,
)

_STRONG_POS_RE = re.compile(
    r"\b(?:nhanh|mượt|mướt|trâu|đẹp|sắc\s+nét|ngon|rất\s+ngon|đậm\s+đà|thơm|mềm|mịn|êm|"
    r"thoáng|rẻ|hời|đỉnh\s+chóp|đỉnh\s+nóc|sang\s+trọng|chắc\s+chắn|đầy\s+đặn|"
    r"nóng\s+hổi|sạch\s+sẽ|lành\s+tính|dịu\s+nhẹ|ráo\s+mịn|chuẩn\s+màu|vừa\s+in|"
    r"xuất\s+sắc|tuyệt\s+vời|đáng\s+tiền|đáng\s+trải\s+nghiệm|đáng\s+thử|đáng\s+ở|"
    r"10\s*điểm|mười\s+điểm|rất\s+tốt|hài\s+lòng|sẽ\s+quay\s+lại|nhiệt\s+tình|thân\s+thiện|"
    r"tận\s+tâm|chu\s+đáo|chuyên\s+nghiệp|hợp\s+lý|phải\s+chăng|tôn\s+da|kiềm\s+dầu\s+đỉnh|"
    r"recommend|uy\s+tín)\b",
    flags=re.IGNORECASE | re.UNICODE,
)

_NEGATION_PREFIX_RE = re.compile(
    r"\b(?:không|chưa|chẳng|chả)\s+(?:được|tốt|ổn|mượt|bền|ngon|đẹp|xứng\s+đáng|kháng\s+nước|chống\s+nước|hài\s+lòng|sạch|thân\s+thiện|nhiệt\s+tình)\b",
    flags=re.IGNORECASE | re.UNICODE,
)


def _norm_lower(text: str) -> str:
    return re.sub(r"\s+", " ", unicodedata.normalize("NFC", text)).strip().lower()


def split_clauses(text: str) -> list[str]:
    """Tách câu nhận xét thành các mệnh đề độc lập theo dấu câu & liên từ đối lập."""
    raw_parts = _CLAUSE_SPLIT_RE.split(text)
    clauses: list[str] = []
    for part in raw_parts:
        cleaned = part.strip(" \t\r\n-:;,.!?")
        if len(cleaned) >= 2:
            clauses.append(cleaned)
    return clauses


def is_noise_clause(clause: str) -> bool:
    """Nhận diện câu nhiễu / chỉ báo nhận hàng / chưa mở hộp không chứa đánh giá sản phẩm."""
    if _STRONG_POS_RE.search(clause) or _STRONG_NEG_RE.search(clause) or _TRUE_NEUTRAL_RE.search(clause):
        return False
    return any(pat.search(clause) for pat in _NOISE_PATTERNS)


def _extract_topic_keywords(topic: TopicIn) -> list[str]:
    """Trích xuất tập từ khóa gợi ý từ tên chủ đề và phần mô tả."""
    raw_tokens: list[str] = [topic.name]
    for sub in re.split(r"\s*[&/]\s*", topic.name):
        if sub.strip():
            raw_tokens.append(sub.strip())
    if topic.description:
        # Bỏ phần tiêu đề trước dấu ':' nếu có
        desc_body = topic.description.split(":", 1)[1] if ":" in topic.description else topic.description
        for chunk in re.split(r"[,;/\n]+", desc_body):
            c = chunk.strip()
            if c:
                raw_tokens.append(c)

    seen: set[str] = set()
    keywords: list[str] = []
    for kw in raw_tokens:
        norm = _norm_lower(kw)
        if len(norm) >= 2 and norm not in seen:
            seen.add(norm)
            keywords.append(norm)
    return keywords


class PhoBERTAdapter(AnalyzerAdapter):
    """Dual-Model ABSA Adapter:
    1) vinai/phobert-base (MIT) -> Phân loại cảm xúc (Positive / Neutral / Negative)
    2) bkai-foundation-models/vietnamese-bi-encoder -> Định tuyến chủ đề động theo cosine similarity
    """

    name = "phobert"

    def __init__(self, settings: Settings) -> None:
        self._settings = settings
        self.model = settings.phobert_model
        self.sentiment_model = settings.phobert_model
        self.bi_encoder_model = settings.bi_encoder_model
        self._checkpoint_dir = Path(settings.phobert_checkpoint_dir)
        self._device: str = "cpu"
        self._torch: Any = None
        self._vi_tokenize: Any = None

        # Model 1: PhoBERT Sentiment
        self._tokenizer: Any = None
        self._encoder: Any = None
        self._clf: Any = None
        self._label_classes: list[str] = ["Negative", "Neutral", "Positive"]

        # Model 2: Vietnamese Bi-Encoder Topic Router
        self._bi_tokenizer: Any = None
        self._bi_encoder: Any = None
        self._bi_ready: bool = False
        self._bi_error: str | None = None
        self._topic_embed_cache: dict[str, np.ndarray] = {}

        self._ready = False
        self._load_error: str | None = None
        self._lock = threading.Lock()

    @property
    def device(self) -> str:
        return self._device

    @property
    def bi_encoder_ready(self) -> bool:
        return self._bi_ready

    @property
    def bi_encoder_error(self) -> str | None:
        return self._bi_error

    def load(self) -> None:
        """Nạp đồng thời Model 1 (vinai/phobert-base) và Model 2 (vietnamese-bi-encoder) lên CUDA/CPU."""
        with self._lock:
            if self._ready:
                return
            try:
                import joblib
                import torch
                from pyvi import ViTokenizer
                from transformers import AutoModel, AutoTokenizer
            except ImportError as exc:
                self._load_error = (
                    "Thiếu thư viện cho PROVIDER=phobert: "
                    f"{exc}. Hãy cài `pip install -r requirements-phobert.txt`."
                )
                self._ready = False
                return

            try:
                self._torch = torch
                self._vi_tokenize = ViTokenizer.tokenize
                use_cuda = torch.cuda.is_available()
                self._device = "cuda" if use_cuda else "cpu"
                self._onnx_dir = Path(__file__).resolve().parent.parent / "onnx_models"
                self._ort_sent_session: Any = None
                self._ort_bi_session: Any = None

                ort_mod: Any = None
                if not use_cuda:
                    try:
                        import os as _os
                        import onnxruntime as _ort

                        ort_mod = _ort
                        sess_opts = _ort.SessionOptions()
                        sess_opts.graph_optimization_level = _ort.GraphOptimizationLevel.ORT_ENABLE_ALL
                        sess_opts.intra_op_num_threads = max(1, (_os.cpu_count() or 4))
                        sess_opts.inter_op_num_threads = 1
                    except ImportError:
                        ort_mod = None

                # 1. Nạp Mô hình 1: vinai/phobert-base (ưu tiên ONNX INT8 trên CPU)
                self._tokenizer = AutoTokenizer.from_pretrained(self.sentiment_model)
                sent_onnx = self._onnx_dir / "phobert_int8.onnx"
                if ort_mod is not None and sent_onnx.is_file():
                    logger.info("Đang nạp Model 1 (ONNX INT8 CPU): %s...", sent_onnx.name)
                    self._ort_sent_session = ort_mod.InferenceSession(
                        str(sent_onnx),
                        sess_options=sess_opts,
                        providers=["CPUExecutionProvider"],
                    )
                    self._encoder = None
                else:
                    logger.info("Đang nạp Model 1 (Sentiment): %s trên %s...", self.sentiment_model, self._device)
                    self._encoder = AutoModel.from_pretrained(self.sentiment_model)
                    self._encoder.to(self._device)
                    self._encoder.eval()

                head_path = self._checkpoint_dir / "sentiment_head.joblib"
                if head_path.is_file():
                    bundle = joblib.load(head_path)
                    self._clf = bundle.get("classifier")
                    self._label_classes = list(
                        bundle.get("classes", ["Negative", "Neutral", "Positive"])
                    )
                else:
                    self._clf = None

                # 2. Nạp Mô hình 2: bkai-foundation-models/vietnamese-bi-encoder (ưu tiên ONNX INT8 trên CPU)
                try:
                    self._bi_tokenizer = AutoTokenizer.from_pretrained(self.bi_encoder_model)
                    bi_onnx = self._onnx_dir / "bi_encoder_int8.onnx"
                    if ort_mod is not None and bi_onnx.is_file():
                        logger.info("Đang nạp Model 2 (ONNX INT8 CPU): %s...", bi_onnx.name)
                        self._ort_bi_session = ort_mod.InferenceSession(
                            str(bi_onnx),
                            sess_options=sess_opts,
                            providers=["CPUExecutionProvider"],
                        )
                        self._bi_encoder = None
                    else:
                        logger.info("Đang nạp Model 2 (Topic Bi-Encoder): %s trên %s...", self.bi_encoder_model, self._device)
                        self._bi_encoder = AutoModel.from_pretrained(self.bi_encoder_model)
                        self._bi_encoder.to(self._device)
                        self._bi_encoder.eval()
                    self._bi_ready = True
                    self._bi_error = None
                except Exception as bi_exc:
                    logger.warning(
                        "Không nạp được Bi-Encoder (%s), dùng tạm PhoBERT encoder làm dự phòng: %s",
                        self.bi_encoder_model,
                        bi_exc,
                    )
                    self._bi_tokenizer = self._tokenizer
                    self._bi_encoder = self._encoder
                    self._ort_bi_session = self._ort_sent_session
                    self._bi_ready = False
                    self._bi_error = str(bi_exc)

                if self._ort_sent_session is not None or self._ort_bi_session is not None:
                    self._device = "cpu-onnx-int8"

                self._ready = True
                self._load_error = None
                logger.info(
                    "Dual-Model AI sẵn sàng: sentiment=%s, bi_encoder=%s (bi_ready=%s, device=%s)",
                    self.sentiment_model,
                    self.bi_encoder_model,
                    self._bi_ready,
                    self._device,
                )
            except Exception as exc:
                self._load_error = f"Không nạp được Dual-Model PhoBERT ({self.sentiment_model}): {exc}"
                self._ready = False

    def is_ready(self) -> bool:
        return self._ready

    @property
    def load_error(self) -> str | None:
        return self._load_error

    def _segment(self, text: str) -> str:
        """Tách từ tiếng Việt bằng pyvi theo chuẩn đầu vào cho PhoBERT & Vietnamese Bi-Encoder."""
        if self._vi_tokenize is None:
            return text
        return str(self._vi_tokenize(text))

    def _mean_pool_encode(
        self,
        texts: Sequence[str],
        tokenizer: Any,
        encoder: Any,
        max_length: int = 128,
        batch_size: int = 32,
    ) -> np.ndarray:
        """Trích xuất embedding 768 chiều theo lô (batch_size=32, max_length=128, torch.inference_mode)."""
        if not texts:
            return np.zeros((0, 768), dtype=np.float32)

        segmented = [self._segment(t) for t in texts]
        all_vecs: list[np.ndarray] = []

        with self._torch.inference_mode():
            for start_idx in range(0, len(segmented), batch_size):
                batch_texts = segmented[start_idx : start_idx + batch_size]
                encoded = tokenizer(
                    batch_texts,
                    padding=True,
                    truncation=True,
                    max_length=max_length,
                    return_tensors="pt",
                )
                encoded = {k: v.to(self._device) for k, v in encoded.items()}
                outputs = encoder(**encoded)
                hidden = outputs.last_hidden_state
                mask = encoded["attention_mask"].unsqueeze(-1).expand(hidden.size()).float()
                summed = (hidden * mask).sum(dim=1)
                counts = mask.sum(dim=1).clamp(min=1e-9)
                pooled = summed / counts
                pooled = self._torch.nn.functional.normalize(pooled, p=2, dim=1)
                all_vecs.append(pooled.detach().cpu().numpy().astype(np.float32))

        return np.vstack(all_vecs) if all_vecs else np.zeros((0, 768), dtype=np.float32)

    def _mean_pool_encode_onnx(
        self,
        texts: Sequence[str],
        tokenizer: Any,
        ort_session: Any,
        max_length: int = 128,
        batch_size: int = 32,
    ) -> np.ndarray:
        """Trích xuất embedding 768 chiều tốc độ cao bằng ONNX Runtime INT8 + NumPy (CPU)."""
        if not texts:
            return np.zeros((0, 768), dtype=np.float32)

        segmented = [self._segment(t) for t in texts]
        all_vecs: list[np.ndarray] = []

        for start_idx in range(0, len(segmented), batch_size):
            batch_texts = segmented[start_idx : start_idx + batch_size]
            encoded = tokenizer(
                batch_texts,
                padding=True,
                truncation=True,
                max_length=max_length,
                return_tensors="np",
            )
            input_ids = encoded["input_ids"].astype(np.int64)
            attention_mask = encoded["attention_mask"].astype(np.int64)
            outputs = ort_session.run(
                ["last_hidden_state"],
                {"input_ids": input_ids, "attention_mask": attention_mask},
            )
            hidden = outputs[0]  # (B, L, 768)
            mask = attention_mask[:, :, None].astype(np.float32)
            summed = (hidden * mask).sum(axis=1)
            counts = np.clip(mask.sum(axis=1), 1e-9, None)
            pooled = summed / counts
            norms = np.clip(np.linalg.norm(pooled, axis=1, keepdims=True), 1e-9, None)
            all_vecs.append((pooled / norms).astype(np.float32))

        return np.vstack(all_vecs) if all_vecs else np.zeros((0, 768), dtype=np.float32)

    def encode_texts(self, texts: Sequence[str]) -> np.ndarray:
        """Trích xuất vector đặc trưng từ Model 1 (vinai/phobert-base) cho phân loại cảm xúc."""
        if getattr(self, "_ort_sent_session", None) is not None:
            return self._mean_pool_encode_onnx(texts, self._tokenizer, self._ort_sent_session, max_length=128, batch_size=32)
        return self._mean_pool_encode(texts, self._tokenizer, self._encoder, max_length=128, batch_size=32)

    def encode_bi_encoder(self, texts: Sequence[str]) -> np.ndarray:
        """Trích xuất vector ngữ nghĩa từ Model 2 (bkai-foundation-models/vietnamese-bi-encoder)."""
        tok = self._bi_tokenizer if self._bi_tokenizer is not None else self._tokenizer
        if getattr(self, "_ort_bi_session", None) is not None:
            return self._mean_pool_encode_onnx(texts, tok, self._ort_bi_session, max_length=128, batch_size=32)
        enc = self._bi_encoder if self._bi_encoder is not None else self._encoder
        return self._mean_pool_encode(texts, tok, enc, max_length=128, batch_size=32)

    def _get_topic_embeddings(self, topics: Sequence[TopicIn]) -> np.ndarray:
        missing_keys: list[str] = []
        missing_texts: list[str] = []
        ordered_keys: list[str] = []

        for topic in topics:
            desc = topic.description if topic.description else topic.name
            key = f"bi::{topic.name}||{desc}"
            ordered_keys.append(key)
            if key not in self._topic_embed_cache:
                missing_keys.append(key)
                missing_texts.append(f"{topic.name}: {desc}")

        if missing_texts:
            vecs = self.encode_bi_encoder(missing_texts)
            for k, vec in zip(missing_keys, vecs):
                self._topic_embed_cache[k] = vec

        return np.vstack([self._topic_embed_cache[k] for k in ordered_keys])

    def _predict_sentiment(self, clause: str, clause_vec: np.ndarray) -> tuple[str, float]:
        """Mô hình 1: Dự đoán cảm xúc mệnh đề bằng PhoBERT + đầu phân loại + luật R2."""
        if has_severe_defect(clause):
            return "Negative", 0.99

        probs_map: dict[str, float] = {}
        if self._clf is not None:
            proba = self._clf.predict_proba(clause_vec.reshape(1, -1))[0]
            for label_name, prob in zip(self._label_classes, proba):
                probs_map[str(label_name)] = float(prob)
            best_label = max(probs_map, key=lambda k: probs_map[k])
            best_conf = probs_map[best_label]
        else:
            best_label = "Neutral"
            best_conf = 0.50

        if _TRUE_NEUTRAL_RE.search(clause) and not _STRONG_NEG_RE.search(clause):
            return "Neutral", max(best_conf, 0.85)
        if _NEGATION_PREFIX_RE.search(clause):
            return "Negative", max(best_conf, 0.88)
        if _STRONG_NEG_RE.search(clause) and best_label != "Negative" and best_conf < 0.82:
            return "Negative", 0.84
        if _STRONG_POS_RE.search(clause) and not _STRONG_NEG_RE.search(clause) and best_label != "Positive" and best_conf < 0.82:
            return "Positive", 0.84

        return best_label, best_conf

    def _match_topics_for_clause(
        self,
        clause: str,
        clause_bi_vec: np.ndarray,
        topics: Sequence[TopicIn],
        topic_vecs: np.ndarray,
        topic_kw_lists: Sequence[list[str]],
        sentiment: str,
        sentiment_conf: float,
    ) -> list[str]:
        """Mô hình 2: Định tuyến chủ đề động bằng Bi-Encoder Cosine Similarity + từ khóa bổ trợ nhẹ.
        Nếu không khớp chủ đề cụ thể nào nhưng mệnh đề có cảm xúc rõ ràng (Positive/Negative)
        và bộ chủ đề có 'Đánh giá chung' -> tự động gán 'Đánh giá chung'.
        """
        lower_clause = _norm_lower(clause)
        cos_scores = np.dot(topic_vecs, clause_bi_vec)  # [-1, 1]

        general_topic_name: str | None = None
        specific_lex_hits: list[tuple[float, str]] = []
        specific_scored: list[tuple[float, float, int, str]] = []

        for idx, (topic, kws) in enumerate(zip(topics, topic_kw_lists)):
            if _norm_lower(topic.name) == GENERAL_TOPIC_KEY:
                general_topic_name = topic.name
                continue

            hit_count = 0
            best_kw_len = 0
            for kw in kws:
                if re.search(rf"(?<!\w){re.escape(kw)}(?!\w)", lower_clause, flags=re.UNICODE):
                    hit_count += 1
                    best_kw_len = max(best_kw_len, len(kw))

            cos = float(cos_scores[idx])
            if hit_count > 0:
                lex_score = hit_count * 10.0 + best_kw_len + cos * 5.0
                specific_lex_hits.append((lex_score, topic.name))

            # Bi-Encoder cosine + điểm từ khóa bổ trợ nhẹ
            kw_bonus = (0.18 if hit_count > 0 else 0.0) + min(0.10, 0.03 * hit_count)
            hybrid = cos + kw_bonus
            specific_scored.append((hybrid, cos, hit_count, topic.name))

        # 1. Ưu tiên chủ đề cụ thể có từ khóa trực tiếp xuất hiện trong mệnh đề
        if specific_lex_hits:
            specific_lex_hits.sort(key=lambda x: x[0], reverse=True)
            top_score = specific_lex_hits[0][0]
            return [name for sc, name in specific_lex_hits if sc >= top_score * 0.55][:2]

        # 2. Định tuyến ngữ nghĩa bằng Bi-Encoder Cosine Similarity
        has_sentiment_cue = bool(
            _STRONG_POS_RE.search(clause)
            or _STRONG_NEG_RE.search(clause)
            or _TRUE_NEUTRAL_RE.search(clause)
            or _NEGATION_PREFIX_RE.search(clause)
        )
        specific_scored.sort(key=lambda x: x[0], reverse=True)
        threshold = (
            self._settings.bi_encoder_topic_threshold
            if self._bi_ready
            else self._settings.phobert_topic_threshold
        )
        if specific_scored and specific_scored[0][1] >= threshold:
            if has_sentiment_cue or sentiment_conf >= 0.60:
                return [specific_scored[0][3]]

        # 3. Cơ chế chống lọt câu bằng nhãn "Đánh giá chung"
        if general_topic_name is not None and sentiment in ("Positive", "Negative"):
            if has_sentiment_cue or sentiment_conf >= 0.58:
                return [general_topic_name]

        return []

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        if not self._ready:
            raise ProviderUnavailableError(
                self._load_error or "Dual-Model PhoBERT chưa sẵn sàng."
            )

        with self._lock:
            topic_vecs = self._get_topic_embeddings(topics)
            topic_kw_lists = [_extract_topic_keywords(t) for t in topics]

            results: dict[int, RawResult] = {}
            for item in items:
                clauses = split_clauses(item.text)
                active_clauses = [c for c in clauses if not is_noise_clause(c)]
                if not active_clauses:
                    results[item.id] = []
                    continue

                # Batch encode đồng thời trên Model 1 (Sentiment) & Model 2 (Topic Bi-Encoder)
                sent_vecs = self.encode_texts(active_clauses)
                bi_vecs = self.encode_bi_encoder(active_clauses)
                raw_labels: list[dict[str, object]] = []

                for clause, s_vec, b_vec in zip(active_clauses, sent_vecs, bi_vecs):
                    sentiment, conf = self._predict_sentiment(clause, s_vec)
                    matched_topics = self._match_topics_for_clause(
                        clause=clause,
                        clause_bi_vec=b_vec,
                        topics=topics,
                        topic_vecs=topic_vecs,
                        topic_kw_lists=topic_kw_lists,
                        sentiment=sentiment,
                        sentiment_conf=conf,
                    )
                    if not matched_topics:
                        continue

                    for topic_name in matched_topics:
                        raw_labels.append(
                            {
                                "topic": topic_name,
                                "sentiment": sentiment,
                                "evidence": clause,
                            }
                        )

                results[item.id] = raw_labels

            return results
