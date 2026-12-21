-- ============================================================================
-- Customer Feedback Analyzer — Migration Đa lĩnh vực Google Maps (Idempotent 100%, MySQL 8.4)
-- 1. Kiểm tra information_schema.COLUMNS trước khi ALTER TABLE products thêm đủ các cột:
--    latitude, longitude, address, source_url, external_rating, last_synced_at, last_viewed_at,
--    place_category, total_reviews_external, last_sample_scope_json, topic_set_locked.
-- 2. Mở rộng ENUM reviews.analysis_status thêm 'star_only' để tách bạch bài chỉ chấm sao.
-- 3. Khởi tạo 5 bộ chủ đề đa lĩnh vực chuẩn (idempotent), mọi bộ đều có nhãn cuối "Đánh giá chung".
-- Cách chạy:
--   mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/migrate_multidomain_gmaps.sql
-- ============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS sp_migrate_multidomain_gmaps;

DELIMITER $$
CREATE PROCEDURE sp_migrate_multidomain_gmaps()
BEGIN
  -- 1. Đảm bảo đủ 7 cột Google Maps nền tảng trên bảng products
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

  -- 2. Bổ sung các cột đa lĩnh vực & minh bạch phạm vi mẫu cho bảng products
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'place_category'
  ) THEN
    ALTER TABLE products ADD COLUMN place_category VARCHAR(150) NULL AFTER domain;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'total_reviews_external'
  ) THEN
    ALTER TABLE products ADD COLUMN total_reviews_external INT NULL AFTER external_rating;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'last_sample_scope_json'
  ) THEN
    ALTER TABLE products ADD COLUMN last_sample_scope_json JSON NULL AFTER last_viewed_at;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'topic_set_locked'
  ) THEN
    ALTER TABLE products ADD COLUMN topic_set_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER topic_set_id;
  END IF;

  -- 3. Chỉ mục phục vụ truy vấn dropdown lịch sử xem gần đây
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_last_viewed'
  ) THEN
    ALTER TABLE products ADD KEY idx_products_last_viewed (last_viewed_at);
  END IF;

  -- 4. Mở rộng ENUM reviews.analysis_status thêm 'star_only' (idempotent)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'reviews'
       AND COLUMN_NAME = 'analysis_status'
       AND COLUMN_TYPE LIKE '%''star_only''%'
  ) THEN
    ALTER TABLE reviews
      MODIFY COLUMN analysis_status
      ENUM('pending','processing','done','unclassified','error','manual','star_only')
      NOT NULL DEFAULT 'pending';
  END IF;
END$$
DELIMITER ;

CALL sp_migrate_multidomain_gmaps();
DROP PROCEDURE IF EXISTS sp_migrate_multidomain_gmaps;

-- ============================================================================
-- KHỞI TẠO 5 BỘ CHỦ ĐỀ ĐA LĨNH VỰC CHUẨN (IDEMPOTENT)
-- MỌI BỘ ĐỀU CÓ NHÃN CUỐI CÙNG LÀ "Đánh giá chung"
-- ============================================================================

