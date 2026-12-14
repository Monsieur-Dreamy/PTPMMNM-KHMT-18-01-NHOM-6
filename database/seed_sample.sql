-- Customer Feedback Analyzer — Dữ liệu mẫu đa ngành hàng (idempotent)
-- Gồm 3 bộ chủ đề (24 chủ đề) và 3 đợt demo (19 nhận xét kiểm chứng biên).
SET NAMES utf8mb4;

START TRANSACTION;

-- Xóa dữ liệu demo cũ nếu chạy lại
DELETE FROM batches WHERE name IN ('Demo Điện thoại', 'Demo Son môi', 'Demo Đồ ăn');
DELETE FROM topic_sets WHERE name IN ('Điện thoại (UIT-ViSFD)', 'Son môi', 'Đồ ăn');

-- ============================================================================
-- 1. Bộ chủ đề 1: Điện thoại (10 khía cạnh theo UIT-ViSFD)
-- ============================================================================
INSERT INTO topic_sets (name, domain, description)
VALUES ('Điện thoại (UIT-ViSFD)', 'Điện thoại', '10 khía cạnh đánh giá điện thoại thông minh theo chuẩn bộ dữ liệu UIT-ViSFD');
SET @ts_phone = LAST_INSERT_ID();

INSERT INTO topics (topic_set_id, name, description, sort_order) VALUES
  (@ts_phone, 'Màn hình',           'màn hình, hiển thị, độ sáng, cảm ứng, độ phân giải', 1),
  (@ts_phone, 'Camera',             'camera, chụp ảnh, chụp, quay video, selfie, lấy nét', 2),
  (@ts_phone, 'Tính năng',          'tính năng, vân tay, nhận diện khuôn mặt, loa, wifi, bluetooth, sóng, phần mềm', 3),
  (@ts_phone, 'Pin',                'pin, sạc, thời lượng sử dụng, hao pin, sạc nhanh', 4),
  (@ts_phone, 'Hiệu năng',          'hiệu năng, chạy, tốc độ, mượt, lag, giật, đơ, chơi game, chip, nóng máy, nóng', 5),
  (@ts_phone, 'Bộ nhớ',             'bộ nhớ, dung lượng, ROM, RAM, thẻ nhớ', 6),
  (@ts_phone, 'Thiết kế',           'thiết kế, ngoại hình, kiểu dáng, cầm, chất liệu, mỏng, nặng', 7),
  (@ts_phone, 'Giá cả',             'giá, giá tiền, đắt, rẻ, khuyến mãi, đáng tiền', 8),
  (@ts_phone, 'Chung',              'đánh giá chung, nhìn chung, tổng thể, sản phẩm nói chung', 9),
  (@ts_phone, 'Dịch vụ & Phụ kiện', 'nhân viên, cửa hàng, giao hàng, bảo hành, đóng gói, phụ kiện, tai nghe, ốp lưng', 10);

-- ============================================================================
-- 2. Bộ chủ đề 2: Son môi (7 khía cạnh)
-- ============================================================================
INSERT INTO topic_sets (name, domain, description)
VALUES ('Son môi', 'Son môi', 'Bộ chủ đề đánh giá mỹ phẩm - son môi');
SET @ts_lip = LAST_INSERT_ID();

INSERT INTO topics (topic_set_id, name, description, sort_order) VALUES
  (@ts_lip, 'Màu sắc',            'màu son, lên màu, tông màu, chuẩn màu', 1),
  (@ts_lip, 'Chất son',           'chất son, mềm, mịn, khô môi, dưỡng, lì, bóng', 2),
  (@ts_lip, 'Độ bám màu',         'độ bám màu, bám màu, lâu trôi, trôi, phai, lem', 3),
  (@ts_lip, 'Mùi hương',          'mùi, hương, thơm, hắc', 4),
  (@ts_lip, 'Bao bì',             'bao bì, vỏ, thỏi son, hộp', 5),
  (@ts_lip, 'Giá cả',             'giá, đắt, rẻ, đáng tiền', 6),
  (@ts_lip, 'Giao hàng & Dịch vụ','giao hàng, shop, tư vấn, đóng gói, hàng thật, hàng giả', 7);

-- ============================================================================
-- 3. Bộ chủ đề 3: Đồ ăn (7 khía cạnh)
-- ============================================================================
INSERT INTO topic_sets (name, domain, description)
VALUES ('Đồ ăn', 'Đồ ăn', 'Bộ chủ đề đánh giá dịch vụ giao đồ ăn & nhà hàng');
SET @ts_food = LAST_INSERT_ID();

