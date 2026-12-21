# Customer Feedback Analyzer — Phân tích Phản hồi Đa lĩnh vực Google Maps (ABSA + Chatbot AI)

> Bài tập lớn môn **Phát triển phần mềm mã nguồn mở** — Nhóm 6.
> Kiến trúc **Chrome Extension đọc DOM Google Maps trực tiếp (0 Playwright) → FastAPI Dual-Model AI (PhoBERT + Vietnamese Bi-Encoder) & Chatbot LLM Qwen2.5 (Ollama RAG) → Dashboard Quản trị Đa lĩnh vực PHP 8.5 + MySQL 8.4**.

| Hạng mục | Giá trị |
|---|---|
| Trạng thái | 🟢 **Hoàn thiện v3.0.0** — Chrome Extension đọc DOM trực tiếp (0 Playwright) · Dual-Model AI (`vinai/phobert-base` + `bkai-foundation-models/vietnamese-bi-encoder`) trên CUDA · Chatbot AI `Qwen2.5-3B` (Ollama RAG MySQL) · `pytest` 47/47 PASS |
| Giấy phép | **MIT** ([LICENSE](LICENSE)) |
| Môi trường kiểm chứng | Windows PowerShell + Ubuntu WSL2 · NVIDIA GeForce RTX 3050 (6GB VRAM) · PHP `8.5` · MySQL `8.4` · Python `3.12` (`.venv`) · Ollama (`huihui_ai/qwen2.5-abliterate:3b`) |
| Tài liệu kỹ năng & công cụ | [skill.md](skill.md) · [CHANGELOG.md](CHANGELOG.md) · [CONTRIBUTING.md](CONTRIBUTING.md) |

---

## 1. Kiến trúc hệ thống & Phân công 3 thành viên

```mermaid
flowchart LR
    EXT["Chrome Extension (Manifest V3)<br/>Đọc DOM Google Maps + Popover<br/>(Người 3: Giao diện)"] -->|"POST /v1/gmaps/ingest-and-analyze<br/>(Background Worker)"| PY["FastAPI Python (:8000)<br/>Dual-Model: PhoBERT + Bi-Encoder<br/>& Chatbot LLM Qwen2.5 (Ollama)<br/>(Người 1: AI Python)"]
    PY <-->|"pymysql utf8mb4"| DB[("MySQL 8.4<br/>feedback_db — 9 bảng<br/>(Người 2: PHP + CSDL)")]
    PHP["Web PHP 8.5 (:8080)<br/>api.php · export.php · StoreRepository<br/>(Người 2: PHP + CSDL)"] <-->|"PDO utf8mb4"| DB
    PHP <-->|"cURL JSON<br/>/v1/chat · /v1/gmaps/reanalyze"| PY
    UI["Dashboard Đa lĩnh vực (admin.php)<br/>2 Biểu đồ Chart.js + Chatbot AI<br/>(Người 3: Giao diện)"] <--> PHP
```

### Bản sao đóng gói theo 3 thành viên (tại thư mục gốc dự án)
| Thư mục | Thành viên | Tỷ trọng | Phạm vi đóng gói |
|---|---|---|---|
| `NVT/` | **Nguyễn Văn Thành** (Người 1) | **40%** | **AI Python & Chatbot AI:** `python-service/` (Dual-Model `PhoBERT + Bi-Encoder`, `category_router.py`, `gmaps_service.py`, `preprocessor.py`, `postprocessor.py`, `chat_service.py` Qwen2.5 Ollama RAG, `tests/` 47 pytest), `php-app/src/AdminChatbot.php` (Chatbot fallback), `tests/sql/`, `tests/e2e/`, `.github/workflows/ci.yml`. |
| `LMH/` | **Lê Minh Hoàng** (Người 2) | **30%** | **PHP Backend + CSDL + Nhập dữ liệu:** `php-app/config.example.php`, `php-app/src/` (`bootstrap.php`, `Database.php`, `PythonClient.php`, `Highlighter.php`, `StoreRepository.php`, `FeedbackRepository.php`, `ReportFilter.php`), `php-app/public/api.php`, `php-app/public/export.php`, toàn bộ `database/` (`schema.sql`, `migrate_multidomain_gmaps.sql`, `seed_*.sql`, `reset_data.sql`) và `data/samples/` (`UIT-ViSFD`). |
| `NVTu/` | **Nguyễn Văn Tuấn** (Người 3) | **30%** | **Giao diện & Đầu ra dùng lại:** `chrome-extension/` (Manifest V3 đọc DOM Google Maps + Popover cấu hình), `php-app/public/admin.php` (Dashboard Đa lĩnh vực + 2 biểu đồ Chart.js + giao diện Chatbot AI), `php-app/public/index.php`, `php-app/public/embed.php`, `php-app/public/assets/` (Tailwind offline, Chart.js 4.4.7, Lucide), `docs/embed-demo.html` và bộ tài liệu OSS (`README.md`, `skill.md`, `LICENSE`, ...). |

