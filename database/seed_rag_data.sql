-- ============================================================================
-- Customer Feedback Analyzer — Bộ Dữ liệu Chuẩn RAG Đa Ngành Hàng (Idempotent)
-- Bao gồm: 4 Bộ chủ đề (34 khía cạnh) · 16 Sản phẩm · 4 Đợt & Lượt chạy mẫu ·
--          56 Đánh giá phủ đủ 6 ca biên (34 đã gán nhãn vàng + 22 pending) ·
--          56 bản ghi review_meta · 66 nhãn chuẩn vàng · 6 nhật ký label_edit_logs.
-- Cách chạy:
--   mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/seed_rag_data.sql
-- ============================================================================
SET NAMES utf8mb4;
START TRANSACTION;

-- Dọn sạch dữ liệu RAG mẫu cũ nếu chạy lặp (Idempotent, không sinh bản ghi trùng)
DELETE FROM batches WHERE name IN (
  'RAG Đợt 1 - Điện thoại thông minh',
  'RAG Đợt 2 - Thời trang & Phụ kiện',
  'RAG Đợt 3 - Mỹ phẩm & Chăm sóc da',
  'RAG Đợt 4 - Ẩm thực & Giao đồ ăn'
);
DELETE FROM products WHERE product_code IN ('DT-IP15PM', 'DT-S24U', 'DT-XM14T', 'DT-RN13', 'TT-POLO01', 'TT-BALO01', 'TT-GIAY01', 'TT-KHOAC01', 'MP-SON01', 'MP-KCN01', 'MP-SERUM01', 'MP-SRM01', 'AN-COM01', 'AN-BUN02', 'AN-GA03', 'AN-TRA04');
DELETE FROM topic_sets WHERE name IN ('Điện thoại thông minh (RAG-ABSA)', 'Thời trang & Phụ kiện (RAG-ABSA)', 'Mỹ phẩm & Chăm sóc da (RAG-ABSA)', 'Ẩm thực & Giao đồ ăn (RAG-ABSA)');

-- 1. BẢNG topic_sets & topics (4 ngành hàng, 34 khía cạnh giàu từ đồng nghĩa cho RAG)
INSERT INTO topic_sets (name, domain, description) VALUES ('Điện thoại thông minh (RAG-ABSA)', 'Điện thoại', 'Bộ 9 khía cạnh chuyên sâu phân tích đánh giá smartphone theo chuẩn UIT-ViSFD mở rộng cho RAG');
SET @ts_phone = LAST_INSERT_ID();
INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_phone, 'Hiệu năng', 'hiệu năng, chip, tốc độ xử lý, chạy nhanh, mượt, mướt, giật, lag, đơ, treo máy, chiến game, fps, đa nhiệm, nóng máy, nóng ran, quá nhiệt', 1, 1),
  (@ts_phone, 'Pin & Sạc', 'pin, dung lượng pin, thời lượng, trâu, yếu, tụt pin, hao pin, sập nguồn, tắt nguồn, sạc, sạc nhanh, củ sạc, nóng khi sạc', 2, 1),
  (@ts_phone, 'Màn hình', 'màn hình, tấm nền, hiển thị, độ sáng, tần số quét, 120hz, sắc nét, rực rỡ, ám vàng, chảy mực, sọc màn, cảm ứng, viền màn hình', 3, 1),
  (@ts_phone, 'Camera', 'camera, cam, chụp ảnh, chụp đêm, quay video, chống rung, zoom, selfie, sắc nét, chân thực, bệt màu, nhiễu hạt, mờ, lấy nét', 4, 1),
  (@ts_phone, 'Thiết kế & Hoàn thiện', 'thiết kế, ngoại hình, kiểu dáng, khung viền, titan, mặt lưng, cầm nắm, đầm tay, cấn tay, mỏng nhẹ, nặng, sang trọng, trầy xước', 5, 1),
  (@ts_phone, 'Âm thanh & Kết nối', 'loa, âm thanh, mic, nghe gọi, sóng, 5g, wifi, bluetooth, vân tay, faceid, nhận diện khuôn mặt', 6, 1),
  (@ts_phone, 'Bộ nhớ & Phần mềm', 'bộ nhớ, ram, rom, dung lượng lưu trữ, hệ điều hành, ios, oneui, phần mềm, lỗi vặt, cập nhật', 7, 1),
  (@ts_phone, 'Giá cả', 'giá, giá bán, tầm giá, đắt, chát, rẻ, hời, xứng đáng, đáng đồng tiền, khuyến mãi, voucher', 8, 1),
  (@ts_phone, 'Dịch vụ & Giao hàng', 'giao hàng, ship, vận chuyển, đóng gói, bọc chống sốc, hộp, móp hộp, nhân viên, tư vấn, bảo hành, đổi trả, chính hãng, nguyên seal', 9, 1);

INSERT INTO topic_sets (name, domain, description) VALUES ('Thời trang & Phụ kiện (RAG-ABSA)', 'Thời trang', 'Bộ 8 khía cạnh phân tích đánh giá quần áo, giày dép, balo và phụ kiện thời trang');
SET @ts_fashion = LAST_INSERT_ID();
INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_fashion, 'Chất liệu vải', 'chất vải, chất liệu, vải, cotton, kaki, da, vải dù, mềm, mịn, thoáng mát, thấm mồ hôi, dày dặn, mỏng tang, bí nóng, xù lông, nhăn, phai màu, co giãn', 1, 1),
  (@ts_fashion, 'Form dáng & Kích cỡ', 'form, forrm, phom, dáng, lên dáng, chuẩn form, đứng dáng, tôn dáng, size, kích cỡ, vừa vặn, rộng, chật, ngắn, dài, lệch size', 2, 1),
  (@ts_fashion, 'Đường may & Hoàn thiện', 'đường may, chỉ may, chỉ thừa, khóa kéo, dây kéo, cúc áo, khuy, hình in, thêu, bong tróc, chắc chắn, tỉ mỉ, ẩu, bung chỉ', 3, 1),
  (@ts_fashion, 'Màu sắc & Họa tiết', 'màu, màu sắc, tông màu, họa tiết, giống hình, chuẩn màu, lệch màu, xỉn màu, tươi, sang', 4, 1),
  (@ts_fashion, 'Độ bền & Chống nước', 'độ bền, bền, chống nước, kháng nước, trượt nước, thấm nước, quai đeo, chịu lực, rách, sờn', 5, 1),
  (@ts_fashion, 'Cảm giác mặc / Đeo', 'cảm giác mặc, mặc êm, đeo êm, đau vai, đau chân, cọ xát, thoải mái, dễ chịu, ngứa', 6, 1),
  (@ts_fashion, 'Giá cả', 'giá, giá tiền, rẻ, đắt, chát, hời, đáng tiền, săn sale, xứng đáng', 7, 1),
  (@ts_fashion, 'Đóng gói & Giao hàng', 'giao hàng, ship, shippp, vận chuyển, đóng gói, túi zip, hộp, móp hộp, tư vấn size, đổi trả, shop', 8, 1);

INSERT INTO topic_sets (name, domain, description) VALUES ('Mỹ phẩm & Chăm sóc da (RAG-ABSA)', 'Mỹ phẩm', 'Bộ 9 khía cạnh phân tích đánh giá son môi, kem chống nắng, serum và sản phẩm skincare');
SET @ts_cosmetics = LAST_INSERT_ID();
INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_cosmetics, 'Màu sắc & Tông da', 'màu son, lên màu, chuẩn màu, tông màu, nâng tông, trắng bệch, xuống tông, hợp da, tôn da, bợt da', 1, 1),
  (@ts_cosmetics, 'Kết cấu & Cảm giác trên da', 'chất son, kết cấu, chất kem, texture, mềm mịn, mỏng nhẹ, thấm nhanh, ráo mịn, bết dính, nhờn rít, khô môi, lộ vân môi, vón cục, nặng mặt', 2, 1),
  (@ts_cosmetics, 'Độ bám & Kiềm dầu', 'độ bám, bám màu, lâu trôi, nhanh trôi, lem, dính cốc, kiềm dầu, bóng dầu, bền màu', 3, 1),
  (@ts_cosmetics, 'Hiệu quả dưỡng & Công dụng', 'hiệu quả, cấp ẩm, dưỡng ẩm, làm dịu, mờ thâm, sáng da, chống nắng, sạch sâu, vô thưởng vô phạt', 4, 1),
  (@ts_cosmetics, 'Độ lành tính & Kích ứng', 'lành tính, dịu nhẹ, kích ứng, dị ứng, nổi mụn, lên mụn, ngứa, rát, châm chích, sưng đỏ, an toàn', 5, 1),
  (@ts_cosmetics, 'Mùi hương', 'mùi, mùi hương, hương thơm, thơm nhẹ, dễ chịu, mùi cồn, nồng, hắc, không mùi', 6, 1),
  (@ts_cosmetics, 'Bao bì & Thiết kế', 'bao bì, vỏ, thỏi son, chai, lọ, vòi pump, nắp, gãy son, rò rỉ, sang trọng, cầm chắc tay', 7, 1),
  (@ts_cosmetics, 'Giá cả', 'giá, giá cả, đắt, chát, rẻ, hợp túi tiền, đáng tiền, dung tích', 8, 1),
  (@ts_cosmetics, 'Giao hàng & Chính hãng', 'giao hàng, ship, đóng gói, chống sốc, móp hộp, tem phụ, mã vạch, chính hãng, auth, hàng giả, fake, hạn sử dụng, date', 9, 1);

