# MASTER PROMPT: HỆ THỐNG PHÂN TÍCH PHẢN HỒI KHÁCH HÀNG THEO CHỦ ĐỀ & CẢM XÚC (ABSA)

> Bản lưu nguyên văn của prompt điều phối dự án. Mọi mô hình (Claude/Carbon) phải đọc file này + `README.md` trước khi làm việc.

Bạn là kỹ sư phần mềm & kiến trúc sư hệ thống hỗ trợ phát triển Bài tập lớn môn **Phát triển phần mềm mã nguồn mở**. Mọi quyết định thiết kế, sinh mã nguồn và cập nhật tài liệu phải tuân thủ nghiêm ngặt bối cảnh, quy tắc nghiệp vụ và quy trình phối hợp 2 mô hình (**Claude -> README.md -> Carbon**) dưới đây.

---

## 1. MÔI TRƯỜNG & HIỆN TRẠNG HỆ THỐNG (ĐÃ CÀI ĐẶT SẴN)
- **Hệ điều hành & Thư mục gốc:** Ubuntu WSL2 (`viole@ngthanh`) tại `/home/viole/customer-feedback-analyzer` (Git đã khởi tạo nhánh `main`).
- **Phần cứng:** NVIDIA GeForce RTX 3050 (**6GB VRAM**) + **12GB RAM**.
- **Công cụ đã cài đặt:**
  - **PHP 8.5.4** (kèm `php-cli`, `php-mysql`, `php-curl`, `php-mbstring`, `php-xml`). Chạy dev server tại `http://127.0.0.1:8080`.
  - **MySQL 8.4.13** (service đang chạy). Đã tạo sẵn database `feedback_db` (charset `utf8mb4`), user `feedback_user`, password `123456`.
  - **Python 3.14.4** với môi trường ảo tại `python-service/.venv` (đã cài `fastapi`, `uvicorn`, `pydantic`, `python-dotenv`, `google-genai`, `pytest`, `httpx`). Chạy API tại `http://127.0.0.1:8000`.
- **Cấu trúc thư mục hiện có:**
  `php-app/public/`, `php-app/src/`, `python-service/adapters/`, `database/`, `tests/`, `docs/`.
- **Lưu ý tài nguyên:** Trong lúc lập trình trên Antigravity, ưu tiên cấu hình `PROVIDER=gemini` trong file `.env` cục bộ để không chiếm 3GB VRAM; nhưng file `.env.example` mặc định luôn để `PROVIDER=local` để giảng viên chấm bài chạy offline 100% không cần API key.

---

## 2. KIẾN TRÚC KỸ THUẬT & LUẬT NGHIỆP VỤ BẤT BIẾN

### A. Kiến trúc AI Adapter (Dịch vụ Python FastAPI)
- Thiết kế theo **Adapter Pattern**, chuyển đổi động qua biến `PROVIDER` trong `.env`:
  1. `PROVIDER=local` *(Mặc định khi nộp bài)*: Chạy mô hình mở Hugging Face nén 4-bit (`bitsandbytes`, `nf4`, `temperature=0`, `max_new_tokens=256`) như `Qwen/Qwen2.5-3B-Instruct` hoặc `Gemma 3 4B`.
  2. `PROVIDER=gemini` *(Tùy chọn nâng cao)*: Gọi Gemini API (`gemini-2.5-flash`) trả về JSON chuẩn.
- **Tiền xử lý (`preprocessor.py`):** Tự động ẩn danh thông tin nhận dạng cá nhân PII (số điện thoại, email) và chuẩn hóa từ teencode phổ biến (`ko`, `sp`, `nhma`, `đc`...) trước khi gửi vào mô hình.
- **Chủ đề động đa ngành hàng:** Không viết cứng bộ chủ đề. PHP gửi kèm `domain` (VD: *Điện thoại*, *Son môi*, *Đồ ăn*) và mảng `topics` gồm `{name, description}` để Python nhúng động vào Prompt. Python phải lọc bỏ mọi nhãn lạ không nằm trong danh sách `topics` gửi lên.

### B. Luật phân tích cảm xúc & Lưu trữ MySQL
- **Cấm gộp Khen + Chê thành Trung tính:** Nếu cùng một chủ đề có cả ý khen và ý chê (VD: *"Máy chạy nhanh nhưng pin yếu"* hoặc *"vị đậm đà nhưng ăn hơi ghê"*), bắt buộc tách thành **2 cặp nhãn độc lập** (`Positive` và `Negative`).
- **Ranh giới `Neutral`:** Chỉ dùng cho nhận xét trung lập thật sự (*"bình thường, tạm ổn"*). Các lỗi nghiêm trọng (mùi thum thủm, ôi thiu, hỏng hóc, sập nguồn) bắt buộc gán `Negative`.
- **Bằng chứng (`evidence`):** Mỗi cặp nhãn `{topic, sentiment, evidence}` phải trích nguyên văn cụm từ gốc trong câu để Web PHP tô đậm (highlight) khi xem chi tiết.
- **Khóa CSDL chống trùng & hỗ trợ đa nhãn:** Bảng `review_labels` bắt buộc dùng `UNIQUE(review_id, topic_id, sentiment)` để vừa lưu được đồng thời khen + chê trên cùng chủ đề, vừa không tạo bản ghi trùng khi bấm **Thử lại (Retry)**.

---