---

## 2. Tính năng nổi bật

1. **Chrome Extension đọc DOM trực tiếp (Manifest V3 — bỏ hoàn toàn Playwright):**
   - Chèn nút **`⚡ Phân tích đánh giá (AI)`** (`#A5E838`) ngay trên trang chi tiết địa điểm Google Maps (`/maps/place/`).
   - Bấm nút mở **Popover cấu hình**: chọn số lượng (`30 / 50 / 100 / 300` + `Chỉ đếm bài có nội dung chữ`), chế độ thời gian (`Mới nhất / Nổi bật nhất / 7 ngày / 30 ngày`), mức sao ưu tiên (`Tất cả / 4–5★ / 1–2★`).
   - Gửi JSON qua `background.js` (tránh Mixed Content) về `http://127.0.0.1:8000/v1/gmaps/ingest-and-analyze` và tự mở Dashboard `admin.php?product_code=...`.
2. **Lõi AI tách đôi (Dual-Model Pipeline):**
   - **Mô hình 1 (Cảm xúc):** `vinai/phobert-base` (MIT) phân loại `Positive / Neutral / Negative` trên từng mệnh đề đã tách từ (`pyvi`).
   - **Mô hình 2 (Định tuyến chủ đề động):** `bkai-foundation-models/vietnamese-bi-encoder` tính cosine similarity theo 5 bộ chủ đề chuẩn (*Ẩm thực*, *Lưu trú*, *Mua sắm*, *Dịch vụ & Công cộng*, *Toàn năng*).
   - **Chống lọt câu:** Mệnh đề có cảm xúc rõ nhưng không khớp chủ đề cụ thể tự động gán vào **`Đánh giá chung`**.
   - **Minh bạch dữ liệu:** Tự cắt phần `(Bản gốc)...` của review Google dịch; bài trống chữ / chỉ emoji được tách thành `analysis_status = 'star_only'` (giữ sao tổng, bỏ qua AI).
3. **Dashboard Đa lĩnh vực (`admin.php`) + Chatbot AI Qwen2.5:**
   - Dropdown lịch sử tối đa 10 địa điểm vừa xem, Sample Scope Badge, Bộ chuyển đổi Chủ đề động (`POST /v1/gmaps/reanalyze`), 4 thẻ KPI (gồm **Cảnh báo lệch pha sao & chữ**).
   - 2 biểu đồ Chart.js tách bạch: **Cảm xúc AI theo từng Chủ đề** (Nhóm/Chồng, bấm cột để lọc) và **Phân bố mức sao `5★ → 1★`**.
   - **Trợ lý Chatbot AI (`💬 Trợ lý AI`)** dùng LLM **Qwen2.5-3B** qua **Ollama** kết hợp RAG dữ liệu thật từ MySQL (tự động fallback sang `AdminChatbot.php` nếu Ollama tắt).
   - Xuất CSV UTF-8 BOM chuẩn Excel đủ **11 cột** (`export.php`).

---

## 3. Hướng dẫn Cài đặt & Chạy Dự án (Windows PowerShell + WSL2)

### 3.1. Yêu cầu môi trường
- **Python 3.12+** (có GPU NVIDIA CUDA càng nhanh; máy không GPU vẫn chạy bình thường trên CPU).
- **MySQL 8.4** (trên Windows hoặc Ubuntu WSL2, cổng `3306`).
- **PHP 8.5** (kèm extension `pdo_mysql`, `curl`, `mbstring`).
- **Ollama** (cho Chatbot AI Qwen2.5): tải tại https://ollama.com.
- **Google Chrome** (để nạp Chrome Extension Manifest V3).

### 3.2. Bước 1 — Cấu hình biến môi trường (`.env`)
Sao chép `.env.example` thành `.env` ở thư mục gốc dự án (`d:\BTL_GP6\.env`) và kiểm tra các thông số:
```env
PROVIDER=phobert
PHOBERT_MODEL=vinai/phobert-base
BI_ENCODER_MODEL=bkai-foundation-models/vietnamese-bi-encoder
PHOBERT_TOPIC_THRESHOLD=0.55

OLLAMA_URL=http://127.0.0.1:11434
OLLAMA_MODEL=huihui_ai/qwen2.5-abliterate:3b
OLLAMA_TIMEOUT_S=90

ANALYZER_URL=http://127.0.0.1:8000
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=feedback_db
DB_USER=feedback_user
DB_PASS=123456
```

