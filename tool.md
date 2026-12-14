# BÁO CÁO KIỂM TOÁN CÔNG CỤ, THƯ VIỆN & TUÂN THỦ QUY TẮC (`tool.md`)

> Tài liệu này liệt kê **đầy đủ và trung thực 100%** toàn bộ công cụ AI Agent, lệnh hệ thống, ngôn ngữ lập trình, thư viện bên thứ ba, mô hình AI, bộ dữ liệu và tài nguyên mạng ngoài đã được sử dụng trong dự án **Customer Feedback Analyzer & eCommerce ABSA Dashboard**, nhằm phục vụ rà soát quy định môn **Phát triển phần mềm mã nguồn mở** và các luật bất biến trong **Master Prompt**.

---

## 1. Các công cụ AI Agent & Lệnh hệ thống đã thực thi trong quá trình phát triển

Trong suốt quá trình thiết kế, viết mã, kiểm thử và vận hành dự án trên Antigravity IDE, hệ thống chỉ sử dụng **8 công cụ chuẩn** dưới đây (đối chiếu trực tiếp từ nhật ký phiên làm việc):

| # | Tên công cụ Agent | Mục đích sử dụng thực tế | Trạng thái an toàn |
|---|---|---|---|
| 1 | `read_file` | Đọc tài liệu yêu cầu (`README.md`, `docs/MASTER_PROMPT.md`), lược đồ SQL, hợp đồng API FastAPI (`schemas.py`, `main.py`) và mã nguồn trước khi viết/sửa code. | An toàn 100% (chỉ đọc trong phạm vi dự án) |
| 2 | `write_file` | Tạo mới các file mã nguồn hoàn chỉnh (`database/`, `python-service/`, `php-app/`, `frontend/`, `tests/`, `.vscode/launch.json`, `tool.md`). | Không ghi đè trái phép file hệ thống ngoài dự án |
| 3 | `edit_file` | Cập nhật chính xác từng khối mã nguồn và tài liệu (`README.md`, `.gitignore`, `vite.config.ts`, `useAnalytics.ts`). | Giữ nguyên định dạng UTF-8, bảo toàn backend |
| 4 | `run_command` | Chạy các lệnh biên dịch, cài gói, nạp CSDL và kiểm thử tự động trên PowerShell & Ubuntu WSL2 (`mysql`, `pytest`, `uvicorn`, `php -l`, `php -S`, `npm install`, `npm run build`, `npm run dev`, `node`, `rsync`). | Chỉ dùng `BypassSandbox: true` cho các tác vụ cần mạng nội bộ / WSL2 hợp lệ (xem chi tiết bên dưới) |
| 5 | `manage_task` | Kiểm tra và quản lý 3 tiến trình máy chủ chạy nền (`uvicorn :8000`, `php -S :8080`, `vite :5173`). | Không để treo tiến trình mồ côi |
| 6 | `search_web` | Gọi đúng **2 lần duy nhất** ở Giai đoạn 0 để tra cứu chính xác giấy phép của mô hình `Qwen/Qwen2.5-3B-Instruct` trên Hugging Face và điều khoản trích dẫn bộ dữ liệu `UIT-ViSFD`. | Không sao chép code trái phép từ nguồn ngoài |
| 7 | `update_focus` | Hiển thị tóm tắt tác vụ hiện tại trên thanh trạng thái của cửa sổ chat. | Chỉ phục vụ giao diện người dùng |
| 8 | `update_steps` | Hiển thị danh sách bước tiến độ trực tiếp trên cửa sổ chat. | Chỉ phục vụ giao diện người dùng |

### Giải trình chi tiết các lệnh `run_command` chạy ngoài Sandbox (`BypassSandbox: true`)
Mặc định mọi lệnh kiểm tra/build cục bộ (`npm run build`, `Select-String`) đều chạy **bên trong Sandbox cách ly**. Quyền `BypassSandbox: true` chỉ được bật đúng ở 4 nhóm lệnh bắt buộc sau:
1. **Giao tiếp với Ubuntu WSL2 (`wsl -e bash ...`):** Do Sandbox của Windows chặn gọi tiến trình `wsl.exe` (`Wsl/E_ACCESSDENIED`), cần chạy ngoài Sandbox để nạp MySQL, chạy `pytest`, bật `uvicorn` (`127.0.0.1:8000`), bật `php -S` (`127.0.0.1:8080`) và đồng bộ `rsync` sang `/home/viole/customer-feedback-analyzer/`.
2. **Cài đặt gói npm (`npm install`):** Cần kết nối tới kho chính thức `registry.npmjs.org` để tải React, Vite, Tailwind, Recharts, Zustand, Lucide.
3. **Khởi chạy máy chủ Vite (`npm run dev` trên `127.0.0.1:5173`):** Theo cơ chế mạng trên Windows, server chạy trong Sandbox sẽ bị cô lập không mở được từ trình duyệt Chrome/Edge của bạn và không proxy sang cổng `8000` / `8080` được.
4. **Chạy kịch bản kiểm thử E2E qua localhost (`verify_proxy.mjs`):** Gửi request kiểm tra `127.0.0.1:5173 -> 127.0.0.1:8000`.