INSERT INTO topic_sets (name, domain, description) VALUES ('Ẩm thực & Giao đồ ăn (RAG-ABSA)', 'Đồ ăn', 'Bộ 8 khía cạnh phân tích đánh giá món ăn, đồ uống và dịch vụ giao đồ ăn trực tuyến');
SET @ts_food = LAST_INSERT_ID();
INSERT INTO topics (topic_set_id, name, description, sort_order, is_active) VALUES
  (@ts_food, 'Hương vị & Chế biến', 'hương vị, vị, ngon, đậm đà, vừa miệng, thơm, mềm, giòn, mặn, nhạt, ngọt gắt, chua, cay, khô, dai, sống, khét, ngấy, ăn hơi ghê', 1, 1),
  (@ts_food, 'Vệ sinh & Độ tươi', 'vệ sinh, sạch sẽ, tươi, tươi ngon, ôi thiu, thiu, thum thủm, chua loét, mùi lạ, dị vật, tóc, ruồi, đau bụng, an toàn thực phẩm', 2, 1),
  (@ts_food, 'Nhiệt độ món ăn', 'nóng hổi, ấm, nguội, nguội ngắt, tan đá, chảy nước, trương phềnh', 3, 1),
  (@ts_food, 'Khẩu phần & Định lượng', 'khẩu phần, suất ăn, phần ăn, đầy đặn, nhiều thịt, nhiều topping, no, ít, lèo tèo, độn rau', 4, 1),
  (@ts_food, 'Đóng gói & Dụng cụ', 'đóng gói, hộp, khay, túi, bọc màng co, chắc chắn, sạch đẹp, đổ canh, tràn, rò rỉ, thiếu đũa, thiếu thìa, giấy ăn', 5, 1),
  (@ts_food, 'Thời gian giao hàng', 'giao hàng, ship, shipper, tài xế, nhanh, đúng giờ, chậm, trễ, đợi lâu', 6, 1),
  (@ts_food, 'Giá cả', 'giá, giá tiền, đắt, chát, rẻ, bình dân, hợp lý, xứng đáng, phí ship', 7, 1),
  (@ts_food, 'Phục vụ & Ghi chú', 'phục vụ, quán, nhân viên, thái độ, đọc ghi chú, làm đúng yêu cầu, giao sai món, thiếu món', 8, 1);

-- 2. BẢNG products (16 sản phẩm thực tế thuộc 4 ngành hàng, thông số chi tiết cho RAG)
INSERT INTO products (product_code, name, domain, description, price, image_url, topic_set_id) VALUES
  ('DT-IP15PM', 'iPhone 15 Pro Max 256GB Titan Tự Nhiên', 'Điện thoại', 'Chip Apple A17 Pro 3nm, màn hình Super Retina XDR OLED 6.7 inch ProMotion 120Hz, khung viền Titan cấp hàng không vũ trụ, cụm 3 camera 48MP zoom quang 5x, pin 4422mAh hỗ trợ sạc USB-C PD 20W.', 29490000.00, 'assets/products/DT-IP15PM.svg', @ts_phone),
  ('DT-S24U', 'Samsung Galaxy S24 Ultra 5G 12GB/256GB', 'Điện thoại', 'Vi xử lý Snapdragon 8 Gen 3 for Galaxy, màn hình Dynamic AMOLED 2X 6.8 inch chống chói Gorilla Armor, bút S-Pen tích hợp, camera chính 200MP zoom 100x, pin 5000mAh sạc siêu nhanh 45W.', 27990000.00, 'assets/products/DT-S24U.svg', @ts_phone),
  ('DT-XM14T', 'Xiaomi 14T Pro 5G 12GB/512GB ống kính Leica', 'Điện thoại', 'Chip MediaTek Dimensity 9300+, màn hình AMOLED 144Hz 4000 nits, hệ thống thấu kính Leica Summilux cảm biến Light Fusion 900, pin 5000mAh kèm sạc nhanh HyperCharge 120W đầy 100% trong 19 phút.', 15990000.00, 'assets/products/DT-XM14T.svg', @ts_phone),
  ('DT-RN13', 'Redmi Note 13 Pro 4G 8GB/256GB', 'Điện thoại', 'Chip Helio G99-Ultra 6nm tiết kiệm điện, màn hình AMOLED 6.67 inch FHD+ 120Hz, camera chính 200MP OIS, pin 5000mAh kèm củ sạc nhanh 67W trong hộp, chuẩn kháng bụi nước nhẹ IP54.', 6490000.00, 'assets/products/DT-RN13.svg', @ts_phone),
  ('TT-POLO01', 'Áo Polo Nam Pique Cotton Coolmax Co Giãn 4 Chiều', 'Thời trang', 'Chất liệu 75% Cotton tự nhiên dệt mắt chim Pique kết hợp 20% sợi làm mát Coolmax và 5% Spandex co giãn 4 chiều, bo cổ dệt chống bai dão, form Regular Fit lịch sự cho nam từ 55kg–88kg.', 329000.00, 'assets/products/TT-POLO01.svg', @ts_fashion),
  ('TT-BALO01', 'Balo Laptop Du Lịch UrbanPeak 40L Vải Cordura Kháng Nước', 'Thời trang', 'Vải Polyester Cordura 900D phủ trượt nước nhẹ (chống mưa phùn, không ngâm nước), ngăn chống sốc vừa laptop 17.3 inch, khóa kéo YKK Nhật Bản, đệm lưng lưới thoáng khí AirMesh 3 lớp.', 790000.00, 'assets/products/TT-BALO01.svg', @ts_fashion),
  ('TT-GIAY01', 'Giày Chạy Bộ Nam Nữ AeroStride Cushion Đế Phylon Êm Chân', 'Thời trang', 'Thân giày dệt Engineered Mesh thoáng khí, đế giữa Phylon đàn hồi giảm chấn kết hợp mặt đế cao su chống trượt; lưu ý phom ôm gọn bàn chân (chân bè nên tăng thêm 0.5–1 size).', 890000.00, 'assets/products/TT-GIAY01.svg', @ts_fashion),
  ('TT-KHOAC01', 'Áo Khoác Gió 2 Lớp Chống Tia UV UPF50+ Có Mũ Tháo Rời', 'Thời trang', 'Lớp ngoài vải dù Microfiber cản gió trượt nước và chống nắng UPF50+, lớp lót lưới Polyester thoáng mát, túi trong có khóa kéo an toàn, mũ trùm tháo rời linh hoạt.', 450000.00, 'assets/products/TT-KHOAC01.svg', @ts_fashion),
  ('MP-SON01', 'Son Kem Lì Velvet Cloud Tint 4.2g Không Khô Môi', 'Mỹ phẩm', 'Chất son nhung bùn mềm mịn che rãnh môi, bổ sung dầu Jojoba và Vitamin E hạn chế khô môi; độ bám màu trung bình 4–5 tiếng (sẽ trôi lớp bóng ngoài nếu ăn đồ dầu mỡ), hương vani ngọt nhẹ.', 265000.00, 'assets/products/MP-SON01.svg', @ts_cosmetics),
  ('MP-KCN01', 'Kem Chống Nắng Kiềm Dầu SunShield SPF50+ PA++++ 50ml', 'Mỹ phẩm', 'Màng lọc chống nắng phổ rộng lai vật lý & hóa học (Zinc Oxide + Tinosorb S), nâng tông tự nhiên 0.5 tông, kiềm dầu 6 tiếng cho da dầu hỗn hợp; công thức có chứa lượng nhỏ Alcohol Denat giúp ráo mặt nhanh.', 340000.00, 'assets/products/MP-KCN01.svg', @ts_cosmetics),
  ('MP-SERUM01', 'Tinh Chất Phục Hồi Cấp Ẩm HydraB5 + Hyaluronic Acid 30ml', 'Mỹ phẩm', 'Chứa 5% Panthenol (Vitamin B5), đa phân tử Hyaluronic Acid và chiết xuất rau má Centella không cồn, không hương liệu, chuyên làm dịu da kích ứng, bong tróc sau treatment.', 420000.00, 'assets/products/MP-SERUM01.svg', @ts_cosmetics),
  ('MP-SRM01', 'Sữa Rửa Mặt Tạo Bọt Dịu Nhẹ Amino Ceramide pH 5.5 150ml', 'Mỹ phẩm', 'Hệ làm sạch gốc Axit Amin dịu nhẹ chuẩn pH 5.5 kết hợp 3 loại Ceramide giữ ẩm màng bảo vệ da, không chứa SLS/SLES, không gây khô căng kít sau khi rửa.', 195000.00, 'assets/products/MP-SRM01.svg', @ts_cosmetics),
  ('AN-COM01', 'Cơm Tấm Sườn Nướng Mật Ong Bì Chả Trứng Ốp La', 'Đồ ăn', 'Gạo tấm thơm dẻo, sườn cốt lết ướp mật ong nướng than hoa nguyên miếng 140g, bì thính, chả trứng hấp nhà làm, trứng ốp la lòng đào, kèm canh cải ngọt/canh rong biển đóng hộp chịu nhiệt 2 ngăn.', 65000.00, 'assets/products/AN-COM01.svg', @ts_food),
  ('AN-BUN02', 'Bún Bò Huế Đặc Biệt Bắp Hoa Giò Heo Chả Cua', 'Đồ ăn', 'Nước dùng ninh xương ống bò 12 giờ cùng mắm ruốc Huế và sả tươi, topping gồm bắp bò hoa thái lát, khoanh giò heo, chả cua tươi, tiết luộc; đóng tách riêng túi nước lèo nóng và hộp bún rau sống.', 70000.00, 'assets/products/AN-BUN02.svg', @ts_food),
  ('AN-GA03', 'Combo Gà Rán Giòn Cay Hàn Quốc + Khoai Tây Lắc Phô Mai', 'Đồ ăn', '3 miếng gà tươi chiên bột giòn 2 lửa phủ sốt cay ngọt Gochujang Hàn Quốc, 1 phần khoai tây chiên lắc bột phô mai Cheddar, củ cải muối chua ngọt, hộp giấy có lỗ thoát hơi giữ độ giòn.', 119000.00, 'assets/products/AN-GA03.svg', @ts_food),
  ('AN-TRA04', 'Trà Ô Long Nhài Sữa Kem Phô Mai Trân Châu Hoàng Kim (700ml)', 'Đồ ăn', 'Cốt trà Ô Long ủ lạnh ướp hoa nhài tự nhiên kết hợp sữa tươi thanh trùng, lớp kem phô mai mặn béo đánh bông và trân châu hoàng kim nấu đường mía (cho phép chọn mức đường 30%/50%/70%/100%).', 52000.00, 'assets/products/AN-TRA04.svg', @ts_food);