INSERT INTO topics (topic_set_id, name, description, sort_order) VALUES
  (@ts_food, 'Hương vị',          'vị, ngon, dở, mặn, nhạt, đậm đà, cay, ngọt, ăn', 1),
  (@ts_food, 'Vệ sinh & Độ tươi', 'đồ ăn, canh, tươi, ôi thiu, thiu, thum thủm, mùi lạ, sạch, vệ sinh, tóc, ruồi', 2),
  (@ts_food, 'Khẩu phần',         'khẩu phần, phần ăn, no', 3),
  (@ts_food, 'Giá cả',            'giá, đắt, rẻ, đáng tiền', 4),
  (@ts_food, 'Đóng gói',          'đóng gói, hộp, túi, đổ, rò rỉ', 5),
  (@ts_food, 'Giao hàng',         'giao hàng, shipper, ship, nguội', 6),
  (@ts_food, 'Phục vụ',           'nhân viên, phục vụ, thái độ, quán', 7);

-- ============================================================================
-- 4. Ba đợt phân tích mẫu + 19 câu nhận xét kiểm chứng biên
-- ============================================================================
INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES
  ('Demo Điện thoại', 'Điện thoại', @ts_phone, 'partial',  'Đợt mẫu 11 nhận xét điện thoại (6 câu đã xác nhận nhãn để xem ngay Báo cáo & Embed, 1 câu chưa phân loại, 4 câu chờ chạy AI)'),
  ('Demo Son môi',    'Son môi',    @ts_lip,   'imported', 'Đợt mẫu 4 nhận xét ngành hàng mỹ phẩm - son môi'),
  ('Demo Đồ ăn',      'Đồ ăn',      @ts_food,  'imported', 'Đợt mẫu 4 nhận xét ngành hàng đồ ăn & giao món');

SELECT id INTO @b_phone FROM batches WHERE name = 'Demo Điện thoại' ORDER BY id DESC LIMIT 1;
SELECT id INTO @b_lip   FROM batches WHERE name = 'Demo Son môi'    ORDER BY id DESC LIMIT 1;
SELECT id INTO @b_food  FROM batches WHERE name = 'Demo Đồ ăn'      ORDER BY id DESC LIMIT 1;

INSERT INTO reviews (batch_id, product_code, review_time, content, dedup_hash, source, analysis_status)
SELECT
  src.batch_id,
  src.product_code,
  src.review_time,
  src.content,
  SHA2(CONCAT(TRIM(src.product_code), '|', LOWER(TRIM(REGEXP_REPLACE(src.content, '[[:space:]]+', ' ')))), 256),
  src.source,
  'pending'
