-- Customer Feedback Analyzer — Kịch bản kiểm tra 10 ràng buộc CSDL
-- Không để lại dữ liệu rác: toàn bộ thao tác ghi nằm trong transaction và ROLLBACK.
SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS sp_check_constraints;

DELIMITER $$
CREATE PROCEDURE sp_check_constraints()
BEGIN
  DECLARE v_ts_id      INT UNSIGNED;
  DECLARE v_ts_acc_id  INT UNSIGNED;
  DECLARE v_batch_id   INT UNSIGNED;
  DECLARE v_rev_id     BIGINT UNSIGNED;
  DECLARE v_pin_id     INT UNSIGNED;
  DECLARE v_hieu_id    INT UNSIGNED;
  DECLARE v_cnt        INT DEFAULT 0;
  DECLARE v_rc         INT DEFAULT 0;
  DECLARE v_ev         VARCHAR(2000);
  DECLARE v_err_span   TINYINT DEFAULT 0;
  DECLARE v_err_empty  TINYINT DEFAULT 0;
  DECLARE v_err_long   TINYINT DEFAULT 0;

  DECLARE r_multi_label           VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_duplicate_blocked     VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_upsert_keeps_confirmed VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_upsert_keeps_manual   VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_upsert_updates_unconf VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_review_dedup          VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_accent_sensitive      VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_case_insensitive      VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_evidence_span_check   VARCHAR(4) DEFAULT 'FAIL';
  DECLARE r_content_length_check  VARCHAR(4) DEFAULT 'FAIL';

  START TRANSACTION;

  -- Tạo bộ chủ đề và đợt kiểm thử tạm thời
  INSERT INTO topic_sets (name, domain, description)
  VALUES ('__test_ts_phone__', 'Điện thoại', 'Bộ chủ đề kiểm thử ràng buộc');
  SET v_ts_id = LAST_INSERT_ID();

  INSERT INTO topics (topic_set_id, name, description, sort_order) VALUES
    (v_ts_id, 'Pin', 'pin, sạc', 1),
    (v_ts_id, 'Hiệu năng', 'chạy, mượt', 2);

  SELECT id INTO v_pin_id  FROM topics WHERE topic_set_id = v_ts_id AND name = 'Pin' LIMIT 1;
  SELECT id INTO v_hieu_id FROM topics WHERE topic_set_id = v_ts_id AND name = 'Hiệu năng' LIMIT 1;

  INSERT INTO batches (name, domain, topic_set_id, status)
  VALUES ('__test_batch__', 'Điện thoại', v_ts_id, 'imported');
  SET v_batch_id = LAST_INSERT_ID();

  INSERT INTO reviews (batch_id, product_code, content, dedup_hash, source)
  VALUES (v_batch_id, 'SP-01', 'Pin trâu nhưng sạc chậm', SHA2('SP-01|pin trâu nhưng sạc chậm', 256), 'csv');
  SET v_rev_id = LAST_INSERT_ID();

  -- 1. multi_label: Cho phép đồng thời Positive + Negative trên cùng chủ đề Pin
  INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
  VALUES
    (v_rev_id, v_pin_id, 'Positive', 'Pin trâu', 0, 8, 'ai', 0),
    (v_rev_id, v_pin_id, 'Negative', 'sạc chậm', 15, 23, 'ai', 0);
  SELECT COUNT(*) INTO v_cnt FROM review_labels WHERE review_id = v_rev_id AND topic_id = v_pin_id;
  IF v_cnt = 2 THEN
    SET r_multi_label = 'PASS';
  END IF;

  -- 2. duplicate_blocked: Chặn chèn trùng (review_id, topic_id, sentiment)
  INSERT IGNORE INTO review_labels (review_id, topic_id, sentiment, evidence)
  VALUES (v_rev_id, v_pin_id, 'Negative', 'trùng');
  SET v_rc = ROW_COUNT();
  SELECT COUNT(*) INTO v_cnt FROM review_labels WHERE review_id = v_rev_id AND topic_id = v_pin_id;
  IF v_rc = 0 AND v_cnt = 2 THEN
    SET r_duplicate_blocked = 'PASS';
  END IF;

  -- 3. upsert_keeps_confirmed: Upsert ADR-6 không ghi đè nhãn đã xác nhận (is_confirmed = 1)
  UPDATE review_labels
     SET is_confirmed = 1, evidence = 'sạc chậm'
   WHERE review_id = v_rev_id AND topic_id = v_pin_id AND sentiment = 'Negative';

  INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
  VALUES (v_rev_id, v_pin_id, 'Negative', 'GHI_DE_SAI', 0, 10, 'ai', 0) AS new
  ON DUPLICATE KEY UPDATE
    evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
    evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
    evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end);

  SELECT evidence INTO v_ev FROM review_labels
   WHERE review_id = v_rev_id AND topic_id = v_pin_id AND sentiment = 'Negative';
  IF v_ev = 'sạc chậm' THEN
    SET r_upsert_keeps_confirmed = 'PASS';
  END IF;

  -- 4. upsert_keeps_manual: Upsert ADR-6 không ghi đè nhãn thủ công (source = 'manual')
  INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
  VALUES (v_rev_id, v_hieu_id, 'Neutral', 'nhãn tay gốc', NULL, NULL, 'manual', 0);

  INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
  VALUES (v_rev_id, v_hieu_id, 'Neutral', 'AI_GHI_DE', 0, 9, 'ai', 0) AS new
  ON DUPLICATE KEY UPDATE
    evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
    evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
    evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end);

  SELECT evidence INTO v_ev FROM review_labels
   WHERE review_id = v_rev_id AND topic_id = v_hieu_id AND sentiment = 'Neutral';
  IF v_ev = 'nhãn tay gốc' THEN
    SET r_upsert_keeps_manual = 'PASS';
  END IF;

  -- 5. upsert_updates_unconfirmed: Upsert cập nhật được nhãn AI chưa xác nhận, không tạo bản ghi mới
  INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
  VALUES (v_rev_id, v_pin_id, 'Positive', 'Pin trâu mới', 0, 8, 'ai', 0) AS new
  ON DUPLICATE KEY UPDATE
    evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
    evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
    evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end);

  SELECT evidence INTO v_ev FROM review_labels
   WHERE review_id = v_rev_id AND topic_id = v_pin_id AND sentiment = 'Positive';
  SELECT COUNT(*) INTO v_cnt FROM review_labels WHERE review_id = v_rev_id;
  IF v_ev = 'Pin trâu mới' AND v_cnt = 3 THEN
    SET r_upsert_updates_unconf = 'PASS';
  END IF;

  -- 6. review_dedup: Chặn câu nhận xét trùng (batch_id, dedup_hash)
  INSERT IGNORE INTO reviews (batch_id, product_code, content, dedup_hash, source)
  VALUES (v_batch_id, 'SP-01', 'Pin trâu nhưng sạc chậm', SHA2('SP-01|pin trâu nhưng sạc chậm', 256), 'csv');
  SET v_rc = ROW_COUNT();
  IF v_rc = 0 THEN
    SET r_review_dedup = 'PASS';
  END IF;

  -- 7. topic_name_accent_sensitive: Phân biệt dấu tiếng Việt ('Mũi' != 'Mùi')
  INSERT INTO topic_sets (name, domain) VALUES ('__test_ts_accent__', 'Khác');
  SET v_ts_acc_id = LAST_INSERT_ID();
  INSERT INTO topics (topic_set_id, name, description) VALUES
    (v_ts_acc_id, 'Mũi', 'mũi'),
    (v_ts_acc_id, 'Mùi', 'mùi');
  SELECT COUNT(*) INTO v_cnt FROM topics WHERE topic_set_id = v_ts_acc_id;
  IF v_cnt = 2 THEN
    SET r_accent_sensitive = 'PASS';
  END IF;

  -- 8. topic_name_case_insensitive: Không phân biệt hoa thường ('pin' == 'Pin')
  INSERT IGNORE INTO topics (topic_set_id, name, description)
  VALUES (v_ts_id, 'pin', 'trùng khác chữ hoa');
  SET v_rc = ROW_COUNT();
  IF v_rc = 0 THEN
    SET r_case_insensitive = 'PASS';
  END IF;

  -- 9. evidence_span_check: CHECK chặn evidence_end <= evidence_start
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err_span = 1;
    INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end)
    VALUES (v_rev_id, v_hieu_id, 'Positive', 'sai span', 10, 5);
  END;
  IF v_err_span = 1 THEN
    SET r_evidence_span_check = 'PASS';
  END IF;

  -- 10. content_length_check: CHECK chặn content rỗng hoặc > 2000 ký tự
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err_empty = 1;
    INSERT INTO reviews (batch_id, product_code, content, dedup_hash)
    VALUES (v_batch_id, 'SP-E1', '', SHA2('SP-E1|', 256));
  END;
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err_long = 1;
    INSERT INTO reviews (batch_id, product_code, content, dedup_hash)
    VALUES (v_batch_id, 'SP-E2', REPEAT('a', 2001), SHA2('SP-E2|long', 256));
  END;
  IF v_err_empty = 1 AND v_err_long = 1 THEN
    SET r_content_length_check = 'PASS';
  END IF;

  -- Hoàn tác toàn bộ dữ liệu kiểm thử
  ROLLBACK;

  -- Xuất bảng kết quả 10 phép kiểm
  SELECT 'multi_label'            AS test_name, r_multi_label            AS result
  UNION ALL SELECT 'duplicate_blocked',         r_duplicate_blocked
  UNION ALL SELECT 'upsert_keeps_confirmed',    r_upsert_keeps_confirmed
  UNION ALL SELECT 'upsert_keeps_manual',       r_upsert_keeps_manual
  UNION ALL SELECT 'upsert_updates_unconfirmed',r_upsert_updates_unconf
  UNION ALL SELECT 'review_dedup',              r_review_dedup
  UNION ALL SELECT 'topic_name_accent_sensitive', r_accent_sensitive
  UNION ALL SELECT 'topic_name_case_insensitive', r_case_insensitive
  UNION ALL SELECT 'evidence_span_check',       r_evidence_span_check
  UNION ALL SELECT 'content_length_check',      r_content_length_check;
END$$
DELIMITER ;

CALL sp_check_constraints();
DROP PROCEDURE IF EXISTS sp_check_constraints;