-- 3. BẢNG batches & analysis_runs (4 đợt phân tích theo 4 ngành hàng)
INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES ('RAG Đợt 1 - Điện thoại thông minh', 'Điện thoại', @ts_phone, 'partial', 'Bộ dữ liệu chuẩn RAG (60% nhãn chuẩn vàng đã xác nhận + 40% pending chờ kiểm thử AI/RAG)');
SET @b_phone = LAST_INSERT_ID();
INSERT INTO analysis_runs (batch_id, mode, provider, model, status, total, ok_count, unclassified_count, error_count, started_at, finished_at) VALUES (@b_phone, 'all_pending', 'rag-golden', 'human-verified-v1', 'completed', 9, 8, 1, 0, DATE_SUB(NOW(), INTERVAL 1 HOUR), NOW());
SET @run_phone = LAST_INSERT_ID();

INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES ('RAG Đợt 2 - Thời trang & Phụ kiện', 'Thời trang', @ts_fashion, 'partial', 'Bộ dữ liệu chuẩn RAG (60% nhãn chuẩn vàng đã xác nhận + 40% pending chờ kiểm thử AI/RAG)');
SET @b_fashion = LAST_INSERT_ID();
INSERT INTO analysis_runs (batch_id, mode, provider, model, status, total, ok_count, unclassified_count, error_count, started_at, finished_at) VALUES (@b_fashion, 'all_pending', 'rag-golden', 'human-verified-v1', 'completed', 8, 7, 1, 0, DATE_SUB(NOW(), INTERVAL 1 HOUR), NOW());
SET @run_fashion = LAST_INSERT_ID();

INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES ('RAG Đợt 3 - Mỹ phẩm & Chăm sóc da', 'Mỹ phẩm', @ts_cosmetics, 'partial', 'Bộ dữ liệu chuẩn RAG (60% nhãn chuẩn vàng đã xác nhận + 40% pending chờ kiểm thử AI/RAG)');
SET @b_cosmetics = LAST_INSERT_ID();
INSERT INTO analysis_runs (batch_id, mode, provider, model, status, total, ok_count, unclassified_count, error_count, started_at, finished_at) VALUES (@b_cosmetics, 'all_pending', 'rag-golden', 'human-verified-v1', 'completed', 9, 9, 0, 0, DATE_SUB(NOW(), INTERVAL 1 HOUR), NOW());
SET @run_cosmetics = LAST_INSERT_ID();

INSERT INTO batches (name, domain, topic_set_id, status, note) VALUES ('RAG Đợt 4 - Ẩm thực & Giao đồ ăn', 'Đồ ăn', @ts_food, 'partial', 'Bộ dữ liệu chuẩn RAG (60% nhãn chuẩn vàng đã xác nhận + 40% pending chờ kiểm thử AI/RAG)');
SET @b_food = LAST_INSERT_ID();
INSERT INTO analysis_runs (batch_id, mode, provider, model, status, total, ok_count, unclassified_count, error_count, started_at, finished_at) VALUES (@b_food, 'all_pending', 'rag-golden', 'human-verified-v1', 'completed', 9, 8, 1, 0, DATE_SUB(NOW(), INTERVAL 1 HOUR), NOW());
SET @run_food = LAST_INSERT_ID();

-- 4. BẢNG reviews, review_meta & review_labels (56 đánh giá rải đều 30 ngày gần nhất)
-- Review #1 [DT-IP15PM] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-IP15PM', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR), 'Máy chạy nhanh mượt mà nhưng pin yếu quá, quay video 4K một lúc khung viền đã ấm lên.', SHA2(CONCAT(TRIM('DT-IP15PM'), '|', LOWER(TRIM(REGEXP_REPLACE('Máy chạy nhanh mượt mà nhưng pin yếu quá, quay video 4K một lúc khung viền đã ấm lên.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR));
SET @rev_1 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_1, 'Trần Quốc Bảo', 3, 'Titan Tự Nhiên - 256GB', '["assets/reviews/rev_phone_battery.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_1, t.id, 'Positive', 'Máy chạy nhanh mượt mà', 0, 22, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Hiệu năng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_1, t.id, 'Negative', 'pin yếu quá', 29, 40, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_1, t.id, 'Negative', 'khung viền đã ấm lên', 64, 84, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Thiết kế & Hoàn thiện' LIMIT 1;

-- Review #2 [DT-IP15PM] (C2_same_topic_both | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-IP15PM', DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR), 'Pin trâu dùng thoải mái cả ngày nhưng củ sạc đi kèm sạc hơi chậm, màn hình hiển thị sắc nét.', SHA2(CONCAT(TRIM('DT-IP15PM'), '|', LOWER(TRIM(REGEXP_REPLACE('Pin trâu dùng thoải mái cả ngày nhưng củ sạc đi kèm sạc hơi chậm, màn hình hiển thị sắc nét.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR));
SET @rev_2 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_2, 'Nguyễn Minh Anh', 4, 'Titan Đen - 256GB', '["assets/reviews/rev_phone_unbox.svg"]', 'Cảm ơn bạn Minh Anh! iPhone 15 Pro Max hỗ trợ sạc nhanh PD tối đa 27W, bạn dùng củ sạc chuẩn USB-C PD chính hãng sẽ rút ngắn thời gian sạc đáng kể nhé.', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_2, t.id, 'Positive', 'Pin trâu dùng thoải mái cả ngày', 0, 31, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_2, t.id, 'Negative', 'sạc hơi chậm', 52, 64, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_2, t.id, 'Positive', 'màn hình hiển thị sắc nét', 66, 91, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Màn hình' LIMIT 1;

-- Review #3 [DT-IP15PM] (C3_teencode_pii | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-IP15PM', DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR), 'máy mượt vãi chưởng ko lag tẹo nào nhma giá hơi chát, shop xuất hóa đơn VAT qua nam.le99@gmail.com hoặc gọi 0912 345 678 giúp mk.', SHA2(CONCAT(TRIM('DT-IP15PM'), '|', LOWER(TRIM(REGEXP_REPLACE('máy mượt vãi chưởng ko lag tẹo nào nhma giá hơi chát, shop xuất hóa đơn VAT qua nam.le99@gmail.com hoặc gọi 0912 345 678 giúp mk.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR));
SET @rev_3 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_3, 'Lê Hoàng Nam', 4, 'Titan Tự Nhiên - 256GB', '[]', 'Dạ kế toán bên shop đã gửi hóa đơn điện tử VAT qua email của anh Nam rồi ạ!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_3, t.id, 'Positive', 'máy mượt vãi chưởng ko lag tẹo nào', 0, 34, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Hiệu năng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_3, t.id, 'Negative', 'giá hơi chát', 40, 52, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Giá cả' LIMIT 1;

-- Review #4 [DT-IP15PM] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, NULL, 'DT-IP15PM', DATE_SUB(DATE_SUB(NOW(), INTERVAL 15 DAY), INTERVAL 12 HOUR), 'Cụm camera zoom 5x chụp đêm cực kỳ sắc nét, khung titan cầm nhẹ tay hơn hẳn đời trước, giao hàng nguyên seal.', SHA2(CONCAT(TRIM('DT-IP15PM'), '|', LOWER(TRIM(REGEXP_REPLACE('Cụm camera zoom 5x chụp đêm cực kỳ sắc nét, khung titan cầm nhẹ tay hơn hẳn đời trước, giao hàng nguyên seal.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 15 DAY), INTERVAL 12 HOUR));
SET @rev_4 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_4, 'Phạm Thu Hà', 5, 'Titan Trắng - 256GB', '["assets/reviews/rev_phone_unbox.svg"]', NULL, NULL, 'Resolved');

-- Review #5 [DT-S24U] (C4_severe_defect | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-S24U', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 9 HOUR), 'Mới dùng 3 ngày đã sập nguồn liên tục, thân máy nóng ran cực kỳ nguy hiểm, yêu cầu đổi máy mới ngay!', SHA2(CONCAT(TRIM('DT-S24U'), '|', LOWER(TRIM(REGEXP_REPLACE('Mới dùng 3 ngày đã sập nguồn liên tục, thân máy nóng ran cực kỳ nguy hiểm, yêu cầu đổi máy mới ngay!', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 9 HOUR));
SET @rev_5 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_5, 'Đặng Văn Hùng', 1, 'Xám Titan - 12GB/256GB', '["assets/reviews/rev_phone_battery.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_5, t.id, 'Negative', 'Mới dùng 3 ngày đã sập nguồn liên tục', 0, 37, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_5, t.id, 'Negative', 'thân máy nóng ran cực kỳ nguy hiểm', 39, 73, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Hiệu năng' LIMIT 1;

-- Review #6 [DT-S24U] (C4_true_neutral | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-S24U', DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR), 'Camera chụp bình thường, pin dùng tạm ổn cho nhu cầu nghe gọi cơ bản hằng ngày.', SHA2(CONCAT(TRIM('DT-S24U'), '|', LOWER(TRIM(REGEXP_REPLACE('Camera chụp bình thường, pin dùng tạm ổn cho nhu cầu nghe gọi cơ bản hằng ngày.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR));
SET @rev_6 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_6, 'Vũ Thanh Tùng', 3, 'Đen Titan - 12GB/256GB', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_6, t.id, 'Neutral', 'Camera chụp bình thường', 0, 23, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Camera' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_6, t.id, 'Neutral', 'pin dùng tạm ổn', 25, 40, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;

-- Review #7 [DT-S24U] (C3_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, NULL, 'DT-S24U', DATE_SUB(DATE_SUB(NOW(), INTERVAL 18 DAY), INTERVAL 3 HOUR), 'màn hình chống chói đỉnh chóp ra nắng nhìn rõ mồn một nhma máy hơi to cầm lâu mỏi tay phết.', SHA2(CONCAT(TRIM('DT-S24U'), '|', LOWER(TRIM(REGEXP_REPLACE('màn hình chống chói đỉnh chóp ra nắng nhìn rõ mồn một nhma máy hơi to cầm lâu mỏi tay phết.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 18 DAY), INTERVAL 3 HOUR));
SET @rev_7 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_7, 'Hoàng Gia Bách', 4, 'Tím Titan - 12GB/256GB', '[]', NULL, NULL, 'Pending');