FROM (
  -- Đợt 1: Điện thoại (#1 - #11)
  SELECT @b_phone AS batch_id, 'DT-A15' AS product_code, CAST('2026-11-25 09:15:00' AS DATETIME) AS review_time,
         'Máy chạy nhanh nhưng pin yếu' AS content, 'csv' AS source
  UNION ALL SELECT @b_phone, 'DT-A15', '2026-11-25 10:20:00',
         'Pin trâu nhưng sạc hơi chậm', 'csv'
  UNION ALL SELECT @b_phone, 'DT-A15', '2026-11-25 14:05:00',
         'sp dùng ko đc mượt, chơi game hơi lag', 'csv'
  UNION ALL SELECT @b_phone, 'DT-S24', '2026-11-26 08:30:00',
         'Màn hình đẹp, cần hỗ trợ gọi 0912 345 678 hoặc mail cskh@shop.vn nhé', 'csv'
  UNION ALL SELECT @b_phone, 'DT-S24', '2026-11-26 11:45:00',
         'Camera chụp bình thường, pin dùng tạm ổn', 'csv'
  UNION ALL SELECT @b_phone, 'DT-X10', '2026-11-27 07:50:00',
         'Mới dùng 3 ngày đã sập nguồn, máy nóng ran', 'csv'
  UNION ALL SELECT @b_phone, 'DT-X10', '2026-11-27 16:10:00',
         '😍😍 Máy chạy mượt, chụp ảnh đẹp xuất sắc', 'csv'
  UNION ALL SELECT @b_phone, 'DT-X10', '2026-11-28 09:00:00',
         'Giao hàng nhanh, đóng gói kỹ nhưng giá hơi đắt', 'csv'
  UNION ALL SELECT @b_phone, 'DT-A15', '2026-11-28 19:25:00',
         'Thiết kế mỏng đẹp, cầm chắc tay, bộ nhớ lớn', 'csv'
  UNION ALL SELECT @b_phone, '', NULL,
         'Đã nhận được hàng hôm qua, chưa mở hộp.', 'manual'
  UNION ALL SELECT @b_phone, 'DT-X10', '2026-11-29 21:00:00',
         'Pin trâu thật, sạc đầy dùng được đúng 2 tiếng', 'csv'

  -- Đợt 2: Son môi (#12 - #15)
  UNION ALL SELECT @b_lip, 'SON-01', '2026-11-26 10:00:00',
         'Màu son đẹp chuẩn màu nhưng độ bám màu kém, ăn uống là trôi', 'csv'
  UNION ALL SELECT @b_lip, 'SON-01', '2026-11-26 15:30:00',
         'Chất son mềm mịn ko khô môi, mùi thơm nhẹ', 'csv'
  UNION ALL SELECT @b_lip, 'SON-02', '2026-11-27 12:20:00',
         'Bao bì đẹp, giá rẻ đáng tiền, shop tư vấn ổn', 'csv'
  UNION ALL SELECT @b_lip, 'SON-02', '2026-11-28 17:40:00',
         'Màu son tạm ổn, thỏi son bình thường', 'csv'

  -- Đợt 3: Đồ ăn (#16 - #19)
  UNION ALL SELECT @b_food, 'AN-COM01', '2026-11-29 11:55:00',
         'vị đậm đà nhưng ăn hơi ghê', 'csv'
  UNION ALL SELECT @b_food, 'AN-COM01', '2026-11-29 12:30:00',
         'Đồ ăn có mùi thum thủm, canh bị ôi thiu', 'csv'
  UNION ALL SELECT @b_food, 'AN-BUN02', '2026-11-30 18:45:00',
         'Khẩu phần no, đóng gói sạch nhưng giao hàng hơi nguội', 'csv'
  UNION ALL SELECT @b_food, 'AN-BUN02', '2026-11-30 20:10:00',
         'Hôm nay trời mưa to quá!', 'manual'
) AS src;

-- ============================================================================
-- 5. Gán sẵn nhãn đã xác nhận cho 6 câu đầu của Đợt 1 (và đánh dấu câu #10 unclassified)
--    để mở ngay report.php, export.php, embed.php?batch_id=1 & docs/embed-demo.html có số liệu thật,
--    đồng thời vẫn giữ 4 câu pending (#7, #8, #9, #11) để thực hành bấm Phân tích AI.
-- ============================================================================
SELECT id INTO @tp_screen FROM topics WHERE topic_set_id = @ts_phone AND name = 'Màn hình'  LIMIT 1;
SELECT id INTO @tp_cam    FROM topics WHERE topic_set_id = @ts_phone AND name = 'Camera'    LIMIT 1;
SELECT id INTO @tp_pin    FROM topics WHERE topic_set_id = @ts_phone AND name = 'Pin'       LIMIT 1;
SELECT id INTO @tp_perf   FROM topics WHERE topic_set_id = @ts_phone AND name = 'Hiệu năng' LIMIT 1;

SELECT id INTO @r1  FROM reviews WHERE batch_id = @b_phone AND content = 'Máy chạy nhanh nhưng pin yếu' LIMIT 1;
SELECT id INTO @r2  FROM reviews WHERE batch_id = @b_phone AND content = 'Pin trâu nhưng sạc hơi chậm' LIMIT 1;
SELECT id INTO @r3  FROM reviews WHERE batch_id = @b_phone AND content = 'sp dùng ko đc mượt, chơi game hơi lag' LIMIT 1;
SELECT id INTO @r4  FROM reviews WHERE batch_id = @b_phone AND content LIKE 'Màn hình đẹp%' LIMIT 1;
SELECT id INTO @r5  FROM reviews WHERE batch_id = @b_phone AND content = 'Camera chụp bình thường, pin dùng tạm ổn' LIMIT 1;
SELECT id INTO @r6  FROM reviews WHERE batch_id = @b_phone AND content = 'Mới dùng 3 ngày đã sập nguồn, máy nóng ran' LIMIT 1;
SELECT id INTO @r10 FROM reviews WHERE batch_id = @b_phone AND content = 'Đã nhận được hàng hôm qua, chưa mở hộp.' LIMIT 1;

UPDATE reviews
   SET analysis_status = 'done', provider = 'mock', model = 'rule-based-v1', analyzed_at = NOW(), attempt_count = 1
 WHERE id IN (@r1, @r2, @r3, @r4, @r5, @r6);

UPDATE reviews
   SET analysis_status = 'unclassified', provider = 'mock', model = 'rule-based-v1', analyzed_at = NOW(), attempt_count = 1
 WHERE id = @r10;

INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at) VALUES
  (@r1, @tp_perf,   'Positive', 'Máy chạy nhanh',               0, 14, 'ai', 1, NOW()),
  (@r1, @tp_pin,    'Negative', 'pin yếu',                     21, 28, 'ai', 1, NOW()),
  (@r2, @tp_pin,    'Positive', 'Pin trâu',                     0,  8, 'ai', 1, NOW()),
  (@r2, @tp_pin,    'Negative', 'sạc hơi chậm',                15, 27, 'ai', 1, NOW()),
  (@r3, @tp_perf,   'Negative', 'sp dùng ko đc mượt',           0, 18, 'ai', 1, NOW()),
  (@r4, @tp_screen, 'Positive', 'Màn hình đẹp',                 0, 12, 'ai', 1, NOW()),
  (@r5, @tp_cam,    'Neutral',  'Camera chụp bình thường',      0, 23, 'ai', 1, NOW()),
  (@r5, @tp_pin,    'Neutral',  'pin dùng tạm ổn',             25, 40, 'ai', 1, NOW()),
  (@r6, @tp_pin,    'Negative', 'Mới dùng 3 ngày đã sập nguồn', 0, 28, 'ai', 1, NOW()),
  (@r6, @tp_perf,   'Negative', 'máy nóng ran',                30, 42, 'ai', 1, NOW());

COMMIT;
