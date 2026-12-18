# HANDOFF CHO CARBON — GIAI ĐOẠN 1 (v2): Nền móng repo OSS + CSDL + Dịch vụ AI Python

> Người thiết kế: Claude · Phiên bản: **v2** (2026-12-01) · Tham chiếu bắt buộc: [`README.md`](../../README.md) (mục 3–6) và [`docs/MASTER_PROMPT.md`](../MASTER_PROMPT.md).
> Mọi file phải hoàn chỉnh, **không `TODO`, không code giữ chỗ**. Code Python: type hints đầy đủ, docstring tiếng Việt ngắn, không log nội dung nhận xét ở mức INFO.

## 0. Đồng bộ thư mục làm việc
Tài liệu và mã nguồn được biên tập tại Windows `D:\BTL_GP6` (= `/mnt/d/BTL_GP6` trong WSL) và đồng bộ sang repo chuẩn `/home/viole/customer-feedback-analyzer`:
```bash
cd ~/customer-feedback-analyzer
git checkout -B main
```
Mọi đường dẫn bên dưới tính từ gốc repo.

---

## 1. Phần A — Khung repo nguồn mở

| File | Nội dung bắt buộc |
|---|---|
| `LICENSE` | MIT, `Copyright (c) 2026 Nhóm 6 - BTL Phát triển phần mềm mã nguồn mở` |
| `.gitignore` | `.env`, `.venv/`, `.venv-local/`, `__pycache__/`, `*.pyc`, `.pytest_cache/`, `*.log`, `php-app/storage/`, `.idea/`, `.vscode/`, `node_modules/`, `*.safetensors`, `hf_cache/` |
| `.env.example` | Đúng bảng README mục 6.4, **`PROVIDER=local`**, `ANALYZER_CHUNK_SIZE=5`, `GEMINI_API_KEY=` để trống, có comment tiếng Việt cho từng nhóm (Python / PHP / DB) |
| `CHANGELOG.md` | Định dạng *Keep a Changelog* + SemVer; mục `[Unreleased]` liệt kê những gì GĐ1 thêm |
| `CONTRIBUTING.md` | Quy ước nhánh `feat/…`, `fix/…`, `docs/…`; Conventional Commits; quy trình Issue → nhánh → PR → review → merge `main`; lệnh chạy test trước khi PR |
| `.github/ISSUE_TEMPLATE/bug_report.md` | Front-matter `name/about/labels: bug`; các mục: Mô tả, Bước tái hiện, Kỳ vọng, Thực tế, Môi trường (PROVIDER, OS), Log |
| `.github/ISSUE_TEMPLATE/feature_request.md` | `labels: enhancement`; Vấn đề, Giải pháp đề xuất, Tiêu chí chấp nhận |
| `.github/pull_request_template.md` | Liên kết Issue (`Closes #`), Thay đổi, Cách kiểm thử, Checklist (test xanh, README đã cập nhật, không commit `.env`) |

---

## 2. Phần B — CSDL MySQL (`database/` & `tests/sql/`)

### 2.1 `database/schema.sql` (viết **đúng** DDL này)
> Lưu ý thứ tự tạo bảng: `analysis_runs` tạo **trước** `reviews` để khóa ngoại `fk_reviews_last_run` hợp lệ; `review_labels.evidence` rộng `VARCHAR(2000)` theo bất biến C3; `reviews.content` có `CHECK (CHAR_LENGTH(content) BETWEEN 1 AND 2000)` theo D7.