> **Cam kết những việc KHÔNG làm:** Không vượt quyền bảo mật, không giải/vượt CAPTCHA, không cào dữ liệu (scrape) từ sàn TMĐT thật, không tự ý `git commit` / `git push` lên remote của bạn, không cài đặt phần mềm ngầm ở cấp hệ điều hành.

---

## 2. Toàn bộ Ngôn ngữ, Công nghệ & Thư viện Phần mềm trong Dự án

Toàn bộ công nghệ sử dụng đều là **Phần mềm Mã nguồn mở (Open Source Software)** với giấy phép chuẩn **OSI-approved** (`MIT`, `Apache-2.0`, `BSD-3-Clause`, `ISC`, `PHP-3.01`, `PSF`, `GPLv2` cho dịch vụ CSDL độc lập).

### 2.1. Tầng Hệ thống & Cơ sở dữ liệu (`database/`)

| Công cụ / Phần mềm | Phiên bản | Giấy phép | Vai trò trong dự án |
|---|---|---|---|
| **Ubuntu (WSL2)** | Ubuntu Linux | GPL / Đa giấy phép OSS | Môi trường máy chủ chạy MySQL, Python FastAPI và PHP 8.5 |
| **MySQL Community Server** | `8.4.13` | **GPLv2** *(chạy dạng tiến trình DBMS độc lập qua giao thức TCP/PDO, không liên kết tĩnh vào mã nguồn MIT)* | Lưu trữ 7 bảng CSDL `feedback_db` (`utf8mb4`), ràng buộc `UNIQUE(review_id, topic_id, sentiment)` |
| **Git** | `2.x` | **GPLv2** | Quản lý phiên bản mã nguồn |

### 2.2. Tầng Dịch vụ AI Python (`python-service/`)

| Thư viện / Gói | Phiên bản | Giấy phép | Vai trò trong dự án |
|---|---|---|---|
| **Python** | `3.14.4` | **PSF License** | Ngôn ngữ thực thi dịch vụ phân tích ngôn ngữ tự nhiên |
| `fastapi` | `>=0.115` (`0.165.0`) | **MIT** | Xây dựng REST API `GET /health` và `POST /v1/analyze` |
| `uvicorn[standard]` | `>=0.30` (`0.55.0`) | **BSD-3-Clause** | ASGI HTTP Server hiệu năng cao chạy tại `127.0.0.1:8000` |
| `pydantic` | `>=2.7` (`2.14.4`) | **MIT** | Kiểm tra hợp lệ chặt chẽ dữ liệu JSON đầu vào/đầu ra |
| `python-dotenv` | `>=1.0` (`1.2.4`) | **BSD-3-Clause** | Đọc biến môi trường từ file `.env` ở gốc dự án |
| `httpx` | `>=0.27` (`0.29.0`) | **BSD-3-Clause** | HTTP Client phục vụ kiểm thử `TestClient` của FastAPI |
| `pytest` | `>=8.0` (`9.2.0`) | **MIT** | Khung kiểm thử tự động 37 test cases (`test_preprocessor`, `test_postprocessor`, `test_api`) |
| `google-genai` | `>=1.0` (`3.6.1`) | **Apache-2.0** | SDK chính thức gọi Gemini API khi người dùng cấu hình `PROVIDER=gemini` |
| `torch` *(trong `requirements-local.txt`)* | `>=2.5` | **BSD-3-Clause** | Nền tảng chạy suy luận tensor trên GPU khi bật `PROVIDER=local` |
| `transformers` *(local)* | `>=4.50` | **Apache-2.0** | Tải & chạy mô hình ngôn ngữ mở từ Hugging Face |
| `accelerate` *(local)* | `>=1.0` | **Apache-2.0** | Phân bổ mô hình lên GPU (`device_map="auto"`) |
| `bitsandbytes` *(local)* | `>=0.45` | **MIT** | Lượng tử hóa mô hình xuống 4-bit (`nf4`) để chạy vừa 6GB VRAM |

