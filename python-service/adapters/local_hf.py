"""LocalHFAdapter chạy mô hình mở Hugging Face nén 4-bit nf4 trên GPU cục bộ."""

from __future__ import annotations

import threading
from typing import Any, Sequence

from adapters.base import AnalyzerAdapter, PreparedItem, RawResult, extract_json
from adapters.errors import ProviderOutputError, ProviderUnavailableError
from config import Settings
from prompt_builder import REPAIR_PROMPT, build_messages
from schemas import TopicIn


class LocalHFAdapter(AnalyzerAdapter):
    """Adapter chạy mô hình cục bộ (mặc định Qwen/Qwen2.5-3B-Instruct 4-bit nf4)."""

    name = "local"

    def __init__(self, settings: Settings) -> None:
        self._settings = settings
        self.model = settings.local_model_id
        self._tokenizer: Any = None
        self._model_obj: Any = None
        self._torch: Any = None
        self._load_error: str | None = None
        self._ready = False
        self._lock = threading.Lock()

    def load(self) -> None:
        """Nạp tokenizer và mô hình lượng tử hóa 4-bit (an toàn khi gọi lặp)."""
        with self._lock:
            if self._ready:
                return
            try:
                import torch
                from transformers import AutoModelForCausalLM, AutoTokenizer, BitsAndBytesConfig
            except ImportError:
                self._load_error = (
                    "Thiếu thư viện cho PROVIDER=local: pip install -r requirements-local.txt"
                )
                self._ready = False
                return

            if self._settings.local_load_in_4bit and not torch.cuda.is_available():
                self._load_error = "Không tìm thấy GPU CUDA để nạp mô hình 4-bit (bitsandbytes)."
                self._ready = False
                return

            try:
                quant_config = None
                model_kwargs: dict[str, Any] = {"device_map": "auto"}
                if self._settings.local_load_in_4bit:
                    quant_config = BitsAndBytesConfig(
                        load_in_4bit=True,
                        bnb_4bit_quant_type="nf4",
                        bnb_4bit_compute_dtype=torch.float16,
                        bnb_4bit_use_double_quant=True,
                    )
                    model_kwargs["quantization_config"] = quant_config

                tokenizer = AutoTokenizer.from_pretrained(self.model)
                model_obj = AutoModelForCausalLM.from_pretrained(self.model, **model_kwargs)
                model_obj.eval()

                self._torch = torch
                self._tokenizer = tokenizer
                self._model_obj = model_obj
                self._load_error = None
                self._ready = True
            except Exception as exc:  # pragma: no cover - phụ thuộc môi trường GPU thực
                self._load_error = f"Không nạp được mô hình '{self.model}': {exc}"
                self._ready = False

    def is_ready(self) -> bool:
        return self._ready and self._model_obj is not None and self._load_error is None

    @property
    def load_error(self) -> str | None:
        return self._load_error

    def _generate_once(self, messages: list[dict[str, str]]) -> str:
        assert self._tokenizer is not None and self._model_obj is not None and self._torch is not None
        encoded = self._tokenizer.apply_chat_template(
            messages,
            add_generation_prompt=True,
            return_tensors="pt",
            return_dict=True,
        )
        device = next(self._model_obj.parameters()).device
        inputs = {k: v.to(device) for k, v in encoded.items()}
        input_len = inputs["input_ids"].shape[-1]

        with self._torch.no_grad():
            output_ids = self._model_obj.generate(
                **inputs,
                max_new_tokens=self._settings.local_max_new_tokens,
                do_sample=False,
                temperature=None,
                top_p=None,
                top_k=None,
                pad_token_id=self._tokenizer.eos_token_id,
            )

        new_tokens = output_ids[0][input_len:]
        return str(self._tokenizer.decode(new_tokens, skip_special_tokens=True)).strip()

    def _analyze_single(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        item: PreparedItem,
    ) -> RawResult:
        messages = build_messages(domain, topics, item.text)
        raw_reply = self._generate_once(messages)
        try:
            return extract_json(raw_reply)  # type: ignore[return-value]
        except ProviderOutputError:
            repair_messages = [
                *messages,
                {"role": "assistant", "content": raw_reply},
                {"role": "user", "content": REPAIR_PROMPT},
            ]
            repaired_reply = self._generate_once(repair_messages)
            try:
                return extract_json(repaired_reply)  # type: ignore[return-value]
            except ProviderOutputError as exc:
                return exc

    def analyze_batch(
        self,
        domain: str,
        topics: Sequence[TopicIn],
        items: Sequence[PreparedItem],
    ) -> dict[int, RawResult]:
        if not self._settings.local_preload and not self._ready and self._load_error is None:
            self.load()

        if not self.is_ready():
            raise ProviderUnavailableError(
                self._load_error or "Mô hình đang được nạp, vui lòng thử lại sau."
            )

        results: dict[int, RawResult] = {}
        with self._lock:
            for item in items:
                results[item.id] = self._analyze_single(domain, topics, item)
        return results
