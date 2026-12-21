-- ============================================================================
-- Customer Feedback Analyzer — Migration Google Maps (Idempotent 100%, MySQL 8.4)
-- 1. Kiểm tra information_schema.COLUMNS trước khi ALTER TABLE products thêm 7 cột
--    (latitude, longitude, address, source_url, external_rating, last_synced_at, last_viewed_at).
-- 2. Chèn/cập nhật idempotent bộ chủ đề "Quán ăn Google Maps" (domain = 'Quán ăn') với 5 khía cạnh.
-- Cách chạy:
--   mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/migrate_gmaps.sql
-- ============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS sp_migrate_gmaps_products;

DELIMITER $$
CREATE PROCEDURE sp_migrate_gmaps_products()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'latitude'
  ) THEN
    ALTER TABLE products ADD COLUMN latitude DECIMAL(10,7) NULL AFTER topic_set_id;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'longitude'
  ) THEN
    ALTER TABLE products ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'address'
  ) THEN
    ALTER TABLE products ADD COLUMN address VARCHAR(500) NULL AFTER longitude;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'source_url'
  ) THEN
    ALTER TABLE products ADD COLUMN source_url VARCHAR(1000) NULL AFTER address;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'external_rating'
  ) THEN
    ALTER TABLE products ADD COLUMN external_rating DECIMAL(3,2) NULL AFTER source_url;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'last_synced_at'
  ) THEN
    ALTER TABLE products ADD COLUMN last_synced_at DATETIME NULL AFTER external_rating;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'last_viewed_at'
  ) THEN
    ALTER TABLE products ADD COLUMN last_viewed_at DATETIME NULL AFTER last_synced_at;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_last_viewed'
  ) THEN
    ALTER TABLE products ADD KEY idx_products_last_viewed (last_viewed_at);
  END IF;
END$$
DELIMITER ;

CALL sp_migrate_gmaps_products();
DROP PROCEDURE IF EXISTS sp_migrate_gmaps_products;

-- Chèn / cập nhật idempotent bộ chủ đề "Quán ăn Google Maps" (5 khía cạnh tiếng Việt chuẩn)
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Quán ăn Google Maps',
  'Quán ăn',
  'Bộ 5 khía cạnh chuyên sâu phân tích đánh giá quán ăn, nhà hàng, quán cafe từ Google Maps bằng PhoBERT'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_gmaps FROM topic_sets WHERE name = 'Quán ăn Google Maps' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_gmaps, 'Hương vị & Món ăn',       'ngon, dở, nhạt, mặn, ngọt, chua, cay, nước dùng, đậm đà, ăn sáng, phở, bún, cơm, món ăn, đồ uống, cà phê, trà, vị, nấu, nêm nếm, thịt, mềm, dai, giòn, topping, khẩu phần, ngon miệng', 1, 1),
  (@ts_gmaps, 'Không gian & Chỗ để xe',  'rộng, chật, mát, nóng, điều hòa, máy lạnh, thoáng, view, bàn ghế, decor, trang trí, gửi xe, chỗ để xe, chỗ đậu xe, bãi xe, vỉa hè, ồn, yên tĩnh, không gian, quán đẹp', 2, 1),
  (@ts_gmaps, 'Phục vụ & Thái độ',       'nhân viên, chủ quán, phục vụ, nhanh nhẹn, chậm, đợi lâu, chờ lâu, thái độ, nhiệt tình, thân thiện, dễ thương, cọc cằn, khó chịu, order, lên món, gọi món, tính tiền, tư vấn', 3, 1),
  (@ts_gmaps, 'Vệ sinh & Độ tươi',       'sạch sẽ, sạch, bẩn, dơ, mất vệ sinh, tươi, tươi ngon, ôi, thiu, thum thủm, mùi lạ, tóc, ruồi, gián, kiến, an toàn, chén đũa, bàn sạch, nhà vệ sinh, wc, dầu cũ', 4, 1),
  (@ts_gmaps, 'Giá cả',                  'rẻ, đắt, hợp lý, chát, bình dân, xứng đáng, đáng tiền, giá cao, giá cả, giá tiền, phụ thu, phí, hóa đơn, bill, mắc, phải chăng, sinh viên', 5, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- Kiểm tra xác nhận các cột mới & bộ chủ đề vừa cập nhật
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'products'
   AND COLUMN_NAME IN ('latitude','longitude','address','source_url','external_rating','last_synced_at','last_viewed_at')
 ORDER BY ORDINAL_POSITION;

SELECT t.sort_order, t.name, LEFT(t.description, 60) AS sample_keywords
  FROM topics t
  JOIN topic_sets ts ON ts.id = t.topic_set_id
 WHERE ts.name = 'Quán ăn Google Maps'
 ORDER BY t.sort_order ASC;
