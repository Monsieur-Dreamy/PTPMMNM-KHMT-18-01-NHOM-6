-- Customer Feedback Analyzer — Unified 9-Table Schema v2 (MySQL 8.4)
-- Bao gồm: topic_sets, topics, products, batches, analysis_runs,
--          reviews, review_meta, review_labels, label_edit_logs.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS label_edit_logs;
DROP TABLE IF EXISTS review_labels;
DROP TABLE IF EXISTS review_meta;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS analysis_runs;
DROP TABLE IF EXISTS batches;
DROP TABLE IF EXISTS products;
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

CREATE TABLE products (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_code VARCHAR(64) NOT NULL,
  name         VARCHAR(255) NOT NULL,
  domain       VARCHAR(100) NOT NULL DEFAULT 'Sản phẩm chung',
  description  TEXT NULL,
  price        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  image_url    VARCHAR(500) NULL,
  topic_set_id INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_code (product_code),
  KEY idx_products_domain (domain),
  CONSTRAINT fk_products_topic_set FOREIGN KEY (topic_set_id) REFERENCES topic_sets(id) ON DELETE SET NULL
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

CREATE TABLE review_meta (
  review_id        BIGINT UNSIGNED NOT NULL,
  author_name      VARCHAR(120) NOT NULL DEFAULT 'Khách hàng',
  rating           TINYINT UNSIGNED NOT NULL DEFAULT 5,
  variant_label    VARCHAR(120) NOT NULL DEFAULT 'Tiêu chuẩn',
  images_json      JSON NULL,
  admin_reply      TEXT NULL,
  admin_replied_at DATETIME NULL,
  workflow_status  ENUM('Pending','Resolved') NOT NULL DEFAULT 'Pending',
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  KEY idx_review_meta_workflow (workflow_status),
  CONSTRAINT chk_review_meta_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_review_meta_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE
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