### 2.3. Tầng Web Quản lý Lô & Biểu đồ Nhúng (`php-app/`)

| Công cụ / Thư viện | Phiên bản | Giấy phép | Vai trò trong dự án |
|---|---|---|---|
| **PHP** (`cli`, `pdo_mysql`, `curl`, `mbstring`, `xml`) | `8.5.4` | **PHP-3.01** | Viết thuần (Vanilla PHP, không phụ thuộc Composer) cho ứng dụng quản lý đợt phân tích, duyệt nhãn & xuất CSV |
| **Bootstrap CSS** | `5.3.3` | **MIT** | Giao diện trang quản trị PHP (kèm file CSS dự phòng offline đầy đủ tại `php-app/public/assets/app.css`) |
| **Chart.js** + Bộ vẽ Canvas Offline | `4.4.7` | **MIT** | Vẽ biểu đồ cột tương tác tại `embed.php` (kèm bộ vẽ Canvas 2D dự phòng offline tại `php-app/public/assets/vendor/chart.umd.min.js`) |

### 2.4. Tầng Ứng dụng Frontend TMĐT & Feedia Dashboard (`frontend/`)

| Thư viện (`package.json`) | Phiên bản | Giấy phép | Vai trò trong dự án |
|---|---|---|---|
| **Node.js & npm** | `26.x` / `11.x` | **MIT / Artistic-2.0** | Môi trường biên dịch & chạy máy chủ phát triển Frontend |
| `react` & `react-dom` | `^18.3.1` | **MIT** | Thư viện lõi xây dựng 3 giao diện người dùng (Storefront, Product Detail, Feedia Admin) |
| `typescript` | `~5.6.3` | **Apache-2.0** | Kiểm tra kiểu tĩnh nghiêm ngặt (`strict: true`, `noUnusedLocals: true`) |
| `vite` & `@vitejs/plugin-react` | `^6.0.5` / `^4.3.4` | **MIT** | Công cụ đóng gói & Reverse Proxy (`/api/ai` → `:8000`, `/api/db` → `:8080`) xử lý CORS sạch sẽ |
| `tailwindcss`, `postcss`, `autoprefixer` | `^3.4.17` | **MIT** | Hệ thống thiết kế CSS cho 3 bảng màu chuẩn (*Laravel eCommerce*, *PICCOLLO*, *feedia*) |
| `react-router-dom` | `^6.28.0` | **MIT** | Điều hướng SPA giữa `/`, `/shop`, `/product/:id` và 5 màn hình `/admin/*` |
| `zustand` | `^5.0.2` | **MIT** | Quản lý trạng thái toàn cục (Giỏ hàng, Đơn hàng Verified Purchase, Đánh giá, Cấu hình AI) |
| `recharts` | `^2.15.0` | **MIT** | Biểu đồ tương tác `Sentiment Trend`, phân bố sao và phân tích theo danh mục |
| `lucide-react` | `^0.468.0` | **ISC** *(tương thích 100% MIT)* | Bộ biểu tượng vector đồng nhất trên cả Cửa hàng và Admin Dashboard |

### 2.5. Công cụ Tự động hóa CI/CD (`.github/workflows/ci.yml`)
- Sử dụng các GitHub Actions nguồn mở chuẩn: `actions/checkout@v4` (**MIT**), `actions/setup-python@v5` (**MIT**), `shivammathur/setup-php@v2` (**MIT**) và container `mysql:8.4` để tự động kiểm tra SQL + Pytest + PHP E2E khi đẩy code lên GitHub.

---

## 3. Mô hình AI & Bộ dữ liệu đã sử dụng

