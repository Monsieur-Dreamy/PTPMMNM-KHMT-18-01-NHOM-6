# Phân công Người 2 — Lê Minh Hoàng (`LMH` — 30%)

> **Vai trò theo sơ đồ kiến trúc:** **PHP + CSDL (30%)** — Ứng dụng PHP (tổng hợp, truy nguồn, xuất báo cáo), Cơ sở dữ liệu MySQL 8.4 (`feedback_db`) và Nhập dữ liệu (`UIT-ViSFD` & dữ liệu mẫu).
> *(Bản sao giữ nguyên cấu trúc thư mục từ dự án gốc, không chỉnh sửa tệp gốc.)*

## Phạm vi đóng gói trong `LMH/`
1. **Ứng dụng PHP Backend — Tổng hợp, Truy nguồn & API (`php-app/`):**
   - `config.example.php`, `src/bootstrap.php`, `src/Database.php` (PDO Singleton `utf8mb4`).
   - `src/PythonClient.php` (gọi cURL JSON sang `/health`, `/v1/analyze`, `/v1/gmaps/reanalyze`, `/v1/chat`, kèm cầu nối WSL2 ↔ Windows).
   - `src/StoreRepository.php` (lịch sử 10 địa điểm vừa xem, 4 KPI, ma trận Chủ đề × Cảm xúc, phân bố sao `5★..1★`, phát hiện lệch pha sao/chữ, quản trị nhãn Drawer), `src/FeedbackRepository.php`, `src/ReportFilter.php`, `src/Highlighter.php` (tô đậm `<mark>` chuẩn code point Unicode & tính `dedup_hash` SHA-256).
   - `public/api.php` (`gmaps_place_dashboard`, `gmaps_reanalyze`, `admin_chat`, `review_detail`, `save_label`, `confirm_label`, `delete_label`, `retry_ai`, ...).
   - `public/export.php` (xuất CSV chuẩn Excel UTF-8 BOM đủ 11 cột).
2. **Cơ sở dữ liệu MySQL 8.4 (`database/`):**
   - `schema.sql` (9 bảng InnoDB `utf8mb4`, `UNIQUE(review_id, topic_id, sentiment)`).
   - `migrate_multidomain_gmaps.sql` (idempotent 100%, bổ sung `place_category`, `total_reviews_external`, `last_sample_scope_json`, `topic_set_locked`, ENUM `'star_only'`, 5 bộ chủ đề đa lĩnh vực kèm `Đánh giá chung`).
   - `migrate_gmaps.sql`, `seed_rag_data.sql`, `seed_sample.sql`, `reset_data.sql`.
3. **Nhập dữ liệu chuẩn (`data/samples/`):**
   - `uit_visfd_sample.csv` & `README.md` (trích dẫn học thuật chuẩn UIT-ViSFD).
