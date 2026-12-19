# Phân công Thành viên 2 — Lê Minh Hoàng (`LMH` — 30%)

> **Vai trò:** Chrome Extension Google Maps (Manifest V3), Playwright Scraper (`?hl=vi`), Lớp kết nối PHP ↔ MySQL ↔ Python (`PDO`/`cURL`/`Highlighter`) & Bộ dữ liệu mẫu/huấn luyện.
> *(Bản sao giữ nguyên cấu trúc thư mục từ dự án gốc, không chỉnh sửa tệp gốc.)*

## Phạm vi phụ trách (30%)
1. **Chrome Extension Manifest V3 (`chrome-extension/`):**
   - `manifest.json`, `background.js` (Service Worker gọi trực tiếp `POST /v1/gmaps/ingest-place` vượt CSP Google Maps), `content.js` (`MutationObserver` chèn nút `⚡ Phân tích đánh giá (AI)`, tự mở tab Đánh giá, chọn *Mới nhất*, cuộn tải 30 bài, mở rộng *Xem thêm*), `styles.css`, `popup.html`, `popup.js` (công tắc `chrome.storage.local` ẩn nút thừa), `icons/`.
2. **Playwright Scraper Google Maps (`python-service/scraper/`):**
   - `gmaps_scraper.py` (giải mã link rút gọn `maps.app.goo.gl`, mở `?hl=vi`, cuộn & bấm *Thêm*, làm sạch `(Được Google dịch)`/`(Bản gốc)`, giữ bài chỉ chấm sao), `gmaps_selectors.json`.
3. **Lớp kết nối PHP ↔ DB ↔ Python & Xử lý văn bản (`php-app/`):**
   - `config.example.php`, `src/bootstrap.php`, `src/Database.php` (PDO Singleton), `src/PythonClient.php` (cURL JSON + xử lý lỗi/timeout/retry + cầu nối WSL2 ↔ Windows FastAPI), `src/Highlighter.php` (tô đậm `<mark>` theo `[start:end]` & tính `dedup_hash` SHA-256), `public/index.php`.
4. **Bộ dữ liệu mẫu & Tri thức huấn luyện PhoBERT:**
   - `database/seed_rag_data.sql`, `database/seed_sample.sql`, `python-service/data/rag_knowledge.json`, `data/samples/uit_visfd_sample.csv`, `data/samples/README.md`.