| Thành phần | Nguồn gốc | Giấy phép / Điều khoản | Kiểm tra tuân thủ |
|---|---|---|---|
| **`Qwen/Qwen2.5-3B-Instruct`** | Alibaba Cloud / Qwen Team (Hugging Face) | **Qwen Research License** (Miễn phí cho nghiên cứu & giáo dục phi thương mại) | Đúng tên mô hình yêu cầu trong Master Prompt; **không** đẩy file trọng số (`.safetensors`/`.bin`) vào Git (đã chặn trong `.gitignore`). |
| **`google/gemma-3-4b-it`** *(tùy chọn)* | Google DeepMind | **Gemma Terms of Use** | Chỉ liệt kê làm tùy chọn thay thế trong cấu hình `LOCAL_MODEL_ID`. |
| **`gemini-2.5-flash`** *(tùy chọn)* | Google Gemini API | **Google API Terms** | Mặc định để trống `GEMINI_API_KEY=` trong `.env.example` (không lộ bất kỳ khóa bí mật nào trong repo); văn bản gửi đi đều qua `preprocessor.py` ẩn SĐT & Email. |
| **`MockAdapter` (`rule-based-v1`)** | Tự phát triển trong `python-service/adapters/mock.py` | **MIT** | Dùng để chạy kiểm thử tự động `pytest` / CI / demo nhanh không tốn VRAM và không cần API key. |
| **Mẫu dữ liệu chuẩn `UIT-ViSFD`** | Tham chiếu cấu trúc từ UIT NLP Group (*Phan et al., KSE 2021*) | **Miễn phí cho nghiên cứu học thuật** | Repo **không** phát hành lại bộ 11.122 câu gốc của tác giả; chỉ tạo 10 câu mẫu ẩn danh tự biên soạn tại `data/samples/uit_visfd_sample.csv` kèm trích dẫn học thuật đầy đủ tại `data/samples/README.md`. |
| **Dữ liệu mẫu TMĐT (`frontend/src/mock-data/`)** | Tự biên soạn 100% (10 danh mục, 25 sản phẩm, 66 đánh giá) | **MIT** | Không cào (scrape) hay sao chép trái phép bình luận/thông tin cá nhân của người dùng thật từ bất kỳ sàn TMĐT nào. |

---

## 4. Rà soát Trung thực các Điểm Cần Lưu ý (Để Bạn Kiểm Tra Trước Khi Bảo Vệ / Nộp Bài)

Kết quả rà soát cho thấy **KHÔNG có vi phạm bản quyền, KHÔNG lộ khóa bí mật, KHÔNG phá vỡ backend hiện có và KHÔNG dùng phần mềm thương mại đóng/lậu**. Tuy nhiên, với tư cách kỹ sư kiểm toán độc lập, tôi chỉ rõ **5 điểm chi tiết** dưới đây để bạn nắm hoàn toàn chủ động khi giảng viên chấm bài:

1. **Liên kết ảnh minh họa online trên Frontend (`images.unsplash.com` & `ui-avatars.com`):**
   - Trong `frontend/src/mock-data/`, ảnh minh họa của 25 sản phẩm mẫu đang dùng URL ảnh miễn phí bản quyền từ **Unsplash** (`https://images.unsplash.com/...`) và ảnh đại diện chữ cái dùng `https://ui-avatars.com/...`.
   - *Ảnh hưởng:* Khi máy có Internet thì giao diện hiển thị ảnh sản phẩm cực kỳ sắc nét và không làm nặng dung lượng repo Git. Tuy nhiên, nếu giảng viên chấm bài trên máy **rút dây mạng Offline 100%**, toàn bộ chức năng mua hàng, gửi ảnh từ máy cá nhân, gọi AI `/v1/analyze` và vẽ biểu đồ vẫn chạy bình thường 100%, chỉ có các khung ảnh sản phẩm mẫu từ Unsplash sẽ không tải được hình từ Internet. *(Nếu phòng chấm thi không có mạng và bạn muốn thay bằng ảnh SVG/PNG lưu cục bộ trong `frontend/public/`, hãy báo tôi chuyển đổi trong 1 phút).*
2. **Thẻ CDN trên `php-app` (`cdn.jsdelivr.net`):**
   - `php-app/views/layout_header.php` và `php-app/public/embed.php` có đặt thẻ `<link>` tới Bootstrap CDN và `<script>` tới Chart.js CDN, **nhưng ngay bên dưới đã nạp sẵn bản dự phòng nội bộ** (`assets/app.css` và `assets/vendor/chart.umd.min.js`). Vì vậy `php-app` vẫn hiển thị và vẽ biểu đồ đầy đủ 100% khi mất mạng.
3. **Giấy phép `Qwen Research License` của bản `3B` so với `Apache-2.0`:**
   - Riêng bản `Qwen2.5-3B-Instruct` được Alibaba phát hành dưới *Qwen Research License* (cho phép dùng miễn phí trong học thuật/bài tập lớn đại học, hạn chế thương mại), trong khi bản `Qwen/Qwen2.5-1.5B-Instruct` và `Qwen/Qwen2.5-7B-Instruct` dùng giấy phép mở hoàn toàn **Apache-2.0**. Điều này đã được minh bạch hóa rõ ràng trong Mục 9 của `README.md`. Nếu giảng viên yêu cầu cả mô hình AI cũng phải mang giấy phép OSI thương mại (`Apache-2.0`), bạn chỉ cần đổi `LOCAL_MODEL_ID=Qwen/Qwen2.5-1.5B-Instruct` trong `.env.example`.
