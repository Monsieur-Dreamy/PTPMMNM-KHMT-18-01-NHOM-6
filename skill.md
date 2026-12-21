# HỒ SƠ CÔNG CỤ, CÔNG NGHỆ & KỸ NĂNG SỬ DỤNG TRONG DỰ ÁN (`skill.md`)

> Tài liệu tổng hợp **đầy đủ và trung thực 100%** toàn bộ công cụ phát triển, ngôn ngữ, thư viện mã nguồn mở, mô hình AI, cơ sở dữ liệu và quy trình kiểm thử được sử dụng trong dự án **Customer Feedback Analyzer — Phân tích Phản hồi Đa lĩnh vực Google Maps (v3.0.0)**.

---

## 1. Kiến trúc công nghệ tổng thể (Tech Stack)

| Tầng hệ thống | Công nghệ / Công cụ chính | Phiên bản | Giấy phép | Vai trò thực tế |
|---|---|---|---|---|
| **Thu thập dữ liệu (Client)** | **Chrome Extension (Manifest V3)** — Vanilla JS, `MutationObserver`, Service Worker (`background.js`), CSS3 | MV3 | **MIT** | Đọc trực tiếp DOM Google Maps (`/maps/place/`), Popover cấu hình mẫu, vượt Mixed Content/CSP không cần Playwright |
| **Dịch vụ AI (Python)** | **Python** + **FastAPI** + **Uvicorn** + **Pydantic v2** | Python `3.12` · FastAPI `0.115+` | **PSF / MIT / BSD-3** | Cung cấp REST API `/health`, `/v1/analyze`, `/v1/gmaps/ingest-and-analyze`, `/v1/gmaps/reanalyze`, `/v1/chat` |
| **Dual-Model ABSA** | **`vinai/phobert-base`** + **`bkai-foundation-models/vietnamese-bi-encoder`** + **`pyvi`** + **PyTorch CUDA 12.4** | Torch `2.6.0+cu124` · Transformers `4.57.6` | **MIT / Apache-2.0 / BSD-3** | Mô hình 1 phân loại cảm xúc (`Positive/Neutral/Negative`); Mô hình 2 tính cosine similarity định tuyến chủ đề động + nhãn `Đánh giá chung` |
| **Chatbot AI (LLM + RAG)** | **Ollama** (`huihui_ai/qwen2.5-abliterate:3b`) + RAG truy vấn MySQL trực tiếp | Ollama Local · Qwen2.5 3B Q4_K_M | **MIT / Qwen Research** | Hiểu ngôn ngữ tự nhiên tiếng Việt, tổng hợp điểm chê/khen/lệch pha & giải đáp thắc mắc trên `admin.php` |
| **Backend Web & API** | **PHP 8.5** (thuần, không framework) — `PDO`, `cURL`, `mbstring`, `json` | PHP `8.5.4` | **PHP-3.01** | Quản lý truy vấn tổng hợp (`StoreRepository.php`), kết nối FastAPI (`PythonClient.php`), highlight Unicode (`Highlighter.php`), xuất CSV UTF-8 BOM (`export.php`), Chatbot fallback (`AdminChatbot.php`) |
| **Cơ sở dữ liệu** | **MySQL Community Server** (InnoDB, `utf8mb4`, `utf8mb4_0900_as_ci`) | MySQL `8.4.13` | **GPLv2** *(DBMS độc lập)* | Lưu trữ 9 bảng (`topic_sets`, `topics`, `products`, `batches`, `analysis_runs`, `reviews`, `review_meta`, `review_labels`, `label_edit_logs`) |
| **Giao diện Dashboard** | **Tailwind CSS (Offline)** + **Chart.js** + **Lucide Icons** | Tailwind `3.x` · Chart.js `4.4.7` | **MIT / ISC** | Dashboard Đa lĩnh vực `admin.php` (2 biểu đồ tách bạch, 4 KPI, Drawer duyệt nhãn, khung Chatbot AI nổi) & biểu đồ nhúng `embed.php` |
| **Hệ điều hành & Hạ tầng** | **Windows PowerShell 5.1** + **Ubuntu WSL2** + **NVIDIA CUDA** (RTX 3050 6GB VRAM) | Windows 11 / WSL2 | — | Chạy song song FastAPI GPU (`.venv`), Ollama GPU (`:11434`), MySQL (`:3306`) và PHP 8.5 (`:8080`) |

---

## 2. Chi tiết Thư viện Python (`python-service/`)