-- 1. Ẩm thực
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Ẩm thực',
  'Ẩm thực',
  'Bộ chủ đề phân tích đánh giá nhà hàng, quán ăn, quán cà phê, trà sữa, tiệm bánh trên Google Maps'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_am_thuc FROM topic_sets WHERE name = 'Ẩm thực' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_am_thuc, 'Đồ ăn & Đồ uống', 'Chất lượng hương vị món ăn và đồ uống: ngon, dở, đậm đà, nhạt, mặn, ngọt, chua, cay, nước dùng, nước lèo, phở, bún, cơm, lẩu, nướng, bánh, cà phê, trà sữa, nước ép, thịt, mềm, dai, giòn, tươi ngon, topping, khẩu phần, nêm nếm, nóng hổi, nguội', 1, 1),
  (@ts_am_thuc, 'Phục vụ', 'Thái độ và tốc độ phục vụ của nhân viên, chủ quán: nhiệt tình, thân thiện, dễ thương, nhanh nhẹn, lịch sự, chuyên nghiệp, chậm, đợi lâu, chờ lâu, lên món lâu, thái độ kém, cọc cằn, khó chịu, khinh khách, order nhầm, quên món, tính tiền', 2, 1),
  (@ts_am_thuc, 'Không gian & Chỗ để xe', 'Không gian quán, chỗ ngồi và bãi gửi xe: rộng rãi, thoáng mát, đẹp, decor, view đẹp, máy lạnh, điều hòa, bàn ghế, yên tĩnh, chật chội, nóng, bí, ồn ào, chỗ để xe, gửi xe, bãi đỗ xe, bảo vệ giữ xe, vỉa hè', 3, 1),
  (@ts_am_thuc, 'Vệ sinh', 'Độ sạch sẽ và an toàn thực phẩm: sạch sẽ, gọn gàng, chén đũa sạch, bàn sạch, nhà vệ sinh, wc sạch, bẩn, dơ, mất vệ sinh, mùi hôi, dầu mỡ, ôi thiu, thum thủm, tóc trong đồ ăn, ruồi, gián, kiến', 4, 1),
  (@ts_am_thuc, 'Giá cả', 'Mức giá món ăn, đồ uống và chi phí hóa đơn: giá rẻ, hợp lý, phải chăng, bình dân, xứng đáng, đáng tiền, giá sinh viên, đắt, mắc, chát, giá cao, phụ thu, tính thêm tiền, hóa đơn, bill', 5, 1),
  (@ts_am_thuc, 'Đánh giá chung', 'Nhận xét tổng quan chung về trải nghiệm quán ăn: rất tốt, tuyệt vời, xuất sắc, đáng trải nghiệm, đáng thử, hài lòng, sẽ quay lại, 10 điểm, chất lượng, thất vọng, không quay lại, tệ, bình thường', 6, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- 2. Lưu trú
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Lưu trú',
  'Lưu trú',
  'Bộ chủ đề phân tích đánh giá khách sạn, resort, homestay, nhà nghỉ, hostel trên Google Maps'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_luu_tru FROM topic_sets WHERE name = 'Lưu trú' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_luu_tru, 'Phòng ốc & Tiện nghi', 'Chất lượng phòng ngủ và trang thiết bị lưu trú: phòng rộng, đẹp, ấm cúng, giường êm, nệm thoải mái, view biển, ban công, cách âm, máy lạnh, điều hòa, wifi mạnh, nước nóng, hồ bơi, thang máy, bữa sáng buffet, phòng nhỏ, cũ, ẩm thấp, hỏng điều hòa, cách âm kém', 1, 1),
  (@ts_luu_tru, 'Vị trí', 'Vị trí địa lý và khả năng di chuyển: gần trung tâm, gần biển, gần chợ, thuận tiện đi lại, dễ tìm, mặt tiền, yên tĩnh, khu vực an ninh, xa trung tâm, hẻm nhỏ, khó tìm, ồn ngoài đường', 2, 1),
  (@ts_luu_tru, 'Vệ sinh', 'Độ sạch sẽ phòng ốc và khu vực chung: phòng sạch sẽ, thơm tho, ga trải giường sạch, khăn tắm sạch, nhà vệ sinh sạch, bụi bẩn, mùi ẩm mốc, mùi thuốc lá, tóc trên giường, côn trùng, gián, kiến, dọn phòng chưa kỹ', 3, 1),
  (@ts_luu_tru, 'Nhân viên', 'Thái độ lễ tân, nhân viên buồng phòng, bảo vệ và chủ homestay: lễ tân thân thiện, nhiệt tình, hỗ trợ check-in nhanh, chu đáo, dễ thương, chuyên nghiệp, thái độ lạnh nhạt, khó chịu, check-in chậm, thiếu chuyên nghiệp', 4, 1),
  (@ts_luu_tru, 'Giá cả', 'Giá phòng và chi phí phát sinh: giá hợp lý, phải chăng, giá tốt, đáng tiền, xứng đáng tầm giá, giá rẻ, giá cao, đắt đỏ, phụ thu vô lý, phí nhận phòng sớm, không xứng giá tiền', 5, 1),
  (@ts_luu_tru, 'Đánh giá chung', 'Cảm nhận tổng thể kỳ nghỉ và lưu trú: trải nghiệm tuyệt vời, rất hài lòng, đáng ở, sẽ quay lại, 10 điểm, recommend, kỳ nghỉ trọn vẹn, thất vọng, không như kỳ vọng, tệ', 6, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- 3. Mua sắm
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Mua sắm',
  'Mua sắm',
  'Bộ chủ đề phân tích đánh giá cửa hàng, siêu thị, trung tâm thương mại, shop thời trang, điện máy trên Google Maps'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_mua_sam FROM topic_sets WHERE name = 'Mua sắm' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_mua_sam, 'Chất lượng sản phẩm', 'Chất lượng hàng hóa bán tại cửa hàng: hàng chính hãng, chất lượng tốt, bền, chắc chắn, xịn, vải đẹp, hàng tươi mới, rõ nguồn gốc, hàng lỗi, hỏng, kém chất lượng, hàng giả, hàng nhái, hết hạn', 1, 1),
  (@ts_mua_sam, 'Mẫu mã', 'Sự đa dạng, kiểu dáng, màu sắc và trưng bày hàng hóa: nhiều mẫu mã, đa dạng, phong phú, đủ size, thiết kế đẹp, bắt mắt, cập nhật xu hướng, ít mẫu, hết size, hàng cũ, nghèo nàn', 2, 1),
  (@ts_mua_sam, 'Tư vấn & Bảo hành', 'Nhân viên bán hàng, tư vấn, thu ngân và chính sách đổi trả bảo hành: tư vấn nhiệt tình, chu đáo, thân thiện, hiểu sản phẩm, đổi trả dễ dàng, bảo hành nhanh, thu ngân nhanh, nhân viên thờ ơ, chèo kéo, bảo hành rườm rà, thái độ kém', 3, 1),
  (@ts_mua_sam, 'Không gian', 'Không gian mua sắm, trưng bày và chỗ gửi xe: cửa hàng rộng rãi, sạch đẹp, trưng bày gọn gàng, sáng sủa, mát mẻ, có chỗ đậu xe, chật hẹp, nóng, bừa bộn, khó gửi xe', 4, 1),
  (@ts_mua_sam, 'Giá cả', 'Giá bán, khuyến mãi và ưu đãi: giá tốt, hợp lý, rẻ, nhiều khuyến mãi, giảm giá, niêm yết rõ ràng, đáng tiền, giá đắt, cao hơn chỗ khác, mắc, bán chặt chém', 5, 1),
  (@ts_mua_sam, 'Đánh giá chung', 'Nhận xét tổng quan khi mua sắm tại địa điểm: hài lòng, đáng mua, uy tín, sẽ ủng hộ tiếp, 10 điểm, rất tốt, trải nghiệm tệ, thất vọng, không quay lại', 6, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- 4. Dịch vụ & Công cộng
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Dịch vụ & Công cộng',
  'Dịch vụ & Công cộng',
  'Bộ chủ đề phân tích đánh giá bệnh viện, phòng khám, spa, salon, ngân hàng, sửa xe, trường học, công viên, địa điểm công cộng'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_dich_vu FROM topic_sets WHERE name = 'Dịch vụ & Công cộng' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_dich_vu, 'Chất lượng chuyên môn', 'Trình độ chuyên môn, tay nghề và hiệu quả dịch vụ: bác sĩ giỏi, tay nghề cao, làm kỹ, hiệu quả, cắt đẹp, sửa nhanh chuẩn, tư vấn chính xác, chuyên nghiệp, uy tín, làm ẩu, tay nghề yếu, không hiệu quả, sửa xong vẫn hỏng', 1, 1),
  (@ts_dich_vu, 'Thái độ phục vụ', 'Thái độ nhân viên, y tá, lễ tân, kỹ thuật viên, bảo vệ: tận tâm, ân cần, nhiệt tình, lịch sự, nhẹ nhàng, thân thiện, tôn trọng khách, cáu gắt, quát mắng, thờ ơ, thái độ hách dịch, thiếu kiên nhẫn', 2, 1),
  (@ts_dich_vu, 'Cơ sở vật chất', 'Trang thiết bị, máy móc, không gian chờ và vệ sinh: cơ sở hiện đại, máy móc mới, phòng sạch sẽ, thoáng mát, rộng rãi, nhiều cây xanh, bãi giữ xe tiện lợi, cũ kỹ, xuống cấp, bẩn, chật, thiếu chỗ ngồi, nhà vệ sinh hôi', 3, 1),
  (@ts_dich_vu, 'Thời gian chờ & Quy trình', 'Tốc độ tiếp nhận, thủ tục, đặt lịch và thời gian chờ đợi: thủ tục nhanh gọn, quy trình rõ ràng, đặt lịch tiện, không phải chờ lâu, đúng giờ, chờ quá lâu, xếp hàng dài, thủ tục rườm rà, mất thời gian, trễ hẹn', 4, 1),
  (@ts_dich_vu, 'Chi phí', 'Mức phí dịch vụ, sự minh bạch giá cả và bảo hiểm: chi phí hợp lý, minh bạch, báo giá rõ ràng, giá phải chăng, miễn phí, đắt đỏ, vẽ bệnh, phát sinh chi phí, thu phí cao, mập mờ giá', 5, 1),
  (@ts_dich_vu, 'Đánh giá chung', 'Nhận xét tổng quan chung về chất lượng dịch vụ/địa điểm công cộng: rất hài lòng, uy tín, đáng tin cậy, đáng trải nghiệm, tuyệt vời, 10 điểm, sẽ quay lại, quá tệ, thất vọng', 6, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- 5. Toàn năng (Google Maps)
INSERT INTO topic_sets (name, domain, description)
VALUES (
  'Toàn năng (Google Maps)',
  'Universal',
  'Bộ chủ đề tổng quát áp dụng cho mọi địa điểm Google Maps không thuộc 4 nhóm ngành chuyên biệt'
) AS new
ON DUPLICATE KEY UPDATE
  domain      = new.domain,
  description = new.description;

SELECT id INTO @ts_universal FROM topic_sets WHERE name = 'Toàn năng (Google Maps)' LIMIT 1;

INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_universal, 'Chất lượng chính', 'Chất lượng cốt lõi của sản phẩm hoặc dịch vụ tại địa điểm: chất lượng tốt, xuất sắc, ngon, đẹp, bền, hiệu quả, chuyên nghiệp, kém chất lượng, tệ, hỏng, dở, không đạt yêu cầu', 1, 1),
  (@ts_universal, 'Phục vụ & Thái độ', 'Thái độ và phong cách làm việc của nhân viên, chủ cơ sở: nhiệt tình, thân thiện, chu đáo, nhanh nhẹn, hỗ trợ tốt, lịch sự, chậm chạp, đợi lâu, thái độ kém, thô lỗ, thiếu chuyên nghiệp', 2, 1),
  (@ts_universal, 'Không gian & Vị trí', 'Không gian, cảnh quan, vệ sinh, tiện nghi và vị trí đi lại: rộng rãi, sạch sẽ, thoáng mát, view đẹp, dễ tìm, vị trí thuận tiện, có chỗ để xe, chật chội, bẩn, ồn ào, xa, khó tìm', 3, 1),
  (@ts_universal, 'Giá cả', 'Mức giá, chi phí và sự xứng đáng với số tiền bỏ ra: giá hợp lý, rẻ, phải chăng, đáng tiền, xứng đáng, giá cao, đắt, mắc, phụ thu nhiều, không xứng giá', 4, 1),
  (@ts_universal, 'Đánh giá chung', 'Nhận xét tổng thể chung không nêu khía cạnh cụ thể: rất tốt, tuyệt vời, hài lòng, đáng trải nghiệm, 10 điểm, sẽ quay lại, nên thử, tệ, thất vọng, không quay lại', 5, 1)
AS new
ON DUPLICATE KEY UPDATE
  description = new.description,
  sort_order  = new.sort_order,
  is_active   = 1;

-- Kiểm tra xác nhận kết quả migration
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'products'
   AND COLUMN_NAME IN (
     'place_category','total_reviews_external','last_sample_scope_json','topic_set_locked',
     'latitude','longitude','address','source_url','external_rating','last_synced_at','last_viewed_at'
   )
 ORDER BY ORDINAL_POSITION;

SELECT ts.id, ts.name AS topic_set, ts.domain, COUNT(t.id) AS topic_count
  FROM topic_sets ts
  JOIN topics t ON t.topic_set_id = ts.id AND t.is_active = 1
 WHERE ts.name IN ('Ẩm thực', 'Lưu trú', 'Mua sắm', 'Dịch vụ & Công cộng', 'Toàn năng (Google Maps)')
 GROUP BY ts.id, ts.name, ts.domain
 ORDER BY ts.id ASC;
