-- ============================================================================
-- Customer Feedback Analyzer — Xóa sạch toàn bộ dữ liệu trong 9 bảng (giữ nguyên cấu trúc)
-- Cách chạy:
--   mysql --default-character-set=utf8mb4 -u feedback_user -p123456 feedback_db < database/reset_data.sql
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

TRUNCATE TABLE label_edit_logs;
TRUNCATE TABLE review_labels;
TRUNCATE TABLE review_meta;
TRUNCATE TABLE reviews;
TRUNCATE TABLE analysis_runs;
TRUNCATE TABLE batches;
TRUNCATE TABLE products;
TRUNCATE TABLE topics;
TRUNCATE TABLE topic_sets;

SET FOREIGN_KEY_CHECKS = 1;

SELECT 'topic_sets'      AS table_name, COUNT(*) AS row_count FROM topic_sets
UNION ALL SELECT 'topics',          COUNT(*) FROM topics
UNION ALL SELECT 'products',        COUNT(*) FROM products
UNION ALL SELECT 'batches',         COUNT(*) FROM batches
UNION ALL SELECT 'analysis_runs',   COUNT(*) FROM analysis_runs
UNION ALL SELECT 'reviews',         COUNT(*) FROM reviews
UNION ALL SELECT 'review_meta',     COUNT(*) FROM review_meta
UNION ALL SELECT 'review_labels',   COUNT(*) FROM review_labels
UNION ALL SELECT 'label_edit_logs', COUNT(*) FROM label_edit_logs;