4. **Cơ chế lưu trữ của `frontend/` độc lập với 7 bảng `schema.sql` của `php-app/`:**
   - Để tuân thủ tuyệt đối yêu cầu *"Không sửa đổi làm hỏng logic AI/Backend hiện có"*, ứng dụng React trong `frontend/` gọi **trực tiếp tiến trình AI thật** (`POST http://127.0.0.1:8000/v1/analyze` qua Vite Proxy `/api/ai/v1/analyze`) và đọc trạng thái sống của `php-app/MySQL` qua `/api/db/embed.php?format=json`, còn giỏ hàng, đơn mua TMĐT và đánh giá mới trên giao diện React được lưu bền vững qua `localStorage` (`reviewApi.ts`) để không phải can thiệp sửa cấu trúc bảng `reviews` của `php-app`.
5. **Chế độ chạy nền hiện tại (`PROVIDER=mock`) vs File nộp bài (`.env.example`):**
   - Tiến trình `uvicorn` tôi bật sẵn trên máy bạn hiện đang chạy với `PROVIDER=mock` để không chiếm 3GB VRAM trên card RTX 3050 của bạn. Còn file `.env.example` trong mã nguồn nộp bài vẫn giữ chuẩn `PROVIDER=local` đúng yêu cầu đề bài.

---

## 5. Bảng Đối chiếu Quy tắc Bất biến (Tổng kết Kiểm tra Vi phạm)

| Hạng mục kiểm tra | Quy định của Đề bài / Môn PMMNM | Hiện trạng thực tế | Kết luận |
|---|---|---|---|
| Giấy phép mã nguồn dự án | Có `LICENSE` chuẩn OSS (`MIT` / `Apache-2.0`) | Đã có `LICENSE` chuẩn **MIT**, ghi nhận đầy đủ giấy phép bên thứ ba trong `README.md` | ✅ **Không vi phạm** |
| Khóa bí mật / API Key | Tuyệt đối không hard-code hoặc đẩy `.env` chứa key thật | `.env` nằm trong `.gitignore`; `.env.example` để trống `GEMINI_API_KEY=` | ✅ **Không vi phạm** |
| Trọng số mô hình nặng | Không đẩy file `.bin` / `.safetensors` / `node_modules` vào repo | Đã chặn đầy đủ trong `.gitignore` | ✅ **Không vi phạm** |
| Bảo vệ thông tin cá nhân (PII) | Ẩn SĐT & Email trước khi đưa vào mô hình AI | `preprocessor.py` tự động thay thế thành `[SĐT]` và `[EMAIL]` kèm `char_map` | ✅ **Không vi phạm** |
| Luật nghiệp vụ ABSA | Cấm gộp Khen + Chê cùng chủ đề thành `Neutral` | Tách độc lập `Positive` + `Negative` kèm `evidence` `[start:end)` ở cả Backend & Frontend | ✅ **Không vi phạm** |
| Chống ghi trùng khi Thử lại | `UNIQUE(review_id, topic_id, sentiment)` + Upsert an toàn | Đã kiểm chứng tự động qua `check_constraints.sql` (10/10 PASS) & `run_e2e.php` (20/20 PASS) | ✅ **Không vi phạm** |
| Chất lượng mã nguồn | `0 TODO`, không để code giữ chỗ, không phá vỡ backend | Quét toàn bộ repo `0 TODO`; `tsc -b && vite build` 0 lỗi; `pytest` 37/37 PASS | ✅ **Không vi phạm** |
| Bảo toàn Backend khi làm Frontend | Dùng Vite Proxy thay vì sửa phá backend để né CORS | Cấu hình `server.proxy` trong `frontend/vite.config.ts`, giữ nguyên 100% code Python & PHP | ✅ **Không vi phạm** |
| Quy tắc cập nhật tài liệu | Mọi giai đoạn đều phải cập nhật `README.md` đầy đủ | Đã cập nhật đầy đủ kiến trúc, lệnh chạy và Nhật ký tiến độ từ GĐ0 → GĐ9 trong `README.md` | ✅ **Không vi phạm** |