-- Review #8 [DT-XM14T] (C5_sarcasm | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-XM14T', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 12 HOUR), 'Pin trâu thật đấy, sạc đầy 100% mà mới lướt web đúng 2 tiếng đã báo pin yếu đỏ lòm.', SHA2(CONCAT(TRIM('DT-XM14T'), '|', LOWER(TRIM(REGEXP_REPLACE('Pin trâu thật đấy, sạc đầy 100% mà mới lướt web đúng 2 tiếng đã báo pin yếu đỏ lòm.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 12 HOUR));
SET @rev_8 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_8, 'Bùi Quang Huy', 2, 'Đen Titan - 12GB/512GB', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_8, t.id, 'Negative', 'sạc đầy 100% mà mới lướt web đúng 2 tiếng đã báo pin yếu đỏ lòm', 19, 82, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;

-- Review #9 [DT-XM14T] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-XM14T', DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR), 'Sạc nhanh 120W cắm 20 phút đã đầy pin, màu ảnh Leica chụp chân dung rất nghệ, mức giá quá hời.', SHA2(CONCAT(TRIM('DT-XM14T'), '|', LOWER(TRIM(REGEXP_REPLACE('Sạc nhanh 120W cắm 20 phút đã đầy pin, màu ảnh Leica chụp chân dung rất nghệ, mức giá quá hời.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR));
SET @rev_9 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_9, 'Ngô Bảo Châu', 5, 'Xanh Titan - 12GB/512GB', '["assets/reviews/rev_phone_unbox.svg"]', 'Cảm ơn bạn Bảo Châu đã tin tưởng lựa chọn dòng Xiaomi 14T Pro ống kính Leica tại shop!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_9, t.id, 'Positive', 'Sạc nhanh 120W cắm 20 phút đã đầy pin', 0, 37, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Pin & Sạc' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_9, t.id, 'Positive', 'màu ảnh Leica chụp chân dung rất nghệ', 39, 76, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Camera' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_9, t.id, 'Positive', 'mức giá quá hời', 78, 93, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Giá cả' LIMIT 1;

-- Review #10 [DT-XM14T] (C5_pending_sarcasm | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, NULL, 'DT-XM14T', DATE_SUB(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 6 HOUR), 'Đóng gói kỹ lưỡng ghê cơ nên hộp điện thoại về tay móp bẹp nguyên một góc, may chưa vỡ màn hình.', SHA2(CONCAT(TRIM('DT-XM14T'), '|', LOWER(TRIM(REGEXP_REPLACE('Đóng gói kỹ lưỡng ghê cơ nên hộp điện thoại về tay móp bẹp nguyên một góc, may chưa vỡ màn hình.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 6 HOUR));
SET @rev_10 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_10, 'Đinh Tuấn Kiệt', 2, 'Đen Titan - 12GB/512GB', '["assets/reviews/rev_box_dented.svg"]', NULL, NULL, 'Pending');

-- Review #11 [DT-RN13] (C6_noise_unclassified | unclassified)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-RN13', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR), 'Đã nhận được kiện hàng chiều hôm qua, đang đi công tác xa nên chưa mở hộp kiểm tra máy.', SHA2(CONCAT(TRIM('DT-RN13'), '|', LOWER(TRIM(REGEXP_REPLACE('Đã nhận được kiện hàng chiều hôm qua, đang đi công tác xa nên chưa mở hộp kiểm tra máy.', '[[:space:]]+', ' ')))), 256), 'manual', 'unclassified', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR));
SET @rev_11 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_11, 'Trương Mỹ Linh', 4, 'Xanh Bạc Hà - 8GB/256GB', '[]', NULL, NULL, 'Resolved');

-- Review #12 [DT-RN13] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, @run_phone, 'DT-RN13', DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR), 'Màn hình AMOLED viền mỏng đẹp trong tầm giá rẻ nhưng chiến game nặng vẫn hơi giật lag.', SHA2(CONCAT(TRIM('DT-RN13'), '|', LOWER(TRIM(REGEXP_REPLACE('Màn hình AMOLED viền mỏng đẹp trong tầm giá rẻ nhưng chiến game nặng vẫn hơi giật lag.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR));
SET @rev_12 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_12, 'Phan Văn Khải', 3, 'Đen Bán Dạ - 8GB/256GB', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_12, t.id, 'Positive', 'Màn hình AMOLED viền mỏng đẹp', 0, 29, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Màn hình' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_12, t.id, 'Positive', 'trong tầm giá rẻ', 30, 46, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Giá cả' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_12, t.id, 'Negative', 'chiến game nặng vẫn hơi giật lag', 53, 85, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_phone AND t.name = 'Hiệu năng' LIMIT 1;

-- Review #13 [DT-RN13] (C2_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, NULL, 'DT-RN13', DATE_SUB(DATE_SUB(NOW(), INTERVAL 24 DAY), INTERVAL 9 HOUR), 'Loa ngoài âm lượng to rõ nhưng mở mức tối đa hơi rè nhẹ, bộ nhớ 256GB lưu ảnh thoải mái.', SHA2(CONCAT(TRIM('DT-RN13'), '|', LOWER(TRIM(REGEXP_REPLACE('Loa ngoài âm lượng to rõ nhưng mở mức tối đa hơi rè nhẹ, bộ nhớ 256GB lưu ảnh thoải mái.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 24 DAY), INTERVAL 9 HOUR));
SET @rev_13 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_13, 'Lý Thanh Thảo', 3, 'Tím Cực Quang - 8GB/256GB', '[]', NULL, NULL, 'Pending');

-- Review #14 [DT-RN13] (C6_pending_noise | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_phone, NULL, 'DT-RN13', DATE_SUB(DATE_SUB(NOW(), INTERVAL 28 DAY), INTERVAL 6 HOUR), 'Mua làm quà sinh nhật tặng em trai tuần tới nên chưa bóc tem kích hoạt.', SHA2(CONCAT(TRIM('DT-RN13'), '|', LOWER(TRIM(REGEXP_REPLACE('Mua làm quà sinh nhật tặng em trai tuần tới nên chưa bóc tem kích hoạt.', '[[:space:]]+', ' ')))), 256), 'manual', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 28 DAY), INTERVAL 6 HOUR));
SET @rev_14 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_14, 'Đỗ Minh Quân', 5, 'Đen Bán Dạ - 8GB/256GB', '[]', NULL, NULL, 'Resolved');

-- Review #15 [TT-POLO01] (C3_teencode_pii | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-POLO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 3 HOUR), 'áo lên forrm đẹp đỉnh chóp nhma shippp hơi lâu mất 5 ngày, cần đổi thêm 1 chiếc màu trắng gọi 0987.654.321 nhé shop.', SHA2(CONCAT(TRIM('TT-POLO01'), '|', LOWER(TRIM(REGEXP_REPLACE('áo lên forrm đẹp đỉnh chóp nhma shippp hơi lâu mất 5 ngày, cần đổi thêm 1 chiếc màu trắng gọi 0987.654.321 nhé shop.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 3 HOUR));
SET @rev_15 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_15, 'Nguyễn Tuấn Anh', 4, 'Xanh Navy - Size L', '["assets/reviews/rev_fashion_fit.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_15, t.id, 'Positive', 'áo lên forrm đẹp đỉnh chóp', 0, 26, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Form dáng & Kích cỡ' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_15, t.id, 'Negative', 'shippp hơi lâu mất 5 ngày', 32, 57, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Đóng gói & Giao hàng' LIMIT 1;

-- Review #16 [TT-POLO01] (C2_same_topic_both | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-POLO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR), 'Chất vải dày dặn đứng dáng ko bị xù lông nhưng mặc buổi trưa nắng vẫn hơi bí nóng.', SHA2(CONCAT(TRIM('TT-POLO01'), '|', LOWER(TRIM(REGEXP_REPLACE('Chất vải dày dặn đứng dáng ko bị xù lông nhưng mặc buổi trưa nắng vẫn hơi bí nóng.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR));
SET @rev_16 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_16, 'Phạm Quốc Cường', 3, 'Đen Tuyền - Size XL', '[]', 'Cảm ơn anh Cường đã góp ý! Dòng Pique dệt dày để giữ đứng cổ áo, nếu anh thích siêu mát có thể tham khảo thêm dòng AirCool mỏng nhẹ của shop ạ.', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_16, t.id, 'Positive', 'Chất vải dày dặn đứng dáng ko bị xù lông', 0, 40, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Chất liệu vải' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_16, t.id, 'Negative', 'mặc buổi trưa nắng vẫn hơi bí nóng', 47, 81, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Chất liệu vải' LIMIT 1;

-- Review #17 [TT-POLO01] (C4_true_neutral | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-POLO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR), 'Màu áo bên ngoài bình thường, đường may tạm ổn đúng với tầm giá tiền phổ thông.', SHA2(CONCAT(TRIM('TT-POLO01'), '|', LOWER(TRIM(REGEXP_REPLACE('Màu áo bên ngoài bình thường, đường may tạm ổn đúng với tầm giá tiền phổ thông.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR));
SET @rev_17 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_17, 'Lê Văn Thành', 3, 'Xám Chì - Size M', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_17, t.id, 'Neutral', 'Màu áo bên ngoài bình thường', 0, 28, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Màu sắc & Họa tiết' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_17, t.id, 'Neutral', 'đường may tạm ổn', 30, 46, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Đường may & Hoàn thiện' LIMIT 1;

-- Review #18 [TT-POLO01] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-POLO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 23 DAY), INTERVAL 6 HOUR), 'Form áo mặc vừa người nhưng cổ áo giặt máy mới lần đầu đã hơi dão và còn nhiều chỉ thừa ở lai áo.', SHA2(CONCAT(TRIM('TT-POLO01'), '|', LOWER(TRIM(REGEXP_REPLACE('Form áo mặc vừa người nhưng cổ áo giặt máy mới lần đầu đã hơi dão và còn nhiều chỉ thừa ở lai áo.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 23 DAY), INTERVAL 6 HOUR));
SET @rev_18 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_18, 'Hoàng Minh Đức', 2, 'Trắng Kem - Size L', '[]', NULL, NULL, 'Pending');

