# Phân công Thành viên 3 — Nguyễn Văn Tuấn (`NVTu` — 30%)

> **Vai trò:** Dashboard Phân tích Quán ăn thang 1–5 sao (`admin.php`), API nội bộ & Kho truy vấn (`api.php`, `StoreRepository.php`), Xuất báo cáo CSV UTF-8 BOM (`export.php`), Biểu đồ nhúng (`embed.php`) & Tài liệu chuẩn Mã nguồn mở (OSS).
> *(Bản sao giữ nguyên cấu trúc thư mục từ dự án gốc, không chỉnh sửa tệp gốc.)*

## Phạm vi phụ trách (30%)
1. **Dashboard Phân tích Quán ăn thang 1–5 sao (`php-app/public/admin.php`):**
   - Giao diện `feedia` (`#F7F9FB`, `#A5E838`), nhận `?gmaps_url=...&auto_analyze=1` từ Extension + ô dán link Chia sẻ + modal tiến trình polling `/v1/jobs/{job_id}`.
   - Dropdown chỉ hiển thị tối đa 8 quán ăn Google Maps vừa xem (`last_viewed_at DESC`).
   - 4 thẻ KPI theo thang `1 sao → 5 sao`, Sơ đồ cột Chart.js 4.4.7 `5 Khía cạnh × 5 Mức sao` (chuyển Nhóm/Chồng, bấm trực tiếp vào cột để lọc câu gốc), Biểu đồ phân bố sao, thanh lọc `1 sao → 5 sao` & 5 khía cạnh, Drawer duyệt/sửa nhãn.
2. **API nội bộ & Kho truy vấn tổng hợp (`php-app/`):**
   - `public/api.php` (`gmaps_analyze`, `gmaps_job`, `gmaps_place_dashboard`, `review_detail`, `save_label`, ...).
   - `src/StoreRepository.php`, `src/ReportFilter.php`.
3. **Xuất CSV UTF-8 BOM, Biểu đồ Nhúng & Tài nguyên Offline:**
   - `public/export.php` (7 cột chuẩn Excel UTF-8 BOM), `public/embed.php`, `docs/embed-demo.html`.
   - `public/assets/tailwind.min.css`, `app.css`, `vendor/chart.umd.min.js` (Chart.js 4.4.7), `vendor/lucide.min.js`.
4. **Tài liệu & Quy trình Mã nguồn mở (OSS):**
   - `README.md`, `LICENSE` (MIT), `CHANGELOG.md`, `CONTRIBUTING.md`, `.env.example`, `.github/pull_request_template.md`, `.github/ISSUE_TEMPLATE/`, `docs/MASTER_PROMPT.md`, `docs/handoff/phase-01.md`.
