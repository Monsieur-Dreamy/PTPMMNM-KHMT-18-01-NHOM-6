-- =============================================================================
-- Migration v3: Cache-First + Streaming Pipeline (Direct RPC Dual-Stream)
-- MySQL 8.4 — Idempotent 100%
-- 1. products: thêm place_id (INDEX), star_distribution_json, cache_ttl_seconds
-- 2. reviews: thêm external_review_id (UNIQUE) phục vụ Bulk Upsert & Incremental Sync
-- =============================================================================

USE feedback_db;

-- 1. Bảng products: cột place_id + INDEX
SET @has_prod_place_id := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND COLUMN_NAME = 'place_id'
);
SET @sql_prod_place_id := IF(
    @has_prod_place_id = 0,
    'ALTER TABLE products ADD COLUMN place_id VARCHAR(128) NULL AFTER product_code',
    'SELECT 1'
);
PREPARE stmt FROM @sql_prod_place_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx_place_id := (
    SELECT COUNT(*)
      FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND INDEX_NAME = 'idx_products_place_id'
);
SET @sql_idx_place_id := IF(
    @has_idx_place_id = 0,
    'ALTER TABLE products ADD INDEX idx_products_place_id (place_id)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_idx_place_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Bảng products: lưu phân bố sao gốc từ metadata Google Maps (5★..1★) để không lệch biểu đồ
SET @has_star_dist := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND COLUMN_NAME = 'star_distribution_json'
);
SET @sql_star_dist := IF(
    @has_star_dist = 0,
    'ALTER TABLE products ADD COLUMN star_distribution_json JSON NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql_star_dist;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_cache_ttl := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'products'
       AND COLUMN_NAME = 'cache_ttl_seconds'
);
SET @sql_cache_ttl := IF(
    @has_cache_ttl = 0,
    'ALTER TABLE products ADD COLUMN cache_ttl_seconds INT NOT NULL DEFAULT 86400',
    'SELECT 1'
);
PREPARE stmt FROM @sql_cache_ttl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Bảng reviews: thêm external_review_id (UNIQUE) cho Bulk INSERT ... ON DUPLICATE KEY UPDATE
SET @has_ext_rev_id := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'reviews'
       AND COLUMN_NAME = 'external_review_id'
);
SET @sql_ext_rev_id := IF(
    @has_ext_rev_id = 0,
    'ALTER TABLE reviews ADD COLUMN external_review_id VARCHAR(128) NULL AFTER dedup_hash',
    'SELECT 1'
);
PREPARE stmt FROM @sql_ext_rev_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_uq_ext_rev_id := (
    SELECT COUNT(*)
      FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'reviews'
       AND INDEX_NAME = 'uq_reviews_external_id'
);
SET @sql_uq_ext_rev_id := IF(
    @has_uq_ext_rev_id = 0,
    'ALTER TABLE reviews ADD UNIQUE KEY uq_reviews_external_id (external_review_id)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_uq_ext_rev_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
