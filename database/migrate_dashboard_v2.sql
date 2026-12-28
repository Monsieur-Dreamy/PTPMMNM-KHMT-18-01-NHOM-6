-- =============================================================================
-- Migration Dashboard v2 (MySQL 8.4 - Idempotent 100%)
-- 1. Tạo bảng users phục vụ Đăng ký / Đăng nhập bằng PHP Session + password_hash()
-- 2. Đảm bảo bảng products có đủ cột tọa độ latitude, longitude (DECIMAL(10,7) NULL)
-- =============================================================================

USE feedback_db;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET @has_lat := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND COLUMN_NAME = 'latitude'
);
SET @sql_lat := IF(@has_lat = 0, 'ALTER TABLE products ADD COLUMN latitude DECIMAL(10,7) NULL', 'SELECT 1');
PREPARE stmt_lat FROM @sql_lat;
EXECUTE stmt_lat;
DEALLOCATE PREPARE stmt_lat;

SET @has_lng := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND COLUMN_NAME = 'longitude'
);
SET @sql_lng := IF(@has_lng = 0, 'ALTER TABLE products ADD COLUMN longitude DECIMAL(10,7) NULL', 'SELECT 1');
PREPARE stmt_lng FROM @sql_lng;
EXECUTE stmt_lng;
DEALLOCATE PREPARE stmt_lng;