| Gói Python | Vai trò |
|---|---|
| `fastapi`, `uvicorn[standard]`, `pydantic` | Khung REST API, CORS (`127.0.0.1:8080`, `chrome-extension://*`), kiểm tra lược đồ JSON |
| `torch` (`cu124`), `transformers`, `tokenizers`, `sentencepiece` | Nạp và chạy suy luận GPU cho `vinai/phobert-base` và `bkai-foundation-models/vietnamese-bi-encoder` |
| `pyvi` (`ViTokenizer.tokenize`) | Tách từ tiếng Việt chuẩn đầu vào cho PhoBERT & Vietnamese Bi-Encoder |
| `scikit-learn`, `joblib`, `numpy` | Chạy đầu phân loại cảm xúc (`sentiment_head.joblib`) và tính Cosine Similarity chuẩn hóa L2 |
| `pymysql` | Kết nối trực tiếp MySQL 8.4 (`feedback_db`) để lưu bài đánh giá, nhãn AI và truy vấn ngữ cảnh RAG cho Chatbot |
| `httpx` | Gọi HTTP tới Ollama (`/api/tags`, `/api/chat`) và dùng cho `FastAPI TestClient` |
| `python-dotenv` | Nạp cấu hình tập trung từ file `.env` ở gốc dự án |
| `pytest` | Kiểm thử tự động toàn diện (47/47 test cases PASS) |

---

## 3. Công cụ Phát triển, Kiểm thử & Tự động hóa

| Nhóm công cụ | Công cụ cụ thể | Công dụng |
|---|---|---|
| **IDE & AI Agent** | Antigravity IDE (`read_file`, `write_file`, `edit_file`, `run_command`, `manage_task`, `search_web`) | Phát triển, tái cấu trúc kiến trúc, chạy kiểm thử và kiểm toán mã nguồn |
| **Kiểm thử Python** | `pytest` (`test_multidomain_gmaps.py`, `test_phobert.py`, `test_preprocessor.py`, `test_postprocessor.py`, `test_api.py`) | Kiểm chứng 4 kịch bản thực tế Đa lĩnh vực, Dual-Model AI, tách `star_only`, lọc `(Bản gốc)` và toàn bộ luật R1–R4 |
| **Kiểm thử PHP & JS** | `php -l`, `node --check`, `Invoke-WebRequest` | Kiểm tra cú pháp PHP 8.5, cú pháp JavaScript trên `admin.php` và kiểm thử live HTTP endpoint (`/health`, `/v1/chat`, `/admin.php`, `/api.php`) |
| **Kiểm thử CSDL & CI/CD** | `mysql` CLI, `tests/sql/check_constraints.sql`, `tests/e2e/run_e2e.php`, GitHub Actions (`.github/workflows/ci.yml`) | Xác minh idempotent migration 2 lần liên tiếp, ràng buộc `UNIQUE(review_id, topic_id, sentiment)` và quy trình CI |
| **Quản lý mã nguồn** | `Git`, `.gitignore` | Quản lý phiên bản, chặn đẩy `.env`, `.venv`, trọng số mô hình nặng và file tạm |

---

## 4. Kỹ năng & Nguyên tắc Kỹ thuật áp dụng

- **Xử lý ngôn ngữ tự nhiên tiếng Việt (ABSA):** Tách mệnh đề theo liên từ đối lập (`nhưng`, `nhma`, `tuy nhiên`, `mỗi tội`...), ẩn danh PII (SĐT/Email), chuẩn hóa teencode kèm bảng ánh xạ `char_map` bảo toàn tọa độ `[start:end]` chuẩn Unicode code point (hỗ trợ cả emoji).
- **Chống nhiễu & Minh bạch thống kê:** Tách bạch hoàn toàn biểu đồ **Cảm xúc AI theo chủ đề** và biểu đồ **Phân bố mức sao tổng quan**, không gán sao tổng vào khía cạnh; tách `star_only` khỏi `unclassified`; phát hiện tự động **lệch pha sao & chữ**.
- **RAG (Retrieval-Augmented Generation) cục bộ:** Truy xuất thống kê + trích đoạn thực tế từ MySQL đưa vào System Prompt của **Qwen2.5-3B** trên Ollama để tổng hợp câu trả lời tự nhiên, kèm fallback an toàn về `AdminChatbot.php`.
- **An toàn dữ liệu & Idempotent:** Mọi migration SQL đều kiểm tra `information_schema.COLUMNS` trước khi `ALTER TABLE` (tương thích MySQL 8.4); mọi ghi nhãn AI dùng Upsert `ON DUPLICATE KEY UPDATE` bảo vệ nhãn đã duyệt thủ công (`is_confirmed = 1`).