-- Review #19 [TT-BALO01] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-BALO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR), 'Mẫu mã tuy đa dạng sang trọng nhưng chất lượng chưa xứng đáng với giá tiền, đi mưa kháng nước ko được và khóa kéo hơi rít.', SHA2(CONCAT(TRIM('TT-BALO01'), '|', LOWER(TRIM(REGEXP_REPLACE('Mẫu mã tuy đa dạng sang trọng nhưng chất lượng chưa xứng đáng với giá tiền, đi mưa kháng nước ko được và khóa kéo hơi rít.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR));
SET @rev_19 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_19, 'Võ Thành Đạt', 2, 'Đen Midnight - 40L', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_19, t.id, 'Positive', 'Mẫu mã tuy đa dạng sang trọng', 0, 29, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Màu sắc & Họa tiết' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_19, t.id, 'Negative', 'chất lượng chưa xứng đáng với giá tiền', 36, 74, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Giá cả' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_19, t.id, 'Negative', 'đi mưa kháng nước ko được', 76, 101, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Độ bền & Chống nước' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_19, t.id, 'Negative', 'khóa kéo hơi rít', 105, 121, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Đường may & Hoàn thiện' LIMIT 1;

-- Review #20 [TT-BALO01] (C1_positive | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-BALO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), 'Ngăn chống sốc dày dặn đựng vừa khít laptop 16 inch, quai đeo êm vai không bị đau lưng khi mang nặng.', SHA2(CONCAT(TRIM('TT-BALO01'), '|', LOWER(TRIM(REGEXP_REPLACE('Ngăn chống sốc dày dặn đựng vừa khít laptop 16 inch, quai đeo êm vai không bị đau lưng khi mang nặng.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR));
SET @rev_20 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_20, 'Trần Khánh Vy', 5, 'Xám Khói - 40L', '["assets/reviews/rev_fashion_fit.svg"]', 'Cảm ơn bạn Khánh Vy! Chúc bạn có nhiều chuyến đi tuyệt vời cùng balo UrbanPeak 40L nhé!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_20, t.id, 'Positive', 'Ngăn chống sốc dày dặn', 0, 22, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Độ bền & Chống nước' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_20, t.id, 'Positive', 'quai đeo êm vai không bị đau lưng khi mang nặng', 53, 100, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Cảm giác mặc / Đeo' LIMIT 1;

-- Review #21 [TT-BALO01] (C3_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-BALO01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 19 DAY), INTERVAL 9 HOUR), 'balo rộng mênh mông đựng đồ đi phượt 4 ngày vô tư nhma mùi vải mới hơi hắc cần phơi gió 1 hôm.', SHA2(CONCAT(TRIM('TT-BALO01'), '|', LOWER(TRIM(REGEXP_REPLACE('balo rộng mênh mông đựng đồ đi phượt 4 ngày vô tư nhma mùi vải mới hơi hắc cần phơi gió 1 hôm.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 19 DAY), INTERVAL 9 HOUR));
SET @rev_21 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_21, 'Đặng Quốc Việt', 4, 'Đen Midnight - 40L', '[]', NULL, NULL, 'Pending');

-- Review #22 [TT-GIAY01] (C5_sarcasm | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-GIAY01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR), 'Shop đóng gói cẩn thận quá cơ nên hộp giày móp nát nguyên bốn góc, form giày lại chật cứng đau hết đầu ngón chân.', SHA2(CONCAT(TRIM('TT-GIAY01'), '|', LOWER(TRIM(REGEXP_REPLACE('Shop đóng gói cẩn thận quá cơ nên hộp giày móp nát nguyên bốn góc, form giày lại chật cứng đau hết đầu ngón chân.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR));
SET @rev_22 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_22, 'Mai Xuân Trường', 2, 'Cam Đen - Size 42', '["assets/reviews/rev_box_dented.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_22, t.id, 'Negative', 'hộp giày móp nát nguyên bốn góc', 34, 65, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Đóng gói & Giao hàng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_22, t.id, 'Negative', 'form giày lại chật cứng', 67, 90, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Form dáng & Kích cỡ' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_22, t.id, 'Negative', 'đau hết đầu ngón chân', 91, 112, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Cảm giác mặc / Đeo' LIMIT 1;

-- Review #23 [TT-GIAY01] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-GIAY01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR), 'Đế Phylon chạy bộ cực êm và nhẹ chân, shop tư vấn tăng 1 size cho chân bè nên mang vừa in.', SHA2(CONCAT(TRIM('TT-GIAY01'), '|', LOWER(TRIM(REGEXP_REPLACE('Đế Phylon chạy bộ cực êm và nhẹ chân, shop tư vấn tăng 1 size cho chân bè nên mang vừa in.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR));
SET @rev_23 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_23, 'Lương Thế Vinh', 5, 'Trắng Xám - Size 41', '["assets/reviews/rev_fashion_fit.svg"]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_23, t.id, 'Positive', 'Đế Phylon chạy bộ cực êm và nhẹ chân', 0, 36, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Cảm giác mặc / Đeo' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_23, t.id, 'Positive', 'shop tư vấn tăng 1 size cho chân bè', 38, 73, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Đóng gói & Giao hàng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_23, t.id, 'Positive', 'mang vừa in', 78, 89, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_fashion AND t.name = 'Form dáng & Kích cỡ' LIMIT 1;

-- Review #24 [TT-GIAY01] (C4_pending_defect | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-GIAY01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 25 DAY), INTERVAL 12 HOUR), 'Mới mang chạy nhẹ 2 buổi mà keo viền mũi giày đã bong hở miệng, chất lượng gia công quá tệ.', SHA2(CONCAT(TRIM('TT-GIAY01'), '|', LOWER(TRIM(REGEXP_REPLACE('Mới mang chạy nhẹ 2 buổi mà keo viền mũi giày đã bong hở miệng, chất lượng gia công quá tệ.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 25 DAY), INTERVAL 12 HOUR));
SET @rev_24 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_24, 'Hồ Ngọc Minh', 1, 'Đen Trắng - Size 40', '[]', NULL, NULL, 'Pending');

-- Review #25 [TT-GIAY01] (C3_pending_pii | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-GIAY01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 29 DAY), INTERVAL 9 HOUR), 'giày êm chân nhma giao nhầm size 38 hơi rộng rùi shop ơi, nhắn zalo 0933-888-999 hỗ trợ đổi size giúp e.', SHA2(CONCAT(TRIM('TT-GIAY01'), '|', LOWER(TRIM(REGEXP_REPLACE('giày êm chân nhma giao nhầm size 38 hơi rộng rùi shop ơi, nhắn zalo 0933-888-999 hỗ trợ đổi size giúp e.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 29 DAY), INTERVAL 9 HOUR));
SET @rev_25 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_25, 'Châu Gia Hân', 3, 'Trắng Hồng - Size 37', '[]', NULL, NULL, 'Pending');

-- Review #26 [TT-KHOAC01] (C6_noise_unclassified | unclassified)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, @run_fashion, 'TT-KHOAC01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 6 HOUR), 'Hôm nay ngoài trời mưa to gió lớn quá, cảm ơn anh shipper nhiệt tình giao hàng tận cửa.', SHA2(CONCAT(TRIM('TT-KHOAC01'), '|', LOWER(TRIM(REGEXP_REPLACE('Hôm nay ngoài trời mưa to gió lớn quá, cảm ơn anh shipper nhiệt tình giao hàng tận cửa.', '[[:space:]]+', ' ')))), 256), 'manual', 'unclassified', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 6 HOUR));
SET @rev_26 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_26, 'Bùi Thị Lan', 5, 'Xanh Dương - Size M', '[]', NULL, NULL, 'Resolved');

-- Review #27 [TT-KHOAC01] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-KHOAC01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 3 HOUR), 'Vải dù cản gió tốt và đi nắng không bị rát tay, khóa kéo mượt mà, săn sale giá rất hời.', SHA2(CONCAT(TRIM('TT-KHOAC01'), '|', LOWER(TRIM(REGEXP_REPLACE('Vải dù cản gió tốt và đi nắng không bị rát tay, khóa kéo mượt mà, săn sale giá rất hời.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 3 HOUR));
SET @rev_27 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_27, 'Nguyễn Hải Đăng', 5, 'Đen Than - Size XL', '[]', NULL, NULL, 'Resolved');

-- Review #28 [TT-KHOAC01] (C2_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_fashion, NULL, 'TT-KHOAC01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 27 DAY), INTERVAL 12 HOUR), 'Màu be lên hình tươi tắn sang xịn nhưng chất màu sáng này bám bẩn cực nhanh khó giặt sạch.', SHA2(CONCAT(TRIM('TT-KHOAC01'), '|', LOWER(TRIM(REGEXP_REPLACE('Màu be lên hình tươi tắn sang xịn nhưng chất màu sáng này bám bẩn cực nhanh khó giặt sạch.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 27 DAY), INTERVAL 12 HOUR));
SET @rev_28 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_28, 'Trịnh Thu Trang', 3, 'Be Sáng - Size M', '[]', NULL, NULL, 'Pending');

-- Review #29 [MP-SON01] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SON01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR), 'Màu son đỏ đất chuẩn đẹp tôn da nhưng độ bám màu kém, mới ăn nhẹ một bữa là trôi sạch.', SHA2(CONCAT(TRIM('MP-SON01'), '|', LOWER(TRIM(REGEXP_REPLACE('Màu son đỏ đất chuẩn đẹp tôn da nhưng độ bám màu kém, mới ăn nhẹ một bữa là trôi sạch.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR));
SET @rev_29 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_29, 'Đỗ Khánh Linh', 3, '03 Đỏ Đất - 4.2g', '["assets/reviews/rev_cosmetic_swatch.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_29, t.id, 'Positive', 'Màu son đỏ đất chuẩn đẹp tôn da', 0, 31, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Màu sắc & Tông da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_29, t.id, 'Negative', 'độ bám màu kém, mới ăn nhẹ một bữa là trôi sạch', 38, 85, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Độ bám & Kiềm dầu' LIMIT 1;

