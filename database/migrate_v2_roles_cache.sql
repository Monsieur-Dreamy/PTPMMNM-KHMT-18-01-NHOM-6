-- =============================================================================
-- Migration v2: Phân quyền User/Admin, AI ngầm (ai_status), Duyệt nhãn (is_verified)
-- và Bảng Cache tổng hợp hiệu năng cao (place_summary_cache)
-- MySQL 8.4 — Idempotent 100% (chạy lại nhiều lần không lỗi)
-- =============================================================================

USE feedback_db;

-- 1. Bảng users (có phân quyền role ENUM('user', 'admin') DEFAULT 'user')
CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET @has_users_role := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'users'
       AND COLUMN_NAME = 'role'
);
SET @sql_users_role := IF(
    @has_users_role = 0,
    "ALTER TABLE users ADD COLUMN role ENUM('user', 'admin') NOT NULL DEFAULT 'user' AFTER password_hash",
    'SELECT 1'
);
PREPARE stmt_users_role FROM @sql_users_role;
EXECUTE stmt_users_role;
DEALLOCATE PREPARE stmt_users_role;

-- Tạo sẵn 1 tài khoản admin mẫu (admin@gmail.com / admin123, hash bcrypt) nếu chưa tồn tại
INSERT IGNORE INTO users (full_name, email, password_hash, role)
VALUES (
    'Quản trị viên',
    'admin@gmail.com',
    '$2y$12$RvVDJydNHXIF5PsA3/r3yeDEhUyFGj4XvrcqBzb2y9fShdGYU2WUe',
    'admin'
);

UPDATE users SET role = 'admin' WHERE email = 'admin@gmail.com';

-- 2. Bảng reviews: thêm cột ai_status ENUM('pending', 'done', 'failed') DEFAULT 'done'
SET @has_reviews_ai_status := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'reviews'
       AND COLUMN_NAME = 'ai_status'
);
SET @sql_reviews_ai_status := IF(
    @has_reviews_ai_status = 0,
    "ALTER TABLE reviews ADD COLUMN ai_status ENUM('pending', 'done', 'failed') NOT NULL DEFAULT 'done'",
    'SELECT 1'
);
PREPARE stmt_reviews_ai_status FROM @sql_reviews_ai_status;
EXECUTE stmt_reviews_ai_status;
DEALLOCATE PREPARE stmt_reviews_ai_status;

SET @has_idx_ai_status := (
    SELECT COUNT(*)
      FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'reviews'
       AND INDEX_NAME = 'idx_reviews_product_aistatus'
);
SET @sql_idx_ai_status := IF(
    @has_idx_ai_status = 0,
    'ALTER TABLE reviews ADD INDEX idx_reviews_product_aistatus (product_code, ai_status)',
    'SELECT 1'
);
PREPARE stmt_idx_ai_status FROM @sql_idx_ai_status;
EXECUTE stmt_idx_ai_status;
DEALLOCATE PREPARE stmt_idx_ai_status;

-- 3. Bảng review_labels: thêm cột is_verified TINYINT(1) DEFAULT 0
SET @has_rl_is_verified := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'review_labels'
       AND COLUMN_NAME = 'is_verified'
);
SET @sql_rl_is_verified := IF(
    @has_rl_is_verified = 0,
    'ALTER TABLE review_labels ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt_rl_is_verified FROM @sql_rl_is_verified;
EXECUTE stmt_rl_is_verified;
DEALLOCATE PREPARE stmt_rl_is_verified;

-- Đồng bộ tương thích ngược: các nhãn cũ đã duyệt (is_confirmed = 1) cũng đánh dấu is_verified = 1
SET @has_rl_is_confirmed := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'review_labels'
       AND COLUMN_NAME = 'is_confirmed'
);
SET @sql_sync_verified := IF(
    @has_rl_is_confirmed > 0,
    'UPDATE review_labels SET is_verified = 1 WHERE is_confirmed = 1 AND is_verified = 0',
    'SELECT 1'
);
PREPARE stmt_sync_verified FROM @sql_sync_verified;
EXECUTE stmt_sync_verified;
DEALLOCATE PREPARE stmt_sync_verified;

-- 4. Bảng place_summary_cache (Dashboard User đọc trực tiếp <10ms)
CREATE TABLE IF NOT EXISTS place_summary_cache (
    product_code  VARCHAR(64) NOT NULL,
    total_reviews INT NOT NULL DEFAULT 0,
    pos_count     INT NOT NULL DEFAULT 0,
    neg_count     INT NOT NULL DEFAULT 0,
    neu_count     INT NOT NULL DEFAULT 0,
    avg_rating    DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    summary_json  JSON NULL,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (product_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