### 3.3. Bước 2 — Khởi tạo & Nâng cấp CSDL MySQL 8.4
Mở terminal WSL2 (hoặc MySQL CLI trên Windows), tạo CSDL `feedback_db` và chạy lần lượt 2 file SQL:
```bash
# 1. Tạo bảng lõi (chỉ chạy lần đầu khi DB còn trống)
mysql --default-character-set=utf8mb4 -h 127.0.0.1 -u feedback_user -p123456 feedback_db < database/schema.sql

# 2. Chạy migration Đa lĩnh vực Google Maps (idempotent 100%, chạy lại nhiều lần không lỗi)
mysql --default-character-set=utf8mb4 -h 127.0.0.1 -u feedback_user -p123456 feedback_db < database/migrate_multidomain_gmaps.sql
```

### 3.4. Bước 3 — Cài đặt Python `.venv` & Tải mô hình Ollama
Mở **Windows PowerShell** tại thư mục gốc `d:\BTL_GP6`:
```powershell
cd d:\BTL_GP6\python-service
python -m venv .venv
.\.venv\Scripts\Activate.ps1

# Cài PyTorch bản CUDA 12.4 (hoặc bỏ --index-url nếu dùng CPU)
pip install torch --index-url https://download.pytorch.org/whl/cu124
pip install -r requirements-phobert.txt
```
Tải mô hình LLM cho Chatbot AI trên Ollama (chỉ cần chạy 1 lần):
```powershell
ollama pull huihui_ai/qwen2.5-abliterate:3b
```

### 3.5. Bước 4 — Khởi chạy 2 dịch vụ Backend & Web
**Terminal 1 (PowerShell) — Khởi chạy FastAPI Dual-Model AI (`http://127.0.0.1:8000`):**
```powershell
cd d:\BTL_GP6\python-service
.\.venv\Scripts\uvicorn.exe main:app --host 127.0.0.1 --port 8000
```
*Kiểm tra sẵn sàng:* Mở `http://127.0.0.1:8000/health` → thấy `"ready": true`, `"bi_encoder_ready": true`.

**Terminal 2 (WSL2 hoặc PowerShell có PHP 8.5) — Khởi chạy Web Dashboard (`http://127.0.0.1:8080`):**
```bash
# Trên WSL2:
php -S 0.0.0.0:8080 -t /mnt/d/BTL_GP6/php-app/public
```
*(Hoặc trên Windows nếu cài PHP bản Windows: `php -S 127.0.0.1:8080 -t d:\BTL_GP6\php-app\public`)*

### 3.6. Bước 5 — Cài đặt Chrome Extension & Sử dụng
1. Mở Chrome → truy cập `chrome://extensions` → bật **Developer mode** (góc trên phải).
2. Bấm **Load unpacked** → chọn thư mục `d:\BTL_GP6\chrome-extension`.
3. Mở https://www.google.com/maps, chọn bất kỳ địa điểm nào (nhà hàng, khách sạn, cửa hàng, bệnh viện...) có URL chứa `/maps/place/`.
4. Bấm nút xanh chanh **`⚡ Phân tích đánh giá (AI)`** → chọn phạm vi mẫu trên Popover → bấm **Bắt đầu thu thập & Phân tích**.
5. Khi xong, trình duyệt tự mở Dashboard `http://127.0.0.1:8080/admin.php?product_code=...`. Bấm nút **`💬 Trợ lý AI`** góc dưới phải để hỏi đáp trực tiếp với Qwen2.5 về địa điểm đang xem.

---

## 4. Chạy Kiểm thử Tự động (`pytest` & PHP Lint)

```powershell
# Kiểm thử Python (47 test gồm 4 kịch bản thực tế Đa lĩnh vực + PhoBERT + Bi-Encoder)
cd d:\BTL_GP6\python-service
.\.venv\Scripts\pytest.exe -v tests/test_multidomain_gmaps.py tests/test_phobert.py tests/test_preprocessor.py tests/test_postprocessor.py tests/test_api.py
```

```bash
# Kiểm tra cú pháp toàn bộ tệp PHP
php -l php-app/src/StoreRepository.php
php -l php-app/src/PythonClient.php
php -l php-app/src/AdminChatbot.php
php -l php-app/public/admin.php
php -l php-app/public/api.php
php -l php-app/public/export.php
```

---

## 5. Giấy phép & Mã nguồn mở
Dự án phát hành dưới giấy phép **MIT** ([LICENSE](LICENSE)). Toàn bộ công cụ, thư viện, mô hình AI và giấy phép thành phần được kiểm toán chi tiết tại [skill.md](skill.md).