-- Review #30 [MP-SON01] (C2_same_topic_both | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SON01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR), 'Chất son lúc mới thoa mềm mịn như nhung nhưng để tầm 4 tiếng bắt đầu hơi khô viền môi, mùi vani thơm nhẹ.', SHA2(CONCAT(TRIM('MP-SON01'), '|', LOWER(TRIM(REGEXP_REPLACE('Chất son lúc mới thoa mềm mịn như nhung nhưng để tầm 4 tiếng bắt đầu hơi khô viền môi, mùi vani thơm nhẹ.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR));
SET @rev_30 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_30, 'Nguyễn Ngọc Trâm', 4, '05 Cam Cháy - 4.2g', '["assets/reviews/rev_cosmetic_swatch.svg"]', 'Cảm ơn bạn Ngọc Trâm! Bạn nhớ thoa một lớp son dưỡng mỏng và bặm nhẹ khăn giấy trước khi đánh dòng Velvet để môi mọng suốt cả ngày nhé!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_30, t.id, 'Positive', 'Chất son lúc mới thoa mềm mịn như nhung', 0, 39, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Kết cấu & Cảm giác trên da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_30, t.id, 'Negative', 'để tầm 4 tiếng bắt đầu hơi khô viền môi', 46, 85, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Kết cấu & Cảm giác trên da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_30, t.id, 'Positive', 'mùi vani thơm nhẹ', 87, 104, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 4 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Mùi hương' LIMIT 1;

-- Review #31 [MP-SON01] (C5_sarcasm | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SON01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 3 HOUR), 'Quảng cáo son lì lâu trôi ghê, mới uống đúng một ngụm nước lọc đã dính hết lên thành cốc chẳng còn tí màu nào.', SHA2(CONCAT(TRIM('MP-SON01'), '|', LOWER(TRIM(REGEXP_REPLACE('Quảng cáo son lì lâu trôi ghê, mới uống đúng một ngụm nước lọc đã dính hết lên thành cốc chẳng còn tí màu nào.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 3 HOUR));
SET @rev_31 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_31, 'Lê Phương Thảo', 2, '01 Hồng Đào - 4.2g', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_31, t.id, 'Negative', 'mới uống đúng một ngụm nước lọc đã dính hết lên thành cốc chẳng còn tí màu nào', 31, 109, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 11 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Độ bám & Kiềm dầu' LIMIT 1;

-- Review #32 [MP-SON01] (C4_severe_defect | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SON01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 12 HOUR), 'Mở hộp ra đầu cọ son bị gãy gập rò rỉ lem nhem khắp vỏ, thoa thử lên môi còn bị ngứa rát sưng đỏ!', SHA2(CONCAT(TRIM('MP-SON01'), '|', LOWER(TRIM(REGEXP_REPLACE('Mở hộp ra đầu cọ son bị gãy gập rò rỉ lem nhem khắp vỏ, thoa thử lên môi còn bị ngứa rát sưng đỏ!', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 12 HOUR));
SET @rev_32 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_32, 'Vũ Bảo Ngọc', 1, '02 Đỏ Thuần - 4.2g', '["assets/reviews/rev_cosmetic_broken.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_32, t.id, 'Negative', 'đầu cọ son bị gãy gập rò rỉ lem nhem khắp vỏ', 10, 54, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Bao bì & Thiết kế' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_32, t.id, 'Negative', 'thoa thử lên môi còn bị ngứa rát sưng đỏ', 56, 96, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Độ lành tính & Kích ứng' LIMIT 1;

-- Review #33 [MP-KCN01] (C3_teencode_pii | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-KCN01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR), 'kcn thấm nhanh ráo mịn ko bị vón cục đâu nhma mùi cồn hơi nồng xíu, cần tư vấn thêm gửi mail baohan.skincare@outlook.com nha.', SHA2(CONCAT(TRIM('MP-KCN01'), '|', LOWER(TRIM(REGEXP_REPLACE('kcn thấm nhanh ráo mịn ko bị vón cục đâu nhma mùi cồn hơi nồng xíu, cần tư vấn thêm gửi mail baohan.skincare@outlook.com nha.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR));
SET @rev_33 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_33, 'Trần Bảo Hân', 4, 'Tuýp 50ml - Da dầu', '[]', 'Chào bạn Bảo Hân, chuyên viên da liễu của shop đã gửi routine kết hợp dưỡng ẩm qua email cho bạn rồi ạ!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_33, t.id, 'Positive', 'kcn thấm nhanh ráo mịn ko bị vón cục đâu', 0, 40, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Kết cấu & Cảm giác trên da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_33, t.id, 'Negative', 'mùi cồn hơi nồng xíu', 46, 66, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Mùi hương' LIMIT 1;

-- Review #34 [MP-KCN01] (C1_positive | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-KCN01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR), 'Kiềm dầu đỉnh thật sự suốt 6 tiếng không bóng nhờn, nâng tông nhẹ nhàng tự nhiên, tem phụ chính hãng rõ ràng.', SHA2(CONCAT(TRIM('MP-KCN01'), '|', LOWER(TRIM(REGEXP_REPLACE('Kiềm dầu đỉnh thật sự suốt 6 tiếng không bóng nhờn, nâng tông nhẹ nhàng tự nhiên, tem phụ chính hãng rõ ràng.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR));
SET @rev_34 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_34, 'Phan Thanh Tâm', 5, 'Tuýp 50ml - Da dầu', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_34, t.id, 'Positive', 'Kiềm dầu đỉnh thật sự suốt 6 tiếng không bóng nhờn', 0, 50, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Độ bám & Kiềm dầu' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_34, t.id, 'Positive', 'nâng tông nhẹ nhàng tự nhiên', 52, 80, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Màu sắc & Tông da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_34, t.id, 'Positive', 'tem phụ chính hãng rõ ràng', 82, 108, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 9 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Giao hàng & Chính hãng' LIMIT 1;

-- Review #35 [MP-KCN01] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, NULL, 'MP-KCN01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 17 DAY), INTERVAL 3 HOUR), 'Khả năng chống nắng ổn nhưng nâng tông hơi trắng bệch trên nền da ngăm và dùng cuối ngày bị lên mụn ẩn.', SHA2(CONCAT(TRIM('MP-KCN01'), '|', LOWER(TRIM(REGEXP_REPLACE('Khả năng chống nắng ổn nhưng nâng tông hơi trắng bệch trên nền da ngăm và dùng cuối ngày bị lên mụn ẩn.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 17 DAY), INTERVAL 3 HOUR));
SET @rev_35 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_35, 'Hoàng Yến Nhi', 2, 'Tuýp 50ml - Da dầu', '[]', NULL, NULL, 'Pending');

-- Review #36 [MP-SERUM01] (C1_positive | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SERUM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR), 'Serum B5 lành tính không mùi không cồn, bôi lên vùng da bong tróc sau peel làm dịu tức thì, cấp ẩm rất tốt.', SHA2(CONCAT(TRIM('MP-SERUM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Serum B5 lành tính không mùi không cồn, bôi lên vùng da bong tróc sau peel làm dịu tức thì, cấp ẩm rất tốt.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR));
SET @rev_36 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_36, 'Đặng Thùy Dương', 5, 'Chai thủy tinh 30ml', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_36, t.id, 'Positive', 'Serum B5 lành tính', 0, 18, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Độ lành tính & Kích ứng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_36, t.id, 'Positive', 'không mùi', 19, 28, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Mùi hương' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_36, t.id, 'Positive', 'làm dịu tức thì, cấp ẩm rất tốt', 75, 106, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Hiệu quả dưỡng & Công dụng' LIMIT 1;

-- Review #37 [MP-SERUM01] (C4_true_neutral | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SERUM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 9 HOUR), 'Kết cấu serum thấm ở mức bình thường, hiệu quả phục hồi tạm ổn chứ chưa thấy khác biệt rõ rệt.', SHA2(CONCAT(TRIM('MP-SERUM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Kết cấu serum thấm ở mức bình thường, hiệu quả phục hồi tạm ổn chứ chưa thấy khác biệt rõ rệt.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 9 HOUR));
SET @rev_37 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_37, 'Lý Mỹ Duyên', 3, 'Chai thủy tinh 30ml', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_37, t.id, 'Neutral', 'Kết cấu serum thấm ở mức bình thường', 0, 36, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Kết cấu & Cảm giác trên da' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_37, t.id, 'Neutral', 'hiệu quả phục hồi tạm ổn', 38, 62, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Hiệu quả dưỡng & Công dụng' LIMIT 1;

-- Review #38 [MP-SERUM01] (C3_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, NULL, 'MP-SERUM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 22 DAY), INTERVAL 6 HOUR), 'dưỡng ẩm êm da phết nhma bôi buổi sáng hơi bết dính nhẹ với giá 420k cho lọ 30ml hơi chát.', SHA2(CONCAT(TRIM('MP-SERUM01'), '|', LOWER(TRIM(REGEXP_REPLACE('dưỡng ẩm êm da phết nhma bôi buổi sáng hơi bết dính nhẹ với giá 420k cho lọ 30ml hơi chát.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 22 DAY), INTERVAL 6 HOUR));
SET @rev_38 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_38, 'Ngô Thanh Vân', 3, 'Chai thủy tinh 30ml', '[]', NULL, NULL, 'Pending');

-- Review #39 [MP-SRM01] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, @run_cosmetics, 'MP-SRM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR), 'Rửa mặt sạch dịu nhẹ không hề bị khô căng da, giá rẻ học sinh nhưng vòi nhấn tạo bọt hơi cứng tay.', SHA2(CONCAT(TRIM('MP-SRM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Rửa mặt sạch dịu nhẹ không hề bị khô căng da, giá rẻ học sinh nhưng vòi nhấn tạo bọt hơi cứng tay.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR));
SET @rev_39 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_39, 'Bùi Ngọc Ánh', 4, 'Chai tạo bọt 150ml', '[]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_39, t.id, 'Positive', 'Rửa mặt sạch dịu nhẹ không hề bị khô căng da', 0, 44, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Hiệu quả dưỡng & Công dụng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_39, t.id, 'Positive', 'giá rẻ học sinh', 46, 61, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Giá cả' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_39, t.id, 'Negative', 'vòi nhấn tạo bọt hơi cứng tay', 68, 97, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_cosmetics AND t.name = 'Bao bì & Thiết kế' LIMIT 1;