```sql
-- Customer Feedback Analyzer — schema v1 (MySQL 8.4)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS label_edit_logs;
DROP TABLE IF EXISTS review_labels;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS analysis_runs;
DROP TABLE IF EXISTS batches;
DROP TABLE IF EXISTS topics;
DROP TABLE IF EXISTS topic_sets;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE topic_sets (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
  domain      VARCHAR(100) NOT NULL,
  description TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_topic_sets_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE topics (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  topic_set_id INT UNSIGNED NOT NULL,
  name         VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
  description  VARCHAR(500) NOT NULL DEFAULT '',
  sort_order   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_topics_set_name (topic_set_id, name),
  CONSTRAINT fk_topics_set FOREIGN KEY (topic_set_id) REFERENCES topic_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE batches (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(255) NOT NULL,
  domain       VARCHAR(100) NOT NULL,
  topic_set_id INT UNSIGNED NULL,
  status       ENUM('draft','imported','analyzing','analyzed','partial','failed') NOT NULL DEFAULT 'draft',
  note         TEXT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_batches_status (status),
  CONSTRAINT fk_batches_topic_set FOREIGN KEY (topic_set_id) REFERENCES topic_sets(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE analysis_runs (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id           INT UNSIGNED NOT NULL,
  mode               ENUM('all_pending','retry_errors','reanalyze') NOT NULL DEFAULT 'all_pending',
  provider           VARCHAR(30) NULL,
  model              VARCHAR(150) NULL,
  status             ENUM('running','completed','partial','failed') NOT NULL DEFAULT 'running',
  total              INT UNSIGNED NOT NULL DEFAULT 0,
  ok_count           INT UNSIGNED NOT NULL DEFAULT 0,
  unclassified_count INT UNSIGNED NOT NULL DEFAULT 0,
  error_count        INT UNSIGNED NOT NULL DEFAULT 0,
  error_message      VARCHAR(500) NULL,
  started_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at        DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_runs_batch (batch_id, started_at),
  CONSTRAINT fk_runs_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE reviews (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id        INT UNSIGNED NOT NULL,
  last_run_id     INT UNSIGNED NULL,
  product_code    VARCHAR(64) NOT NULL DEFAULT '',
  review_time     DATETIME NULL,
  content         TEXT NOT NULL,
  dedup_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  source          ENUM('csv','manual') NOT NULL DEFAULT 'csv',
  analysis_status ENUM('pending','processing','done','unclassified','error','manual') NOT NULL DEFAULT 'pending',
  error_message   VARCHAR(500) NULL,
  attempt_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  analyzed_at     DATETIME NULL,
  provider        VARCHAR(30) NULL,
  model           VARCHAR(150) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reviews_batch_dedup (batch_id, dedup_hash),
  KEY idx_reviews_batch_status (batch_id, analysis_status),
  KEY idx_reviews_product (product_code),
  KEY idx_reviews_time (review_time),
  CONSTRAINT chk_reviews_content_len CHECK (CHAR_LENGTH(content) BETWEEN 1 AND 2000),
  CONSTRAINT fk_reviews_batch    FOREIGN KEY (batch_id)    REFERENCES batches(id)       ON DELETE CASCADE,
  CONSTRAINT fk_reviews_last_run FOREIGN KEY (last_run_id) REFERENCES analysis_runs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE review_labels (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  review_id      BIGINT UNSIGNED NOT NULL,
  topic_id       INT UNSIGNED NOT NULL,
  sentiment      ENUM('Positive','Negative','Neutral') NOT NULL,
  evidence       VARCHAR(2000) NULL,
  evidence_start INT UNSIGNED NULL,
  evidence_end   INT UNSIGNED NULL,
  source         ENUM('ai','manual') NOT NULL DEFAULT 'ai',
  is_confirmed   TINYINT(1) NOT NULL DEFAULT 0,
  confirmed_at   DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_review_topic_sentiment (review_id, topic_id, sentiment),
  KEY idx_labels_report (topic_id, sentiment, is_confirmed),
  KEY idx_labels_review_confirmed (review_id, is_confirmed),
  CONSTRAINT chk_labels_span  CHECK (evidence_start IS NULL OR evidence_end > evidence_start),
  CONSTRAINT fk_labels_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE,
  CONSTRAINT fk_labels_topic  FOREIGN KEY (topic_id)  REFERENCES topics(id)  ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE label_edit_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  review_id  BIGINT UNSIGNED NOT NULL,
  label_id   BIGINT UNSIGNED NULL,           -- không FK: log phải tồn tại sau khi nhãn bị xóa
  action     ENUM('create','update','delete','confirm','unconfirm') NOT NULL,
  old_value  JSON NULL,
  new_value  JSON NULL,
  editor     VARCHAR(100) NOT NULL DEFAULT 'admin',
  note       VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_logs_review_time (review_id, created_at),
  CONSTRAINT fk_logs_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

### 2.2 `database/seed_sample.sql`
Script **idempotent** (`START TRANSACTION … COMMIT`):
1. `DELETE FROM batches WHERE name IN ('Demo Điện thoại', 'Demo Son môi', 'Demo Đồ ăn');`
2. `DELETE FROM topic_sets WHERE name IN ('Điện thoại (UIT-ViSFD)', 'Son môi', 'Đồ ăn');`
3. Chèn 3 `topic_sets` + **24 `topics`** (`sort_order` tăng từ 1):
   - **Bộ 1** — `Điện thoại (UIT-ViSFD)` (`domain='Điện thoại'`): `Màn hình`, `Camera`, `Tính năng`, `Pin`, `Hiệu năng`, `Bộ nhớ`, `Thiết kế`, `Giá cả`, `Chung`, `Dịch vụ & Phụ kiện`.
   - **Bộ 2** — `Son môi` (`domain='Son môi'`): `Màu sắc`, `Chất son`, `Độ bám màu`, `Mùi hương`, `Bao bì`, `Giá cả`, `Giao hàng & Dịch vụ`.
   - **Bộ 3** — `Đồ ăn` (`domain='Đồ ăn'`): `Hương vị`, `Vệ sinh & Độ tươi`, `Khẩu phần`, `Giá cả`, `Đóng gói`, `Giao hàng`, `Phục vụ`.
4. Chèn 3 đợt demo (`status='imported'`) và **19 nhận xét mẫu (`status='pending'`)**, tính `dedup_hash` bằng `SHA2(CONCAT(TRIM(product_code), '|', LOWER(TRIM(REGEXP_REPLACE(content, '[[:space:]]+', ' ')))), 256)`:

| # | Đợt | `product_code` | `content` | Luật / biên kiểm chứng |
|---|---|---|---|---|
| 1 | Demo Điện thoại | `DT-A15` | `Máy chạy nhanh nhưng pin yếu` | Ca bắt buộc E2E |
| 2 | Demo Điện thoại | `DT-A15` | `Pin trâu nhưng sạc hơi chậm` | R1: khen + chê trên cùng chủ đề `Pin` |
| 3 | Demo Điện thoại | `DT-A15` | `sp dùng ko đc mượt, chơi game hơi lag` | Teencode + ánh xạ ngược offset |
| 4 | Demo Điện thoại | `DT-S24` | `Màn hình đẹp, cần hỗ trợ gọi 0912 345 678 hoặc mail cskh@shop.vn nhé` | R8: ẩn SĐT + Email |
| 5 | Demo Điện thoại | `DT-S24` | `Camera chụp bình thường, pin dùng tạm ổn` | R2: `Neutral` thật sự |
| 6 | Demo Điện thoại | `DT-X10` | `Mới dùng 3 ngày đã sập nguồn, máy nóng ran` | R2: lỗi nghiêm trọng → `Negative` |
| 7 | Demo Điện thoại | `DT-X10` | `😍😍 Máy chạy mượt, chụp ảnh đẹp xuất sắc` | C2: emoji 4-byte đứng đầu câu |
| 8 | Demo Điện thoại | `DT-X10` | `Giao hàng nhanh, đóng gói kỹ nhưng giá hơi đắt` | Đa chủ đề dịch vụ + giá |
| 9 | Demo Điện thoại | `DT-A15` | `Thiết kế mỏng đẹp, cầm chắc tay, bộ nhớ lớn` | Nhiều khía cạnh tích cực |
| 10 | Demo Điện thoại | `''` | `Đã nhận được hàng hôm qua, chưa mở hộp.` | D6 + P13: không mã SP, `review_time` NULL, `unclassified` |
| 11 | Demo Điện thoại | `DT-X10` | `Pin trâu thật, sạc đầy dùng được đúng 2 tiếng` | Giới hạn đã biết: câu châm biếm |
| 12 | Demo Son môi | `SON-01` | `Màu son đẹp chuẩn màu nhưng độ bám màu kém, ăn uống là trôi` | Đa chủ đề khen + chê |
| 13 | Demo Son môi | `SON-01` | `Chất son mềm mịn ko khô môi, mùi thơm nhẹ` | Teencode trên ngành Son môi |
| 14 | Demo Son môi | `SON-02` | `Bao bì đẹp, giá rẻ đáng tiền, shop tư vấn ổn` | 3 chủ đề Son môi |
| 15 | Demo Son môi | `SON-02` | `Màu son tạm ổn, thỏi son bình thường` | `Neutral` trên Son môi |
| 16 | Demo Đồ ăn | `AN-COM01` | `vị đậm đà nhưng ăn hơi ghê` | R1: cùng chủ đề `Hương vị` khen + chê |
| 17 | Demo Đồ ăn | `AN-COM01` | `Đồ ăn có mùi thum thủm, canh bị ôi thiu` | R2: lỗi nghiêm trọng thực phẩm |
| 18 | Demo Đồ ăn | `AN-BUN02` | `Khẩu phần no, đóng gói sạch nhưng giao hàng hơi nguội` | 3 chủ đề Đồ ăn |
| 19 | Demo Đồ ăn | `AN-BUN02` | `Hôm nay trời mưa to quá!` | P13: `unclassified` |

### 2.3 `tests/sql/check_constraints.sql` (10 phép kiểm PASS)
Script không để lại dữ liệu rác (dùng stored procedure tạm `sp_check_constraints` để bắt `SQLEXCEPTION` của `CHECK`, chạy trong transaction rồi `ROLLBACK`, cuối cùng `DROP PROCEDURE`). In 1 bảng kết quả 10 dòng, mọi dòng `result = 'PASS'`:
1. `multi_label`: chèn `Pin/Positive` và `Pin/Negative` cùng review → count = 2.
2. `duplicate_blocked`: `INSERT IGNORE` lại `Pin/Negative` → `ROW_COUNT() = 0`.
3. `upsert_keeps_confirmed`: `is_confirmed=1` giữ nguyên `evidence='pin yếu'` khi chạy câu upsert ADR-6.
4. `upsert_keeps_manual`: `source='manual', is_confirmed=0` giữ nguyên `evidence` khi chạy câu upsert ADR-6.
5. `upsert_updates_unconfirmed`: `source='ai', is_confirmed=0` được cập nhật `evidence='mới'`, tổng nhãn không tăng.
6. `review_dedup`: `INSERT IGNORE` review trùng `(batch_id, dedup_hash)` → `ROW_COUNT() = 0`.
7. `topic_name_accent_sensitive`: chèn `Mũi` và `Mùi` vào cùng `topic_set` → cả hai thành công (count = 2).
8. `topic_name_case_insensitive`: `INSERT IGNORE` `pin` vào `topic_set` đã có `Pin` → `ROW_COUNT() = 0`.
9. `evidence_span_check`: chèn `evidence_start=10, evidence_end=5` bị `chk_labels_span` chặn (bắt `SQLEXCEPTION`).
10. `content_length_check`: chèn `content=''` và `REPEAT('a', 2001)` đều bị `chk_reviews_content_len` chặn.

---

## 3. Phần C — Dịch vụ AI Python (`python-service/`)

### 3.1 Phụ thuộc
- `requirements.txt`: `fastapi>=0.115`, `uvicorn[standard]>=0.30`, `pydantic>=2.7`, `python-dotenv>=1.0`, `google-genai>=1.0`, `httpx>=0.27`, `pytest>=8.0`.
- `requirements-local.txt`: dòng đầu `-r requirements.txt`, sau đó `torch>=2.5`, `transformers>=4.50`, `accelerate>=1.0`, `bitsandbytes>=0.45`.

### 3.2 `config.py`
Đọc `ROOT_DIR / ".env"` (`override=False`), cung cấp `Settings`, `load_settings()`, `get_settings()` (`@lru_cache`). `provider` chỉ nhận `"local" | "gemini" | "mock"`, khác → `ValueError`.

### 3.3 `schemas.py` (Pydantic v2)
- `TopicIn`, `ReviewIn` (**giữ nguyên** `text` gốc theo C1, chỉ kiểm tra `text.strip() != ""`), `AnalyzeRequest` (kiểm tra trùng tên topic NFC+casefold, trùng `id`), `Label`, `DroppedLabel`, `ReviewResult`, `AnalyzeResponse`, `HealthResponse`.

### 3.4 `resources/teencode.json` & `preprocessor.py`
- `preprocess(text) -> PreprocessResult(original, normalized, char_map, pii_counts)` với `len(char_map) == len(normalized)`.
- `map_span(pre, start, end) -> tuple[int, int]` ánh xạ nửa mở `[start, end)` trên `normalized` về `[orig_start, orig_end)` trên `original`.

### 3.5 `rules.py`, `prompt_builder.py`, `postprocessor.py`
- `rules.py`: `SEVERE_KEYWORDS`, `NEGATIONS`, `SENTIMENT_ALIASES`, `normalize_sentiment()`, `has_severe_defect()`.
- `prompt_builder.py`: `PROMPT_VERSION = "v1"`, `build_system_prompt()`, `build_messages()`, `build_batch_system_prompt()`, `build_batch_user_prompt()`, `REPAIR_PROMPT`.
- `postprocessor.py`:
  - `locate_evidence(evidence, pre, occupied: set[tuple[int, int]] | None = None)` thực hiện 5 bước (a)→(e) và ưu tiên lần xuất hiện đầu tiên chưa nằm trong `occupied` (P6).
  - `postprocess(raw_labels, topics, pre)` cưỡng chế R1–R4, cập nhật `occupied` cho từng nhãn tìm thấy evidence, đảm bảo `evidence == pre.original[start:end]` khi `evidence_found=True`.

### 3.6 `adapters/` (`errors.py`, `base.py`, `factory.py`, `mock.py`, `gemini.py`, `local_hf.py`)
- `MockAdapter`: tách mệnh đề theo dấu câu và liên từ đối lập; khớp từ khóa chủ đề từ `name` + `description` (cách nhau bởi dấu phẩy); xét từ điển cảm xúc NEUTRAL → NEGATIVE → POSITIVE; hỗ trợ đầy đủ cả trường hợp cùng mệnh đề/khác mệnh đề khen + chê.
- `GeminiAdapter`: dùng SDK `google-genai`, chia nhóm `gemini_batch_size`, `temperature=0`, `response_mime_type="application/json"`, `response_schema`, bắt lỗi API → 503, timeout → 504.
- `LocalHFAdapter`: lazy import `torch`/`transformers` trong `load()`, nén 4-bit `nf4` (`BitsAndBytesConfig`), `do_sample=False`, `max_new_tokens=256`, khóa `threading.Lock`, tự sửa JSON hỏng 1 lần bằng `REPAIR_PROMPT`.

### 3.7 `service.py` & `main.py`
- `service.analyze(req, adapter, request_id)` thực thi pipeline, giữ nguyên thứ tự `reviews`, log INFO kèm `request_id` (không log nội dung câu).
- `main.py`: middleware gắn/trả header `X-Request-Id` (C5), `lifespan` nạp adapter (nền với `local`), `GET /health`, `POST /v1/analyze` (kiểm tra `TOO_MANY_REVIEWS` / `TEXT_TOO_LONG` → 422), exception handlers 503/504/500.

### 3.8 Bộ kiểm thử `python-service/tests/`
- `conftest.py`, `test_preprocessor.py`, `test_postprocessor.py`, `test_api.py` bao phủ toàn bộ R1–R8, C1–C6, P1–P15, bao gồm emoji đầu câu, evidence lặp lại, `X-Request-Id`, ca bắt buộc `"Máy chạy nhanh nhưng pin yếu"` và `"vị đậm đà nhưng ăn hơi ghê"`.

---

## 4. Lệnh nghiệm thu trên Ubuntu WSL2
```bash
cd ~/customer-feedback-analyzer
mysql -u feedback_user -p123456 feedback_db < database/schema.sql
mysql -u feedback_user -p123456 feedback_db < database/seed_sample.sql
mysql -u feedback_user -p123456 feedback_db < tests/sql/check_constraints.sql

cd python-service && source .venv/bin/activate
PROVIDER=mock python -m pytest -v
```
Khởi chạy `uvicorn main:app` và gọi `curl` `/health`, `/v1/analyze`, ghi log thực tế vào `README.md` mục 12.

## 5. Tiêu chí hoàn thành (Definition of Done)
- [ ] Đủ toàn bộ file Phần A, B, C; không có `TODO` hay code giữ chỗ.
- [ ] `check_constraints.sql` in 10/10 dòng `PASS`; `seed_sample.sql` nạp 3 bộ chủ đề (24 topic), 3 đợt, 19 câu nhận xét.
- [ ] `pytest` xanh 100%; `curl` `/health` & `/v1/analyze` đúng hợp đồng.
- [ ] Cập nhật `README.md` đầy đủ theo Mục 5 Master Prompt (Progress Log, lệnh cài đặt, phiên bản thư viện thực tế, log ca test bắt buộc & ca sai thực tế).
