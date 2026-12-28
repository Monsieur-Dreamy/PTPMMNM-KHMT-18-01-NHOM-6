<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Kho dữ liệu hợp nhất cho 2 giao diện PHP chính (index.php & admin.php) và api.php.
 * - Kết nối trực tiếp MySQL 8.4 (feedback_db) qua PDO Prepared Statements.
 * - Giữ nguyên 100% 7 bảng lõi của database/schema.sql, bổ sung 2 bảng mở rộng an toàn
 *   (products, review_meta) bằng CREATE TABLE IF NOT EXISTS.
 * - An toàn tuyệt đối khi CSDL có 0 dòng (Empty State, không DivisionByZeroError).
 */
final class StoreRepository
{
    private PDO $pdo;
    private static bool $schemaChecked = false;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->ensureExtensionTables();
    }

    public function ensureExtensionTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS products (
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
                CONSTRAINT fk_products_topic_set FOREIGN KEY (topic_set_id) REFERENCES topic_sets(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS review_meta (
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
                CONSTRAINT chk_review_meta_rating CHECK (rating BETWEEN 1 AND 5),
                CONSTRAINT fk_review_meta_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );

        self::$schemaChecked = true;
    }

    // =========================================================================
    // 1. SẢN PHẨM & CHỦ ĐỀ ĐỘNG (products, topic_sets, topics)
    // =========================================================================

    /**
     * Lấy danh sách sản phẩm từ bảng `products` hợp nhất với mọi `product_code` đang có trong `reviews`
     * (hỗ trợ cả dữ liệu nạp thẳng từ RAG vào `reviews`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listProducts(): array
    {
        $prodRows = $this->pdo->query(
            'SELECT p.*, ts.name AS topic_set_name
               FROM products p
               LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
              ORDER BY p.id ASC'
        )->fetchAll();

        $byCode = [];
        foreach ($prodRows as $p) {
            $code = (string) $p['product_code'];
            $byCode[$code] = [
                'id' => (int) $p['id'],
                'product_code' => $code,
                'name' => (string) $p['name'],
                'domain' => (string) $p['domain'],
                'description' => (string) ($p['description'] ?? ''),
                'price' => (float) $p['price'],
                'image_url' => (string) ($p['image_url'] ?? ''),
                'topic_set_id' => $p['topic_set_id'] !== null ? (int) $p['topic_set_id'] : null,
                'topic_set_name' => (string) ($p['topic_set_name'] ?? ''),
                'total_reviews' => 0,
                'avg_rating' => 0.0,
                'stars' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
                'positive_count' => 0,
                'negative_count' => 0,
                'neutral_count' => 0,
            ];
        }

        // Bổ sung các product_code phát sinh từ RAG/reviews mà chưa đăng ký trong bảng products
        $orphanStmt = $this->pdo->query(
            "SELECT DISTINCT r.product_code, b.domain, b.topic_set_id
               FROM reviews r
               JOIN batches b ON b.id = r.batch_id
              WHERE r.product_code <> ''"
        );
        foreach ($orphanStmt->fetchAll() as $o) {
            $code = (string) $o['product_code'];
            if (!isset($byCode[$code])) {
                $byCode[$code] = [
                    'id' => 0,
                    'product_code' => $code,
                    'name' => 'Sản phẩm ' . $code,
                    'domain' => (string) $o['domain'],
                    'description' => 'Sản phẩm tự động ghi nhận từ tập đánh giá trong CSDL.',
                    'price' => 0.0,
                    'image_url' => '',
                    'topic_set_id' => $o['topic_set_id'] !== null ? (int) $o['topic_set_id'] : null,
                    'topic_set_name' => '',
                    'total_reviews' => 0,
                    'avg_rating' => 0.0,
                    'stars' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
                    'positive_count' => 0,
                    'negative_count' => 0,
                    'neutral_count' => 0,
                ];
            }
        }

        if ($byCode === []) {
            return [];
        }

        // Tính thống kê sao & số lượt đánh giá trực tiếp từ MySQL
        $statsStmt = $this->pdo->query(
            "SELECT r.product_code,
                    COUNT(*) AS total_reviews,
                    COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 5 THEN 1 ELSE 0 END) AS s5,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 4 THEN 1 ELSE 0 END) AS s4,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 3 THEN 1 ELSE 0 END) AS s3,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 2 THEN 1 ELSE 0 END) AS s2,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 1 THEN 1 ELSE 0 END) AS s1
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
              GROUP BY r.product_code"
        );
        foreach ($statsStmt->fetchAll() as $st) {
            $code = (string) $st['product_code'];
            if (!isset($byCode[$code])) {
                continue;
            }
            $byCode[$code]['total_reviews'] = (int) $st['total_reviews'];
            $byCode[$code]['avg_rating'] = round((float) $st['avg_rating'], 1);
            $byCode[$code]['stars'] = [
                5 => (int) $st['s5'],
                4 => (int) $st['s4'],
                3 => (int) $st['s3'],
                2 => (int) $st['s2'],
                1 => (int) $st['s1'],
            ];
        }

        // Thống kê cảm xúc từ review_labels
        $sentStmt = $this->pdo->query(
            "SELECT r.product_code, rl.sentiment, COUNT(*) AS cnt
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              GROUP BY r.product_code, rl.sentiment"
        );
        foreach ($sentStmt->fetchAll() as $sr) {
            $code = (string) $sr['product_code'];
            if (!isset($byCode[$code])) {
                continue;
            }
            $cnt = (int) $sr['cnt'];
            if ($sr['sentiment'] === 'Positive') {
                $byCode[$code]['positive_count'] = $cnt;
            } elseif ($sr['sentiment'] === 'Negative') {
                $byCode[$code]['negative_count'] = $cnt;
            } else {
                $byCode[$code]['neutral_count'] = $cnt;
            }
        }

        return array_values($byCode);
    }

    /**
     * Tạo sản phẩm mới (kèm bộ chủ đề động nếu người dùng nhập danh sách chủ đề).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createProduct(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $code = trim((string) ($input['product_code'] ?? ''));
        $domain = trim((string) ($input['domain'] ?? 'Sản phẩm chung'));
        $description = trim((string) ($input['description'] ?? ''));
        $price = max(0.0, (float) ($input['price'] ?? 0));
        $imageUrl = trim((string) ($input['image_url'] ?? ''));
        $topicSetId = isset($input['topic_set_id']) && (int) $input['topic_set_id'] > 0
            ? (int) $input['topic_set_id']
            : null;
        $rawTopics = trim((string) ($input['topics_csv'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Tên sản phẩm không được để trống.');
        }
        if ($domain === '') {
            $domain = 'Sản phẩm chung';
        }
        if ($code === '') {
            $code = 'SP-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        }
        if (mb_strlen($code, 'UTF-8') > 64) {
            throw new InvalidArgumentException('Mã sản phẩm tối đa 64 ký tự.');
        }

        $this->pdo->beginTransaction();
        try {
            // Nếu chưa chọn bộ chủ đề có sẵn, tạo bộ chủ đề mới từ danh sách người dùng nhập (hoặc mặc định)
            if ($topicSetId === null) {
                $topicList = $this->parseTopicNames($rawTopics);
                if ($topicList === []) {
                    $topicList = [
                        ['name' => 'Chất lượng', 'description' => 'chất lượng, độ bền, hoàn thiện, tốt, tệ, hỏng'],
                        ['name' => 'Thiết kế', 'description' => 'thiết kế, mẫu mã, màu sắc, đẹp, xấu, sang trọng'],
                        ['name' => 'Giá cả', 'description' => 'giá, tiền, đắt, rẻ, xứng đáng, hợp lý'],
                        ['name' => 'Giao hàng', 'description' => 'giao hàng, vận chuyển, đóng gói, nhanh, chậm, móp'],
                    ];
                }
                $topicSetId = $this->findOrCreateTopicSetForDomain($domain, $topicList);
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO products (product_code, name, domain, description, price, image_url, topic_set_id)
                 VALUES (:code, :name, :domain, :desc, :price, :img, :tsid)'
            );
            $stmt->execute([
                ':code' => $code,
                ':name' => $name,
                ':domain' => $domain,
                ':desc' => $description !== '' ? $description : null,
                ':price' => $price,
                ':img' => $imageUrl !== '' ? $imageUrl : null,
                ':tsid' => $topicSetId,
            ]);
            $prodId = (int) $this->pdo->lastInsertId();

            // Đảm bảo có sẵn 1 batch gắn với topic_set_id để sẵn sàng nhận đánh giá ngay
            $this->ensureBatchForDomain($domain, $topicSetId);

            $this->pdo->commit();

            return [
                'id' => $prodId,
                'product_code' => $code,
                'name' => $name,
                'domain' => $domain,
                'topic_set_id' => $topicSetId,
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Mã sản phẩm "' . $code . '" đã tồn tại trong CSDL.');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listTopicSets(): array
    {
        $sets = $this->pdo->query('SELECT * FROM topic_sets ORDER BY id ASC')->fetchAll();
        if ($sets === []) {
            return [];
        }
        $topics = $this->pdo->query('SELECT * FROM topics ORDER BY topic_set_id ASC, sort_order ASC, id ASC')->fetchAll();
        $bySet = [];
        foreach ($topics as $t) {
            $bySet[(int) $t['topic_set_id']][] = $t;
        }
        foreach ($sets as &$s) {
            $s['topics'] = $bySet[(int) $s['id']] ?? [];
        }
        unset($s);
        return $sets;
    }

    /**
     * Thêm chủ đề động mới vào một bộ chủ đề (hoặc tự tạo bộ chủ đề mới).
     */
    public function addTopic(int $topicSetId, string $name, string $description = '', string $domain = 'Sản phẩm chung'): int
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('Tên chủ đề không được để trống.');
        }

        if ($topicSetId <= 0) {
            $topicSetId = $this->findOrCreateTopicSetForDomain($domain, [
                ['name' => $cleanName, 'description' => trim($description) !== '' ? trim($description) : $cleanName],
            ]);
            $stmt = $this->pdo->prepare('SELECT id FROM topics WHERE topic_set_id = :sid AND name = :name LIMIT 1');
            $stmt->execute([':sid' => $topicSetId, ':name' => $cleanName]);
            return (int) ($stmt->fetchColumn() ?: 0);
        }

        $maxOrder = (int) $this->pdo->query(
            'SELECT COALESCE(MAX(sort_order), 0) FROM topics WHERE topic_set_id = ' . $topicSetId
        )->fetchColumn();

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO topics (topic_set_id, name, description, sort_order, is_active)
                 VALUES (:sid, :name, :desc, :ord, 1)'
            );
            $stmt->execute([
                ':sid' => $topicSetId,
                ':name' => $cleanName,
                ':desc' => trim($description) !== '' ? trim($description) : $cleanName,
                ':ord' => $maxOrder + 1,
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Chủ đề "' . $cleanName . '" đã tồn tại trong bộ này.');
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. GỬI ĐÁNH GIÁ -> LƯU MYSQL -> GỌI PYTHON AI -> LƯU NHÃN (IDEMPOTENT)
    // =========================================================================

    /**
     * @param array<string, mixed> $input
     * @param array<int, string> $uploadedImagePaths
     * @return array<string, mixed>
     */
    public function submitReview(array $input, array $uploadedImagePaths, PythonClient $pythonClient): array
    {
        $productCode = trim((string) ($input['product_code'] ?? ''));
        $authorName = trim((string) ($input['author_name'] ?? ''));
        $rating = (int) ($input['rating'] ?? 0);
        $variantLabel = trim((string) ($input['variant_label'] ?? 'Tiêu chuẩn'));
        $content = trim((string) ($input['content'] ?? ''));

        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Vui lòng chọn số sao đánh giá từ 1 đến 5 sao.');
        }
        if (mb_strlen($authorName, 'UTF-8') < 2) {
            throw new InvalidArgumentException('Vui lòng nhập tên hiển thị (tối thiểu 2 ký tự).');
        }
        $contentLen = mb_strlen($content, 'UTF-8');
        if ($contentLen < 10) {
            throw new InvalidArgumentException('Nội dung đánh giá phải có tối thiểu 10 ký tự.');
        }
        if ($contentLen > 2000) {
            throw new InvalidArgumentException('Nội dung đánh giá tối đa 2000 ký tự.');
        }
        if (preg_match('/(.)\1{5,}/u', $content) === 1) {
            throw new InvalidArgumentException('Nội dung chứa ký tự lặp vô nghĩa (nghi vấn spam).');
        }

        // Xác định sản phẩm, ngành hàng & bộ chủ đề
        $domain = 'Sản phẩm chung';
        $topicSetId = null;

        if ($productCode !== '') {
            $pStmt = $this->pdo->prepare('SELECT * FROM products WHERE product_code = :code LIMIT 1');
            $pStmt->execute([':code' => $productCode]);
            $prod = $pStmt->fetch();
            if (is_array($prod)) {
                $domain = (string) $prod['domain'];
                $topicSetId = $prod['topic_set_id'] !== null ? (int) $prod['topic_set_id'] : null;
            }
        } else {
            $firstProd = $this->pdo->query('SELECT * FROM products ORDER BY id ASC LIMIT 1')->fetch();
            if (is_array($firstProd)) {
                $productCode = (string) $firstProd['product_code'];
                $domain = (string) $firstProd['domain'];
                $topicSetId = $firstProd['topic_set_id'] !== null ? (int) $firstProd['topic_set_id'] : null;
            } else {
                $productCode = 'SP-GENERAL';
            }
        }

        if ($topicSetId === null) {
            $topicSetId = $this->findOrCreateTopicSetForDomain($domain, [
                ['name' => 'Chất lượng', 'description' => 'chất lượng, độ bền, hoàn thiện, tốt, tệ, hỏng'],
                ['name' => 'Hiệu năng', 'description' => 'hiệu năng, tốc độ, chạy, nhanh, mượt, lag, nóng'],
                ['name' => 'Pin', 'description' => 'pin, sạc, thời lượng, trâu, yếu'],
                ['name' => 'Thiết kế', 'description' => 'thiết kế, mẫu mã, màu sắc, đẹp, xấu, sang trọng'],
                ['name' => 'Giá cả', 'description' => 'giá, tiền, đắt, rẻ, xứng đáng, hợp lý'],
                ['name' => 'Giao hàng', 'description' => 'giao hàng, vận chuyển, đóng gói, nhanh, chậm, móp'],
            ]);
        }

        $batchId = $this->ensureBatchForDomain($domain, $topicSetId);
        $dedupHash = Highlighter::computeDedupHash($productCode, $content);

        // Chống trùng nội dung trên cùng sản phẩm trong đợt
        $dupStmt = $this->pdo->prepare(
            'SELECT id FROM reviews WHERE batch_id = :bid AND dedup_hash = :hash LIMIT 1'
        );
        $dupStmt->execute([':bid' => $batchId, ':hash' => $dedupHash]);
        if ($dupStmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('Đánh giá này bị trùng lặp nội dung đã có trên sản phẩm này.');
        }

        // 1. Lưu đánh giá vào MySQL trước (đảm bảo dữ liệu luôn an toàn dù Python AI tắt)
        $this->pdo->beginTransaction();
        try {
            $insRev = $this->pdo->prepare(
                "INSERT INTO reviews (batch_id, product_code, review_time, content, dedup_hash, source, analysis_status, attempt_count)
                 VALUES (:bid, :pcode, NOW(), :content, :hash, 'manual', 'pending', 0)"
            );
            $insRev->execute([
                ':bid' => $batchId,
                ':pcode' => $productCode,
                ':content' => $content,
                ':hash' => $dedupHash,
            ]);
            $reviewId = (int) $this->pdo->lastInsertId();

            $imagesJson = json_encode(array_values($uploadedImagePaths), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $insMeta = $this->pdo->prepare(
                "INSERT INTO review_meta (review_id, author_name, rating, variant_label, images_json, workflow_status)
                 VALUES (:rid, :author, :rating, :variant, :imgs, :wf)"
            );
            $insMeta->execute([
                ':rid' => $reviewId,
                ':author' => $authorName,
                ':rating' => $rating,
                ':variant' => $variantLabel !== '' ? $variantLabel : 'Tiêu chuẩn',
                ':imgs' => $imagesJson !== false ? $imagesJson : '[]',
                ':wf' => $rating <= 3 ? 'Pending' : 'Resolved',
            ]);
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Hai người gửi cùng nội dung cùng lúc: bước kiểm tra trùng ở trên có thể bị qua mặt,
            // UNIQUE(batch_id, dedup_hash) sẽ chặn (MySQL 1062) -> báo lỗi thân thiện thay vì lỗi hệ thống.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Đánh giá này bị trùng lặp nội dung đã có trên sản phẩm này.');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // 2. Gọi Python FastAPI (/v1/analyze) để phân tích cảm xúc & khía cạnh
        $aiOutcome = $this->analyzeSingleReview($reviewId, $pythonClient);

        return [
            'review' => $this->getReviewById($reviewId),
            'ai_ok' => $aiOutcome['ok'],
            'ai_message' => $aiOutcome['message'],
        ];
    }

    /**
     * Gọi Python AI phân tích hoặc Thử lại (Retry) cho 1 đánh giá cụ thể.
     * Dùng Upsert ADR-6 trên khóa UNIQUE(review_id, topic_id, sentiment) -> 0 bản ghi trùng.
     *
     * @return array{ok: bool, message: string, labels_saved: int}
     */
    public function analyzeSingleReview(int $reviewId, PythonClient $pythonClient): array
    {
        $revStmt = $this->pdo->prepare(
            'SELECT r.*, b.domain, b.topic_set_id
               FROM reviews r
               JOIN batches b ON b.id = r.batch_id
              WHERE r.id = :id'
        );
        $revStmt->execute([':id' => $reviewId]);
        $rev = $revStmt->fetch();
        if (!is_array($rev)) {
            throw new InvalidArgumentException('Không tìm thấy đánh giá #' . $reviewId);
        }

        $topicSetId = $rev['topic_set_id'] !== null ? (int) $rev['topic_set_id'] : 0;
        if ($topicSetId <= 0) {
            $topicSetId = $this->findOrCreateTopicSetForDomain((string) $rev['domain'], [
                ['name' => 'Chất lượng', 'description' => 'chất lượng, độ bền, hoàn thiện, tốt, tệ, hỏng'],
                ['name' => 'Hiệu năng', 'description' => 'hiệu năng, tốc độ, chạy, nhanh, mượt, lag, nóng'],
                ['name' => 'Pin', 'description' => 'pin, sạc, thời lượng, trâu, yếu'],
                ['name' => 'Thiết kế', 'description' => 'thiết kế, mẫu mã, màu sắc, đẹp, xấu, sang trọng'],
                ['name' => 'Giá cả', 'description' => 'giá, tiền, đắt, rẻ, xứng đáng, hợp lý'],
                ['name' => 'Giao hàng', 'description' => 'giao hàng, vận chuyển, đóng gói, nhanh, chậm, móp'],
            ]);
            $this->pdo->prepare('UPDATE batches SET topic_set_id = :tsid WHERE id = :bid')
                ->execute([':tsid' => $topicSetId, ':bid' => (int) $rev['batch_id']]);
        }

        $tStmt = $this->pdo->prepare(
            'SELECT id, name, description FROM topics WHERE topic_set_id = :sid AND is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $tStmt->execute([':sid' => $topicSetId]);
        $activeTopics = $tStmt->fetchAll();

        $topicsPayload = [];
        $topicMapByLower = [];
        foreach ($activeTopics as $t) {
            $tName = (string) $t['name'];
            $topicsPayload[] = [
                'name' => $tName,
                'description' => (string) $t['description'],
            ];
            $topicMapByLower[mb_strtolower($tName, 'UTF-8')] = (int) $t['id'];
        }

        // Tăng attempt_count & chuyển trạng thái processing
        $this->pdo->prepare(
            "UPDATE reviews SET analysis_status = 'processing', attempt_count = attempt_count + 1, error_message = NULL WHERE id = :id"
        )->execute([':id' => $reviewId]);

        $resp = $pythonClient->analyze(
            (string) $rev['domain'],
            $topicsPayload,
            [['id' => $reviewId, 'text' => (string) $rev['content']]],
            'rev-' . $reviewId . '-' . time()
        );

        if (!$resp['ok'] || !is_array($resp['data'])) {
            $errMsg = (string) ($resp['error_message'] ?? 'Dịch vụ AI Python không phản hồi.');
            $this->pdo->prepare(
                "UPDATE reviews SET analysis_status = 'error', error_message = :err WHERE id = :id"
            )->execute([
                ':err' => mb_substr($errMsg, 0, 500, 'UTF-8'),
                ':id' => $reviewId,
            ]);

            return [
                'ok' => false,
                'message' => $errMsg,
                'labels_saved' => 0,
            ];
        }

        $data = $resp['data'];
        $provider = (string) ($data['provider'] ?? 'python');
        $model = (string) ($data['model'] ?? 'absa');
        $item = $data['results'][0] ?? null;

        if (!is_array($item) || ($item['status'] ?? '') === 'error') {
            $errMsg = (string) ($item['error'] ?? 'Mô hình AI không xử lý được câu này.');
            $this->pdo->prepare(
                "UPDATE reviews SET analysis_status = 'error', error_message = :err, provider = :prov, model = :mod WHERE id = :id"
            )->execute([
                ':err' => mb_substr($errMsg, 0, 500, 'UTF-8'),
                ':prov' => $provider,
                ':mod' => $model,
                ':id' => $reviewId,
            ]);

            return ['ok' => false, 'message' => $errMsg, 'labels_saved' => 0];
        }

        $labels = is_array($item['labels'] ?? null) ? $item['labels'] : [];
        $savedCount = 0;
        $hasNegative = false;

        $upsertStmt = $this->pdo->prepare(
            "INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
             VALUES (:rid, :tid, :sent, :ev, :estart, :eend, 'ai', 0) AS new
             ON DUPLICATE KEY UPDATE
               evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
               evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
               evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end)"
        );

        $this->pdo->beginTransaction();
        try {
            foreach ($labels as $lb) {
                $topicKey = mb_strtolower(trim((string) ($lb['topic'] ?? '')), 'UTF-8');
                $topicId = $topicMapByLower[$topicKey] ?? null;
                $sentiment = (string) ($lb['sentiment'] ?? '');
                if ($topicId === null || !in_array($sentiment, ['Positive', 'Negative', 'Neutral'], true)) {
                    continue;
                }
                if ($sentiment === 'Negative') {
                    $hasNegative = true;
                }

                $ev = isset($lb['evidence']) ? (string) $lb['evidence'] : null;
                $start = isset($lb['start']) && $lb['start'] !== null ? (int) $lb['start'] : null;
                $end = isset($lb['end']) && $lb['end'] !== null ? (int) $lb['end'] : null;
                if ($start !== null && ($end === null || $end <= $start)) {
                    $start = null;
                    $end = null;
                }

                $upsertStmt->execute([
                    ':rid' => $reviewId,
                    ':tid' => $topicId,
                    ':sent' => $sentiment,
                    ':ev' => $ev,
                    ':estart' => $start,
                    ':eend' => $end,
                ]);
                $savedCount++;
            }

            $finalStatus = $savedCount > 0 ? 'done' : 'unclassified';
            $this->pdo->prepare(
                "UPDATE reviews
                    SET analysis_status = :st,
                        error_message = NULL,
                        analyzed_at = NOW(),
                        provider = :prov,
                        model = :mod
                  WHERE id = :id"
            )->execute([
                ':st' => $finalStatus,
                ':prov' => $provider,
                ':mod' => $model,
                ':id' => $reviewId,
            ]);

            if ($hasNegative) {
                $this->pdo->prepare(
                    "UPDATE review_meta SET workflow_status = 'Pending' WHERE review_id = :id"
                )->execute([':id' => $reviewId]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'ok' => true,
            'message' => $savedCount > 0
                ? sprintf('AI (%s) đã tách được %d cặp khía cạnh cảm xúc.', $provider, $savedCount)
                : sprintf('AI (%s) chưa tìm thấy khía cạnh khớp bộ chủ đề (unclassified).', $provider),
            'labels_saved' => $savedCount,
        ];
    }

    // =========================================================================
    // 3. TRUY VẤN DANH SÁCH ĐÁNH GIÁ & CHI TIẾT (index.php & admin.php)
    // =========================================================================

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function listReviews(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['product_code'])) {
            $where[] = 'r.product_code = :pcode';
            $params[':pcode'] = (string) $filters['product_code'];
        }
        if (!empty($filters['rating']) && (int) $filters['rating'] >= 1 && (int) $filters['rating'] <= 5) {
            $where[] = 'COALESCE(rm.rating, 5) = :rating';
            $params[':rating'] = (int) $filters['rating'];
        }
        if (!empty($filters['only_photos'])) {
            $where[] = "rm.images_json IS NOT NULL AND JSON_LENGTH(rm.images_json) > 0";
        }
        if (!empty($filters['status'])) {
            $st = (string) $filters['status'];
            if (in_array($st, ['Pending', 'Resolved'], true)) {
                $where[] = "COALESCE(rm.workflow_status, 'Pending') = :wf";
                $params[':wf'] = $st;
            } elseif (in_array($st, ['pending', 'done', 'unclassified', 'error', 'manual'], true)) {
                $where[] = 'r.analysis_status = :ast';
                $params[':ast'] = $st;
            }
        }
        if (!empty($filters['topic_id']) && (int) $filters['topic_id'] > 0) {
            if (!empty($filters['sentiment']) && in_array($filters['sentiment'], ['Positive', 'Negative', 'Neutral'], true)) {
                $where[] = 'EXISTS (SELECT 1 FROM review_labels rl2 WHERE rl2.review_id = r.id AND rl2.topic_id = :tid AND rl2.sentiment = :lsent)';
                $params[':tid'] = (int) $filters['topic_id'];
                $params[':lsent'] = (string) $filters['sentiment'];
            } else {
                $where[] = 'EXISTS (SELECT 1 FROM review_labels rl2 WHERE rl2.review_id = r.id AND rl2.topic_id = :tid)';
                $params[':tid'] = (int) $filters['topic_id'];
            }
        } elseif (!empty($filters['sentiment']) && in_array($filters['sentiment'], ['Positive', 'Negative', 'Neutral'], true)) {
            $where[] = 'EXISTS (SELECT 1 FROM review_labels rl2 WHERE rl2.review_id = r.id AND rl2.sentiment = :lsent)';
            $params[':lsent'] = (string) $filters['sentiment'];
        }

        if (!empty($filters['q'])) {
            $where[] = '(r.content LIKE :q OR COALESCE(rm.author_name, "") LIKE :q OR r.product_code LIKE :q)';
            $params[':q'] = '%' . trim((string) $filters['q']) . '%';
        }

        $limit = isset($filters['limit']) ? max(1, min(500, (int) $filters['limit'])) : 200;

        $sql = 'SELECT r.*,
                       b.domain AS batch_domain,
                       b.topic_set_id,
                       p.name AS product_name,
                       p.place_category AS place_category,
                       COALESCE(rm.author_name, "Khách hàng") AS author_name,
                       COALESCE(rm.rating, 5) AS rating,
                       COALESCE(rm.variant_label, "Tiêu chuẩn") AS variant_label,
                       rm.images_json,
                       rm.admin_reply,
                       rm.admin_replied_at,
                       COALESCE(rm.workflow_status, "Pending") AS workflow_status
                  FROM reviews r
                  JOIN batches b ON b.id = r.batch_id
                  LEFT JOIN products p ON p.product_code = r.product_code
                  LEFT JOIN review_meta rm ON rm.review_id = r.id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY COALESCE(r.review_time, r.created_at) DESC, r.id DESC
                 LIMIT ' . $limit;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $labelsByReview = $this->fetchLabelsForReviewIds($ids);

        $result = [];
        foreach ($rows as $row) {
            $rid = (int) $row['id'];
            $labels = $labelsByReview[$rid] ?? [];
            $result[] = $this->hydrateReviewRow($row, $labels);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getReviewById(int $reviewId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*,
                    b.domain AS batch_domain,
                    b.topic_set_id,
                    p.name AS product_name,
                    COALESCE(rm.author_name, "Khách hàng") AS author_name,
                    COALESCE(rm.rating, 5) AS rating,
                    COALESCE(rm.variant_label, "Tiêu chuẩn") AS variant_label,
                    rm.images_json,
                    rm.admin_reply,
                    rm.admin_replied_at,
                    COALESCE(rm.workflow_status, "Pending") AS workflow_status
               FROM reviews r
               JOIN batches b ON b.id = r.batch_id
               LEFT JOIN products p ON p.product_code = r.product_code
               LEFT JOIN review_meta rm ON rm.review_id = r.id
              WHERE r.id = :id'
        );
        $stmt->execute([':id' => $reviewId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        $labels = $this->fetchLabelsForReviewIds([$reviewId])[$reviewId] ?? [];
        $hydrated = $this->hydrateReviewRow($row, $labels);

        // Bổ sung lịch sử chỉnh sửa & danh sách chủ đề khả dụng cho Drawer Admin
        $logStmt = $this->pdo->prepare(
            'SELECT * FROM label_edit_logs WHERE review_id = :rid ORDER BY id DESC LIMIT 20'
        );
        $logStmt->execute([':rid' => $reviewId]);
        $hydrated['edit_logs'] = $logStmt->fetchAll();

        $tsId = $row['topic_set_id'] !== null ? (int) $row['topic_set_id'] : 0;
        if ($tsId > 0) {
            $tStmt = $this->pdo->prepare(
                'SELECT id, name, description FROM topics WHERE topic_set_id = :sid AND is_active = 1 ORDER BY sort_order ASC, id ASC'
            );
            $tStmt->execute([':sid' => $tsId]);
            $hydrated['available_topics'] = $tStmt->fetchAll();
        } else {
            $hydrated['available_topics'] = $this->pdo->query(
                'SELECT id, name, description FROM topics WHERE is_active = 1 ORDER BY id ASC'
            )->fetchAll();
        }

        return $hydrated;
    }

    // =========================================================================
    // 4. THỐNG KÊ DASHBOARD ADMIN (100% TỪ MYSQL, AN TOÀN KHI DB TRỐNG 0 DÒNG)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function getAdminDashboardData(): array
    {
        $totalReviews = (int) $this->pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
        $totalProducts = count($this->listProducts());
        $totalTopics = (int) $this->pdo->query('SELECT COUNT(*) FROM topics WHERE is_active = 1')->fetchColumn();

        $metaStats = $this->pdo->query(
            "SELECT COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 5 THEN 1 ELSE 0 END) AS s5,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 4 THEN 1 ELSE 0 END) AS s4,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 3 THEN 1 ELSE 0 END) AS s3,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 2 THEN 1 ELSE 0 END) AS s2,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 1 THEN 1 ELSE 0 END) AS s1,
                    SUM(CASE WHEN COALESCE(rm.workflow_status, 'Pending') = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
                    SUM(CASE WHEN r.analysis_status = 'pending' THEN 1 ELSE 0 END) AS awaiting_ai_cnt,
                    SUM(CASE WHEN r.analysis_status = 'unclassified' THEN 1 ELSE 0 END) AS unclass_cnt,
                    SUM(CASE WHEN r.analysis_status = 'error' THEN 1 ELSE 0 END) AS err_cnt
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id"
        )->fetch();

        $avgRating = $totalReviews > 0 ? round((float) ($metaStats['avg_rating'] ?? 0), 2) : 0.0;
        $stars = [
            5 => (int) ($metaStats['s5'] ?? 0),
            4 => (int) ($metaStats['s4'] ?? 0),
            3 => (int) ($metaStats['s3'] ?? 0),
            2 => (int) ($metaStats['s2'] ?? 0),
            1 => (int) ($metaStats['s1'] ?? 0),
        ];

        // Đếm số cặp nhãn theo cảm xúc
        $labelSentStmt = $this->pdo->query(
            'SELECT sentiment, COUNT(*) AS cnt, SUM(is_confirmed) AS confirmed_cnt FROM review_labels GROUP BY sentiment'
        );
        $posLabels = 0;
        $negLabels = 0;
        $neuLabels = 0;
        $confirmedLabels = 0;
        foreach ($labelSentStmt->fetchAll() as $ls) {
            $cnt = (int) $ls['cnt'];
            $confirmedLabels += (int) ($ls['confirmed_cnt'] ?? 0);
            if ($ls['sentiment'] === 'Positive') {
                $posLabels = $cnt;
            } elseif ($ls['sentiment'] === 'Negative') {
                $negLabels = $cnt;
            } else {
                $neuLabels = $cnt;
            }
        }
        $totalLabels = $posLabels + $negLabels + $neuLabels;
        $posPct = $totalLabels > 0 ? (int) round(($posLabels / $totalLabels) * 100) : 0;
        $negPct = $totalLabels > 0 ? (int) round(($negLabels / $totalLabels) * 100) : 0;
        $neuPct = $totalLabels > 0 ? max(0, 100 - $posPct - $negPct) : 0;

        $avgSentimentScore = $totalLabels > 0
            ? (int) round((($posLabels * 100) + ($neuLabels * 55) + ($negLabels * 12)) / $totalLabels)
            : 0;

        // Cảnh báo hôm nay (câu có nhãn Negative hoặc <= 2 sao trong ngày hôm nay)
        $alertsToday = (int) $this->pdo->query(
            "SELECT COUNT(DISTINCT r.id)
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
               LEFT JOIN review_labels rl ON rl.review_id = r.id
              WHERE DATE(COALESCE(r.review_time, r.created_at)) = CURDATE()
                AND (COALESCE(rm.rating, 5) <= 2 OR rl.sentiment = 'Negative')"
        )->fetchColumn();

        // Xu hướng cảm xúc 30 ngày gần nhất (luôn đủ 30 mốc ngày theo review_time/created_at)
        $trendLabels = [];
        $trendIndex = [];
        for ($i = 29; $i >= 0; $i--) {
            $dateKey = date('Y-m-d', strtotime("-{$i} days"));
            $trendIndex[$dateKey] = count($trendLabels);
            $trendLabels[] = [
                'date' => $dateKey,
                'label' => date('d/m', strtotime($dateKey)),
                'Positive' => 0,
                'Neutral' => 0,
                'Negative' => 0,
            ];
        }

        if ($totalLabels > 0) {
            $trStmt = $this->pdo->query(
                "SELECT DATE(COALESCE(r.review_time, r.created_at)) AS d, rl.sentiment, COUNT(*) AS cnt
                   FROM review_labels rl
                   JOIN reviews r ON r.id = rl.review_id
                  WHERE COALESCE(r.review_time, r.created_at) >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                  GROUP BY DATE(COALESCE(r.review_time, r.created_at)), rl.sentiment"
            );
            foreach ($trStmt->fetchAll() as $tr) {
                $dk = (string) $tr['d'];
                if (isset($trendIndex[$dk])) {
                    $idx = $trendIndex[$dk];
                    $s = (string) $tr['sentiment'];
                    if (isset($trendLabels[$idx][$s])) {
                        $trendLabels[$idx][$s] = (int) $tr['cnt'];
                    }
                }
            }
        }

        // Cụm khía cạnh (Feedback Clusters — Ma trận Chủ đề × Cảm xúc)
        $clStmt = $this->pdo->query(
            "SELECT t.id AS topic_id,
                    t.name AS topic_name,
                    SUM(CASE WHEN rl.sentiment = 'Positive' THEN 1 ELSE 0 END) AS pos_cnt,
                    SUM(CASE WHEN rl.sentiment = 'Neutral'  THEN 1 ELSE 0 END) AS neu_cnt,
                    SUM(CASE WHEN rl.sentiment = 'Negative' THEN 1 ELSE 0 END) AS neg_cnt,
                    COUNT(rl.id) AS total_cnt
               FROM topics t
               LEFT JOIN review_labels rl ON rl.topic_id = t.id
              WHERE t.is_active = 1
              GROUP BY t.id, t.name
             HAVING total_cnt > 0
              ORDER BY total_cnt DESC, t.id ASC"
        );
        $clusters = [];
        foreach ($clStmt->fetchAll() as $c) {
            $tot = (int) $c['total_cnt'];
            $pos = (int) $c['pos_cnt'];
            $neg = (int) $c['neg_cnt'];
            $neu = (int) $c['neu_cnt'];
            $clusters[] = [
                'topic_id' => (int) $c['topic_id'],
                'topic_name' => (string) $c['topic_name'],
                'positive' => $pos,
                'neutral' => $neu,
                'negative' => $neg,
                'total' => $tot,
                'share_pct' => $totalLabels > 0 ? (int) round(($tot / $totalLabels) * 100) : 0,
                'dominant' => $neg > $pos ? 'Negative' : ($pos >= $neu ? 'Positive' : 'Neutral'),
            ];
        }

        // Tự động sinh AI Insights từ dữ liệu thực trong MySQL
        $insights = [];
        foreach ($clusters as $cl) {
            if ($cl['negative'] > 0) {
                $negRate = $cl['total'] > 0 ? (int) round(($cl['negative'] / $cl['total']) * 100) : 0;
                $insights[] = [
                    'priority' => $cl['negative'] >= 3 || $negRate >= 50 ? 'Critical' : 'High',
                    'title' => 'Khía cạnh "' . $cl['topic_name'] . '" có ' . $cl['negative'] . ' phản hồi tiêu cực',
                    'metric' => sprintf('%d chê / %d lượt nhắc (%d%% tiêu cực)', $cl['negative'], $cl['total'], $negRate),
                    'action' => 'Kiểm tra lại chất lượng hoặc quy trình liên quan đến "' . $cl['topic_name'] . '" và phản hồi trực tiếp khách hàng bị ảnh hưởng.',
                    'topic_id' => $cl['topic_id'],
                ];
            }
        }
        $insights = array_slice($insights, 0, 5);

        return [
            'kpis' => [
                'total_reviews' => $totalReviews,
                'total_labels' => $totalLabels,
                'confirmed_labels' => $confirmedLabels,
                'total_products' => $totalProducts,
                'total_topics' => $totalTopics,
                'avg_rating' => $avgRating,
                'positive_count' => $posLabels,
                'neutral_count' => $neuLabels,
                'negative_count' => $negLabels,
                'positive_pct' => $posPct,
                'neutral_pct' => $neuPct,
                'negative_pct' => $negPct,
                'avg_sentiment_score' => $avgSentimentScore,
                'pending_count' => (int) ($metaStats['pending_cnt'] ?? 0),
                'awaiting_ai_count' => (int) ($metaStats['awaiting_ai_cnt'] ?? 0),
                'unclassified_count' => (int) ($metaStats['unclass_cnt'] ?? 0),
                'error_count' => (int) ($metaStats['err_cnt'] ?? 0),
                'alerts_today' => $alertsToday,
            ],
            'stars' => $stars,
            'trend' => $trendLabels,
            'clusters' => $clusters,
            'insights' => $insights,
        ];
    }

    // =========================================================================
    // 4B. PHÂN TÍCH QUÁN ĂN GOOGLE MAPS (THANG 1 SAO -> 5 SAO + PHOBERT)
    // =========================================================================

    /**
     * CHỈ trả về các quán ăn Google Maps vừa mới xem gần đây (tối đa $limit quán).
     * Tuyệt đối KHÔNG liệt kê sản phẩm mẫu cũ (điện thoại, quần áo, mỹ phẩm...).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listRecentGmapsPlaces(int $limit = 10): array
    {
        $safeLimit = max(1, min(20, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT p.product_code, p.name, p.place_category, p.address, p.source_url,
                    p.external_rating, p.total_reviews_external, p.image_url,
                    p.topic_set_id, ts.name AS topic_set_name,
                    p.last_synced_at, p.last_viewed_at
               FROM products p
               LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
              WHERE p.source_url IS NOT NULL
                AND p.last_viewed_at IS NOT NULL
              ORDER BY p.last_viewed_at DESC
              LIMIT {$safeLimit}"
        );
        $stmt->execute();
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return [];
        }

        $codes = array_map(static fn (array $r): string => (string) $r['product_code'], $rows);
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $cntStmt = $this->pdo->prepare(
            "SELECT r.product_code,
                    COUNT(*) AS total_reviews,
                    ROUND(AVG(COALESCE(rm.rating, 5)), 1) AS local_avg_rating
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
              WHERE r.product_code IN ({$placeholders})
              GROUP BY r.product_code"
        );
        $cntStmt->execute($codes);
        $statsByCode = [];
        foreach ($cntStmt->fetchAll() as $st) {
            $statsByCode[(string) $st['product_code']] = [
                'total_reviews' => (int) $st['total_reviews'],
                'local_avg_rating' => (float) ($st['local_avg_rating'] ?? 0),
            ];
        }

        $out = [];
        foreach ($rows as $r) {
            $code = (string) $r['product_code'];
            $st = $statsByCode[$code] ?? ['total_reviews' => 0, 'local_avg_rating' => 0.0];
            $ext = $r['external_rating'] !== null ? round((float) $r['external_rating'], 1) : null;
            $out[] = [
                'product_code' => $code,
                'name' => (string) $r['name'],
                'place_category' => (string) ($r['place_category'] ?? ''),
                'address' => (string) ($r['address'] ?? ''),
                'source_url' => (string) $r['source_url'],
                'external_rating' => $ext,
                'total_reviews_external' => $r['total_reviews_external'] !== null ? (int) $r['total_reviews_external'] : null,
                'display_rating' => $ext ?? ($st['local_avg_rating'] > 0 ? $st['local_avg_rating'] : 0.0),
                'total_reviews' => $st['total_reviews'],
                'topic_set_id' => $r['topic_set_id'] !== null ? (int) $r['topic_set_id'] : null,
                'topic_set_name' => (string) ($r['topic_set_name'] ?? ''),
                'image_url' => (string) ($r['image_url'] ?? ''),
                'last_synced_at' => $r['last_synced_at'] !== null ? (string) $r['last_synced_at'] : null,
                'last_viewed_at' => $r['last_viewed_at'] !== null ? (string) $r['last_viewed_at'] : null,
            ];
        }
        return $out;
    }

    /**
     * Cập nhật mốc last_viewed_at = NOW() để đẩy quán vừa truy cập lên vị trí đầu tiên của dropdown.
     */
    public function touchProductViewed(string $productCode): bool
    {
        $code = trim($productCode);
        if ($code === '') {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE products SET last_viewed_at = NOW() WHERE product_code = :code AND source_url IS NOT NULL'
        );
        $stmt->execute([':code' => $code]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Lấy toàn bộ thống kê ABSA Đa lĩnh vực (Cảm xúc theo Chủ đề + Phân bố sao + Cảnh báo lệch pha) cho 1 địa điểm.
     *
     * @return array<string, mixed>|null
     */
    public function getGmapsPlaceDashboard(string $productCode): ?array
    {
        $code = trim($productCode);
        if ($code === '') {
            return null;
        }

        $pStmt = $this->pdo->prepare(
            'SELECT p.*, ts.name AS topic_set_name, ts.domain AS topic_set_domain
               FROM products p
               LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
              WHERE p.product_code = :code AND p.source_url IS NOT NULL
              LIMIT 1'
        );
        $pStmt->execute([':code' => $code]);
        $placeRow = $pStmt->fetch();
        if (!is_array($placeRow)) {
            return null;
        }

        // 1. Thống kê tổng quan & phân bố sao (5 -> 1 sao) riêng cho địa điểm này
        $statStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total_reviews,
                    COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 5 THEN 1 ELSE 0 END) AS s5,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 4 THEN 1 ELSE 0 END) AS s4,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 3 THEN 1 ELSE 0 END) AS s3,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 2 THEN 1 ELSE 0 END) AS s2,
                    SUM(CASE WHEN COALESCE(rm.rating, 5) = 1 THEN 1 ELSE 0 END) AS s1,
                    SUM(CASE WHEN r.analysis_status = 'star_only' OR r.content = '[Chỉ đánh giá sao]' THEN 1 ELSE 0 END) AS star_only_cnt
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
              WHERE r.product_code = :pcode"
        );
        $statStmt->execute([':pcode' => $code]);
        $st = $statStmt->fetch() ?: [];

        $totalReviews = (int) ($st['total_reviews'] ?? 0);
        $starOnlyCount = (int) ($st['star_only_cnt'] ?? 0);
        $textAnalyzedCount = max(0, $totalReviews - $starOnlyCount);
        $avgRating = $totalReviews > 0 ? round((float) ($st['avg_rating'] ?? 0), 1) : 0.0;
        $s5 = (int) ($st['s5'] ?? 0);
        $s4 = (int) ($st['s4'] ?? 0);
        $s3 = (int) ($st['s3'] ?? 0);
        $s2 = (int) ($st['s2'] ?? 0);
        $s1 = (int) ($st['s1'] ?? 0);

        $starDistribution = [];
        foreach ([5 => $s5, 4 => $s4, 3 => $s3, 2 => $s2, 1 => $s1] as $starNum => $cnt) {
            $starDistribution[] = [
                'star' => $starNum,
                'label' => $starNum . ' sao',
                'count' => $cnt,
                'pct' => $totalReviews > 0 ? round(($cnt / $totalReviews) * 100, 1) : 0.0,
            ];
        }

        // 2. Lấy danh sách chủ đề thuộc topic_set hiện tại của địa điểm
        $tsId = $placeRow['topic_set_id'] !== null ? (int) $placeRow['topic_set_id'] : 0;
        if ($tsId <= 0) {
            $tsLookup = $this->pdo->prepare("SELECT id FROM topic_sets WHERE name = 'Toàn năng (Google Maps)' LIMIT 1");
            $tsLookup->execute();
            $tsId = (int) ($tsLookup->fetchColumn() ?: 0);
        }

        $topics = [];
        if ($tsId > 0) {
            $tStmt = $this->pdo->prepare(
                'SELECT id, name, description, sort_order
                   FROM topics
                  WHERE topic_set_id = :sid AND is_active = 1
                  ORDER BY sort_order ASC, id ASC'
            );
            $tStmt->execute([':sid' => $tsId]);
            $topics = $tStmt->fetchAll();
        }

        $matrixByTopic = [];
        foreach ($topics as $t) {
            $tid = (int) $t['id'];
            $matrixByTopic[$tid] = [
                'topic_id' => $tid,
                'topic_name' => (string) $t['name'],
                'positive' => 0,
                'neutral' => 0,
                'negative' => 0,
                'total' => 0,
            ];
        }

        // 3. Biểu đồ chính: Cảm xúc AI (Positive / Neutral / Negative) theo từng chủ đề (KHÔNG gán sao tổng vào khía cạnh)
        $mxStmt = $this->pdo->prepare(
            "SELECT rl.topic_id, rl.sentiment, COUNT(DISTINCT r.id) AS cnt
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              WHERE r.product_code = :pcode
              GROUP BY rl.topic_id, rl.sentiment"
        );
        $mxStmt->execute([':pcode' => $code]);

        $posLabels = 0;
        $neuLabels = 0;
        $negLabels = 0;
        foreach ($mxStmt->fetchAll() as $row) {
            $tid = (int) $row['topic_id'];
            $sent = (string) $row['sentiment'];
            $cnt = (int) $row['cnt'];
            if (!isset($matrixByTopic[$tid])) {
                continue;
            }
            if ($sent === 'Positive') {
                $matrixByTopic[$tid]['positive'] = $cnt;
                $posLabels += $cnt;
            } elseif ($sent === 'Negative') {
                $matrixByTopic[$tid]['negative'] = $cnt;
                $negLabels += $cnt;
            } else {
                $matrixByTopic[$tid]['neutral'] = $cnt;
                $neuLabels += $cnt;
            }
        }

        $totalLabels = $posLabels + $neuLabels + $negLabels;
        $pctPos = $totalLabels > 0 ? (int) round(($posLabels / $totalLabels) * 100) : 0;
        $pctNeg = $totalLabels > 0 ? (int) round(($negLabels / $totalLabels) * 100) : 0;
        $pctNeu = $totalLabels > 0 ? max(0, 100 - $pctPos - $pctNeg) : 0;

        $aspectSentimentMatrix = [];
        $insights = [];
        foreach ($matrixByTopic as $item) {
            $tot = $item['positive'] + $item['neutral'] + $item['negative'];
            $item['total'] = $tot;
            $aspectSentimentMatrix[] = $item;

            if ($item['negative'] > 0) {
                $negRate = $tot > 0 ? (int) round(($item['negative'] / $tot) * 100) : 0;
                $insights[] = [
                    'priority' => $item['negative'] >= 3 || $negRate >= 40 ? 'Ưu tiên cao' : 'Cần theo dõi',
                    'topic_id' => $item['topic_id'],
                    'topic_name' => $item['topic_name'],
                    'title' => sprintf('"%s" có %d nhận xét Tiêu cực', $item['topic_name'], $item['negative']),
                    'metric' => sprintf('%d Tiêu cực / %d lượt nhắc (%d%% chê · %d khen)', $item['negative'], $tot, $negRate, $item['positive']),
                    'action' => sprintf('Bấm vào cột Tiêu cực của "%s" để xem chi tiết nhận xét của khách hàng và cải thiện.', $item['topic_name']),
                    'neg_count' => $item['negative'],
                ];
            }
        }
        usort($insights, static fn (array $a, array $b): int => $b['neg_count'] <=> $a['neg_count']);

        $reviews = $this->listReviews(['product_code' => $code, 'limit' => 300]);
        $mismatchCount = 0;
        foreach ($reviews as $rv) {
            if (!empty($rv['is_mismatch'])) {
                $mismatchCount++;
            }
        }

        $sampleScope = null;
        if (!empty($placeRow['last_sample_scope_json']) && is_string($placeRow['last_sample_scope_json'])) {
            $decodedScope = json_decode($placeRow['last_sample_scope_json'], true);
            if (is_array($decodedScope)) {
                $sampleScope = $decodedScope;
            }
        }

        // Lấy danh sách các bộ chủ đề chuẩn để hiển thị trên Bộ chuyển đổi Chủ đề động
        $tsListStmt = $this->pdo->query(
            "SELECT ts.id, ts.name, ts.domain, COUNT(t.id) AS topic_count
               FROM topic_sets ts
               JOIN topics t ON t.topic_set_id = ts.id AND t.is_active = 1
              GROUP BY ts.id, ts.name, ts.domain
              ORDER BY FIELD(ts.name, 'Ẩm thực', 'Lưu trú', 'Mua sắm', 'Dịch vụ & Công cộng', 'Toàn năng (Google Maps)') DESC, ts.id ASC"
        );
        $availableTopicSets = $tsListStmt->fetchAll();

        return [
            'place' => [
                'product_code' => $code,
                'name' => (string) $placeRow['name'],
                'domain' => (string) $placeRow['domain'],
                'place_category' => (string) ($placeRow['place_category'] ?? ''),
                'topic_set_id' => $tsId,
                'topic_set_name' => (string) ($placeRow['topic_set_name'] ?? 'Toàn năng (Google Maps)'),
                'address' => (string) ($placeRow['address'] ?? ''),
                'source_url' => (string) ($placeRow['source_url'] ?? ''),
                'external_rating' => $placeRow['external_rating'] !== null ? round((float) $placeRow['external_rating'], 1) : null,
                'total_reviews_external' => $placeRow['total_reviews_external'] !== null ? (int) $placeRow['total_reviews_external'] : null,
                'latitude' => $placeRow['latitude'] !== null ? (float) $placeRow['latitude'] : null,
                'longitude' => $placeRow['longitude'] !== null ? (float) $placeRow['longitude'] : null,
                'image_url' => (string) ($placeRow['image_url'] ?? ''),
                'last_synced_at' => $placeRow['last_synced_at'] !== null ? (string) $placeRow['last_synced_at'] : null,
                'last_viewed_at' => $placeRow['last_viewed_at'] !== null ? (string) $placeRow['last_viewed_at'] : null,
                'sample_scope' => $sampleScope,
            ],
            'kpis' => [
                'total_reviews' => $totalReviews,
                'text_analyzed_count' => $textAnalyzedCount,
                'star_only_count' => $starOnlyCount,
                'total_labels' => $totalLabels,
                'positive_labels' => $posLabels,
                'neutral_labels' => $neuLabels,
                'negative_labels' => $negLabels,
                'pct_positive' => $pctPos,
                'pct_neutral' => $pctNeu,
                'pct_negative' => $pctNeg,
                'avg_rating' => $avgRating,
                'external_rating' => $placeRow['external_rating'] !== null ? round((float) $placeRow['external_rating'], 1) : null,
                'total_reviews_external' => $placeRow['total_reviews_external'] !== null ? (int) $placeRow['total_reviews_external'] : null,
                'mismatch_count' => $mismatchCount,
                'low_sample_warning' => $totalReviews > 0 && $totalReviews < 5,
            ],
            'star_distribution' => $starDistribution,
            'aspect_sentiment_matrix' => $aspectSentimentMatrix,
            'available_topic_sets' => $availableTopicSets,
            'insights' => array_slice($insights, 0, 5),
            'reviews' => $reviews,
        ];
    }

    // =========================================================================
    // 5. QUẢN TRỊ NHÃN, PHẢN HỒI ADMIN & XÓA (trong Drawer admin.php)
    // =========================================================================

    public function upsertManualLabel(
        int $reviewId,
        int $topicId,
        string $sentiment,
        ?string $evidence,
        bool $isConfirmed = true
    ): int {
        if (!in_array($sentiment, ['Positive', 'Negative', 'Neutral'], true)) {
            throw new InvalidArgumentException('Cảm xúc phải là Positive, Negative hoặc Neutral.');
        }

        $revStmt = $this->pdo->prepare('SELECT content FROM reviews WHERE id = :id');
        $revStmt->execute([':id' => $reviewId]);
        $content = $revStmt->fetchColumn();
        if (!is_string($content)) {
            throw new InvalidArgumentException('Không tìm thấy đánh giá #' . $reviewId);
        }

        $evClean = $evidence !== null && trim($evidence) !== '' ? trim($evidence) : null;
        [$start, $end] = Highlighter::locateSubstringSpan($content, $evClean);

        $existingStmt = $this->pdo->prepare(
            'SELECT * FROM review_labels WHERE review_id = :rid AND topic_id = :tid AND sentiment = :sent LIMIT 1'
        );
        $existingStmt->execute([':rid' => $reviewId, ':tid' => $topicId, ':sent' => $sentiment]);
        $existing = $existingStmt->fetch();

        $this->pdo->beginTransaction();
        try {
            if (is_array($existing)) {
                $labelId = (int) $existing['id'];
                $this->pdo->prepare(
                    "UPDATE review_labels
                        SET evidence = :ev,
                            evidence_start = :estart,
                            evidence_end = :eend,
                            source = 'manual',
                            is_confirmed = :conf,
                            confirmed_at = IF(:conf2 = 1, NOW(), NULL)
                      WHERE id = :id"
                )->execute([
                    ':ev' => $evClean,
                    ':estart' => $start,
                    ':eend' => $end,
                    ':conf' => $isConfirmed ? 1 : 0,
                    ':conf2' => $isConfirmed ? 1 : 0,
                    ':id' => $labelId,
                ]);
                $this->writeEditLog($reviewId, $labelId, 'update', $existing, [
                    'topic_id' => $topicId,
                    'sentiment' => $sentiment,
                    'evidence' => $evClean,
                    'is_confirmed' => $isConfirmed ? 1 : 0,
                ]);
            } else {
                $this->pdo->prepare(
                    "INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
                     VALUES (:rid, :tid, :sent, :ev, :estart, :eend, 'manual', :conf, IF(:conf2 = 1, NOW(), NULL))"
                )->execute([
                    ':rid' => $reviewId,
                    ':tid' => $topicId,
                    ':sent' => $sentiment,
                    ':ev' => $evClean,
                    ':estart' => $start,
                    ':eend' => $end,
                    ':conf' => $isConfirmed ? 1 : 0,
                    ':conf2' => $isConfirmed ? 1 : 0,
                ]);
                $labelId = (int) $this->pdo->lastInsertId();
                $this->writeEditLog($reviewId, $labelId, 'create', null, [
                    'topic_id' => $topicId,
                    'sentiment' => $sentiment,
                    'evidence' => $evClean,
                    'is_confirmed' => $isConfirmed ? 1 : 0,
                ]);
            }

            $this->pdo->prepare(
                "UPDATE reviews SET analysis_status = IF(analysis_status IN ('pending','error','unclassified'), 'manual', analysis_status) WHERE id = :id"
            )->execute([':id' => $reviewId]);

            $this->pdo->commit();
            return $labelId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function setLabelConfirmed(int $labelId, bool $confirmed): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM review_labels WHERE id = :id');
        $stmt->execute([':id' => $labelId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new InvalidArgumentException('Không tìm thấy nhãn #' . $labelId);
        }

        $this->pdo->prepare(
            'UPDATE review_labels SET is_confirmed = :c, confirmed_at = IF(:c2 = 1, NOW(), NULL) WHERE id = :id'
        )->execute([
            ':c' => $confirmed ? 1 : 0,
            ':c2' => $confirmed ? 1 : 0,
            ':id' => $labelId,
        ]);

        $this->writeEditLog(
            (int) $row['review_id'],
            $labelId,
            $confirmed ? 'confirm' : 'unconfirm',
            ['is_confirmed' => (int) $row['is_confirmed']],
            ['is_confirmed' => $confirmed ? 1 : 0]
        );
    }

    public function deleteLabel(int $labelId): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM review_labels WHERE id = :id');
        $stmt->execute([':id' => $labelId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new InvalidArgumentException('Không tìm thấy nhãn #' . $labelId);
        }

        $this->pdo->prepare('DELETE FROM review_labels WHERE id = :id')->execute([':id' => $labelId]);
        $this->writeEditLog((int) $row['review_id'], $labelId, 'delete', $row, null);
    }

    public function saveAdminReply(int $reviewId, string $replyText, string $workflowStatus = 'Resolved'): void
    {
        if (!in_array($workflowStatus, ['Pending', 'Resolved'], true)) {
            $workflowStatus = 'Resolved';
        }
        $cleanReply = trim($replyText);

        $this->pdo->prepare(
            "INSERT INTO review_meta (review_id, admin_reply, admin_replied_at, workflow_status)
             VALUES (:rid, :reply, IF(:reply2 <> '', NOW(), NULL), :wf)
             ON DUPLICATE KEY UPDATE
               admin_reply = VALUES(admin_reply),
               admin_replied_at = IF(VALUES(admin_reply) <> '', NOW(), admin_replied_at),
               workflow_status = VALUES(workflow_status)"
        )->execute([
            ':rid' => $reviewId,
            ':reply' => $cleanReply !== '' ? $cleanReply : null,
            ':reply2' => $cleanReply,
            ':wf' => $workflowStatus,
        ]);
    }

    public function deleteReview(int $reviewId): void
    {
        $this->pdo->prepare('DELETE FROM reviews WHERE id = :id')->execute([':id' => $reviewId]);
    }

    /**
     * Gọi LLM thực tế phân tích hàng loạt các câu đang ở trạng thái `pending` trong MySQL.
     *
     * @return array{processed: int, ok_count: int, unclassified_count: int, error_count: int, remaining_pending: int, last_message: string}
     */
    public function analyzePendingBatch(int $limit, PythonClient $pythonClient): array
    {
        $safeLimit = max(1, min(15, $limit));
        $stmt = $this->pdo->query(
            "SELECT id FROM reviews WHERE analysis_status IN ('pending', 'error') ORDER BY id ASC LIMIT {$safeLimit}"
        );
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $stmt->fetchAll());

        $okCount = 0;
        $unclassCount = 0;
        $errCount = 0;
        $lastMsg = 'Không còn câu nhận xét nào đang chờ phân tích.';

        foreach ($ids as $rid) {
            $out = $this->analyzeSingleReview($rid, $pythonClient);
            $lastMsg = $out['message'];
            if (!$out['ok']) {
                $errCount++;
                break;
            }
            if ($out['labels_saved'] > 0) {
                $okCount++;
            } else {
                $unclassCount++;
            }
        }

        $remaining = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM reviews WHERE analysis_status = 'pending'"
        )->fetchColumn();

        return [
            'processed' => $okCount + $unclassCount + $errCount,
            'ok_count' => $okCount,
            'unclassified_count' => $unclassCount,
            'error_count' => $errCount,
            'remaining_pending' => $remaining,
            'last_message' => $lastMsg,
        ];
    }

    // =========================================================================
    // HELPER NỘI BỘ
    // =========================================================================

    /**
     * @param array<int, int> $reviewIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function fetchLabelsForReviewIds(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT rl.*, t.name AS topic_name
               FROM review_labels rl
               JOIN topics t ON t.id = rl.topic_id
              WHERE rl.review_id IN ({$placeholders})
              ORDER BY rl.evidence_start ASC, rl.id ASC"
        );
        $stmt->execute(array_values($reviewIds));

        $grouped = [];
        foreach ($stmt->fetchAll() as $lb) {
            $grouped[(int) $lb['review_id']][] = [
                'id' => (int) $lb['id'],
                'topic_id' => (int) $lb['topic_id'],
                'topic_name' => (string) $lb['topic_name'],
                'sentiment' => (string) $lb['sentiment'],
                'evidence' => $lb['evidence'] !== null ? (string) $lb['evidence'] : '',
                'evidence_start' => $lb['evidence_start'] !== null ? (int) $lb['evidence_start'] : null,
                'evidence_end' => $lb['evidence_end'] !== null ? (int) $lb['evidence_end'] : null,
                'source' => (string) $lb['source'],
                'is_confirmed' => (int) $lb['is_confirmed'] === 1,
            ];
        }
        return $grouped;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $labels
     * @return array<string, mixed>
     */
    private function hydrateReviewRow(array $row, array $labels): array
    {
        $images = [];
        if (!empty($row['images_json']) && is_string($row['images_json'])) {
            $decoded = json_decode($row['images_json'], true);
            if (is_array($decoded)) {
                $images = array_values(array_filter($decoded, 'is_string'));
            }
        }

        $pos = 0;
        $neg = 0;
        foreach ($labels as $lb) {
            if ($lb['sentiment'] === 'Positive') {
                $pos++;
            } elseif ($lb['sentiment'] === 'Negative') {
                $neg++;
            }
        }
        $rating = (int) ($row['rating'] ?? 5);
        $isStarOnly = ((string) $row['analysis_status'] === 'star_only') || ((string) $row['content'] === '[Chỉ đánh giá sao]');
        $isMismatch = false;
        $mismatchReason = '';
        if (!$isStarOnly) {
            if ($rating >= 4 && $neg > 0) {
                $isMismatch = true;
                $mismatchReason = "Chấm {$rating}★ nhưng có nhận xét Tiêu cực";
            } elseif ($rating <= 2 && $pos > 0) {
                $isMismatch = true;
                $mismatchReason = "Chấm {$rating}★ nhưng có nhận xét Tích cực";
            }
        }

        if ($pos === 0 && $neg === 0) {
            $overall = $rating >= 4 ? 'Positive' : ($rating <= 2 ? 'Negative' : 'Neutral');
        } elseif ($neg > $pos) {
            $overall = 'Negative';
        } elseif ($pos > $neg) {
            $overall = 'Positive';
        } else {
            $overall = $rating <= 3 ? 'Negative' : 'Neutral';
        }

        return [
            'id' => (int) $row['id'],
            'batch_id' => (int) $row['batch_id'],
            'product_code' => (string) $row['product_code'],
            'product_name' => (string) ($row['product_name'] ?? ($row['product_code'] !== '' ? 'Sản phẩm ' . $row['product_code'] : 'Sản phẩm chung')),
            'place_category' => (string) ($row['place_category'] ?? ''),
            'domain' => (string) ($row['batch_domain'] ?? 'Sản phẩm chung'),
            'author_name' => (string) ($row['author_name'] ?? 'Khách hàng'),
            'rating' => $rating,
            'variant_label' => (string) ($row['variant_label'] ?? 'Tiêu chuẩn'),
            'content' => (string) $row['content'],
            'highlighted_html' => Highlighter::renderHighlightedContent((string) $row['content'], $labels),
            'images' => $images,
            'analysis_status' => (string) $row['analysis_status'],
            'is_star_only' => $isStarOnly,
            'is_mismatch' => $isMismatch,
            'mismatch_reason' => $mismatchReason,
            'error_message' => $row['error_message'] !== null ? (string) $row['error_message'] : null,
            'provider' => $row['provider'] !== null ? (string) $row['provider'] : null,
            'model' => $row['model'] !== null ? (string) $row['model'] : null,
            'workflow_status' => (string) ($row['workflow_status'] ?? 'Pending'),
            'admin_reply' => $row['admin_reply'] !== null ? (string) $row['admin_reply'] : null,
            'admin_replied_at' => $row['admin_replied_at'] !== null ? (string) $row['admin_replied_at'] : null,
            'overall_sentiment' => $overall,
            'labels' => $labels,
            'created_at' => (string) ($row['review_time'] ?? $row['created_at']),
        ];
    }

    /**
     * @param array<int, array{name: string, description: string}> $defaultTopics
     */
    private function findOrCreateTopicSetForDomain(string $domain, array $defaultTopics): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM topic_sets WHERE domain = :domain ORDER BY id ASC LIMIT 1');
        $stmt->execute([':domain' => $domain]);
        $existingId = $stmt->fetchColumn();
        if ($existingId !== false) {
            return (int) $existingId;
        }

        $setName = 'Bộ chủ đề ' . $domain;
        $checkName = $this->pdo->prepare('SELECT id FROM topic_sets WHERE name = :name LIMIT 1');
        $checkName->execute([':name' => $setName]);
        $sameName = $checkName->fetchColumn();
        if ($sameName !== false) {
            return (int) $sameName;
        }

        $insSet = $this->pdo->prepare(
            'INSERT INTO topic_sets (name, domain, description) VALUES (:name, :domain, :desc)'
        );
        $insSet->execute([
            ':name' => $setName,
            ':domain' => $domain,
            ':desc' => 'Bộ chủ đề tự động khởi tạo cho ngành hàng ' . $domain,
        ]);
        $tsId = (int) $this->pdo->lastInsertId();

        $insTopic = $this->pdo->prepare(
            'INSERT IGNORE INTO topics (topic_set_id, name, description, sort_order, is_active)
             VALUES (:sid, :name, :desc, :ord, 1)'
        );
        foreach ($defaultTopics as $idx => $t) {
            $insTopic->execute([
                ':sid' => $tsId,
                ':name' => $t['name'],
                ':desc' => $t['description'],
                ':ord' => $idx + 1,
            ]);
        }

        return $tsId;
    }

    private function ensureBatchForDomain(string $domain, int $topicSetId): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM batches WHERE topic_set_id = :tsid ORDER BY id ASC LIMIT 1');
        $stmt->execute([':tsid' => $topicSetId]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }

        $ins = $this->pdo->prepare(
            "INSERT INTO batches (name, domain, topic_set_id, status, note)
             VALUES (:name, :domain, :tsid, 'imported', 'Đợt tiếp nhận đánh giá trực tiếp từ Web PHP')"
        );
        $ins->execute([
            ':name' => 'Đánh giá ' . $domain,
            ':domain' => $domain,
            ':tsid' => $topicSetId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array{name: string, description: string}>
     */
    private function parseTopicNames(string $csv): array
    {
        if ($csv === '') {
            return [];
        }
        $parts = preg_split('/[,;\n]+/u', $csv) ?: [];
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $clean = trim($p);
            if ($clean === '') {
                continue;
            }
            $key = mb_strtolower($clean, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['name' => mb_substr($clean, 0, 100, 'UTF-8'), 'description' => $clean];
        }
        return $out;
    }

    /**
     * @param array<string, mixed>|null $oldVal
     * @param array<string, mixed>|null $newVal
     */
    private function writeEditLog(int $reviewId, ?int $labelId, string $action, ?array $oldVal, ?array $newVal): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO label_edit_logs (review_id, label_id, action, old_value, new_value, editor)
             VALUES (:rid, :lid, :act, :oldv, :newv, 'admin')"
        );
        $stmt->execute([
            ':rid' => $reviewId,
            ':lid' => $labelId,
            ':act' => $action,
            ':oldv' => $oldVal !== null ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : null,
            ':newv' => $newVal !== null ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}