-- Review #40 [MP-SRM01] (C5_pending_sarcasm | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, NULL, 'MP-SRM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 15 DAY), INTERVAL 12 HOUR), 'Bọc chống sốc kỹ ghê nên chai sữa rửa mặt chảy tràn ướt nhẹp nửa hộp giấy bên ngoài luôn.', SHA2(CONCAT(TRIM('MP-SRM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Bọc chống sốc kỹ ghê nên chai sữa rửa mặt chảy tràn ướt nhẹp nửa hộp giấy bên ngoài luôn.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 15 DAY), INTERVAL 12 HOUR));
SET @rev_40 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_40, 'Trương Quỳnh Anh', 2, 'Chai tạo bọt 150ml', '["assets/reviews/rev_cosmetic_broken.svg"]', NULL, NULL, 'Pending');

-- Review #41 [MP-SRM01] (C6_pending_noise | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, NULL, 'MP-SRM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 25 DAY), INTERVAL 9 HOUR), 'Đặt mua giùm chị đồng nghiệp cùng phòng nên chưa dùng thử để nhận xét được.', SHA2(CONCAT(TRIM('MP-SRM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Đặt mua giùm chị đồng nghiệp cùng phòng nên chưa dùng thử để nhận xét được.', '[[:space:]]+', ' ')))), 256), 'manual', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 25 DAY), INTERVAL 9 HOUR));
SET @rev_41 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_41, 'Đoàn Minh Tuyết', 5, 'Chai tạo bọt 150ml', '[]', NULL, NULL, 'Resolved');

-- Review #42 [MP-SRM01] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_cosmetics, NULL, 'MP-SRM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 29 DAY), INTERVAL 6 HOUR), 'Bọt mịn như mây rửa xong da mềm ẩm mướt, hạn sử dụng còn xa tít tới năm 2029, giao hàng siêu tốc.', SHA2(CONCAT(TRIM('MP-SRM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Bọt mịn như mây rửa xong da mềm ẩm mướt, hạn sử dụng còn xa tít tới năm 2029, giao hàng siêu tốc.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 29 DAY), INTERVAL 6 HOUR));
SET @rev_42 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_42, 'Mai Phương Thúy', 5, 'Chai tạo bọt 150ml', '[]', NULL, NULL, 'Resolved');

-- Review #43 [AN-COM01] (C2_same_topic_both | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-COM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR), 'Miếng sườn nướng vị đậm đà thơm mật ong nhưng phần mỡ bì ăn hơi ghê ngấy, hộp cơm đóng gói sạch sẽ.', SHA2(CONCAT(TRIM('AN-COM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Miếng sườn nướng vị đậm đà thơm mật ong nhưng phần mỡ bì ăn hơi ghê ngấy, hộp cơm đóng gói sạch sẽ.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR));
SET @rev_43 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_43, 'Nguyễn Hoàng Long', 3, 'Phần Đặc Biệt + Trứng Ốp', '["assets/reviews/rev_food_portion.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_43, t.id, 'Positive', 'Miếng sườn nướng vị đậm đà thơm mật ong', 0, 39, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_43, t.id, 'Negative', 'phần mỡ bì ăn hơi ghê ngấy', 46, 72, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_43, t.id, 'Positive', 'hộp cơm đóng gói sạch sẽ', 74, 98, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 0 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Đóng gói & Dụng cụ' LIMIT 1;

-- Review #44 [AN-COM01] (C4_severe_defect | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-COM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 12 HOUR), 'Đồ ăn giao tới có mùi thum thủm chua loét, hộp canh rau bị ôi thiu sủi bọt không thể chấp nhận được!', SHA2(CONCAT(TRIM('AN-COM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Đồ ăn giao tới có mùi thum thủm chua loét, hộp canh rau bị ôi thiu sủi bọt không thể chấp nhận được!', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 12 HOUR));
SET @rev_44 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_44, 'Trần Đức Thịnh', 1, 'Cơm Sườn Bì Chả', '["assets/reviews/rev_food_spilled.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_44, t.id, 'Negative', 'Đồ ăn giao tới có mùi thum thủm chua loét, hộp canh rau bị ôi thiu sủi bọt', 0, 74, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 1 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Vệ sinh & Độ tươi' LIMIT 1;

-- Review #45 [AN-COM01] (C1_positive | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-COM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR), 'Khẩu phần cơm đầy đặn ăn no căng bụng, cơm tấm nóng hổi dẻo thơm, quán đọc kỹ ghi chú không bỏ hành.', SHA2(CONCAT(TRIM('AN-COM01'), '|', LOWER(TRIM(REGEXP_REPLACE('Khẩu phần cơm đầy đặn ăn no căng bụng, cơm tấm nóng hổi dẻo thơm, quán đọc kỹ ghi chú không bỏ hành.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR));
SET @rev_45 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_45, 'Lê Minh Khôi', 5, 'Phần Đặc Biệt + Trứng Ốp', '["assets/reviews/rev_food_portion.svg"]', 'Cảm ơn anh Minh Khôi đã ủng hộ bếp! Rất vui vì bữa trưa nóng hổi hợp khẩu vị của anh ạ!', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_45, t.id, 'Positive', 'Khẩu phần cơm đầy đặn ăn no căng bụng', 0, 37, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Khẩu phần & Định lượng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_45, t.id, 'Positive', 'cơm tấm nóng hổi', 39, 55, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Nhiệt độ món ăn' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_45, t.id, 'Positive', 'quán đọc kỹ ghi chú không bỏ hành', 66, 99, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 8 DAY), INTERVAL 9 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Phục vụ & Ghi chú' LIMIT 1;

-- Review #46 [AN-COM01] (C3_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, NULL, 'AN-COM01', DATE_SUB(DATE_SUB(NOW(), INTERVAL 19 DAY), INTERVAL 6 HOUR), 'sườn nướng mềm ngon nhma nước mắm pha hơi mặn với quán quên ko bỏ thìa đũa lấy gì ăn đây trời.', SHA2(CONCAT(TRIM('AN-COM01'), '|', LOWER(TRIM(REGEXP_REPLACE('sườn nướng mềm ngon nhma nước mắm pha hơi mặn với quán quên ko bỏ thìa đũa lấy gì ăn đây trời.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 19 DAY), INTERVAL 6 HOUR));
SET @rev_46 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_46, 'Phạm Gia Huy', 3, 'Cơm Sườn Nướng', '[]', NULL, NULL, 'Pending');

-- Review #47 [AN-BUN02] (C5_sarcasm | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-BUN02', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR), 'Giao hàng thần tốc thật sự, đặt ăn trưa lúc 11h mà gần 2h chiều bún trương phềnh nguội ngắt mới tới nơi.', SHA2(CONCAT(TRIM('AN-BUN02'), '|', LOWER(TRIM(REGEXP_REPLACE('Giao hàng thần tốc thật sự, đặt ăn trưa lúc 11h mà gần 2h chiều bún trương phềnh nguội ngắt mới tới nơi.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR));
SET @rev_47 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_47, 'Vũ Quốc Tuấn', 2, 'Tô Đặc Biệt Đầy Đủ', '["assets/reviews/rev_food_spilled.svg"]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_47, t.id, 'Negative', 'đặt ăn trưa lúc 11h mà gần 2h chiều', 28, 63, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Thời gian giao hàng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_47, t.id, 'Negative', 'bún trương phềnh nguội ngắt', 64, 91, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Nhiệt độ món ăn' LIMIT 1;

-- Review #48 [AN-BUN02] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-BUN02', DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), 'Nước lèo thơm mùi mắm ruốc chuẩn vị Huế và thịt bắp bò nhiều nhưng túi buộc sơ sài làm đổ mất một ít nước.', SHA2(CONCAT(TRIM('AN-BUN02'), '|', LOWER(TRIM(REGEXP_REPLACE('Nước lèo thơm mùi mắm ruốc chuẩn vị Huế và thịt bắp bò nhiều nhưng túi buộc sơ sài làm đổ mất một ít nước.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR));
SET @rev_48 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_48, 'Đặng Thu Thủy', 4, 'Bún Bắp Bò Chả Cua', '[]', 'Quán xin lỗi chị Thủy về sự cố túi nước lèo ạ! Quán đã đổi toàn bộ sang hộp nhựa nắp gài kín chống tràn 100% từ tuần này rồi ạ.', DATE_ADD(DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR), INTERVAL 2 HOUR), 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_48, t.id, 'Positive', 'Nước lèo thơm mùi mắm ruốc chuẩn vị Huế', 0, 39, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_48, t.id, 'Positive', 'thịt bắp bò nhiều', 43, 60, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Khẩu phần & Định lượng' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_48, t.id, 'Negative', 'túi buộc sơ sài làm đổ mất một ít nước', 67, 105, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 10 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Đóng gói & Dụng cụ' LIMIT 1;

-- Review #49 [AN-BUN02] (C6_noise_unclassified | unclassified)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-BUN02', DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR), 'Test thử tính năng gửi đánh giá trên giao diện web mới của cửa hàng.', SHA2(CONCAT(TRIM('AN-BUN02'), '|', LOWER(TRIM(REGEXP_REPLACE('Test thử tính năng gửi đánh giá trên giao diện web mới của cửa hàng.', '[[:space:]]+', ' ')))), 256), 'manual', 'unclassified', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 16 DAY), INTERVAL 9 HOUR));
SET @rev_49 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_49, 'Hoàng Văn Nam', 5, 'Tô Tiêu Chuẩn', '[]', NULL, NULL, 'Resolved');

