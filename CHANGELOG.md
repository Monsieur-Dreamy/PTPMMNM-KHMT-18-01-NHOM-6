# Changelog

Mọi thay đổi đáng chú ý của dự án đều được ghi nhận tại tài liệu này.

Định dạng tuân theo [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/),
và đánh số phiên bản theo [Semantic Versioning](https://semver.org/lang/vi/).

## [1.0.0] - 2026-12-01

### Added
- **Khung dự án mã nguồn mở:** `LICENSE` (MIT), `.gitignore`, `.env.example` (mặc định `PROVIDER=local`), `CONTRIBUTING.md`, mẫu GitHub Issue/Pull Request và luồng GitHub Actions CI (`.github/workflows/ci.yml`).
- **Cơ sở dữ liệu MySQL 8.4 (`database/`):**
  - `schema.sql`: 7 bảng chuẩn InnoDB `utf8mb4` với `UNIQUE(review_id, topic_id, sentiment)` hỗ trợ đa nhãn khen + chê trên cùng chủ đề và chống ghi trùng khi Thử lại, `UNIQUE(batch_id, dedup_hash)` chống nhập dòng trùng, collation `utf8mb4_0900_as_ci` phân biệt dấu tiếng Việt cho tên chủ đề.
  - `seed_sample.sql` & `data/samples/uit_visfd_sample.csv`: 3 bộ chủ đề (24 chủ đề: Điện thoại UIT-ViSFD, Son môi, Đồ ăn), 3 đợt demo (19 câu nhận xét) và tệp mẫu CSV ẩn danh.
  - `tests/sql/check_constraints.sql`: 10 phép kiểm tra ràng buộc tự động trong giao dịch `ROLLBACK`.
- **Dịch vụ AI Python FastAPI (`python-service/`):**
  - Kiến trúc Adapter Pattern chuyển đổi động qua biến `PROVIDER` (`local` Qwen2.5-3B-Instruct 4-bit `nf4`, `gemini` 2.5 Flash, `mock` tất định cho kiểm thử/CI).
  - Tiền xử lý ẩn danh PII (SĐT, Email) + chuẩn hóa teencode kèm bảng ánh xạ ngược `char_map` về tọa độ ký tự trên câu gốc.
  - Bộ hậu kiểm cưỡng chế luật nghiệp vụ R1–R4 (tách riêng `Positive` + `Negative` cùng chủ đề, ép lỗi nghiêm trọng sang `Negative`, lọc nhãn chủ đề lạ) và bộ kiểm thử `pytest` (37 ca kiểm thử).
- **Ứng dụng Web PHP 8.5 (`php-app/`):**
  - Quản lý đợt phân tích & bộ chủ đề động đa ngành hàng (`index.php`).
  - Nhập CSV / nhập tay với màn hình Xem trước bắt buộc thống kê dòng hợp lệ, dòng trùng lặp và dòng thiếu nội dung (`import.php`).
  - Điều phối phân tích AI theo lô, thông báo lỗi rõ ràng khi Python tắt/timeout/429, nút Thử lại không tạo trùng, chuyển chế độ Gán nhãn thủ công và tách riêng danh sách `unclassified` (`analyze.php`).
  - Duyệt & sửa nhãn thủ công kèm tô đậm `<mark>` bằng chứng trên câu gốc và ghi nhật ký `label_edit_logs` (`review_detail.php`).
  - Tra cứu đa tiêu chí, bảng tổng hợp chỉ tính nhãn đã xác nhận (`is_confirmed = 1`), truy nguồn từ mọi ô số đếm (`report.php`) và xuất CSV chuẩn UTF-8 BOM (`export.php`).
  - Trang biểu đồ độc lập `embed.php` (Chart.js + bộ vẽ Canvas tương thích offline 100%) bấm cột xem câu gốc, tự đồng bộ số liệu và trang mẫu nhúng `docs/embed-demo.html`.
- **Kiểm thử tự động E2E (`tests/e2e/run_e2e.php`):** Kiểm chứng khép kín 6 bước `PHP -> Python -> MySQL -> Report/CSV/Embed` và tự dọn sạch dữ liệu sau khi chạy.
