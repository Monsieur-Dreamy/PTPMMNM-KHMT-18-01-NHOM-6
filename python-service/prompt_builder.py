"""Xây dựng prompt động theo ngành hàng và danh sách chủ đề cho các mô hình ngôn ngữ."""

from __future__ import annotations

import json
from typing import Sequence

from schemas import TopicIn

PROMPT_VERSION = "v1"

REPAIR_PROMPT = (
    "Phản hồi trước không phải JSON hợp lệ. Hãy sửa lại và CHỈ trả về đúng một đối tượng JSON "
    'theo định dạng {"labels": [{"topic": "...", "sentiment": "Positive|Negative|Neutral", '
    '"evidence": "..."}]}, không thêm markdown hay lời giải thích.'
)


def _format_topic_lines(topics: Sequence[TopicIn]) -> str:
    lines: list[str] = []
    for topic in topics:
        desc = topic.description if topic.description else topic.name
        lines.append(f"- {topic.name}: {desc}")
    return "\n".join(lines)


def build_system_prompt(domain: str, topics: Sequence[TopicIn], batch_mode: bool = False) -> str:
    """Sinh system prompt tiếng Việt kèm danh sách chủ đề hợp lệ và luật R1-R4."""
    topic_block = _format_topic_lines(topics)
    if batch_mode:
        output_spec = (
            "7. Đầu vào là một mảng JSON các câu nhận xét có dạng [{\"id\": <id>, \"text\": \"...\"}]. "
            "Chỉ trả về MỘT mảng JSON hợp lệ có cùng số phần tử, mỗi `id` xuất hiện đúng một lần.\n\n"
            "ĐỊNH DẠNG ĐẦU RA:\n"
            "[{\"id\": <id>, \"labels\": [{\"topic\": \"<tên chủ đề>\", "
            "\"sentiment\": \"Positive|Negative|Neutral\", \"evidence\": \"<trích nguyên văn>\"}]}]"
        )
    else:
        output_spec = (
            "7. Chỉ trả về MỘT đối tượng JSON hợp lệ, không giải thích, không markdown.\n\n"
            "ĐỊNH DẠNG ĐẦU RA:\n"
            "{\"labels\": [{\"topic\": \"<tên chủ đề>\", "
            "\"sentiment\": \"Positive|Negative|Neutral\", \"evidence\": \"<trích nguyên văn>\"}]}"
        )

    return (
        f"Bạn là hệ thống phân tích cảm xúc theo khía cạnh (ABSA) cho nhận xét tiếng Việt của "
        f"khách hàng về ngành hàng \"{domain}\".\n\n"
        f"DANH SÁCH CHỦ ĐỀ HỢP LỆ (chỉ được dùng đúng các tên sau):\n"
        f"{topic_block}\n\n"
        "QUY TẮC:\n"
        "1. Chỉ gán chủ đề có trong danh sách trên, viết đúng nguyên văn tên chủ đề. Không tự tạo chủ đề mới.\n"
        "2. sentiment chỉ nhận một trong: \"Positive\", \"Negative\", \"Neutral\".\n"
        "3. Nếu cùng một chủ đề có cả ý khen và ý chê, tạo HAI nhãn riêng (một Positive, một Negative). "
        "Tuyệt đối không gộp thành Neutral.\n"
        "4. Chỉ dùng Neutral cho nhận xét trung lập thật sự (ví dụ: \"bình thường\", \"tạm ổn\"). "
        "Lỗi nghiêm trọng (hỏng, sập nguồn, ôi thiu, mùi thum thủm...) luôn là Negative.\n"
        "5. evidence phải là cụm từ trích NGUYÊN VĂN, liên tục từ câu nhận xét (không diễn giải, "
        "không thêm bớt chữ), ngắn nhất mà vẫn đủ ý.\n"
        "6. Nếu câu không nói về chủ đề nào trong danh sách, trả về {\"labels\": []}.\n"
        f"{output_spec}\n\n"
        "VÍ DỤ MINH HỌA (bộ chủ đề minh họa \"Hiệu năng\", \"Pin\", \"Hương vị\" — chỉ để hiểu cách làm, "
        "KHÔNG dùng nếu không có trong danh sách hợp lệ):\n"
        "Nhận xét: \"Máy chạy nhanh nhưng pin yếu\"\n"
        "{\"labels\": [{\"topic\": \"Hiệu năng\", \"sentiment\": \"Positive\", \"evidence\": \"Máy chạy nhanh\"}, "
        "{\"topic\": \"Pin\", \"sentiment\": \"Negative\", \"evidence\": \"pin yếu\"}]}\n"
        "Nhận xét: \"vị đậm đà nhưng ăn hơi ghê\"\n"
        "{\"labels\": [{\"topic\": \"Hương vị\", \"sentiment\": \"Positive\", \"evidence\": \"vị đậm đà\"}, "
        "{\"topic\": \"Hương vị\", \"sentiment\": \"Negative\", \"evidence\": \"ăn hơi ghê\"}]}\n"
        "Nhận xét: \"pin bình thường, dùng tạm ổn\"\n"
        "{\"labels\": [{\"topic\": \"Pin\", \"sentiment\": \"Neutral\", \"evidence\": \"pin bình thường\"}]}"
    )


def build_messages(domain: str, topics: Sequence[TopicIn], text: str) -> list[dict[str, str]]:
    """Tạo danh sách messages chuẩn chat template cho 1 câu nhận xét."""
    return [
        {"role": "system", "content": build_system_prompt(domain, topics, batch_mode=False)},
        {"role": "user", "content": f'Nhận xét: "{text}"'},
    ]


def build_batch_user_prompt(items: Sequence[tuple[int, str]]) -> str:
    """Tạo nội dung user prompt dạng mảng JSON khi gọi theo lô (Gemini)."""
    payload = [{"id": item_id, "text": item_text} for item_id, item_text in items]
    return "Danh sách nhận xét cần phân tích:\n" + json.dumps(payload, ensure_ascii=False)
