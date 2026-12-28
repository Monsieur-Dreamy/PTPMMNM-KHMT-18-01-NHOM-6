r"""Xuất và lượng tử hóa Dynamic INT8 cho PhoBERT + Vietnamese Bi-Encoder sang ONNX Runtime (CPU).
Chạy: .\.venv\Scripts\python.exe export_onnx_int8.py
"""

from __future__ import annotations

import os
import time
from pathlib import Path

os.environ["TORCH_FORCE_NO_WEIGHTS_ONLY_LOAD"] = "1"

import torch
from onnxruntime.quantization import QuantType, quantize_dynamic
from transformers import AutoModel, AutoTokenizer

# Cho phép nạp checkpoint legacy pre-PyTorch-1.6 của vinai/phobert-base từ HuggingFace cache tin cậy
_orig_torch_load = torch.load


def _compat_torch_load(*args, **kwargs):
    kwargs["weights_only"] = False
    return _orig_torch_load(*args, **kwargs)


torch.load = _compat_torch_load

ROOT = Path(__file__).resolve().parent
OUT_DIR = ROOT / "onnx_models"
OUT_DIR.mkdir(parents=True, exist_ok=True)

MODELS = [
    ("vinai/phobert-base", "phobert_int8.onnx"),
    ("bkai-foundation-models/vietnamese-bi-encoder", "bi_encoder_int8.onnx"),
]


class _EncoderWrapper(torch.nn.Module):
    """Chỉ xuất last_hidden_state (tensor đầu ra duy nhất) để ONNX graph gọn và tối ưu nhất."""

    def __init__(self, model: torch.nn.Module) -> None:
        super().__init__()
        self.model = model

    def forward(self, input_ids: torch.Tensor, attention_mask: torch.Tensor) -> torch.Tensor:
        return self.model(input_ids=input_ids, attention_mask=attention_mask).last_hidden_state


def export_and_quantize(model_name: str, out_filename: str) -> None:
    final_path = OUT_DIR / out_filename
    fp32_path = OUT_DIR / f"_tmp_{out_filename}"
    t0 = time.perf_counter()

    print(f"\n[1/3] Đang nạp {model_name} (CPU)...")
    tokenizer = AutoTokenizer.from_pretrained(model_name)
    base_model = AutoModel.from_pretrained(model_name)
    base_model.eval()
    wrapper = _EncoderWrapper(base_model)
    wrapper.eval()

    dummy = tokenizer(
        ["Phở nước dùng rất ngon nhưng nhân viên phục vụ hơi chậm"],
        padding="max_length",
        truncation=True,
        max_length=32,
        return_tensors="pt",
    )

    print(f"[2/3] Đang xuất ONNX FP32 tạm: {fp32_path.name}...")
    with torch.inference_mode():
        torch.onnx.export(
            wrapper,
            (dummy["input_ids"], dummy["attention_mask"]),
            str(fp32_path),
            input_names=["input_ids", "attention_mask"],
            output_names=["last_hidden_state"],
            dynamic_axes={
                "input_ids": {0: "batch_size", 1: "seq_len"},
                "attention_mask": {0: "batch_size", 1: "seq_len"},
                "last_hidden_state": {0: "batch_size", 1: "seq_len"},
            },
            opset_version=14,
            do_constant_folding=True,
            dynamo=False,
        )

    print(f"[3/3] Đang lượng tử hóa Dynamic INT8 -> {final_path.name}...")
    quantize_dynamic(
        model_input=str(fp32_path),
        model_output=str(final_path),
        weight_type=QuantType.QInt8,
    )

    # Xóa file FP32 tạm (và external data nếu có) để tiết kiệm ổ cứng
    for p in OUT_DIR.glob(f"_tmp_{out_filename}*"):
        try:
            os.remove(p)
        except OSError:
            pass

    size_mb = final_path.stat().st_size / (1024 * 1024)
    elapsed = time.perf_counter() - t0
    print(f"[OK] Hoàn tất {final_path.name}: {size_mb:.1f} MB ({elapsed:.1f}s)")


def main() -> None:
    for model_name, out_file in MODELS:
        export_and_quantize(model_name, out_file)
    print("\nTất cả mô hình ONNX INT8 đã sẵn sàng tại:", OUT_DIR)


if __name__ == "__main__":
    main()