-- Review #50 [AN-BUN02] (C4_pending_neutral | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, NULL, 'AN-BUN02', DATE_SUB(DATE_SUB(NOW(), INTERVAL 24 DAY), INTERVAL 6 HOUR), 'Hương vị bún bò ăn tạm ổn ở mức bình thường, giá 70 nghìn hơi cao nhẹ so với mặt bằng chung.', SHA2(CONCAT(TRIM('AN-BUN02'), '|', LOWER(TRIM(REGEXP_REPLACE('Hương vị bún bò ăn tạm ổn ở mức bình thường, giá 70 nghìn hơi cao nhẹ so với mặt bằng chung.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 24 DAY), INTERVAL 6 HOUR));
SET @rev_50 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_50, 'Ngô Minh Tuấn', 3, 'Tô Tiêu Chuẩn', '[]', NULL, NULL, 'Pending');

-- Review #51 [AN-GA03] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-GA03', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR), 'Gà rán vỏ ngoài vẫn giòn rụm sốt cay ngọt cực cuốn nhưng khoai tây chiên đi kèm bị ỉu mềm hết rồi.', SHA2(CONCAT(TRIM('AN-GA03'), '|', LOWER(TRIM(REGEXP_REPLACE('Gà rán vỏ ngoài vẫn giòn rụm sốt cay ngọt cực cuốn nhưng khoai tây chiên đi kèm bị ỉu mềm hết rồi.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR));
SET @rev_51 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_51, 'Lương Bảo Nam', 4, 'Combo 3 Miếng Sốt Cay', '["assets/reviews/rev_food_portion.svg"]', NULL, NULL, 'Resolved');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_51, t.id, 'Positive', 'Gà rán vỏ ngoài vẫn giòn rụm sốt cay ngọt cực cuốn', 0, 50, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_51, t.id, 'Negative', 'khoai tây chiên đi kèm bị ỉu mềm hết rồi', 57, 97, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 5 DAY), INTERVAL 3 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;

-- Review #52 [AN-GA03] (C3_teencode_pii | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-GA03', DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR), 'gà ngon đỉnh nóc kịch trần nhma quán giao thiếu mất hũ củ cải muối rùi, bù đơn sau gọi số 0905 112 233 giúp e nha.', SHA2(CONCAT(TRIM('AN-GA03'), '|', LOWER(TRIM(REGEXP_REPLACE('gà ngon đỉnh nóc kịch trần nhma quán giao thiếu mất hũ củ cải muối rùi, bù đơn sau gọi số 0905 112 233 giúp e nha.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR));
SET @rev_52 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_52, 'Trần Khánh Ngọc', 4, 'Combo 3 Miếng Sốt Cay', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_52, t.id, 'Positive', 'gà ngon đỉnh nóc kịch trần', 0, 26, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_52, t.id, 'Negative', 'quán giao thiếu mất hũ củ cải muối rùi', 32, 70, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 13 DAY), INTERVAL 12 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Phục vụ & Ghi chú' LIMIT 1;

-- Review #53 [AN-GA03] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, NULL, 'AN-GA03', DATE_SUB(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 9 HOUR), 'Shipper giao siêu nhanh trong 18 phút nên gà còn nóng bỏng tay, hộp giấy thoát hơi sạch đẹp giá hợp lý.', SHA2(CONCAT(TRIM('AN-GA03'), '|', LOWER(TRIM(REGEXP_REPLACE('Shipper giao siêu nhanh trong 18 phút nên gà còn nóng bỏng tay, hộp giấy thoát hơi sạch đẹp giá hợp lý.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 9 HOUR));
SET @rev_53 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_53, 'Bùi Anh Khoa', 5, 'Combo Không Cay + Phô Mai', '[]', NULL, NULL, 'Resolved');

-- Review #54 [AN-TRA04] (C1_multi_opposite | done)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, @run_food, 'AN-TRA04', DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR), 'Cốt trà ô long thơm mùi nhài rõ vị và kem phô mai béo mặn ngon nhưng dặn 50% đường quán vẫn pha ngọt gắt cổ.', SHA2(CONCAT(TRIM('AN-TRA04'), '|', LOWER(TRIM(REGEXP_REPLACE('Cốt trà ô long thơm mùi nhài rõ vị và kem phô mai béo mặn ngon nhưng dặn 50% đường quán vẫn pha ngọt gắt cổ.', '[[:space:]]+', ' ')))), 256), 'csv', 'done', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR), 'rag-golden', 'human-verified-v1', DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR));
SET @rev_54 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_54, 'Nguyễn Phương Linh', 3, 'Size L 700ml - 50% Đường', '[]', NULL, NULL, 'Pending');
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_54, t.id, 'Positive', 'Cốt trà ô long thơm mùi nhài rõ vị và kem phô mai béo mặn ngon', 0, 62, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Hương vị & Chế biến' LIMIT 1;
INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
SELECT @rev_54, t.id, 'Negative', 'dặn 50% đường quán vẫn pha ngọt gắt cổ', 69, 107, 'ai', 1, DATE_SUB(DATE_SUB(NOW(), INTERVAL 6 DAY), INTERVAL 6 HOUR)
  FROM topics t WHERE t.topic_set_id = @ts_food AND t.name = 'Phục vụ & Ghi chú' LIMIT 1;

-- Review #55 [AN-TRA04] (C2_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, NULL, 'AN-TRA04', DATE_SUB(DATE_SUB(NOW(), INTERVAL 18 DAY), INTERVAL 3 HOUR), 'Trân châu hoàng kim dẻo mềm thơm mật mía nhưng giao xa làm đá tan gần hết nhạt cả ly trà.', SHA2(CONCAT(TRIM('AN-TRA04'), '|', LOWER(TRIM(REGEXP_REPLACE('Trân châu hoàng kim dẻo mềm thơm mật mía nhưng giao xa làm đá tan gần hết nhạt cả ly trà.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 18 DAY), INTERVAL 3 HOUR));
SET @rev_55 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_55, 'Đinh Ngọc Mai', 3, 'Size L 700ml - 30% Đường', '[]', NULL, NULL, 'Pending');

-- Review #56 [AN-TRA04] (C1_pending | pending)
INSERT INTO reviews (batch_id, last_run_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count, analyzed_at, provider, model, created_at)
VALUES (@b_food, NULL, 'AN-TRA04', DATE_SUB(DATE_SUB(NOW(), INTERVAL 26 DAY), INTERVAL 12 HOUR), 'Ly 700ml siêu to nhiều kem cheese uống đã thèm, ép màng nắp chắc chắn không rò một giọt nào.', SHA2(CONCAT(TRIM('AN-TRA04'), '|', LOWER(TRIM(REGEXP_REPLACE('Ly 700ml siêu to nhiều kem cheese uống đã thèm, ép màng nắp chắc chắn không rò một giọt nào.', '[[:space:]]+', ' ')))), 256), 'csv', 'pending', 0, NULL, NULL, NULL, DATE_SUB(DATE_SUB(NOW(), INTERVAL 26 DAY), INTERVAL 12 HOUR));
SET @rev_56 = LAST_INSERT_ID();
INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, admin_reply, admin_replied_at, workflow_status)
VALUES (@rev_56, 'Phan Quốc Bảo', 5, 'Size L 700ml - 70% Đường', '[]', NULL, NULL, 'Resolved');

-- 5. BẢNG label_edit_logs (Lịch sử duyệt & sửa nhãn chuẩn vàng cho ca nói mỉa và đa sắc thái)
INSERT INTO label_edit_logs (review_id, label_id, action, old_value, new_value, editor, note) VALUES
  (@rev_8,  (SELECT id FROM review_labels WHERE review_id = @rev_8  LIMIT 1), 'update',  JSON_OBJECT('topic','Pin & Sạc','sentiment','Positive','reason','AI nhầm từ bề mặt Pin trâu thật'), JSON_OBJECT('topic','Pin & Sạc','sentiment','Negative','is_confirmed',1), 'admin_qa', 'Hiệu đính câu nói mỉa: dùng 2 tiếng đã báo pin yếu'),
  (@rev_2,  (SELECT id FROM review_labels WHERE review_id = @rev_2  ORDER BY id ASC LIMIT 1), 'confirm', JSON_OBJECT('is_confirmed',0), JSON_OBJECT('is_confirmed',1), 'admin_qa', 'Xác nhận tách đúng 2 nhãn Positive + Negative trên cùng khía cạnh Pin & Sạc'),
  (@rev_22, (SELECT id FROM review_labels WHERE review_id = @rev_22 ORDER BY id ASC LIMIT 1), 'update',  JSON_OBJECT('topic','Đóng gói & Giao hàng','sentiment','Positive'), JSON_OBJECT('topic','Đóng gói & Giao hàng','sentiment','Negative','is_confirmed',1), 'admin_qa', 'Hiệu đính câu mỉa mai: đóng gói cẩn thận quá nên hộp móp nát bốn góc'),
  (@rev_31, (SELECT id FROM review_labels WHERE review_id = @rev_31 LIMIT 1), 'update',  JSON_OBJECT('topic','Độ bám & Kiềm dầu','sentiment','Positive'), JSON_OBJECT('topic','Độ bám & Kiềm dầu','sentiment','Negative','is_confirmed',1), 'admin_qa', 'Hiệu đính câu nói mỉa: uống ngụm nước lọc đã trôi sạch son'),
  (@rev_43, (SELECT id FROM review_labels WHERE review_id = @rev_43 ORDER BY id ASC LIMIT 1), 'confirm', JSON_OBJECT('is_confirmed',0), JSON_OBJECT('is_confirmed',1), 'admin_qa', 'Xác nhận tách riêng khen vị sườn đậm đà và chê mỡ bì ngấy'),
  (@rev_47, (SELECT id FROM review_labels WHERE review_id = @rev_47 ORDER BY id ASC LIMIT 1), 'update',  JSON_OBJECT('topic','Thời gian giao hàng','sentiment','Positive'), JSON_OBJECT('topic','Thời gian giao hàng','sentiment','Negative','is_confirmed',1), 'admin_qa', 'Hiệu đính câu nói mỉa: giao thần tốc từ 11h trưa tới 2h chiều');

COMMIT;
