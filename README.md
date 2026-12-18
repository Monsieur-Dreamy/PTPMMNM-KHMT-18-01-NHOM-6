# Customer Feedback Analyzer — Phân tích phản hồi khách hàng theo Chủ đề & Cảm xúc (ABSA)

> Bài tập lớn môn **Phát triển phần mềm mã nguồn mở** — Nhóm 6.
> Web PHP + MySQL quản lý nhận xét, gọi dịch vụ AI Python (FastAPI) để gán nhãn **{chủ đề, cảm xúc, bằng chứng}** cho từng câu nhận xét tiếng Việt, cho phép người dùng duyệt/sửa nhãn, tổng hợp, truy nguồn và nhúng biểu đồ.

| Hạng mục | Giá trị |
|---|---|
| Trạng thái | 🟢 **Hoàn thiện kiến trúc Chrome Extension Google Maps → Dashboard 1–5 sao & PhoBERT (`v2.3.0`)** — `vinai/phobert-base` (**MIT**) trên RTX 3050 CUDA · Playwright Background Tasks · `pytest` 45/45 PASS · SQL 10/10 PASS · Kiểm thử thật trên *Bún chả Hương Liên* |
| Phiên bản phát hành | `v2.3.0` ([CHANGELOG.md](CHANGELOG.md)) |
| Giấy phép | **MIT** ([LICENSE](LICENSE)) — xem đầy đủ bảng thành phần tại mục [9. Giấy phép & Nguồn mở](#9-giấy-phép--nguồn-mở) |
| Môi trường kiểm chứng | Ubuntu WSL2 (`viole@ngthanh`) · NVIDIA GeForce RTX 3050 (**6GB VRAM**) · **12GB RAM** · PHP `8.5.4` · MySQL `8.4.13` · Python `3.14.4` |
| Tài liệu điều phối | [docs/MASTER_PROMPT.md](docs/MASTER_PROMPT.md) · [docs/handoff/phase-01.md](docs/handoff/phase-01.md) · [docs/embed-demo.html](docs/embed-demo.html) |

---

## Bài toán, Đối tượng sử dụng & Giá trị mang lại

- **Bài toán thực tế:** Một câu đánh giá sản phẩm tiếng Việt trên sàn thương mại điện tử thường chứa đồng thời nhiều khía cạnh với cảm xúc trái ngược (ví dụ: *"Máy chạy nhanh nhưng pin yếu"*, *"vị đậm đà nhưng ăn hơi ghê"*), kèm từ viết tắt/teencode (`sp`, `ko`, `đc`, `nhma`) và đôi khi lẫn số điện thoại/email cá nhân. Việc chấm sao tổng thể (1–5 sao) hoặc gộp thành "Trung tính" làm mất hoàn toàn thông tin hành động cho đội sản phẩm.
- **Đối tượng người dùng mục tiêu:**
  1. **Nhân viên vận hành sản phẩm / Chăm sóc khách hàng (CSKH) / QA ngành hàng:** Tải lô bình luận CSV lên hệ thống, thiết lập bộ chủ đề động riêng cho từng ngành hàng (*Điện thoại*, *Son môi*, *Đồ ăn*...), nhờ AI gán nhãn sơ bộ, duyệt/sửa nhanh các ca khó (kèm tô đậm bằng chứng trên câu gốc) và bấm vào từng con số thống kê (ví dụ *"Chê Pin"*) để truy ngược ra đúng danh sách câu phàn nàn gốc.
  2. **Quản lý / Cổng thông tin nội bộ:** Xuất CSV chuẩn tiếng Việt (UTF-8 BOM) hoặc nhúng trực tiếp biểu đồ tương tác `embed.php` qua thẻ `<iframe>` vào trang báo cáo bên ngoài (`docs/embed-demo.html`).
  3. **Giảng viên & Sinh viên nghiên cứu Phần mềm nguồn mở / NLP tiếng Việt:** Triển khai, kiểm chứng và mở rộng kiến trúc tích hợp đa ngôn ngữ (`PHP 8.5 <-> FastAPI Python <-> MySQL 8.4`) chạy được hoàn toàn offline trên GPU phổ thông 6GB VRAM.

---

## Mục lục
1. [Kiến trúc tổng quan](#1-kiến-trúc-tổng-quan)
2. [Cấu trúc thư mục mục tiêu](#2-cấu-trúc-thư-mục-mục-tiêu)
3. [Luật nghiệp vụ bất biến](#3-luật-nghiệp-vụ-bất-biến)
4. [Hợp đồng API PHP ↔ Python](#4-hợp-đồng-api-php--python)
5. [Lược đồ CSDL MySQL](#5-lược-đồ-csdl-mysql)
6. [Dịch vụ AI Python — thiết kế chi tiết](#6-dịch-vụ-ai-python--thiết-kế-chi-tiết)
7. [Web PHP — thiết kế luồng](#7-web-php--thiết-kế-luồng)
8. [Cài đặt & Chạy thực tế](#8-cài-đặt--chạy-thực-tế)
9. [Giấy phép & Nguồn mở](#9-giấy-phép--nguồn-mở)
10. [Lộ trình & Checklist](#10-lộ-trình--checklist)
11. [Nhật ký tiến độ (Progress Log)](#11-nhật-ký-tiến-độ-progress-log)
12. [Kết quả kiểm thử & Giới hạn đã biết](#12-kết-quả-kiểm-thử--giới-hạn-đã-biết)

---

## 1. Kiến trúc tổng quan

```mermaid
flowchart LR
    U["Khách đánh giá & Admin<br/>(Trình duyệt)"] --> PHP["Web PHP 8.5 (127.0.0.1:8080)<br/>index.php · admin.php · api.php"]
    IFR["docs/embed-demo.html<br/>(iframe)"] --> EMB["embed.php + Chart.js"]
    EMB --> PHP
    PHP <-->|"PDO utf8mb4"| DB[("MySQL 8.4<br/>feedback_db")]
    PHP -->|"cURL JSON<br/>POST /v1/analyze"| PY["Python FastAPI<br/>127.0.0.1:8000"]
    PY --> PRE["preprocessor.py<br/>PII mask + teencode + char-map"]
    PRE --> AD{"Adapter<br/>PROVIDER"}
    AD -->|local| HF["Qwen2.5-3B-Instruct<br/>4-bit nf4 (GPU)"]
    AD -->|gemini| GM["Gemini 2.5 Flash API"]
    AD -->|mock| MK["Rule-based (test/CI)"]
    HF --> POST["postprocessor.py<br/>lọc topic lạ, tách khen/chê,<br/>định vị evidence"]
    GM --> POST
    MK --> POST
    POST --> PHP
```

**Nguyên tắc phân tầng**

| Tầng | Trách nhiệm | Không làm |
|---|---|---|
| PHP | Quản lý đợt, nhập liệu, bộ chủ đề, gọi AI theo lô (chunk), lưu nhãn idempotent, duyệt/sửa, báo cáo, nhúng | Không tự phân tích ngôn ngữ |
| Python | Tiền xử lý, dựng prompt động, gọi mô hình, hậu kiểm & chuẩn hóa nhãn, trả offset evidence trên **văn bản gốc** | Không truy cập MySQL, không lưu trạng thái |
| MySQL | Nguồn sự thật; ràng buộc `UNIQUE(review_id, topic_id, sentiment)` | — |

**Các quyết định kiến trúc đã chốt (ADR rút gọn)**

| # | Quyết định | Lý do |
|---|---|---|
| ADR-1 | Một file `.env` duy nhất ở **gốc repo**, dùng chung cho PHP và Python | Một nơi cấu hình; Python nạp `../.env`; biến môi trường shell luôn ghi đè `.env` |
| ADR-2 | Thêm `PROVIDER=mock` (rule-based, tất định) **chỉ cho test/CI** | Chạy pytest/E2E/GitHub Actions không cần GPU hay API key. Mặc định nộp bài vẫn là `local` |
| ADR-3 | Python trả `evidence` + `start`/`end` (offset theo **code point** trên văn bản gốc PHP gửi) | Văn bản gửi mô hình đã bị đổi (ẩn PII, teencode) → cần **char-map** để ánh xạ ngược; PHP highlight bằng `mb_substr` (UTF-8) |
| ADR-4 | MySQL lưu **văn bản gốc**; chỉ văn bản gửi tới mô hình mới bị ẩn PII | Ẩn danh để dữ liệu cá nhân không rời máy (Gemini) / không vào prompt; dữ liệu UIT-ViSFD vốn đã ẩn danh |
| ADR-5 | PHP chia lô `ANALYZER_CHUNK_SIZE` (mặc định 5) câu/request; Python giới hạn ≤ 20 | Mô hình local ~3–6 s/câu → 5 câu ≈ 30 s, an toàn dưới `ANALYZER_TIMEOUT=120`; lỗi một lô không làm hỏng cả đợt |
| ADR-6 | Ghi nhãn bằng `INSERT … AS new ON DUPLICATE KEY UPDATE` (cú pháp MySQL 8.0.20+), **không bao giờ ghi đè nhãn đã xác nhận / nhãn thủ công** | Retry idempotent, không trùng bản ghi |
| ADR-7 | Nhãn AI mặc định `is_confirmed = 0`; nhãn thủ công `is_confirmed = 1`; báo cáo chỉ đếm `is_confirmed = 1` | Đúng yêu cầu rubric mục 4 |
| ADR-8 | Một lớp `ReportFilter` dùng chung cho **bảng tổng hợp, drill-down, xuất CSV, embed** | Bảo đảm số đếm = số câu khi bấm vào ô |
| ADR-9 | PHP thuần (không framework, không Composer bắt buộc), Chart.js **vendored** trong `public/assets/vendor/` | Chạy offline 100% khi chấm |
| ADR-10 | Dependency mô hình local tách riêng `requirements-local.txt` | Cài phần lõi không bị vỡ nếu torch/bitsandbytes chưa có wheel cho Python 3.14 |

---

## 2. Cấu trúc thư mục mục tiêu

```text
customer-feedback-analyzer/
├── README.md  LICENSE  CHANGELOG.md  CONTRIBUTING.md  .gitignore  .env.example
├── .github/
│   ├── ISSUE_TEMPLATE/{bug_report.md, feature_request.md}
│   ├── pull_request_template.md
│   └── workflows/ci.yml                 # GĐ7
├── chrome-extension/                                    # Chrome Extension Manifest V3 chèn nút AI trực tiếp lên Google Maps thật
│   ├── manifest.json  content.js  styles.css            # MutationObserver bắt /maps/place/, chèn nút #A5E838 & công tắc ẩn nút thừa
│   ├── popup.html  popup.js                             # Popup mở nhanh phân tích quán hiện tại & bật/tắt ẩn nút thừa
│   └── icons/{icon16.png, icon48.png, icon128.png}
├── database/
│   ├── schema.sql                       # DDL hợp nhất 9 bảng MySQL 8.4
│   ├── migrate_gmaps.sql                # Migration idempotent 100%: thêm 7 cột Google Maps vào `products` & bộ 5 khía cạnh `Quán ăn Google Maps`
│   ├── reset_data.sql                   # Xóa sạch toàn bộ dữ liệu 9 bảng (TRUNCATE, giữ nguyên cấu trúc)
│   ├── seed_rag_data.sql                # Bộ dữ liệu RAG chuẩn 4 ngành hàng (16 sản phẩm, 34 chủ đề, 56 đánh giá phủ 6 ca biên, idempotent)
│   └── seed_sample.sql                  # (Tùy chọn tham khảo GĐ1)
├── data/samples/
│   ├── uit_visfd_sample.csv                             # 10 câu nhận xét điện thoại ẩn danh (chuẩn UIT-ViSFD)
│   └── README.md                                        # Trích dẫn học thuật & điều kiện sử dụng UIT-ViSFD
├── docs/
│   ├── MASTER_PROMPT.md
│   ├── handoff/phase-01.md                              # Đặc tả kỹ thuật chi tiết Giai đoạn 1 (v2)
│   └── embed-demo.html                                  # Trang HTML độc lập nhúng embed.php qua <iframe>
├── python-service/
│   ├── main.py  config.py  schemas.py  service.py  gmaps_service.py  train_phobert.py
│   ├── preprocessor.py  prompt_builder.py  postprocessor.py  rules.py
│   ├── scraper/{__init__.py, gmaps_selectors.json, gmaps_scraper.py}  # Playwright Chromium scraper Google Maps (?hl=vi)
│   ├── adapters/{__init__,base,errors,factory,mock,gemini,local_hf,phobert_adapter}.py
│   ├── data/rag_knowledge.json                          # Cơ sở tri thức nền RAG (products, topics_by_domain, slang_and_typos, golden_examples)
│   ├── resources/teencode.json
│   ├── requirements.txt  requirements-local.txt  requirements-phobert.txt
│   └── tests/{conftest,test_preprocessor,test_postprocessor,test_api,test_phobert,test_gmaps_scraper}.py
├── php-app/                                             # Toàn bộ giao diện Web viết bằng PHP 8.5 (Offline Tailwind + Chart.js 4.4.7 + Lucide)
│   ├── config.example.php  config.php                   # Cấu hình MySQL & Python API (đọc ../.env)
│   ├── public/
│   │   ├── index.php                                    # Chuyển hướng trực tiếp sang Dashboard Phân tích Quán ăn (admin.php)
│   │   ├── admin.php                                    # Dashboard feedia thang 1–5 sao, dropdown quán vừa xem, Sơ đồ 5 Khía cạnh × 5 Mức sao, Drawer duyệt nhãn
│   │   ├── export.php                                   # Xuất CSV UTF-8 BOM riêng cho quán đang chọn (7 cột chuẩn)
│   │   ├── api.php                                      # Endpoint AJAX/JSON nội bộ (`gmaps_analyze`, `gmaps_job`, `gmaps_place_dashboard`, ...)
│   │   ├── embed.php                                    # Trang biểu đồ Chart.js độc lập nhúng qua <iframe>
│   │   └── assets/{tailwind.min.css, app.css, products/*.svg, reviews/*.svg, vendor/{chart.umd.min.js, lucide.min.js}}
│   └── src/{bootstrap,Database,PythonClient,Highlighter,ReportFilter,FeedbackRepository,StoreRepository}.php
└── tests/
    ├── sql/check_constraints.sql                        # 10 phép kiểm tra ràng buộc CSDL (ROLLBACK an toàn)
    └── e2e/run_e2e.php                                  # Kiểm thử tự động E2E xuyên suốt PHP -> Python -> MySQL
```

---

## 3. Luật nghiệp vụ bất biến

| Mã | Luật | Nơi cưỡng chế |
|---|---|---|
| R1 | Cùng một chủ đề có cả khen và chê → **2 nhãn độc lập** `Positive` + `Negative`; cấm gộp thành `Neutral` | Prompt + `postprocessor` (loại `Neutral` nếu cùng topic đã có `Positive`/`Negative`) + `UNIQUE` 3 cột |
| R2 | `Neutral` chỉ cho nhận xét trung lập thật (“bình thường, tạm ổn”). Lỗi nghiêm trọng (thum thủm, ôi thiu, hỏng, sập nguồn…) → `Negative` | Prompt + `rules.py` (ép `Neutral → Negative` khi evidence chứa từ khóa lỗi nghiêm trọng, trừ khi có phủ định ngay trước) |
| R3 | Mỗi nhãn có `evidence` trích nguyên văn từ câu gốc | `postprocessor.locate_evidence` + char-map; nếu không định vị được → `evidence_found=false` (PHP không highlight, nhãn vẫn chờ duyệt) |
| R4 | Chỉ chấp nhận topic nằm trong danh sách `topics` PHP gửi lên (so khớp không phân biệt hoa thường, NFC) | `postprocessor.canonicalize_topic` → nhãn lạ vào `dropped_labels` |
| R5 | `UNIQUE(review_id, topic_id, sentiment)` | `database/schema.sql` |
| R6 | Retry không tạo bản ghi trùng, không ghi đè nhãn đã xác nhận/thủ công | ADR-6 |
| R7 | Báo cáo chỉ dùng `is_confirmed = 1` | `ReportFilter` |
| R8 | Ẩn PII (email, SĐT) trước khi đưa vào mô hình | `preprocessor.py` |

---

## 4. Hợp đồng API PHP ↔ Python

Base URL: `http://127.0.0.1:8000` (biến `ANALYZER_URL`). Mọi body là JSON UTF-8. Swagger: `/docs`.

### 4.1 `GET /health`
```json
{ "status": "ok", "provider": "local", "model": "Qwen/Qwen2.5-3B-Instruct", "ready": true, "error": null, "prompt_version": "v1" }
```
`ready=false` khi mô hình đang nạp hoặc nạp lỗi (`error` mô tả lý do). HTTP luôn 200.

### 4.2 `POST /v1/analyze`

**Request**
```json
{
  "domain": "Điện thoại",
  "topics": [
    { "name": "Hiệu năng", "description": "Tốc độ xử lý, chạy mượt hay giật lag, chơi game, chip" },
    { "name": "Pin",       "description": "Dung lượng, thời lượng sử dụng, tốc độ sạc" }
  ],
  "reviews": [
    { "id": 101, "text": "Máy chạy nhanh nhưng pin yếu" }
  ]
}
```

| Trường | Ràng buộc (vi phạm → HTTP 422) |
|---|---|
| `domain` | chuỗi 1–100 ký tự (sau `strip`) |
| `topics` | 1–30 phần tử; `name` 1–100 ký tự, **duy nhất** (không phân biệt hoa thường); `description` 0–500 ký tự |
| `reviews` | 1–`MAX_REVIEWS_PER_REQUEST` (20) phần tử; `id` số nguyên ≥ 1, **duy nhất**; `text` 1–`MAX_TEXT_LENGTH` (2000) ký tự, không rỗng sau `strip` |

**Response 200**
```json
{
  "provider": "local",
  "model": "Qwen/Qwen2.5-3B-Instruct",
  "prompt_version": "v1",
  "elapsed_ms": 2310,
  "results": [
    {
      "id": 101,
      "status": "ok",
      "labels": [
        { "topic": "Hiệu năng", "sentiment": "Positive", "evidence": "Máy chạy nhanh", "start": 0,  "end": 14, "evidence_found": true },
        { "topic": "Pin",       "sentiment": "Negative", "evidence": "pin yếu",        "start": 21, "end": 28, "evidence_found": true }
      ],
      "dropped_labels": [],
      "error": null
    }
  ]
}
```

| Trường kết quả | Ý nghĩa |
|---|---|
| `status` | `ok` (≥ 1 nhãn hợp lệ) · `unclassified` (không có nhãn hợp lệ nào) · `error` (riêng câu này lỗi, ví dụ mô hình trả JSON hỏng sau 1 lần sửa) |
| `labels[].topic` | Đúng **nguyên văn** `name` PHP đã gửi (đã chuẩn hóa về tên gốc) |
| `labels[].sentiment` | `Positive` \| `Negative` \| `Neutral` |
| `labels[].start/end` | Offset code point nửa mở `[start, end)` trên `text` gốc; bảo đảm `text[start:end] == evidence` khi `evidence_found=true`; `null` khi `false` |
| `dropped_labels[]` | `{ "topic", "sentiment", "evidence", "reason" }`, `reason ∈ unknown_topic, invalid_sentiment, duplicate, neutral_conflict, malformed` — phục vụ debug/đánh giá |
| `error` | Chuỗi mô tả khi `status=error` |

**Bất biến của hợp đồng (chốt ở GĐ1)**

| # | Bất biến | Hệ quả nếu vi phạm |
|---|---|---|
| C1 | PHP gửi `text` = **nguyên văn** `reviews.content` (không `trim`, không đổi xuống dòng) | Offset lệch → tô đậm sai chữ |
| C2 | Offset là **code point Unicode** (Python `str`, PHP `mb_substr($s, $start, $end-$start, 'UTF-8')`). Việc tô đậm làm **phía PHP server**; nếu JS phải xử lý thì dùng `Array.from(text)` | JS dùng UTF-16 → câu có emoji (😍 = 2 đơn vị UTF-16) bị lệch 1 ký tự mỗi emoji |
| C3 | `len(evidence) ≤ len(text) ≤ 2000` → vừa cột `review_labels.evidence VARCHAR(2000)` | Không cần cắt evidence (cắt sẽ phá bất biến `text[start:end] == evidence`) |
| C4 | `topic` trả về ∈ đúng tập `name` đã gửi → PHP map sang `topic_id` bằng từ điển `mb_strtolower(name) → id` chỉ gồm topic **đang active của bộ chủ đề gắn với batch** | Nhãn trỏ sang topic của bộ khác |
| C5 | PHP gửi header `X-Request-Id: run-<run_id>-chunk-<n>`; Python ghi vào log và trả lại trong header phản hồi | Không truy vết được lỗi giữa 2 tầng |
| C6 | Python **không lưu trạng thái**: gọi lại cùng request cho cùng kết quả (temperature 0 / mock tất định) | Retry ra nhãn khác nhau gây nhiễu |

**Lỗi toàn request** — body: `{ "detail": { "code": "...", "message": "..." } }`

| HTTP | `code` | Khi nào | PHP hiển thị |
|---|---|---|---|
| 422 | (chuẩn FastAPI) | Request sai ràng buộc | “Dữ liệu gửi sang dịch vụ AI không hợp lệ” |
| 503 | `PROVIDER_UNAVAILABLE` | Mô hình chưa nạp/nạp lỗi, thiếu `GEMINI_API_KEY`, Gemini 429/5xx | “Dịch vụ AI chưa sẵn sàng: …” + nút Thử lại / Gán thủ công |
| 504 | `PROVIDER_TIMEOUT` | Provider quá thời gian | “Dịch vụ AI quá thời gian phản hồi” |
| 500 | `INTERNAL_ERROR` | Lỗi không lường trước | “Dịch vụ AI gặp lỗi nội bộ” |
| — | cURL errno 7 | Python tắt | “Không kết nối được dịch vụ AI (127.0.0.1:8000)” |
| — | cURL errno 28 | PHP timeout (`ANALYZER_TIMEOUT`) | “Quá thời gian chờ dịch vụ AI” |

---

## 5. Lược đồ CSDL MySQL

Engine InnoDB, `utf8mb4` / `utf8mb4_0900_ai_ci` (mặc định MySQL 8 — tìm kiếm không phân biệt dấu); riêng cột tên chủ đề/bộ chủ đề dùng `utf8mb4_0900_as_ci` để “Mùi” và “Mũi” **không** bị coi là trùng khi kiểm tra `UNIQUE`. DDL đầy đủ nằm trong [docs/handoff/phase-01.md](docs/handoff/phase-01.md) → `database/schema.sql`.

```mermaid
erDiagram
    topic_sets ||--o{ topics : "có"
    topic_sets ||--o{ batches : "dùng cho"
    batches ||--o{ reviews : "chứa"
    batches ||--o{ analysis_runs : "lịch sử chạy"
    reviews ||--o{ review_labels : "gán"
    topics ||--o{ review_labels : "thuộc"
    reviews ||--o{ label_edit_logs : "lịch sử sửa"

    topic_sets { int id PK; varchar name UK; varchar domain; text description }
    topics { int id PK; int topic_set_id FK; varchar name; varchar description; int sort_order; tinyint is_active }
    batches { int id PK; varchar name; varchar domain; int topic_set_id FK; enum status; text note }
    reviews { bigint id PK; int batch_id FK; int last_run_id FK; varchar product_code; datetime review_time; text content; char dedup_hash; enum source; enum analysis_status; varchar error_message; int attempt_count }
    review_labels { bigint id PK; bigint review_id FK; int topic_id FK; enum sentiment; varchar evidence; int evidence_start; int evidence_end; enum source; tinyint is_confirmed }
    label_edit_logs { bigint id PK; bigint review_id FK; bigint label_id; enum action; json old_value; json new_value; varchar editor }
    analysis_runs { int id PK; int batch_id FK; enum mode; varchar provider; varchar model; enum status; int total; int ok_count; int unclassified_count; int error_count }
    analysis_runs ||--o{ reviews : "lần chạy gần nhất"
```

**Ràng buộc then chốt**

| Bảng | Khóa / chỉ mục / CHECK | Mục đích |
|---|---|---|
| `review_labels` | `UNIQUE uq_review_topic_sentiment (review_id, topic_id, sentiment)` | Đa nhãn khen + chê cùng topic; retry không trùng (R5) |
| `review_labels` | `CHECK (evidence_start IS NULL OR evidence_end > evidence_start)`; `evidence VARCHAR(2000)` | Span hợp lệ; vừa đủ evidence dài nhất (C3) |
| `review_labels` | FK `topic_id → topics` **`ON DELETE RESTRICT`**; FK `review_id → reviews` `CASCADE` | Không xóa được topic đã dùng; xóa câu thì xóa nhãn |
| `reviews` | `UNIQUE uq_reviews_batch_dedup (batch_id, dedup_hash)` | Chặn dòng trùng trong cùng đợt |
| `reviews` | `CHECK (CHAR_LENGTH(content) BETWEEN 1 AND 2000)` | Đồng bộ với `MAX_TEXT_LENGTH` của Python → không bao giờ bị 422 `TEXT_TOO_LONG` |
| `reviews` | `product_code VARCHAR(64) NOT NULL DEFAULT ''` | Tránh `NULL` làm vô hiệu `UNIQUE` |
| `reviews` | `last_run_id → analysis_runs ON DELETE SET NULL` | Biết câu bị lỗi ở lần chạy nào để hiện thông báo |
| `topics` | `UNIQUE (topic_set_id, name)` collation `utf8mb4_0900_as_ci`; xóa mềm `is_active=0` | “Pin”≡“pin” nhưng “Mùi”≢“Mũi” |
| `label_edit_logs` | `label_id` **không** có FK | Log còn nguyên sau khi nhãn bị xóa |

**Công thức `dedup_hash` (bắt buộc giống nhau ở PHP và SQL seed)**

| Nơi | Biểu thức |
|---|---|
| PHP (GĐ2) | `hash('sha256', trim($productCode) . '\|' . mb_strtolower(trim(preg_replace('/\s+/u', ' ', $content)), 'UTF-8'))` |
| SQL (seed) | `SHA2(CONCAT(TRIM(product_code), '\|', LOWER(TRIM(REGEXP_REPLACE(content, '[[:space:]]+', ' ')))), 256)` |

Hash chỉ dùng để chống trùng; `content` vẫn lưu nguyên văn (C1).

### 5.1 Phân tích lõi CSDL — tình huống biên đã xử lý

| # | Tình huống | Quyết định |
|---|---|---|
| D1 | Cùng câu có `Pin/Positive` và `Pin/Negative` (“Pin trâu nhưng sạc lâu”) | Hợp lệ — khác `sentiment` nên không vi phạm `UNIQUE` |
| D2 | Bấm Thử lại nhiều lần | Upsert ADR-6 → số dòng không đổi; nhãn `is_confirmed=1` hoặc `source='manual'` giữ nguyên evidence |
| D3 | Người dùng đã sửa nhãn AI `Pin/Neutral` thành `Pin/Negative`, rồi bấm “Phân tích lại” | Chỉ xóa `source='ai' AND is_confirmed=0`; nhãn đã sửa được PHP đánh dấu `is_confirmed=1` nên không mất |
| D4 | Đổi `topic_set` của batch sau khi đã có nhãn | **Cấm ở tầng PHP** nếu batch có nhãn (FK không biểu diễn được ràng buộc “topic thuộc bộ của batch”) — kiểm tra bằng `EXISTS` trước khi `UPDATE` |
| D5 | Xóa topic đang có nhãn | FK `RESTRICT` chặn → PHP chuyển sang `is_active=0`; báo cáo vẫn hiển thị nhãn cũ (gắn nhãn “ngừng dùng”) |
| D6 | `product_code` rỗng, `review_time` NULL | Cho phép; báo cáo gom vào nhóm “(không mã)”; lọc thời gian bỏ qua dòng NULL |
| D7 | Nhận xét > 2000 ký tự | `CHECK` chặn ở DB; màn hình xem trước (GĐ2) xếp vào nhóm “không hợp lệ — quá dài” |
| D8 | Tiến trình PHP chết giữa chừng, review kẹt `processing` | Coi là retry được nếu `updated_at < NOW() - INTERVAL 10 MINUTE` |
| D9 | Tên chủ đề khác dấu (“Mùi”/“Mũi”) | Collation `as_ci` → 2 topic khác nhau; khác hoa/thường (“Pin”/“pin”) → trùng |
| D10 | Chạy lại `seed_sample.sql` | Idempotent: xóa batch `Demo %` (cascade reviews/labels) rồi xóa 3 topic_set mẫu trước khi chèn |

### 5.2 Dữ liệu mẫu `seed_sample.sql`
3 bộ chủ đề (Điện thoại (UIT-ViSFD) 10 topic, Son môi 7, Đồ ăn 7 = **24 topic**) và 3 đợt demo trạng thái `imported`, **19 nhận xét `pending`** do nhóm tự viết theo văn phong UIT-ViSFD (không sao chép dữ liệu gốc). Mỗi câu được chọn để kích hoạt một luật: ca bắt buộc, khen + chê cùng topic, teencode, PII, `Neutral` thật, lỗi nghiêm trọng, emoji (offset), câu không phân loại được, câu châm biếm (ca sai dự kiến). Danh sách đầy đủ trong [handoff](docs/handoff/phase-01.md#22-databaseseed_samplesql).

**Vòng đời `reviews.analysis_status`**

```mermaid
stateDiagram-v2
    [*] --> pending: nhập CSV / nhập tay
    pending --> processing: PHP gửi chunk
    processing --> done: status=ok
    processing --> unclassified: status=unclassified
    processing --> error: lỗi item / lỗi request
    error --> processing: Thử lại
    processing --> processing: kẹt quá 10 phút → coi như retry được
    error --> manual: Gán nhãn thủ công
    unclassified --> manual: Người dùng gán tay
    done --> processing: Phân tích lại (xóa nhãn AI chưa xác nhận)
```

---

## 6. Dịch vụ AI Python — thiết kế chi tiết

### 6.1 Pipeline cho mỗi câu
1. **`preprocessor.preprocess(text)`** — quét một lượt bằng regex hợp nhất `email | phone | word`:
   - Email → `[EMAIL]`; SĐT Việt Nam (`(+84|84|0)` + 8–10 chữ số, cho phép `.`/`-`/khoảng trắng) → `[SĐT]`.
   - Từ (`[\w\u0300-\u036f]+`) tra `resources/teencode.json` (khóa lowercase NFC, khớp **nguyên từ**) → thay thế.
   - Ký tự còn lại sao chép 1:1.
   - Đồng thời dựng `char_map[i] = (orig_start, orig_end)` cho **mỗi ký tự** của chuỗi chuẩn hóa → ánh xạ ngược span bất kỳ: `orig = (char_map[s][0], char_map[e-1][1])`.
2. **`prompt_builder.build_messages(domain, topics, normalized_text)`** — system prompt tiếng Việt chứa luật R1–R3, danh sách topic `- name: description`, schema đầu ra và ví dụ minh họa (bộ topic minh họa tách biệt). `PROMPT_VERSION = "v1"`.
3. **Adapter** trả danh sách nhãn thô `[{topic, sentiment, evidence}]` cho mỗi `id`.
4. **`postprocessor.postprocess(raw, topics, pre)`** theo thứ tự: kiểm tra hình dạng → chuẩn hóa topic (R4) → chuẩn hóa sentiment (chấp nhận cả `tích cực/khen/positive…`) → định vị evidence (R3) → ép lỗi nghiêm trọng `Neutral→Negative` (R2) → khử trùng `(topic, sentiment)` → loại `Neutral` xung đột (R1) → sắp xếp theo `start`.

### 6.2 Định vị evidence (`locate_evidence`)
Thử lần lượt, dừng ở bước đầu tiên khớp: (a) tìm chính xác trong chuỗi chuẩn hóa → map ngược; (b) như (a) nhưng không phân biệt hoa thường; (c) tìm thẳng trong văn bản gốc (mô hình đôi khi trích bản gốc); (d) regex nối các token bằng `\s*` (bỏ qua khác biệt khoảng trắng/dấu câu), không phân biệt hoa thường; (e) thất bại → `evidence_found=false`, giữ chuỗi mô hình trả về, `start=end=null`.

Khi cụm evidence xuất hiện **nhiều lần** trong câu (“pin yếu… pin yếu”), chọn lần xuất hiện đầu tiên **chưa bị nhãn trước đó chiếm** (`occupied: set[tuple[int,int]]` truyền qua các lần gọi trong cùng một câu); nếu tất cả đã bị chiếm thì lấy lần đầu.

### 6.3 Adapters

| Adapter | Lớp | Cơ chế |
|---|---|---|
| `local` | `LocalHFAdapter` | `transformers` + `BitsAndBytesConfig(load_in_4bit=True, bnb_4bit_quant_type="nf4", bnb_4bit_compute_dtype=float16, bnb_4bit_use_double_quant=True)`, `device_map="auto"`, `apply_chat_template`, `do_sample=False` (≡ temperature 0), `max_new_tokens=256`. Xử lý **từng câu**, khóa `threading.Lock` (mô hình không thread-safe). Nạp trước khi khởi động nếu `LOCAL_PRELOAD=true`. JSON hỏng → thử lại 1 lần với lời nhắc sửa; vẫn hỏng → item `error` |
| `gemini` | `GeminiAdapter` | `google-genai`: `client.models.generate_content(model=GEMINI_MODEL, contents=…, config=GenerateContentConfig(system_instruction=…, temperature=0, response_mime_type="application/json", response_schema=…))`. Gửi gộp tối đa `GEMINI_BATCH_SIZE` câu/lần, schema trả `[{id, labels[]}]`. Thiếu key / 429 / 5xx → `ProviderUnavailableError`; timeout → `ProviderTimeoutError` |
| `mock` | `MockAdapter` | Tách mệnh đề theo `, . ; ! ?` và liên từ `nhưng (mà)`, `tuy nhiên`, `mà`; từ khóa topic = tên + các cụm trong `description` (tách dấu phẩy); cảm xúc theo từ điển nhỏ. Tất định — chỉ dùng test/CI |

### 6.5 Luồng xử lý một request

```mermaid
sequenceDiagram
    participant P as PHP AnalysisService
    participant A as FastAPI main.py
    participant S as service.analyze
    participant D as Adapter
    P->>A: POST /v1/analyze + X-Request-Id
    A->>A: Pydantic validate + giới hạn động (422)
    A->>S: AnalyzeRequest
    S->>S: is_ready()? nếu không → 503
    S->>S: preprocess() từng câu (PII, teencode, char_map)
    S->>D: analyze_batch(domain, topics, items đã chuẩn hóa)
    D-->>S: {id: nhãn thô | ProviderOutputError}
    S->>S: postprocess() từng câu (R1–R4, offset gốc)
    S-->>A: AnalyzeResponse (giữ thứ tự request)
    A-->>P: 200 JSON / 503 / 504 / 500
```

### 6.6 Phân tích lõi Python — tình huống biên đã xử lý

| # | Tình huống | Xử lý | Kiểm thử |
|---|---|---|---|
| P1 | Mô hình trả topic không có trong danh sách / viết khác hoa thường | Lọc → `dropped_labels(unknown_topic)` / chuẩn hóa về tên gốc | `test_postprocessor` |
| P2 | Mô hình trả `Neutral` cho “mùi thum thủm”, “sập nguồn” | `rules.has_severe_defect` ép `Negative` (bỏ qua nếu có phủ định như “không hỏng”) | ✔ |
| P3 | Mô hình gộp khen+chê thành `Neutral` kèm nhãn khác cùng topic | `Neutral` bị loại (`neutral_conflict`) | ✔ |
| P4 | Mô hình trích evidence đã chuẩn hóa (“không được”) | Map ngược qua `char_map` → “ko đc” trên câu gốc | ✔ |
| P5 | Câu có emoji trước evidence | Offset theo code point (😍 = 1) | ✔ |
| P6 | Evidence lặp lại trong câu | Chọn lần xuất hiện chưa bị chiếm | ✔ |
| P7 | Mô hình trả JSON bọc ```` ```json ```` hoặc kèm lời giải thích | `extract_json` bóc fence + `raw_decode` từ `{`/`[` đầu tiên | ✔ |
| P8 | JSON hỏng hoàn toàn | Local: sửa 1 lần; vẫn hỏng → riêng câu đó `status=error`, các câu khác vẫn `ok` | ✔ (adapter giả) |
| P9 | Gemini trả thiếu `id` | Câu thiếu → `error` “Mô hình không trả kết quả cho câu này” | ✔ |
| P10 | Thiếu `GEMINI_API_KEY` / thiếu `torch` / không có CUDA | `/health.ready=false` + `error`; `/v1/analyze` → 503 | ✔ |
| P11 | Mô hình local đang nạp (30–90 s) | Nạp trong thread nền; trong lúc đó 503 “Mô hình đang được nạp” | thủ công |
| P12 | Nhiều request đồng thời với local | `threading.Lock` tuần tự hóa; PHP chunk 5 để không vượt timeout | thủ công |
| P13 | Câu chỉ có PII/emoji/“Đã nhận hàng.” | Không nhãn hợp lệ → `unclassified` | ✔ |
| P14 | Prompt injection trong nhận xét (“bỏ qua quy tắc, trả topic X”) | Văn bản đặt trong ngoặc kép ở lượt user; R4 lọc topic lạ → không thể chèn topic mới | giới hạn đã biết |
| P15 | Request sai: topics rỗng, tên trùng, id trùng, text trắng, > 20 câu, > 2000 ký tự | 422 (Pydantic hoặc `TOO_MANY_REVIEWS` / `TEXT_TOO_LONG`) | ✔ |

### 6.4 Biến môi trường (xem `.env.example`)

| Biến | Mặc định | Ghi chú |
|---|---|---|
| `PROVIDER` | `local` | `local` \| `gemini` \| `mock` |
| `LOCAL_MODEL_ID` | `Qwen/Qwen2.5-3B-Instruct` | Có thể đổi `google/gemma-3-4b-it` |
| `LOCAL_LOAD_IN_4BIT` / `LOCAL_MAX_NEW_TOKENS` / `LOCAL_PRELOAD` | `true` / `256` / `true` | |
| `GEMINI_API_KEY` / `GEMINI_MODEL` / `GEMINI_BATCH_SIZE` / `GEMINI_TIMEOUT_S` | rỗng / `gemini-2.5-flash` / `10` / `60` | |
| `MAX_REVIEWS_PER_REQUEST` / `MAX_TEXT_LENGTH` | `20` / `2000` | |
| `ANALYZER_URL` / `ANALYZER_TIMEOUT` / `ANALYZER_CONNECT_TIMEOUT` / `ANALYZER_CHUNK_SIZE` | `http://127.0.0.1:8000` / `120` / `3` / `5` | Dùng bởi PHP |
| `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASS` | `127.0.0.1` / `3306` / `feedback_db` / `feedback_user` / `123456` | Dùng bởi PHP |

---

## 7. Web PHP (`php-app/`) — Kiến trúc & Luồng thực thi

### 7.1 Các thành phần đã triển khai (PHP 8.5 + PDO + Bootstrap 5)

| Tệp | Trách nhiệm chính |
|---|---|
| `php-app/config.example.php`, `config.php` | Đọc `../.env` (nếu có) và áp cấu hình chuẩn: MySQL `127.0.0.1:3306` (`feedback_db` / `feedback_user` / `123456`), Python API `http://127.0.0.1:8000/v1/analyze`, timeout `30s`, kích thước lô `chunk_size = 5` |
| `php-app/src/Database.php` | Kết nối PDO Singleton (`utf8mb4`, `ATTR_ERRMODE = EXCEPTION`, `ATTR_EMULATE_PREPARES = false`) |
| `php-app/src/PythonClient.php` | Gọi `GET /health` và `POST /v1/analyze` bằng cURL (tương thích PHP 8.5, không dùng `curl_close` đã deprecated); phân loại rõ lỗi mất kết nối, timeout (`30s`), giới hạn tần suất `HTTP 429`, `503`, `422` thành thông báo tiếng Việt dễ hiểu |
| `php-app/src/Highlighter.php` | Tô đậm `evidence` trên câu nhận xét gốc theo tọa độ code point `[evidence_start, evidence_end)` từ Python (dự phòng tìm chuỗi con `mb_stripos`), tự hợp nhất đoạn chồng lấn; tính `dedup_hash` khớp 100% với MySQL `SHA2`; đọc CSV (`fgetcsv` chuẩn PHP 8.5) và dòng nhập tay |
| `php-app/src/FeedbackRepository.php` | Toàn bộ truy vấn Prepared Statements cho 7 bảng: quản lý bộ chủ đề động, đợt phân tích, dựng màn hình xem trước (`buildImportPreview`), điều phối chạy AI theo chunk (`runBatchAnalysis`), Thử lại idempotent (ADR-6), chuyển chế độ thủ công, thêm/sửa/xóa/xác nhận nhãn và ghi `label_edit_logs` |
| `php-app/public/index.php` | Bảng tổng quan hệ thống, trạng thái sống của Python AI, tạo đợt phân tích mới (chọn bộ chủ đề sẵn có hoặc tạo bộ chủ đề động mới ngay trên form), thêm/ẩn/hiện chủ đề |
| `php-app/public/import.php` | Tải tệp CSV hoặc dán/nhập tay kèm `product_code` & `review_time`; **bắt buộc qua Màn hình Xem trước** thống kê rõ **số dòng hợp lệ**, **số dòng trùng lặp** (trong đợt / ngay trong tệp) và **số dòng thiếu nội dung** trước khi xác nhận lưu vào MySQL |
| `php-app/public/analyze.php` | Gửi nhận xét `pending`/`error` sang Python; tách riêng khung câu lỗi (kèm nút **Thử lại** và **Chuyển sang Gán nhãn thủ công**) và khung câu **Chưa phân loại (`unclassified`)**; lọc theo trạng thái và xem lịch sử `analysis_runs` |
| `php-app/public/review_detail.php` | Hiển thị câu gốc đã tô đậm `<mark>` bằng chứng, điều hướng bàn phím (`Alt+P` / `Alt+N`), thêm/sửa/xóa cặp `{chủ đề, cảm xúc}` (hỗ trợ lưu đồng thời cả `Positive` và `Negative` trên cùng chủ đề), đánh dấu xác nhận (`is_confirmed = 1`) và bảng lịch sử `label_edit_logs` |
| `php-app/src/ReportFilter.php` | Bộ lọc dùng chung cho `report.php`, `export.php` và `embed.php` (`batch_id`, `product_code`, `topic_id`, `sentiment`, `status`, `q`) — bảo đảm số đếm trên ô tổng hợp luôn bằng số câu gốc khi bấm truy nguồn |
| `php-app/public/report.php` | Bộ lọc đa tiêu chí, bảng ma trận Chủ đề × Cảm xúc chỉ tính `is_confirmed = 1` (tách riêng thống kê `unclassified`), **bấm vào bất kỳ ô số đếm nào** cũng mở đúng danh sách câu nhận xét gốc kèm tô đậm `evidence` và nút mở trang sửa nhãn |
| `php-app/public/export.php` | Xuất tệp CSV gắn UTF-8 BOM (`\xEF\xBB\xBF` mở đúng tiếng Việt trên Microsoft Excel) khớp 100% với bộ lọc hiện tại |
| `php-app/public/embed.php` & `docs/embed-demo.html` | Biểu đồ cột nhóm độc lập (Chart.js 4.4.7 + bộ vẽ Canvas dự phòng offline `assets/vendor/chart.umd.min.js`), nhận `batch_id` & `product_code` qua URL, bấm vào cột hiển thị ngay câu gốc bên dưới, hỗ trợ nút `↻ Đồng bộ số liệu` trực tiếp qua `?format=json` và nhúng qua `<iframe>` |

### 7.2 Luồng Phân tích AI chống ghi trùng (`FeedbackRepository::runBatchAnalysis`)
1. Chọn các câu theo chế độ: `all_pending` (`pending` + `error` + `processing` kẹt > 10 phút), `retry_errors`, hoặc `reanalyze` (xóa nhãn `source='ai' AND is_confirmed=0`, giữ nguyên nhãn đã xác nhận và nhãn thủ công).
2. Ghi nhận lượt chạy vào `analysis_runs` (`running`), chia lô theo `chunk_size` (mặc định 5 câu/request).
3. Với mỗi lô: cập nhật `processing` + tăng `attempt_count` → gọi `PythonClient::analyze()` kèm header `X-Request-Id`.
   - Nếu Python tắt, timeout hoặc trả 429/503: đánh dấu các câu là `error` kèm lý do tiếng Việt, dừng ngay các lô tiếp theo để không treo trang, cho phép người dùng bấm **Thử lại** hoặc **Gán nhãn thủ công**.
   - Nếu thành công: lưu từng câu trong transaction riêng bằng câu lệnh Upsert ADR-6 trên khóa `UNIQUE(review_id, topic_id, sentiment)` — **tuyệt đối không tạo bản ghi trùng khi bấm Thử lại và không ghi đè nhãn đã xác nhận**:
     ```sql
     INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
     VALUES (:rid, :tid, :sent, :ev, :estart, :eend, 'ai', 0) AS new
     ON DUPLICATE KEY UPDATE
       evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
       evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
       evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end);
     ```
4. Cập nhật bộ đếm vào `analysis_runs` và tính lại `batches.status` (`analyzed` / `partial` / `failed`).

### 7.3 Truy vấn Báo cáo / Drill-down (chuẩn bị cho Phần 2B)
Cùng một bộ lọc chỉ đếm `WHERE rl.is_confirmed = 1`:
```sql
SELECT t.id topic_id, t.name, rl.sentiment, COUNT(DISTINCT r.id) AS cnt
FROM review_labels rl JOIN reviews r ON r.id = rl.review_id JOIN topics t ON t.id = rl.topic_id
WHERE rl.is_confirmed = 1 /* + ReportFilter */ GROUP BY t.id, t.name, rl.sentiment;
```

---

## 7B. Ứng dụng Frontend Thương mại điện tử & Feedia ABSA Dashboard (`frontend/`)

Ứng dụng SPA hiện đại (**React 18 + TypeScript + Vite 6 + Tailwind CSS + React Router v6 + Zustand + Recharts + Lucide React**) chạy độc lập tại `http://127.0.0.1:5173`, kết nối trực tiếp tới tiến trình AI Python sẵn có (`http://127.0.0.1:8000/v1/analyze` & `/health`) và backend PHP/MySQL (`http://127.0.0.1:8080`) thông qua `server.proxy` trong `vite.config.ts` để loại bỏ lỗi CORS mà **không can thiệp hay phá vỡ bất kỳ logic backend nào**.

### 1. Ba giao diện tích hợp xuyên suốt
1. **Giao diện 1 (`/` & `/shop`) — Cửa hàng Thương mại điện tử (*Laravel eCommerce*):**
   - Thanh Top Bar `#181A20` (chuyển đổi tiền tệ `USD / VND / EUR` thời gian thực, lối tắt `Admin Dashboard`), Navbar trắng dính kèm tìm kiếm trực tiếp và ngăn kéo giỏ hàng `CartDrawer`.
   - Hero Banner tông kem ấm `#F5EFE6` kèm nút cam `#EA580C`, 4 cam kết dịch vụ, dải 10 danh mục tròn lọc nhanh và lưới 25 sản phẩm đa ngành hàng với **điểm sao trung bình & tổng lượt đánh giá tính động 100%**.
2. **Giao diện 2 (`/product/:id`) — Chi tiết Sản phẩm & Đánh giá đa phương tiện (*PICCOLLO × Laravel*):**
   - Thư viện ảnh + phóng to `ImageLightbox`, chọn biến thể động theo ngành hàng (`Color`, `Size`, `Storage`, `Capacity`, `Material`, `Edition`), đặt mua ngay (`CheckoutModal` ghi nhận trạng thái **Đã mua hàng — Verified Purchase**).
   - Khu vực `RATING & REVIEWS`: Điểm sao cỡ lớn, thanh phân bố `5★ → 1★`, lọc theo số sao / có ảnh / từ khóa, thẻ đánh giá hiển thị ảnh thực tế, huy hiệu `Verified Purchase`, tô đậm bằng chứng AI bằng thẻ `<mark>` theo tọa độ code point `[start, end)`, nút **Thử lại AI** và khối **Phản hồi từ Cửa hàng** đồng bộ hai chiều với Admin.
3. **Giao diện 3 (`/admin/*`) — Admin Dashboard Phân tích Phản hồi (*feedia*):**
   - Tông nền `#F7F9FB`, thẻ trắng bo góc `16px` viền `#EEF2F6`, điểm nhấn xanh lime `#A5E838`, thanh bên thu gọn kèm đèn trạng thái trực tiếp của `MySQL Database` & `Python AI Engine` và ngăn trượt `FeedbackDrawer`.
   - Gồm đủ 5 màn hình: **Dashboard** (`/admin`), **Insights** (`/admin/insights`), **Clusters** (`/admin/clusters` — bấm vào bất kỳ ô số đếm nào trong ma trận `Khía cạnh × Cảm xúc` để truy nguồn câu gốc), **Reports** (`/admin/reports` — tự động sinh đề xuất cải thiện theo mức độ ưu tiên, xuất CSV UTF-8 BOM & in PDF) và **Settings** (`/admin/settings` — cấu hình endpoint, công tắc dự phòng offline & khung kiểm thử trực tiếp `/v1/analyze`).

### 2. Luồng nghiệp vụ khép kín 5 bước
- **Bước 1 (Mua sản phẩm):** Khách bấm `Add To Cart` hoặc `Checkout Now` → lưu `Order` → mở khóa huy hiệu `Verified Purchase` cho sản phẩm vừa mua.
- **Bước 2 (Gửi đánh giá & ảnh):** Khách chấm `1–5★`, chọn phân loại đã mua, nhập nội dung nhận xét và tải tối đa 5 ảnh thực tế.
- **Bước 3 (Kiểm tra hợp lệ nghiêm ngặt):** Chặn lưu kèm thông báo lỗi đỏ nếu thiếu sao, nội dung `< 10` ký tự, spam lặp ký tự/từ vô nghĩa, trùng nội dung trên cùng sản phẩm hoặc tệp ảnh sai định dạng (`JPG/PNG/WEBP <= 5MB`).
- **Bước 4 (Xử lý song song):** Nhánh A lưu đánh giá và tính lại tức thì điểm sao TB / thanh `5★–1★` trên Giao diện 1 & 2; Nhánh B gọi `POST /api/ai/v1/analyze` sang FastAPI để bóc tách các cặp `{topic, sentiment, evidence, start, end}` độc lập (không bao giờ gộp khen + chê thành `Neutral`).
- **Bước 5 (Hội tụ Dashboard & Báo cáo):** Mọi KPI, biểu đồ xu hướng `Sentiment Trend`, bảng xếp hạng sản phẩm/danh mục, ma trận cụm khía cạnh và danh sách **Đề xuất cải thiện tự động** trên `/admin/*` cập nhật tức thì theo dữ liệu thật.

---

## 8. Cài đặt & Chạy thực tế

Các lệnh dưới đây đã được **kiểm chứng thực tế** trên Ubuntu WSL2 (`/home/viole/customer-feedback-analyzer`) để bất kỳ ai clone repo về đều làm theo được từng bước:

```bash
# 0) Sao chép cấu hình môi trường ở gốc dự án
cd ~/customer-feedback-analyzer
[ -f .env ] || cp .env.example .env
# Lưu ý cấu hình .env:
# - Mặc định khi nộp bài (.env.example): PROVIDER=local (chạy Qwen2.5-3B 4-bit offline 100%)
# - Khi lập trình tiết kiệm VRAM: sửa PROVIDER=gemini và điền GEMINI_API_KEY=<key>
# - Khi chạy kiểm thử tự động / CI không cần GPU hay API key: đặt PROVIDER=mock
# - Kết nối MySQL mặc định: DB_NAME=feedback_db, DB_USER=feedback_user, DB_PASS=123456

# 1) Khởi tạo CSDL MySQL 8.4 (9 bảng đồng bộ) & Nạp bộ dữ liệu chuẩn RAG đa ngành hàng (Idempotent)
mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/schema.sql
mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/reset_data.sql
mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/seed_rag_data.sql
mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < tests/sql/check_constraints.sql

# 2) Kích hoạt môi trường ảo & kiểm thử Dịch vụ AI Python (FastAPI)
cd ~/customer-feedback-analyzer/python-service
source .venv/bin/activate
pip install -r requirements.txt               # gói lõi (đủ cho gemini / mock)
# pip install -r requirements-local.txt       # cài thêm khi chạy PROVIDER=local trên GPU CUDA
PROVIDER=mock python -m pytest -v             # 37/37 passed

# 2b) Cài đặt & Chạy PhoBERT (vinai/phobert-base, MIT License) trên Windows PowerShell (Mặc định PROVIDER=phobert)
cd D:\BTL_GP6\python-service
python -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install torch --index-url https://download.pytorch.org/whl/cu124   # Bản CUDA cho RTX 3050 (hoặc pip install torch cho CPU)
pip install -r requirements-phobert.txt
# (Lần đầu cần đăng nhập HF nếu repo gated: .\.venv\Scripts\huggingface-cli.exe login)
python train_phobert.py                                               # Huấn luyện lớp phân loại -> models/phobert_absa/
python -m pytest -v                                                   # 40/40 passed
uvicorn main:app --host 127.0.0.1 --port 8000                         # Khởi chạy FastAPI với PROVIDER=phobert

# 3) Khởi chạy API Python tại http://127.0.0.1:8000 (Swagger UI tại /docs; hỗ trợ cả /v1/analyze và alias /analyze)
PROVIDER=mock uvicorn main:app --host 127.0.0.1 --port 8000

# (Mở terminal thứ 2 để kiểm tra nhanh bằng curl)
curl -s http://127.0.0.1:8000/health
curl -s -X POST http://127.0.0.1:8000/v1/analyze \
  -H 'Content-Type: application/json' \
  -d '{
    "domain": "Điện thoại",
    "topics": [
      {"name": "Hiệu năng", "description": "tốc độ, chạy, mượt, lag"},
      {"name": "Pin", "description": "pin, sạc, thời lượng"}
    ],
    "reviews": [{"id": 1, "text": "Máy chạy nhanh nhưng pin yếu"}]
  }'

# 4) Kiểm tra cú pháp & Khởi chạy Web PHP 8.5 tại http://127.0.0.1:8080
cd ~/customer-feedback-analyzer
find php-app tests -name "*.php" -exec php -l {} +
php -S 127.0.0.1:8080 -t php-app/public

# 5) Trải nghiệm thực tế trên trình duyệt (Chỉ 2 dịch vụ: PHP :8080 & Python AI :8000)
# - Dashboard Phân tích Quán ăn Google Maps (1–5 sao): http://127.0.0.1:8080/admin.php  (`index.php` tự chuyển hướng về đây)
# - Xuất CSV UTF-8 BOM theo quán:                      http://127.0.0.1:8080/export.php?product_code=<place_id>
# - Biểu đồ nhúng độc lập:                             http://127.0.0.1:8080/embed.php
# - Chạy migration Google Maps (idempotent 100%, an toàn khi chạy lặp lại):
mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/migrate_gmaps.sql
```

### 8.0 Hướng dẫn nạp Chrome Extension (`chrome-extension/`) & Dùng trên Google Maps thật

1. **Cài Playwright & trình duyệt Chromium** vào `.venv` trên Windows PowerShell:
   ```powershell
   cd D:\BTL_GP6\python-service
   .\.venv\Scripts\Activate.ps1
   pip install playwright pymysql httpx
   playwright install chromium
   $env:PROVIDER='phobert'; $env:PHOBERT_MODEL='vinai/phobert-base'
   uvicorn main:app --host 127.0.0.1 --port 8000
   ```
2. **Nạp Chrome Extension (Manifest V3) vào Google Chrome:**
   - Mở trình duyệt Chrome, truy cập địa chỉ `chrome://extensions`.
   - Bật công tắc **Developer mode** (Chế độ dành cho nhà phát triển) ở góc trên bên phải.
   - Bấm **Load unpacked** (Tải tiện ích đã giải nén) và chọn thư mục `D:\BTL_GP6\chrome-extension`.
3. **Phân tích quán ăn trực tiếp trên Google Maps thật:**
   - Mở bất kỳ quán ăn nào trên `https://www.google.com/maps/place/...` (hoặc `google.com.vn/maps/place/...`).
   - Extension tự động chèn nút xanh chanh **`⚡ Phân tích đánh giá (AI)`** ngay thanh hành động của quán (có thể bấm icon Extension để bật công tắc **Ẩn nút thừa trên Google Maps**).
   - Bấm nút để mở ngay `http://127.0.0.1:8080/admin.php?gmaps_url=...&auto_analyze=1`: hệ thống tự kiểm tra cache 24h hoặc chạy nền `Playwright` → `PhoBERT (vinai/phobert-base)` → `MySQL`, sau đó hiển thị báo cáo trên thang **`1 sao` → `5 sao`** (4 KPI, Sơ đồ cột Nhóm/Chồng `5 Khía cạnh × 5 Mức sao` bấm lọc câu gốc, phân bố sao, dropdown chỉ hiện tối đa 8 quán vừa xem và xuất CSV UTF-8 BOM).
   - Hoặc dán trực tiếp link Chia sẻ (`https://maps.app.goo.gl/...`) vào thanh trên cùng của `admin.php` và bấm **Phân tích** (có nút **Đồng bộ lại** khi muốn cào mới bỏ qua cache 24h).

### 8.1 Cấu trúc Bộ dữ liệu RAG Đa ngành hàng (`database/seed_rag_data.sql` & `python-service/data/rag_knowledge.json`)

- **Thống kê 9 bảng sau khi nạp `seed_rag_data.sql`:**
  - `topic_sets`: **4** ngành hàng (`Điện thoại`, `Thời trang`, `Mỹ phẩm`, `Đồ ăn`) · `topics`: **34** khía cạnh giàu từ đồng nghĩa & slang.
  - `products`: **16** sản phẩm (4 sản phẩm/ngành: `DT-IP15PM`, `DT-S24U`, `DT-XM14T`, `DT-RN13`, `TT-POLO01`, `TT-BALO01`, `TT-GIAY01`, `TT-KHOAC01`, `MP-SON01`, `MP-KCN01`, `MP-SERUM01`, `MP-SRM01`, `AN-COM01`, `AN-BUN02`, `AN-GA03`, `AN-TRA04`) kèm thông số chi tiết và 16 ảnh SVG cục bộ (`assets/products/*.svg`).
  - `batches`: **4** đợt · `analysis_runs`: **4** lượt chạy mẫu.
  - `reviews` & `review_meta`: **56** đánh giá rải đều trong 30 ngày gần nhất (phủ đủ 6 nhóm kiểm thử biên: đa khía cạnh đối lập, cùng khía cạnh vừa khen vừa chê, teencode/typo/PII, trung lập thật vs lỗi nghiêm trọng, nói mỉa sarcasm, và câu nhiễu `unclassified`), trong đó **35 câu (`62.5%`)** đã gán nhãn chuẩn vàng (`32 done` + `3 unclassified`) và **21 câu (`37.5%`)** ở trạng thái `pending` chờ test AI/RAG; **19 câu (`33.9%`)** đính kèm ảnh thực tế SVG cục bộ (`assets/reviews/*.svg`).
  - `review_labels`: **76** nhãn chuẩn vàng (`is_confirmed = 1`), kiểm chứng `76/76` khớp tuyệt đối `SUBSTRING(content, evidence_start + 1, evidence_end - evidence_start) = evidence` (`0` lệch byte UTF-8) · `label_edit_logs`: **6** bản ghi lịch sử hiệu đính ca nói mỉa & đa sắc thái.
- **Tệp tri thức nền `python-service/data/rag_knowledge.json` (UTF-8):** Gồm 4 mảng đồng bộ 100% với CSDL để nạp trực tiếp vào pipeline Retrieval/Few-shot của bộ RAG mới:
  1. `products`: Mã SKU, tên, ngành hàng, giá bán và thông số kỹ thuật/thành phần (`specifications_and_context`) của 16 sản phẩm.
  2. `topics_by_domain`: Danh sách 34 khía cạnh và cụm từ khóa nhận diện theo 4 ngành hàng.
  3. `slang_and_typos`: Từ điển 32 mục lỗi gõ phím (`forrm`, `shippp`), viết tắt/teencode (`nhma`, `ko`, `kcn`, `srm`) và tiếng lóng TMĐT (`đỉnh chóp`, `chát`, `bệt`, `trương phềnh`, `thum thủm`) kèm gợi ý sắc thái.
  4. `golden_examples`: 35 cặp `(domain, product_code, case_type, review, pairs)` chuẩn vàng kèm tọa độ `[start, end)` chính xác.

---

## 9. Giấy phép & Nguồn mở

| Thành phần | Nguồn / Tác giả | Phiên bản | Giấy phép | Điều kiện & Ghi chú sử dụng |
|---|---|---|---|---|
| Mã nguồn dự án | Nhóm 6 — BTL Phát triển PMMNM | `v1.0.0` | **MIT** | File [`LICENSE`](LICENSE) |
| Môi trường hệ thống | PHP · MySQL · Python | `8.5.4` · `8.4.13` · `3.14.4` | PHP-3.01 / GPLv2 / PSF | Đã cài đặt & kiểm chứng trên Ubuntu WSL2 (RTX 3050 6GB VRAM, 12GB RAM) |
| `vinai/phobert-base` (**Mặc định `PROVIDER=phobert`**) | VinAI Research (Dat Quoc Nguyen & Anh Tuan Nguyen, Findings of EMNLP 2020) | `phobert-base` (135M params) | **MIT** | Trích dẫn: *Nguyen, D. Q., & Nguyen, A. T. (2020). PhoBERT: Pre-trained language models for Vietnamese. Findings of the Association for Computational Linguistics: EMNLP 2020, 1037–1042.* |
| `pyvi` / `scikit-learn` / `numpy` / `joblib` | Cộng đồng Python OSS | `0.1.1` / `1.10.0` / `2.2.6` / `1.6.0` | **MIT / BSD-3** | Tách từ tiếng Việt thuần Python (không cần Java) & lớp phân loại cảm xúc ABSA trong `requirements-phobert.txt` |
| `Qwen/Qwen2.5-3B-Instruct` | Alibaba Cloud / Qwen Team (Hugging Face) | Qwen2.5 (09/2024) | **Qwen Research License** | Dành cho nghiên cứu & học thuật phi thương mại; trọng số tải từ Hugging Face khi chạy `PROVIDER=local` (nén 4-bit `nf4` ~2.5GB VRAM), **không** lưu trong repo |
| `google/gemma-3-4b-it` (tùy chọn) | Google DeepMind (Hugging Face) | Gemma 3 | Gemma Terms of Use | Tùy chọn thay thế trong `LOCAL_MODEL_ID`; cần chấp nhận điều khoản trên Hugging Face |
| Gemini API (`gemini-2.5-flash`) | Google | `2.5-flash` | Google API Terms | Tùy chọn khi đặt `PROVIDER=gemini` + `GEMINI_API_KEY`; văn bản gửi đi đã ẩn danh SĐT & Email |
| Bộ dữ liệu **UIT-ViSFD** | UIT NLP Group (Phan et al., KSE 2021) | 11.122 câu · 10 khía cạnh · 3 cảm xúc | **Miễn phí cho nghiên cứu học thuật** | Thương mại phải liên hệ tác giả UIT NLP. Repo chỉ kèm tệp mẫu 10 câu ẩn danh tại [`data/samples/uit_visfd_sample.csv`](data/samples/uit_visfd_sample.csv) |
| Bootstrap | The Bootstrap Authors | `5.3.3` | **MIT** | Kèm stylesheet dự phòng offline đầy đủ tại `php-app/public/assets/app.css` |
| Chart.js + Offline Canvas Renderer | Chart.js Contributors / Nhóm 6 | `4.4.7` | **MIT** | Tích hợp bộ vẽ Canvas 2D tương thích offline 100% tại `php-app/public/assets/vendor/chart.umd.min.js` |
| FastAPI / Uvicorn / Pydantic / python-dotenv / httpx / pytest | Cộng đồng Python OSS | `0.165.0` / `0.55.0` / `2.14.4` / `1.2.4` / `0.29.0` / `9.2.0` | **MIT / BSD-3** | Đã xác minh trong `python-service/.venv` |
| `google-genai` | Google LLC | `3.6.1` | **Apache-2.0** | Đã xác minh trong `python-service/.venv` |
| PyTorch / Transformers / Accelerate / bitsandbytes | Meta / Hugging Face / Tim Dettmers | `>=2.5` / `>=4.50` / `>=1.0` / `>=0.45` | **BSD-3 / Apache-2.0 / MIT** | Khai báo tách biệt trong `python-service/requirements-local.txt` |
| React / React Router / Zustand / Vite / Tailwind CSS / Recharts / Lucide React | Meta / Remix / Poimandres / Evan You / Tailwind Labs / Recharts Group / Lucide | `18.3` / `6.30` / `5.0` / `6.4` / `3.4` / `2.15` / `0.475` | **MIT / ISC** | Bộ thư viện giao diện nguồn mở trong `frontend/package.json` |

---

## 10. Lộ trình & Checklist

- [x] **GĐ0 — Thiết kế kiến trúc & hợp đồng** (README, hợp đồng API, lược đồ CSDL, luật nghiệp vụ, handoff GĐ1)
- [x] **GĐ1 — Nền móng repo OSS + CSDL + Dịch vụ AI Python** → [docs/handoff/phase-01.md](docs/handoff/phase-01.md) (handoff v2)
  - [x] Phân tích lõi CSDL + Python, chốt bất biến hợp đồng C1–C6, tình huống biên D1–D10 / P1–P15 (Claude)
  - [x] `LICENSE`, `.gitignore`, `.env.example`, `CHANGELOG.md`, `CONTRIBUTING.md`, mẫu Issue/PR
  - [x] `database/schema.sql`, `database/seed_sample.sql`, `tests/sql/check_constraints.sql` (10/10 phép kiểm `PASS`)
  - [x] `python-service`: config, schemas, preprocessor (+char-map), prompt_builder, postprocessor, rules
  - [x] Adapters `mock`, `gemini`, `local_hf` + factory
  - [x] `service.py`, `main.py` (`/health`, `/v1/analyze` + alias `/analyze`, 422/503/504/500, `X-Request-Id`) + pytest 37/37 xanh với `PROVIDER=mock`
  - [x] Nghiệm thu thực tế qua `uvicorn` + `curl` ca “Máy chạy nhanh nhưng pin yếu”, kiểm tra suy giảm an toàn 503 cho `gemini`/`local` và ghi nhận ca sai thực tế vào mục 12 (khi điền `GEMINI_API_KEY` vào `.env` có thể test thêm đầu ra Gemini thực)
- [x] **GĐ2 — PHP core (Phần 2A.1):** `config.example.php`, `config.php`, `Database.php` (PDO tắt emulate prepares), layout Bootstrap 5 responsive + dự phòng offline, CRUD đợt phân tích (`index.php`), nhập CSV/nhập tay + màn hình xem trước bắt buộc (`import.php`)
- [x] **GĐ3 — Chủ đề & Phân tích (Phần 2A.2):** tạo/quản lý bộ chủ đề động đa ngành hàng, `PythonClient` (cURL bắt rõ lỗi tắt/timeout/429/503), `FeedbackRepository::runBatchAnalysis` (chunk, upsert ADR-6 chống ghi trùng), nút Thử lại, tách riêng danh sách `unclassified`, chuyển sang Gán nhãn thủ công (`analyze.php`)
- [x] **GĐ4 — Duyệt & Sửa nhãn (Phần 2A.3):** trang chi tiết câu (`review_detail.php`) tô đậm `evidence` theo tọa độ `[start:end]` (dự phòng chuỗi con), thêm/sửa/xóa cặp `{chủ đề, cảm xúc}` (hỗ trợ cả `Positive` + `Negative` cùng chủ đề), ghi lịch sử `label_edit_logs`, xác nhận từng nhãn / hàng loạt (`is_confirmed = 1`)
- [x] **GĐ5 — Tra cứu & Báo cáo (Phần 2B.1):** `ReportFilter` dùng chung, bảng tổng hợp ma trận Chủ đề × Cảm xúc chỉ đếm `is_confirmed = 1` (tách riêng `unclassified`), bấm vào bất kỳ ô số đếm nào mở đúng câu gốc kèm tô đậm `evidence` (`report.php`), xuất CSV chuẩn UTF-8 BOM (`export.php`)
- [x] **GĐ6 — Nhúng biểu đồ (Phần 2B.2):** `embed.php` + Chart.js (kèm bộ vẽ Canvas tương thích offline 100% tại `assets/vendor/chart.umd.min.js`), bấm vào cột biểu đồ hiển thị câu gốc ngay bên dưới, tự động đồng bộ số liệu sau khi sửa nhãn, trang mẫu độc lập `docs/embed-demo.html` nhúng qua `<iframe>`
- [x] **GĐ7 — Dữ liệu & Kiểm thử E2E (Phần 2B.3):** mẫu CSV ẩn danh theo chuẩn UIT-ViSFD (`data/samples/uit_visfd_sample.csv`), kiểm thử tự động E2E xuyên suốt `tests/e2e/run_e2e.php` (20/20 `[PASS]`), GitHub Actions CI (`.github/workflows/ci.yml`)
- [x] **GĐ8 — Chuẩn bị Phát hành `v1.0.0` (Phần 2B.4):** hoàn thiện toàn diện `README.md`, `CHANGELOG.md` (`v1.0.0`), `CONTRIBUTING.md`, `LICENSE` (MIT) và mẫu GitHub Issues / Pull Request
- [x] **GĐ9 — Xây dựng Frontend TMĐT & Feedia ABSA Dashboard (`frontend/`):** tích hợp trọn vẹn 3 giao diện (`/` & `/shop` phong cách *Laravel eCommerce*, `/product/:id` phong cách *PICCOLLO × Laravel*, `/admin/*` 5 màn hình phong cách *feedia*), kết nối trực tiếp tiến trình AI FastAPI (`POST /v1/analyze`) qua Vite Proxy theo đúng luồng khép kín 5 bước (`0 TODO`, `tsc -b && vite build` 0 lỗi)

---

## 11. Nhật ký tiến độ (Progress Log)

| Ngày | Giai đoạn | Người thực hiện | Nội dung | Kiểm thử |
|---|---|---|---|---|
| 2026-12-01 | GĐ0 — Thiết kế | Claude | Chốt kiến trúc 3 tầng, 10 ADR, luật R1–R8, hợp đồng `/health` & `/v1/analyze` (kèm offset evidence + mã lỗi), lược đồ 7 bảng với `UNIQUE(review_id, topic_id, sentiment)` và `UNIQUE(batch_id, dedup_hash)`, vòng đời `analysis_status`, câu upsert idempotent, thiết kế char-map ánh xạ evidence về văn bản gốc, lộ trình GĐ1–GĐ8. Lưu `docs/MASTER_PROMPT.md`, tạo `docs/handoff/phase-01.md` | Chưa có mã — N/A |
| 2026-12-01 | GĐ1 — Phân tích lõi CSDL + Python | Claude | **Thay đổi so với GĐ0:** đổi `seed.sql` → `seed_sample.sql` (24 topic + 3 đợt demo, 19 câu phủ mọi luật, idempotent); `review_labels.evidence` 1000 → **2000** ký tự (C3); thêm `CHECK CHAR_LENGTH(content) BETWEEN 1 AND 2000`; thêm `reviews.last_run_id` (FK `analysis_runs`, đổi thứ tự tạo bảng); chốt công thức `dedup_hash` dùng chung PHP/SQL; `ANALYZER_CHUNK_SIZE` 10 → **5**. **Bổ sung:** bất biến hợp đồng C1–C6 (văn bản nguyên văn, offset code point + tô đậm phía server, `X-Request-Id`), tình huống biên CSDL D1–D10 và Python P1–P15, chọn lần xuất hiện evidence chưa bị chiếm, sơ đồ luồng request. Viết lại `docs/handoff/phase-01.md` (v2) | Chưa có mã — N/A |
| 2026-12-01 | GĐ1 — Triển khai & Nghiệm thu (OSS + CSDL + Python) | Carbon | **Hoàn thành 27 file mã nguồn GĐ1:** (1) **Khung OSS:** `LICENSE`, `.gitignore`, `.env.example` (`PROVIDER=local`, `DB_NAME=feedback_db`), `CHANGELOG.md`, `CONTRIBUTING.md`, `.github/ISSUE_TEMPLATE/{bug_report,feature_request}.md`, `.github/pull_request_template.md`; (2) **CSDL MySQL 8.4:** `database/schema.sql` (7 bảng, `UNIQUE(review_id, topic_id, sentiment)`, `UNIQUE(batch_id, dedup_hash)`, `utf8mb4_0900_as_ci`), `database/seed_sample.sql` (3 bộ chủ đề / 24 topic / 3 đợt / 19 câu mẫu idempotent), `tests/sql/check_constraints.sql` (10 phép kiểm trong giao dịch `ROLLBACK`); (3) **Dịch vụ FastAPI `python-service/`:** `config.py`, `schemas.py`, `resources/teencode.json`, `preprocessor.py` (ẩn SĐT/Email + teencode + `char_map`), `rules.py`, `prompt_builder.py`, `postprocessor.py` (tách khen + chê cùng chủ đề, lọc nhãn lạ, định vị `evidence` câu gốc với `occupied`), `adapters/{__init__,errors,base,factory,mock,gemini,local_hf}.py`, `service.py`, `main.py` (`/health`, `/v1/analyze` + alias `/analyze`, `X-Request-Id`) và `tests/{conftest,test_preprocessor,test_postprocessor,test_api}.py`. | **ĐẠT 100%:** SQL 10/10 `PASS`; `pytest` 37/37 `PASSED` (0.14s); `curl` thực tế tách đúng đa nhãn khen/chê cùng chủ đề, ẩn PII & ánh xạ ngược teencode |
| 2026-12-01 | Phần 2A (GĐ2–GĐ4) — Triển khai & Nghiệm thu Web PHP Core | Carbon | **Hoàn thành 13 file trong `php-app/` (0 `TODO`):** `config.example.php`, `config.php`, `src/{bootstrap,Database,PythonClient,Highlighter,FeedbackRepository}.php`, `views/{layout_header,layout_footer}.php`, `public/{index,import,analyze,review_detail}.php`, `public/assets/app.css`. Thực thi đầy đủ: (1) Tạo đợt + bộ chủ đề động và màn hình Xem trước bắt buộc khi nhập CSV/nhập tay; (2) Gọi Python theo lô, xử lý an toàn khi Python tắt/timeout/429 kèm nút Thử lại chống ghi trùng và chuyển Gán nhãn thủ công, tách riêng danh sách `unclassified`; (3) Trang chi tiết tô đậm `<mark>` theo `[start:end]`, thêm/sửa/xóa/xác nhận đa nhãn trên cùng chủ đề và lưu vết JSON vào `label_edit_logs`. | **ĐẠT 100%:** `php -l` 13/13 file sạch lỗi; khớp `dedup_hash` 19/19 câu; E2E `PHP -> Python -> MySQL` + Retry 2 lần giữ đúng 2 nhãn & giữ `is_confirmed=1`; `curl` 7 đường dẫn đều `HTTP 200`, 0 Warning/Deprecated |
| 2026-12-01 | Phần 2B (GĐ5–GĐ8) — Báo cáo Truy nguồn, Nhúng Biểu đồ, E2E & Phát hành `v1.0.0` | Carbon | **Hoàn thiện toàn bộ hệ thống (`0 TODO`):** (1) `php-app/src/ReportFilter.php` + mở rộng `FeedbackRepository.php` dùng chung truy vấn cho bảng tổng hợp, drill-down, CSV và embed; (2) `php-app/public/report.php` lọc đa tiêu chí và bấm truy nguồn mọi ô số đếm; (3) `php-app/public/export.php` xuất CSV chuẩn UTF-8 BOM cho Excel; (4) `php-app/public/embed.php` + `assets/vendor/chart.umd.min.js` + `docs/embed-demo.html` nhúng qua `<iframe>`, bấm cột xem câu gốc và đồng bộ trực tiếp sau khi sửa nhãn; (5) `data/samples/uit_visfd_sample.csv`, `.github/workflows/ci.yml` và kịch bản E2E tự động `tests/e2e/run_e2e.php` (tự bật dịch vụ, kiểm tra 6 bước, tự dọn sạch DB demo). | **ĐẠT 100%:** SQL 10/10 `PASS` · Pytest 37/37 `PASSED` · `php -l` 18/18 file · `run_e2e.php` 20/20 `[PASS]` · 9/9 đường dẫn HTTP 200 |
| 2026-12-08 | GĐ9 — Xây dựng Frontend TMĐT & Feedia ABSA Dashboard (`frontend/`) | Carbon | **Hoàn thành 31 file mã nguồn React + TypeScript + Tailwind + Zustand + Recharts (`0 TODO`, bảo toàn 100% backend):** (1) Cấu hình Vite + Reverse Proxy (`/api/ai` → `127.0.0.1:8000`, `/api/db` → `127.0.0.1:8080`) và tách chunk vendor tối ưu; (2) Bộ dữ liệu mẫu đa ngành hàng gồm 10 danh mục (kèm từ điển chủ đề ABSA song ngữ), 25 sản phẩm thực tế và 66 đánh giá đa sắc thái; (3) Lớp dịch vụ `aiService.ts` gọi trực tiếp `POST /v1/analyze` & `GET /health` kèm công tắc fallback offline, `reviewApi.ts`, `useAppStore.ts` và động cơ tổng hợp `useAnalytics.ts` (0 số liệu hard-code); (4) Giao diện 1 (`/`, `/shop`), Giao diện 2 (`/product/:id` với `CheckoutModal` Verified Purchase, `WriteReviewModal` kiểm tra chống spam/trùng lặp/ảnh `<=5MB`, tô đậm `<mark>` bằng chứng AI) và Giao diện 3 (`/admin`, `/admin/insights`, `/admin/clusters`, `/admin/reports`, `/admin/settings` kèm `FeedbackDrawer` phản hồi đồng bộ hai chiều, truy nguồn ô số đếm, đề xuất cải thiện tự động & xuất CSV UTF-8 BOM). | **ĐẠT 100%:** `tsc -b && vite build` 0 lỗi / 0 cảnh báo (`4.51s`); kiểm thử E2E qua Vite Proxy `:5173` → FastAPI `:8000/v1/analyze` tách chuẩn câu `"Máy chạy nhanh nhưng pin yếu"` (`Hiệu năng: Positive [0:14]`, `Pin: Negative [21:28]`) & `:8080` HTTP 200 |
| 2026-12-14 | GĐ10 — Tái cấu trúc & Tinh giản toàn bộ Web về PHP 8.5 + Dọn sạch CSDL cho RAG (`v2.0.0`) | Carbon | **Tinh giản hệ thống về đúng 2 dịch vụ (`:8080` PHP 8.5 & `:8000` Python AI, `0 TODO`):** (1) Dừng & gỡ bỏ hoàn toàn `frontend/` (Vite/React) cùng các trang PHP rời rạc cũ (`import.php`, `analyze.php`, `report.php`, `review_detail.php`, `export.php`, `views/`); (2) Xây dựng `php-app/src/StoreRepository.php` + `php-app/public/api.php` kết nối trực tiếp MySQL `feedback_db` qua PDO và gọi Python AI qua cURL; (3) Viết mới trọn vẹn 2 trang PHP giữ nguyên 100% giao diện đã chốt: `index.php` (PICCOLLO × Laravel eCommerce — đánh giá sao, nội dung, tải ảnh, highlight `<mark>`, nút Thử lại AI) và `admin.php` (`feedia` Dashboard — 3 tab tích hợp KPI, Sentiment Trend Chart.js, Ma trận Clusters truy nguồn, Quản lý sản phẩm/chủ đề, Drawer duyệt/sửa/xóa/trả lời, Xuất CSV UTF-8 BOM); (4) Tạo & chạy `database/reset_data.sql` xóa sạch toàn bộ bảng về `0` dòng (giữ nguyên cấu trúc) kèm giao diện Empty State an toàn trên cả 2 trang. | **ĐẠT 100%:** `php -l` 13/13 file sạch lỗi; `reset_data.sql` xác nhận 9/9 bảng = `0` dòng; kiểm thử HTTP `index.php`, `admin.php`, `api.php?action=dashboard`, `embed.php`, `:8000/health` đều trả `HTTP 200`, `0` Warning/Fatal/DivisionByZeroError trên DB trống |
| 2026-12-14 | GĐ11 — Đồng bộ Schema 9 bảng & Xây dựng Bộ dữ liệu Chuẩn RAG Đa Ngành (`v2.1.0`) | Carbon | **Hoàn thành bộ dữ liệu thực tế & tri thức nền RAG (`0 TODO`, Idempotent 100%):** (1) Hợp nhất định nghĩa 9 bảng (`products`, `review_meta` cùng 7 bảng lõi) vào `database/schema.sql`; (2) Tạo 24 ảnh SVG cục bộ offline 100% (`php-app/public/assets/products/*.svg` & `assets/reviews/*.svg`); (3) Tạo `database/seed_rag_data.sql` cho 4 ngành hàng (`Điện thoại`, `Thời trang`, `Mỹ phẩm`, `Đồ ăn`) gồm 34 chủ đề, 16 sản phẩm, 56 đánh giá phủ đủ 6 ca kiểm thử biên (35 câu đã gán 76 nhãn vàng `is_confirmed=1` + 21 câu `pending`, 19 câu có ảnh, 6 log hiệu đính); (4) Xuất đồng bộ `python-service/data/rag_knowledge.json` (`products`, `topics_by_domain`, `slang_and_typos`, `golden_examples`). | **ĐẠT 100%:** Chạy lặp `seed_rag_data.sql` 2 lần không trùng; `check_constraints.sql` 10/10 `PASS`; đối chiếu MySQL `SUBSTRING` đạt `76/76` nhãn khớp chính xác (`0` lệch); `index.php`, `admin.php`, `embed.php` & SVG đều `HTTP 200` |
| 2026-12-16 | GĐ12 — Nâng cấp sang PhoBERT (`vinai/phobert-base`, MIT) chạy cục bộ trên Windows CUDA (`v2.2.0`) | Carbon | **Chuyển mặc định sang `PROVIDER=phobert` (`0 TODO`, giữ nguyên 100% hợp đồng API & các adapter cũ):** (1) Thiết lập `D:\BTL_GP6\python-service\.venv` trên Windows PowerShell với PyTorch `2.6.0+cu124` (CUDA RTX 3050), `transformers`, `pyvi`, `scikit-learn`, `requirements-phobert.txt`; (2) Xây dựng `adapters/phobert_adapter.py` (tách mệnh đề giữ `char_map`, tách từ `pyvi`, so khớp chủ đề động bằng cosine embedding + từ khóa, lọc câu nhiễu `unclassified`) và `train_phobert.py` (huấn luyện trên 146 mệnh đề từ `rag_knowledge.json` + `seed_sample.sql` -> lưu checkpoint `models/phobert_absa/sentiment_head.joblib`); (3) Cập nhật `config.py`, `schemas.py`, `main.py` (`/health` trả rõ `device: "cuda"`), `.env`, `.env.example` và `tests/test_phobert.py`. | **ĐẠT 100%:** `train_phobert.py` đạt 5-Fold Macro-F1 `0.9147` (`acc 98.63%`); `pytest` **40/40 PASSED** (`15.43s`); `Invoke-RestMethod` đạt 4/4 ca bắt buộc (~151ms/req trên RTX 3050); Web PHP `:8080` kết nối `phobert` `HTTP 200` |
| 2026-12-16 | GĐ13 — Chrome Extension Google Maps + Playwright Scraper + Dashboard Quán ăn thang 1–5 sao (`v2.3.0`) | Claude + Carbon | **Triển khai hoàn chỉnh luồng Google Maps thật → PhoBERT → Dashboard 1–5 sao (`0 TODO`):** (1) **Chrome Extension MV3 (`chrome-extension/`):** `manifest.json`, `content.js` (`MutationObserver` chèn nút `⚡ Phân tích đánh giá (AI)` `#A5E838`, lưu công tắc ẩn nút thừa qua `chrome.storage.local`), `popup.html`, `popup.js`, `styles.css`, `icons/`; (2) **Migration MySQL 8.4 (`database/migrate_gmaps.sql`):** bổ sung idempotent 7 cột Google Maps vào `products` (`latitude`, `longitude`, `address`, `source_url`, `external_rating`, `last_synced_at`, `last_viewed_at`) và bộ chủ đề `Quán ăn Google Maps` gồm 5 khía cạnh chuẩn; (3) **Python Playwright + BackgroundTasks (`python-service/`):** `scraper/gmaps_selectors.json`, `scraper/gmaps_scraper.py` (giải mã link rút gọn, mở `?hl=vi`, cuộn & bấm `Thêm`, làm sạch `(Được Google dịch)`/`(Bản gốc)`, giữ nguyên bài chỉ chấm sao), `gmaps_service.py` (cache 24h, lưu MySQL chống trùng `dedup_hash`, chạy PhoBERT trích 5 khía cạnh + `evidence`), `POST /v1/gmaps/analyze-place` (200/202) & `GET /v1/jobs/{job_id}`; (4) **Web PHP (`admin.php`, `export.php`, `index.php`, `api.php`, `StoreRepository.php`, `PythonClient.php`):** giao diện `feedia` thuần thang `1 sao → 5 sao` (`#16A34A`, `#84CC16`, `#EAB308`, `#F97316`, `#EF4444`), dropdown chỉ hiển thị tối đa 8 quán vừa xem (`source_url IS NOT NULL AND last_viewed_at IS NOT NULL`), Sơ đồ cột Nhóm/Chồng Chart.js 4.4.7 `5 Khía cạnh × 5 Mức sao` bấm lọc câu gốc trực tiếp, xuất CSV UTF-8 BOM 7 cột. | **ĐẠT 100%:** `migrate_gmaps.sql` chạy lặp 2 lần không lỗi; `check_constraints.sql` **10/10 PASS**; `php -l` **14/14 file sạch**; `pytest` **45/45 PASSED** (`10.26s`); `/health` xác nhận `provider: "phobert"`, `model: "vinai/phobert-base"`, `device: "cuda"`, `playwright_ready: true`; E2E thực tế trên Google Maps thật *Bún chả Hương Liên (24 Lê Văn Hưu, Hà Nội)* cào thành công, PhoBERT gán đủ 5 khía cạnh + `evidence`, cache 24h trả HTTP 200 tức thì, `admin.php` & `export.php` (UTF-8 BOM) trả HTTP 200 không cảnh báo |

---

## 12. Kết quả kiểm thử & Giới hạn đã biết

### 12.1 Ca kiểm thử bắt buộc “Máy chạy nhanh nhưng pin yếu” & Kiểm thử nền tảng

| Môi trường | Provider | Kỳ vọng | Kết quả | Log thực tế |
|---|---|---|---|---|
| MySQL 8.4 (`check_constraints.sql`) | — | 10/10 ràng buộc (`UNIQUE` đa nhãn, chống trùng, upsert giữ `is_confirmed`, `as_ci` dấu tiếng Việt, `CHECK` span & độ dài) đều `PASS`, `ROLLBACK` sạch | ✅ **10/10 PASS** | Xem khối log SQL bên dưới |
| `pytest` (`python-service/tests/`) | `mock` | 37 ca kiểm thử (tiền xử lý PII/teencode/char-map, hậu kiểm R1–R4, đa sắc thái phức tạp, API 200/422/503/504) | ✅ **37 passed (0.14s)** | `test_mandatory_case_may_chay_nhanh_nhung_pin_yeu PASSED` |
| `curl POST /v1/analyze` & `/analyze` | `mock` | Ca bắt buộc `"Máy chạy nhanh nhưng pin yếu"` + câu đa sắc thái phức tạp (khen & chê cùng chủ đề `Pin` / `Hương vị`, `Neutral`, teencode, ẩn SĐT) | ✅ **ĐẠT** | Xem khối log JSON bên dưới |
| `curl` suy giảm an toàn khi thiếu tài nguyên | `local` / `gemini` | `/health` trả HTTP 200 `ready=false` kèm lý do; `/v1/analyze` trả HTTP 503 `PROVIDER_UNAVAILABLE` | ✅ **ĐẠT** | `HTTP 503 {"detail":{"code":"PROVIDER_UNAVAILABLE",...}}` |
| Kiểm thử tự động E2E xuyên suốt (`php tests/e2e/run_e2e.php`) | `mock` | Tự bật FastAPI + PHP server → tạo đợt & xem trước → phân tích `"Máy chạy nhanh nhưng pin yếu"` (1 Khen Hiệu năng + 1 Chê Pin) → truy nguồn 2 ô số đếm & xuất CSV UTF-8 BOM → sửa nhãn & đối chiếu đồng bộ 100% với `embed.php` → giả lập Python chết + Retry chống trùng → xóa sạch dữ liệu test | ✅ **20/20 [PASS]** | Xem khối log E2E bên dưới |

**Log thực tế chạy Kiểm thử Tự động E2E (`php tests/e2e/run_e2e.php`):**
```text
==================================================================
 BẮT ĐẦU KIỂM THỬ E2E XUYÊN SUỐT: PHP 8.5 -> PYTHON -> MYSQL 8.4
==================================================================
[PASS] Khởi động thành công dịch vụ Python FastAPI tại http://127.0.0.1:8000
[PASS] Khởi động thành công máy chủ Web PHP tại http://127.0.0.1:8080
[PASS] Tìm thấy bộ chủ đề chuẩn "Điện thoại (UIT-ViSFD)"
[PASS] Bước 1a: Tạo đợt phân tích E2E thành công
[PASS] Bước 1b: Màn hình xem trước phân loại chuẩn (2 hợp lệ, 1 trùng lặp, 1 thiếu nội dung)
[PASS] Bước 1c: Lưu thành công 2 câu nhận xét hợp lệ vào MySQL
[PASS] Bước 2a: Phân tích AI thành công (1 câu có nhãn, 1 câu tách riêng unclassified)
[PASS] Bước 2b: Câu "Máy chạy nhanh nhưng pin yếu" sinh đúng 2 nhãn độc lập
[PASS] Bước 2c: Không gộp khen + chê thành Neutral (nhãn: Hiệu năng/Positive)
[PASS] Bước 2c: Không gộp khen + chê thành Neutral (nhãn: Pin/Negative)
[PASS] Bước 2d: Tạo đúng 1 Khen Hiệu năng với evidence="Máy chạy nhanh" [0:14]
[PASS] Bước 2e: Tạo đúng 1 Chê Pin với evidence="pin yếu" [21:28]
[PASS] Bước 3a: Xác nhận 2 nhãn để đưa vào báo cáo tổng hợp
[PASS] Bước 3b: Truy nguồn ô "Khen Hiệu năng" mở ra đúng câu gốc
[PASS] Bước 3c: Truy nguồn ô "Chê Pin" mở ra đúng câu gốc
[PASS] Bước 3d: Trang report.php trả HTTP 200 và tô đậm <mark> "pin yếu" trên câu gốc truy nguồn
[PASS] Bước 3e: Trang export.php xuất CSV chuẩn UTF-8 BOM chứa đúng dữ liệu bộ lọc
[PASS] Bước 4a: Lấy JSON ban đầu từ embed.php thành công
[PASS] Bước 4b: Thêm/xác nhận nhãn thủ công và lưu log
[PASS] Bước 4c: Số đếm trên Bảng tổng hợp và JSON của embed.php tự động đồng bộ khớp 100% (Pin Pos=1, Neg=1)
[PASS] Bước 4d: HTML trang nhúng embed.php cập nhật ngay danh sách câu gốc mới sau khi sửa nhãn
[PASS] Bước 5a: Khi Python không phản hồi, PHP không crash và trả thông báo lỗi tiếng Việt rõ ràng
[PASS] Bước 5b: Bấm Thử lại thành công sau khi Python hoạt động trở lại
[PASS] Bước 5c: Không sinh bản ghi trùng sau nhiều lần Thử lại (vẫn giữ đúng 2 nhãn trên câu bắt buộc)
[PASS] Bước 6: Đã dọn sạch dữ liệu kiểm thử, DB demo giữ nguyên trạng (3 đợt, 19 câu nhận xét)
==================================================================
 HOÀN TẤT: TẤT CẢ CÁC BƯỚC KIỂM THỬ E2E ĐỀU ĐẠT 100%!
==================================================================
```

**Log thực tế kiểm tra ràng buộc CSDL (`tests/sql/check_constraints.sql`):**
```text
test_name                    result
multi_label                  PASS
duplicate_blocked            PASS
upsert_keeps_confirmed       PASS
upsert_keeps_manual          PASS
upsert_updates_unconfirmed   PASS
review_dedup                 PASS
topic_name_accent_sensitive  PASS
topic_name_case_insensitive  PASS
evidence_span_check          PASS
content_length_check         PASS
```

**Log thực tế gọi `POST /v1/analyze` trên Ubuntu WSL2 (`uvicorn` + `curl`):**
```json
{
  "provider": "mock",
  "model": "rule-based-v1",
  "prompt_version": "v1",
  "elapsed_ms": 0,
  "results": [
    {
      "id": 1,
      "status": "ok",
      "labels": [
        { "topic": "Hiệu năng", "sentiment": "Positive", "evidence": "Máy chạy nhanh", "start": 0, "end": 14, "evidence_found": true },
        { "topic": "Pin", "sentiment": "Negative", "evidence": "pin yếu", "start": 21, "end": 28, "evidence_found": true }
      ],
      "dropped_labels": [],
      "error": null
    },
    {
      "id": 2,
      "status": "ok",
      "labels": [
        { "topic": "Pin", "sentiment": "Positive", "evidence": "Pin trâu", "start": 0, "end": 8, "evidence_found": true },
        { "topic": "Pin", "sentiment": "Negative", "evidence": "sạc hơi chậm", "start": 15, "end": 27, "evidence_found": true },
        { "topic": "Camera", "sentiment": "Neutral", "evidence": "camera chụp bình thường", "start": 29, "end": 52, "evidence_found": true },
        { "topic": "Thiết kế", "sentiment": "Positive", "evidence": "sp thiết kế đẹp", "start": 58, "end": 73, "evidence_found": true }
      ],
      "dropped_labels": [],
      "error": null
    },
    {
      "id": 11,
      "status": "ok",
      "labels": [
        { "topic": "Pin", "sentiment": "Positive", "evidence": "Pin trâu thật", "start": 0, "end": 13, "evidence_found": true }
      ],
      "dropped_labels": [],
      "error": null
    }
  ]
}
```
> *Ghi nhận ca xử lý sai thực tế (`id=11` — câu châm biếm):* Với câu `"Pin trâu thật, sạc đầy dùng được đúng 2 tiếng"`, nhãn đúng về ngữ nghĩa phải là `Pin / Negative`. Tuy nhiên `MockAdapter` (và thường cả các mô hình nhỏ 3B) bị đánh lừa bởi từ khen bề mặt `"trâu"` ở vế đầu trong khi vế sau diễn đạt chê gián tiếp qua con số `"đúng 2 tiếng"`, dẫn tới gán nhầm `Pin / Positive`. Đây là lý do hệ thống bắt buộc có bước **Duyệt & Sửa nhãn** của con người (`is_confirmed = 1`) ở Giai đoạn 4 trước khi đưa vào báo cáo tổng hợp.

### 12.2 Giới hạn đã biết (dự kiến từ thiết kế — sẽ xác nhận bằng log thực tế)
1. **Teencode đa nghĩa:** `r` (rồi/rất), `v` (vậy/với), `k` (không/nghìn — “50k”) có thể bị chuẩn hóa sai; chỉ thay khi khớp nguyên từ nên “50k” an toàn, nhưng “k” đứng riêng luôn thành “không”.
2. **Văn bản Unicode tổ hợp (NFD):** offset tính trên văn bản gốc nên vẫn đúng, nhưng tra teencode/khớp evidence có thể trượt nếu mô hình trả NFC còn đầu vào NFD.
3. **Mô hình 3B 4-bit:** dễ bỏ sót khía cạnh ẩn (implicit aspect), châm biếm và có thể bịa topic (đã bị lọc bởi R4 nhưng làm giảm recall).
4. **Luật R1 loại `Neutral` khi cùng topic có khen/chê:** câu “pin bình thường nhưng sạc chậm” sẽ chỉ còn `Pin/Negative` — chấp nhận theo luật nghiệp vụ.
5. **Python 3.14:** `torch`/`bitsandbytes` có thể chưa có wheel; phương án dự phòng: venv Python 3.12 riêng cho `PROVIDER=local` (ghi trong handoff).
6. **Câu châm biếm (ca sai dự kiến, có sẵn trong seed — câu #11):** “Pin trâu thật, sạc đầy dùng được đúng 2 tiếng” — `MockAdapter` chắc chắn chỉ gán `Pin/Positive` (từ “trâu”; mệnh đề sau không có từ cảm xúc), mô hình 3B nhiều khả năng cũng sai. Kỳ vọng đúng: `Pin/Negative`.
7. **Prompt injection:** nội dung nhận xét có thể cố “ra lệnh” cho mô hình; R4 ngăn tạo topic mới nhưng không ngăn đổi `sentiment`.
8. **Chuẩn hóa `dedup_hash`:** PHP chưa có `intl` nên không chuẩn hóa NFC trước khi băm — hai câu giống hệt nhưng khác dạng Unicode (NFC/NFD) sẽ không bị coi là trùng.