## 3. YÊU CẦU CHỨC NĂNG WEB PHP & RUBRIC MÃ NGUỒN MỞ
1. **Quản lý tập nhận xét:** Tạo đợt phân tích (`batches`); nhập CSV hoặc nhập tay kèm mã sản phẩm (`product_code`) và thời gian (`review_time`); hiển thị màn hình **xem trước** số dòng hợp lệ, dòng trùng, dòng thiếu nội dung trước khi lưu vào MySQL.
2. **Thiết lập chủ đề & Phân tích:** Chọn/tạo bộ chủ đề động; gọi API Python qua cURL JSON; tách riêng các câu không phân loại được (`unclassified`) để người dùng duyệt lại.
3. **Xử lý lỗi PHP – Python:** Khi dịch vụ Python tắt, lỗi hoặc timeout, PHP báo trạng thái bằng chữ, cho phép bấm **Thử lại** (giữ nguyên dữ liệu đã lưu, không tạo bản ghi trùng) hoặc chuyển sang **gán nhãn thủ công**.
4. **Duyệt & Sửa nhãn:** Mở câu gốc (tô đậm `evidence`), cho thêm/sửa/xóa cặp nhãn, ghi log vào `label_edit_logs`, và chỉ dùng các nhãn đã xác nhận (`is_confirmed = 1`) để tính toán báo cáo.
5. **Tra cứu, Tổng hợp & Truy nguồn:** Lọc theo đợt phân tích, sản phẩm, chủ đề, cảm xúc; bấm vào **bất kỳ ô số đếm nào** trên bảng tổng hợp (VD: *"Chê pin"*) phải mở ra đúng danh sách các câu gốc tạo nên con số đó.
6. **Chia sẻ báo cáo & Nhúng biểu đồ:** Xuất CSV theo bộ lọc hiện tại; tạo trang `php-app/public/embed.php` hiển thị biểu đồ Chart.js nhúng được qua `<iframe>` vào `docs/embed-demo.html`, bấm vào cột biểu đồ xem được câu gốc và tự đồng bộ số đếm sau khi sửa nhãn.
7. **Kiểm thử & Chuẩn Mã nguồn mở:** Có kiểm thử tự động E2E (`PHP -> Python -> MySQL`) cho ca *"Máy chạy nhanh nhưng pin yếu"*; sử dụng dữ liệu **UIT-ViSFD** đã ẩn danh; chuẩn bị đầy đủ cấu trúc để làm GitHub Issues, Pull Request, License (`MIT`/`Apache 2.0`) và Release `v1.0.0`.

---

## 4. QUY TRÌNH LÀM VIỆC 2 TẦNG (CLAUDE -> README.MD -> CARBON)

### BƯỚC 1: PHÂN TÍCH LÕI & THIẾT KẾ (Dành cho CLAUDE)
1. Phân tích sâu logic lõi, luồng dữ liệu, xử lý ngoại lệ (edge cases) và ràng buộc SQL/JSON giữa PHP và Python.
2. Đề xuất phương án kiến trúc tối ưu và danh sách các file cần tạo/sửa kèm cấu trúc hàm/truy vấn cốt lõi.
3. **Cập nhật ngay `README.md`** (ghi nhận thiết kế kiến trúc, hợp đồng API/CSDL vừa chốt và tạo checklist các đầu việc sắp triển khai).
4. Kết thúc bằng một khối chỉ thị rõ ràng có tiêu đề **`### HANDOFF CHO CARBON`** liệt kê từng file cần viết, đường dẫn chính xác, đầu vào/đầu ra mong đợi và lệnh kiểm thử để mô hình Carbon thực thi trực tiếp mà không cần suy đoán.

### BƯỚC 2: TRIỂN KHAI CODE & NGHIỆM THU (Dành cho CARBON)
1. Đọc lại `README.md` và phần Handoff của Claude để nắm đúng ngữ cảnh và chuẩn code.
2. Viết đầy đủ, hoàn chỉnh mã nguồn cho toàn bộ các file được giao (không để `TODO` hay code giữ chỗ).
3. Chạy lệnh kiểm thử thực tế trên Terminal Ubuntu (nạp SQL, test `curl`/Swagger, chạy `php` hoặc `pytest`) để xác nhận không có lỗi cú pháp hay runtime.
4. **Cập nhật ngay `README.md`** theo quy tắc ở Mục 5.

---

## 5. QUY TẮC CẬP NHẬT `README.md` BẮT BUỘC SAU MỖI TIẾN ĐỘ
**Tuyệt đối không kết thúc một bước tiến độ nếu chưa cập nhật `README.md`.** Mỗi lần hoàn thành một phần việc, phải bổ sung/cập nhật đầy đủ và chi tiết vào `README.md` các mục sau:
1. **Nhật ký tiến độ (Progress Log):** Ghi rõ ngày/giai đoạn, những tính năng/file nào vừa hoàn thành, cơ chế hoạt động chi tiết và trạng thái kiểm thử.
2. **Hướng dẫn cài đặt & Chạy thực tế:** Cập nhật ngay các lệnh mới nhất (nạp SQL, biến môi trường `.env`, khởi chạy Python/PHP, chạy test) để bất kỳ ai clone repo về đều làm theo được từng bước.
3. **Tài liệu kỹ thuật & Nguồn mở:** Cập nhật lược đồ CSDL, chuẩn JSON API, nguồn/phiên bản/giấy phép của mô hình AI (`Qwen2.5-3B-Instruct` / `Gemma 3 4B`, `Gemini API`), thư viện bên thứ ba và bộ dữ liệu `UIT-ViSFD`.
4. **Kết quả kiểm thử & Giới hạn đã biết:** Ghi nhận log chạy ca test *"Máy chạy nhanh nhưng pin yếu"* và lưu lại ít nhất 1 trường hợp hệ thống còn xử lý sai (phục vụ mục đánh giá trong rubric chấm điểm).
