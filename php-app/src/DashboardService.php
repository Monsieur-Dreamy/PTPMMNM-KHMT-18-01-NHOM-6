<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Dịch vụ dữ liệu chuyên biệt cho giao diện Dashboard mới:
 * - Xác thực người dùng PHP Session + MySQL (users)
 * - Tổng quan địa điểm, tỷ lệ Khen/Chê/Trung lập đồng nhất 100%, điểm nổi bật & so sánh khu vực cùng chủ đề
 * - Đánh giá tiêu biểu (Focus Mode) & Phân trang chuẩn 20 bài/trang (LIMIT/OFFSET)
 * - Dữ liệu bản đồ Leaflet 2 bước & So sánh đối xứng 2 địa điểm cùng chủ đề
 */
final class DashboardService
{
    private PDO $pdo;
    private static bool $checked = false;

    /**
     * Biểu thức SQL xác định cảm xúc tổng của 1 bài đánh giá (đồng nhất giữa Donut, Focus Mode và Danh sách).
     */
    private const REVIEW_SENTIMENT_SQL = "
        CASE
            WHEN COALESCE(lbl_agg.neg_cnt, 0) > COALESCE(lbl_agg.pos_cnt, 0) THEN 'Negative'
            WHEN COALESCE(lbl_agg.pos_cnt, 0) > COALESCE(lbl_agg.neg_cnt, 0) THEN 'Positive'
            WHEN COALESCE(lbl_agg.pos_cnt, 0) > 0 AND COALESCE(lbl_agg.pos_cnt, 0) = COALESCE(lbl_agg.neg_cnt, 0) THEN
                CASE WHEN COALESCE(rm.rating, 5) <= 3 THEN 'Negative' ELSE 'Neutral' END
            WHEN COALESCE(lbl_agg.neu_cnt, 0) > 0 THEN 'Neutral'
            WHEN COALESCE(rm.rating, 5) >= 4 THEN 'Positive'
            WHEN COALESCE(rm.rating, 5) <= 2 THEN 'Negative'
            ELSE 'Neutral'
        END
    ";

    private const LABEL_AGG_JOIN_SQL = "
        LEFT JOIN (
            SELECT review_id,
                   SUM(CASE WHEN sentiment = 'Positive' THEN 1 ELSE 0 END) AS pos_cnt,
                   SUM(CASE WHEN sentiment = 'Negative' THEN 1 ELSE 0 END) AS neg_cnt,
                   SUM(CASE WHEN sentiment = 'Neutral'  THEN 1 ELSE 0 END) AS neu_cnt
              FROM review_labels
             GROUP BY review_id
        ) lbl_agg ON lbl_agg.review_id = r.id
    ";

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        if (self::$checked) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS users (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                full_name     VARCHAR(120) NOT NULL,
                email         VARCHAR(190) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_users_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );

        // Đảm bảo bảng products có đủ cột tọa độ latitude / longitude an toàn trên mọi bản ghi cũ
        $colStmt = $this->pdo->query(
            "SELECT COLUMN_NAME
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'products'
                AND COLUMN_NAME IN ('latitude', 'longitude')"
        );
        $cols = $colStmt ? $colStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (!in_array('latitude', $cols, true)) {
            $this->pdo->exec('ALTER TABLE products ADD COLUMN latitude DECIMAL(10,7) NULL');
        }
        if (!in_array('longitude', $cols, true)) {
            $this->pdo->exec('ALTER TABLE products ADD COLUMN longitude DECIMAL(10,7) NULL');
        }

        self::$checked = true;
    }

    // =========================================================================
    // 1. ĐĂNG KÝ / ĐĂNG NHẬP NGƯỜI DÙNG (PHP SESSION + MYSQL)
    // =========================================================================

    /**
     * @return array{id: int, full_name: string, email: string, created_at: string}
     */
    public function registerUser(string $fullName, string $email, string $password): array
    {
        $cleanName = trim(preg_replace('/\s+/u', ' ', $fullName) ?? $fullName);
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');

        if (mb_strlen($cleanName, 'UTF-8') < 2) {
            throw new InvalidArgumentException('Họ và tên phải có ít nhất 2 ký tự.');
        }
        if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Địa chỉ email không hợp lệ.');
        }
        if (mb_strlen($password, 'UTF-8') < 6) {
            throw new InvalidArgumentException('Mật khẩu phải có ít nhất 6 ký tự.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO users (full_name, email, password_hash, role) VALUES (:name, :email, :hash, 'user')"
            );
            $stmt->execute([
                ':name' => mb_substr($cleanName, 0, 120, 'UTF-8'),
                ':email' => mb_substr($cleanEmail, 0, 190, 'UTF-8'),
                ':hash' => $hash,
            ]);
            $uid = (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Email này đã được sử dụng. Vui lòng đăng nhập hoặc dùng email khác.');
            }
            throw $e;
        }

        return $this->getUserById($uid) ?? [
            'id' => $uid,
            'full_name' => $cleanName,
            'email' => $cleanEmail,
            'role' => 'user',
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array{id: int, full_name: string, email: string, role: string, created_at: string}
     */
    public function loginUser(string $email, string $password): array
    {
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        if ($cleanEmail === '' || $password === '') {
            throw new InvalidArgumentException('Vui lòng nhập đầy đủ email và mật khẩu.');
        }

        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $cleanEmail]);
        $row = $stmt->fetch();

        if (!is_array($row) || !password_verify($password, (string) $row['password_hash'])) {
            throw new InvalidArgumentException('Email hoặc mật khẩu không chính xác.');
        }

        return [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'role' => (string) ($row['role'] ?? 'user'),
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * @return array{id: int, full_name: string, email: string, role: string, created_at: string}|null
     */
    public function getUserById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'role' => (string) ($row['role'] ?? 'user'),
            'created_at' => (string) $row['created_at'],
        ];
    }

    // =========================================================================
    // 2. TỔNG QUAN ĐỊA ĐIỂM (OVERVIEW + HIGHLIGHTS + PEER BENCHMARK)
    // =========================================================================

    /**
     * Chuẩn hóa nhãn chủ đề hiển thị ngắn gọn, thân thiện trên Header và Bản đồ.
     */
    private function friendlyTopicSetLabel(?string $rawName, ?string $domain = null): string
    {
        $n = trim((string) $rawName);
        if ($n === '' || $n === 'Quán ăn Google Maps') {
            $d = trim((string) $domain);
            if (in_array($d, ['Quán ăn', 'Đồ ăn', 'Ẩm thực'], true) || $n === 'Quán ăn Google Maps') {
                return 'Ẩm thực';
            }
            return $d !== '' && $d !== 'Universal' ? $d : 'Toàn năng';
        }
        if ($n === 'Toàn năng (Google Maps)') {
            return 'Toàn năng';
        }
        return $n;
    }

    /**
     * Trả về danh sách các topic_set_id cùng nhóm chủ đề (hỗ trợ gộp bộ cũ 'Quán ăn Google Maps' và bộ mới 'Ẩm thực').
     *
     * @return array<int, int>
     */
    private function resolvePeerTopicSetIds(int $topicSetId, string $friendlyLabel): array
    {
        if ($friendlyLabel === 'Ẩm thực') {
            $stmt = $this->pdo->query(
                "SELECT id FROM topic_sets WHERE name IN ('Ẩm thực', 'Quán ăn Google Maps') OR domain IN ('Ẩm thực', 'Quán ăn')"
            );
            $ids = array_map('intval', $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []);
            if ($topicSetId > 0 && !in_array($topicSetId, $ids, true)) {
                $ids[] = $topicSetId;
            }
            return $ids !== [] ? array_values(array_unique($ids)) : [$topicSetId];
        }
        return $topicSetId > 0 ? [$topicSetId] : [];
    }

    /**
     * Danh sách địa điểm đã phân tích phục vụ dropdown Header.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAnalyzedPlaces(int $limit = 500): array
    {
        $safeLimit = max(1, min(1000, $limit));
        $stmt = $this->pdo->query(
            "SELECT p.product_code, p.name, p.domain, p.place_category, p.address,
                    p.latitude, p.longitude, p.external_rating,
                    p.topic_set_id, ts.name AS topic_set_name,
                    p.last_viewed_at,
                    COUNT(r.id) AS total_reviews,
                    ROUND(AVG(COALESCE(rm.rating, 5)), 1) AS sample_avg_rating
               FROM products p
               LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
               LEFT JOIN reviews r ON r.product_code = p.product_code
               LEFT JOIN review_meta rm ON rm.review_id = r.id
              WHERE p.source_url IS NOT NULL
              GROUP BY p.id
              ORDER BY (p.last_viewed_at IS NULL) ASC, p.last_viewed_at DESC, p.id DESC
              LIMIT {$safeLimit}"
        );
        $rows = $stmt ? $stmt->fetchAll() : [];
        $out = [];
        foreach ($rows as $r) {
            $sampleAvg = $r['sample_avg_rating'] !== null ? (float) $r['sample_avg_rating'] : 0.0;
            $ext = $r['external_rating'] !== null ? round((float) $r['external_rating'], 1) : null;
            $friendlyTopic = $this->friendlyTopicSetLabel(
                isset($r['topic_set_name']) ? (string) $r['topic_set_name'] : null,
                isset($r['domain']) ? (string) $r['domain'] : null
            );
            $out[] = [
                'product_code' => (string) $r['product_code'],
                'name' => (string) $r['name'],
                'address' => (string) ($r['address'] ?? ''),
                'place_category' => (string) ($r['place_category'] ?? ''),
                'topic_set_id' => $r['topic_set_id'] !== null ? (int) $r['topic_set_id'] : null,
                'topic_label' => $friendlyTopic,
                'avg_rating' => $sampleAvg > 0 ? $sampleAvg : ($ext ?? 0.0),
                'external_rating' => $ext,
                'total_reviews' => (int) ($r['total_reviews'] ?? 0),
                'lat' => $r['latitude'] !== null ? (float) $r['latitude'] : null,
                'lng' => $r['longitude'] !== null ? (float) $r['longitude'] : null,
            ];
        }
        return $out;
    }

    /**
     * Dữ liệu tổng quan đầy đủ cho endpoint `api.php?action=overview`.
     *
     * @return array<string, mixed>
     */
    public function getOverview(string $requestedCode = '', bool $touchViewed = false): array
    {
        $places = $this->listAnalyzedPlaces(500);
        $code = trim($requestedCode);
        if ($code === '' && $places !== []) {
            $code = (string) $places[0]['product_code'];
        }

        if ($code !== '' && $touchViewed) {
            $this->pdo->prepare(
                'UPDATE products SET last_viewed_at = NOW() WHERE product_code = :code AND source_url IS NOT NULL'
            )->execute([':code' => $code]);
            $places = $this->listAnalyzedPlaces(500);
        }

        $tsStmt = $this->pdo->query(
            "SELECT ts.id, ts.name, ts.domain, COUNT(t.id) AS topic_count
               FROM topic_sets ts
               JOIN topics t ON t.topic_set_id = ts.id AND t.is_active = 1
              WHERE ts.name IN ('Ẩm thực', 'Lưu trú', 'Mua sắm', 'Dịch vụ & Công cộng', 'Toàn năng (Google Maps)')
              GROUP BY ts.id, ts.name, ts.domain
              ORDER BY FIELD(ts.name, 'Ẩm thực', 'Lưu trú', 'Mua sắm', 'Dịch vụ & Công cộng', 'Toàn năng (Google Maps)') ASC"
        );
        $topicSets = [];
        foreach (($tsStmt ? $tsStmt->fetchAll() : []) as $ts) {
            $topicSets[] = [
                'id' => (int) $ts['id'],
                'name' => (string) $ts['name'],
                'label' => $this->friendlyTopicSetLabel((string) $ts['name'], (string) $ts['domain']),
                'topic_count' => (int) $ts['topic_count'],
            ];
        }

        if ($code === '') {
            return [
                'selected_code' => '',
                'places' => [],
                'topic_sets' => $topicSets,
                'place' => null,
            ];
        }

        $placeSummary = $this->buildPlaceCoreStats($code);
        if ($placeSummary === null && $places !== []) {
            $code = (string) $places[0]['product_code'];
            $placeSummary = $this->buildPlaceCoreStats($code);
        }

        if ($placeSummary === null) {
            return [
                'selected_code' => '',
                'places' => $places,
                'topic_sets' => $topicSets,
                'place' => null,
            ];
        }

        $peerBenchmark = $this->buildPeerBenchmark(
            $code,
            (int) $placeSummary['topic_set_id'],
            (string) $placeSummary['topic_label'],
            (float) $placeSummary['avg_rating'],
            $placeSummary['criteria'],
            $placeSummary['lat'],
            $placeSummary['lng']
        );

        return [
            'selected_code' => $code,
            'places' => $places,
            'topic_sets' => $topicSets,
            'place' => $placeSummary,
            'peer_benchmark' => $peerBenchmark,
        ];
    }

    /**
     * Tính thông tin lõi + tỷ lệ Khen/Chê/Trung lập + điểm nổi bật cho 1 địa điểm.
     * Ưu tiên đọc trực tiếp từ `place_summary_cache` (<10ms); nếu chưa có cache thì tính và tự lưu cache.
     *
     * @return array<string, mixed>|null
     */
    public function buildPlaceCoreStats(string $productCode, bool $preferCache = true): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, ts.name AS topic_set_name
               FROM products p
               LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
              WHERE p.product_code = :code AND p.source_url IS NOT NULL
              LIMIT 1'
        );
        $stmt->execute([':code' => $productCode]);
        $p = $stmt->fetch();
        if (!is_array($p)) {
            return null;
        }

        $tsId = $p['topic_set_id'] !== null ? (int) $p['topic_set_id'] : 0;
        if ($tsId <= 0) {
            $tsId = (int) ($this->pdo->query("SELECT id FROM topic_sets WHERE name = 'Toàn năng (Google Maps)' LIMIT 1")->fetchColumn() ?: 0);
        }

        $friendlyTopic = $this->friendlyTopicSetLabel(
            isset($p['topic_set_name']) ? (string) $p['topic_set_name'] : null,
            isset($p['domain']) ? (string) $p['domain'] : null
        );
        $lat = $p['latitude'] !== null ? (float) $p['latitude'] : null;
        $lng = $p['longitude'] !== null ? (float) $p['longitude'] : null;
        $extRating = $p['external_rating'] !== null ? round((float) $p['external_rating'], 1) : null;

        if ($preferCache) {
            $cStmt = $this->pdo->prepare(
                'SELECT total_reviews, pos_count, neg_count, neu_count, avg_rating, summary_json
                   FROM place_summary_cache
                  WHERE product_code = :code
                  LIMIT 1'
            );
            $cStmt->execute([':code' => $productCode]);
            $cached = $cStmt->fetch();
            if (is_array($cached) && !empty($cached['summary_json'])) {
                $decoded = json_decode((string) $cached['summary_json'], true);
                if (is_array($decoded) && isset($decoded['sentiments'], $decoded['criteria'], $decoded['highlights'])) {
                    $cAvg = round((float) $cached['avg_rating'], 1);
                    return [
                        'product_code' => (string) $p['product_code'],
                        'name' => (string) $p['name'],
                        'address' => (string) ($p['address'] ?? ''),
                        'place_category' => (string) ($p['place_category'] ?? ''),
                        'topic_set_id' => $tsId,
                        'topic_set_name' => (string) ($p['topic_set_name'] ?? ''),
                        'topic_label' => $friendlyTopic,
                        'lat' => $lat,
                        'lng' => $lng,
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'avg_rating' => $cAvg > 0 ? $cAvg : ($extRating ?? 0.0),
                        'sample_avg_rating' => $cAvg,
                        'external_rating' => $extRating,
                        'total_reviews' => (int) $cached['total_reviews'],
                        'sentiments' => $decoded['sentiments'],
                        'highlights' => $decoded['highlights'],
                        'criteria' => $decoded['criteria'],
                        'from_cache' => true,
                    ];
                }
            }
        }

        $sentExpr = self::REVIEW_SENTIMENT_SQL;
        $aggJoin = self::LABEL_AGG_JOIN_SQL;
        $statSql = "
            SELECT COUNT(*) AS total_reviews,
                   COALESCE(AVG(COALESCE(rm.rating, 5)), 0) AS avg_rating,
                   SUM(CASE WHEN ({$sentExpr}) = 'Positive' THEN 1 ELSE 0 END) AS pos_reviews,
                   SUM(CASE WHEN ({$sentExpr}) = 'Neutral'  THEN 1 ELSE 0 END) AS neu_reviews,
                   SUM(CASE WHEN ({$sentExpr}) = 'Negative' THEN 1 ELSE 0 END) AS neg_reviews
              FROM reviews r
              LEFT JOIN review_meta rm ON rm.review_id = r.id
              {$aggJoin}
             WHERE r.product_code = :code
        ";
        $stStmt = $this->pdo->prepare($statSql);
        $stStmt->execute([':code' => $productCode]);
        $st = $stStmt->fetch() ?: [];

        $total = (int) ($st['total_reviews'] ?? 0);
        $pos = (int) ($st['pos_reviews'] ?? 0);
        $neu = (int) ($st['neu_reviews'] ?? 0);
        $neg = (int) ($st['neg_reviews'] ?? 0);
        $sampleAvg = $total > 0 ? round((float) ($st['avg_rating'] ?? 0), 1) : 0.0;
        $displayAvg = $sampleAvg > 0 ? $sampleAvg : ($extRating ?? 0.0);

        $pctPos = $total > 0 ? round(($pos / $total) * 100, 1) : 0.0;
        $pctNeg = $total > 0 ? round(($neg / $total) * 100, 1) : 0.0;
        $pctNeu = $total > 0 ? round(max(0.0, 100.0 - $pctPos - $pctNeg), 1) : 0.0;

        // Thống kê theo từng tiêu chí/chủ đề của địa điểm
        $tStmt = $this->pdo->prepare(
            'SELECT id, name FROM topics WHERE topic_set_id = :sid AND is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $tStmt->execute([':sid' => $tsId]);
        $topics = $tStmt->fetchAll();

        $byTopic = [];
        foreach ($topics as $t) {
            $tid = (int) $t['id'];
            $byTopic[$tid] = [
                'topic_id' => $tid,
                'topic_name' => (string) $t['name'],
                'positive' => 0,
                'neutral' => 0,
                'negative' => 0,
                'total' => 0,
                'positive_rate' => 0,
            ];
        }

        $lblStmt = $this->pdo->prepare(
            'SELECT rl.topic_id, rl.sentiment, COUNT(DISTINCT r.id) AS cnt
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              WHERE r.product_code = :code
              GROUP BY rl.topic_id, rl.sentiment'
        );
        $lblStmt->execute([':code' => $productCode]);
        foreach ($lblStmt->fetchAll() as $lr) {
            $tid = (int) $lr['topic_id'];
            if (!isset($byTopic[$tid])) {
                continue;
            }
            $s = (string) $lr['sentiment'];
            $c = (int) $lr['cnt'];
            if ($s === 'Positive') {
                $byTopic[$tid]['positive'] = $c;
            } elseif ($s === 'Negative') {
                $byTopic[$tid]['negative'] = $c;
            } else {
                $byTopic[$tid]['neutral'] = $c;
            }
        }

        $criteria = [];
        foreach ($byTopic as $item) {
            $tot = $item['positive'] + $item['neutral'] + $item['negative'];
            $item['total'] = $tot;
            $item['positive_rate'] = $tot > 0 ? (int) round(($item['positive'] / $tot) * 100) : 0;
            $item['aspect_score'] = $tot > 0
                ? round(min(5.0, max(1.0, 1.5 + 3.5 * (($item['positive'] + 0.55 * $item['neutral']) / $tot))), 1)
                : null;
            $criteria[] = $item;
        }

        $highlightsBullets = $this->extractNarrativePoints($productCode, 'Positive', 3);
        $weaknessesBullets = $this->extractNarrativePoints($productCode, 'Negative', 2);

        $result = [
            'product_code' => (string) $p['product_code'],
            'name' => (string) $p['name'],
            'address' => (string) ($p['address'] ?? ''),
            'place_category' => (string) ($p['place_category'] ?? ''),
            'topic_set_id' => $tsId,
            'topic_set_name' => (string) ($p['topic_set_name'] ?? ''),
            'topic_label' => $friendlyTopic,
            'lat' => $lat,
            'lng' => $lng,
            'latitude' => $lat,
            'longitude' => $lng,
            'avg_rating' => $displayAvg,
            'sample_avg_rating' => $sampleAvg,
            'external_rating' => $extRating,
            'total_reviews' => $total,
            'sentiments' => [
                'positive' => $pos,
                'neutral' => $neu,
                'negative' => $neg,
                'pct_positive' => $pctPos,
                'pct_neutral' => $pctNeu,
                'pct_negative' => $pctNeg,
            ],
            'highlights' => [
                'bullets' => $highlightsBullets,
                'strengths' => $highlightsBullets,
                'weaknesses' => $weaknessesBullets,
            ],
            'criteria' => $criteria,
            'from_cache' => false,
        ];

        $this->savePlaceSummaryCache($result);

        return $result;
    }

    /**
     * Lưu / cập nhật bảng `place_summary_cache` từ kết quả vừa tính.
     *
     * @param array<string, mixed> $coreStats
     */
    private function savePlaceSummaryCache(array $coreStats): void
    {
        $summaryJson = json_encode(
            [
                'sentiments' => $coreStats['sentiments'],
                'highlights' => $coreStats['highlights'],
                'criteria' => $coreStats['criteria'],
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        $stmt = $this->pdo->prepare(
            'INSERT INTO place_summary_cache
                (product_code, total_reviews, pos_count, neg_count, neu_count, avg_rating, summary_json, updated_at)
             VALUES (:code, :tot, :pos, :neg, :neu, :avg, :json, NOW())
             ON DUPLICATE KEY UPDATE
                total_reviews = VALUES(total_reviews),
                pos_count     = VALUES(pos_count),
                neg_count     = VALUES(neg_count),
                neu_count     = VALUES(neu_count),
                avg_rating    = VALUES(avg_rating),
                summary_json  = VALUES(summary_json),
                updated_at    = NOW()'
        );
        $stmt->execute([
            ':code' => (string) $coreStats['product_code'],
            ':tot' => (int) $coreStats['total_reviews'],
            ':pos' => (int) ($coreStats['sentiments']['positive'] ?? 0),
            ':neg' => (int) ($coreStats['sentiments']['negative'] ?? 0),
            ':neu' => (int) ($coreStats['sentiments']['neutral'] ?? 0),
            ':avg' => round((float) ($coreStats['avg_rating'] ?? 0), 2),
            ':json' => $summaryJson ?: '{}',
        ]);
    }

    /**
     * Tính lại và cập nhật ngay `place_summary_cache` cho 1 địa điểm.
     *
     * @return array<string, mixed>|null
     */
    public function rebuildPlaceSummaryCache(string $productCode): ?array
    {
        return $this->buildPlaceCoreStats(trim($productCode), false);
    }

    /**
     * Trạng thái chạy AI ngầm cho 1 địa điểm ({total, done, pending, failed}).
     *
     * @return array{total: int, done: int, pending: int, failed: int}
     */
    public function getPlaceAiStatus(string $productCode): array
    {
        $code = trim($productCode);
        if ($code === '') {
            return ['total' => 0, 'done' => 0, 'pending' => 0, 'failed' => 0];
        }
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN ai_status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
                    SUM(CASE WHEN ai_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
                    SUM(CASE WHEN ai_status = 'failed' THEN 1 ELSE 0 END) AS failed_cnt
               FROM reviews
              WHERE product_code = :code"
        );
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch() ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'done' => (int) ($row['done_cnt'] ?? 0),
            'pending' => (int) ($row['pending_cnt'] ?? 0),
            'failed' => (int) ($row['failed_cnt'] ?? 0),
        ];
    }

    /**
     * Trích xuất các câu nhận xét cụ thể (viết thành lời tự nhiên) từ bằng chứng thực tế
     * trong CSDL để hiển thị ở thẻ "Điểm nổi bật" (chỉ điểm khen) và "Điểm mạnh / Điểm yếu" khi so sánh.
     *
     * @return array<int, string>
     */
    private function extractNarrativePoints(string $productCode, string $sentiment, int $limit = 3): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT rl.evidence, t.name AS topic_name, r.content
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
               JOIN topics t ON t.id = rl.topic_id
              WHERE r.product_code = :code
                AND rl.sentiment = :sent
                AND r.analysis_status <> 'star_only'
                AND r.content <> '[Chỉ đánh giá sao]'
              ORDER BY (LOWER(t.name) = 'đánh giá chung') ASC,
                       (CHAR_LENGTH(COALESCE(rl.evidence, '')) BETWEEN 18 AND 130) DESC,
                       CHAR_LENGTH(COALESCE(rl.evidence, '')) DESC,
                       r.id DESC
              LIMIT 40"
        );
        $stmt->execute([':code' => $productCode, ':sent' => $sentiment]);
        $rows = $stmt->fetchAll();

        $results = [];
        $usedTopics = [];
        $seenNorm = [];

        foreach ($rows as $row) {
            if (count($results) >= $limit) {
                break;
            }
            $raw = trim((string) ($row['evidence'] ?? ''));
            if (mb_strlen($raw, 'UTF-8') < 10) {
                $raw = trim((string) ($row['content'] ?? ''));
            }
            $clean = $this->polishNarrativeSentence($raw);
            if ($clean === '') {
                continue;
            }
            $norm = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $clean) ?? '', 'UTF-8');
            if ($norm === '' || isset($seenNorm[$norm])) {
                continue;
            }
            $topicKey = mb_strtolower(trim((string) ($row['topic_name'] ?? '')), 'UTF-8');
            // Ưu tiên mỗi chủ đề 1 ý nổi bật để đa dạng góc nhìn (món ăn, không gian, phục vụ...)
            if (isset($usedTopics[$topicKey]) && count($rows) > $limit) {
                continue;
            }
            $usedTopics[$topicKey] = true;
            $seenNorm[$norm] = true;
            $results[] = $clean;
        }

        // Lượt 2: nếu vẫn chưa đủ số câu, lấy thêm không giới hạn trùng chủ đề
        if (count($results) < $limit) {
            foreach ($rows as $row) {
                if (count($results) >= $limit) {
                    break;
                }
                $raw = trim((string) ($row['evidence'] ?? ''));
                if (mb_strlen($raw, 'UTF-8') < 10) {
                    $raw = trim((string) ($row['content'] ?? ''));
                }
                $clean = $this->polishNarrativeSentence($raw);
                if ($clean === '') {
                    continue;
                }
                $norm = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $clean) ?? '', 'UTF-8');
                if ($norm === '' || isset($seenNorm[$norm])) {
                    continue;
                }
                $seenNorm[$norm] = true;
                $results[] = $clean;
            }
        }

        // Fallback từ câu gốc nếu review chưa có nhãn evidence nhưng có nhận xét chữ đúng chiều sao
        if ($results === []) {
            $starCond = $sentiment === 'Positive' ? 'COALESCE(rm.rating, 5) >= 4' : 'COALESCE(rm.rating, 5) <= 2';
            $fbStmt = $this->pdo->prepare(
                "SELECT r.content
                   FROM reviews r
                   LEFT JOIN review_meta rm ON rm.review_id = r.id
                  WHERE r.product_code = :code
                    AND {$starCond}
                    AND r.analysis_status <> 'star_only'
                    AND r.content <> '[Chỉ đánh giá sao]'
                    AND CHAR_LENGTH(r.content) >= 12
                  ORDER BY CHAR_LENGTH(r.content) DESC
                  LIMIT 10"
            );
            $fbStmt->execute([':code' => $productCode]);
            foreach ($fbStmt->fetchAll() as $fr) {
                if (count($results) >= $limit) {
                    break;
                }
                $clean = $this->polishNarrativeSentence((string) $fr['content']);
                if ($clean !== '') {
                    $results[] = $clean;
                }
            }
        }

        return $results;
    }

    private function polishNarrativeSentence(string $text): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($s === '') {
            return '';
        }
        // Cắt bớt nếu quá dài (> 125 ký tự) theo dấu câu hoặc ranh giới từ
        if (mb_strlen($s, 'UTF-8') > 125) {
            $firstSent = preg_split('/(?<=[.!?])\s+/u', $s, 2)[0] ?? $s;
            if (mb_strlen($firstSent, 'UTF-8') >= 16 && mb_strlen($firstSent, 'UTF-8') <= 125) {
                $s = $firstSent;
            } else {
                $cut = mb_substr($s, 0, 122, 'UTF-8');
                $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
                $s = ($lastSpace !== false && $lastSpace > 40 ? mb_substr($cut, 0, $lastSpace, 'UTF-8') : $cut) . '…';
            }
        }
        // Loại bỏ liên từ nối thừa ở đầu mảnh câu
        $s = preg_replace('/^(nhưng mà|nhưng|tuy nhiên|mỗi tội|chỉ có điều|còn lại|ngoài ra|và|mà)\s+/iu', '', $s) ?? $s;
        $s = trim($s, " ,;:-–—\t\n\r");
        if (mb_strlen($s, 'UTF-8') < 8) {
            return '';
        }
        $first = mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8');
        $rest = mb_substr($s, 1, null, 'UTF-8');
        $s = $first . $rest;
        if (!preg_match('/[.!?…]$/u', $s)) {
            $s .= '.';
        }
        return $s;
    }

    /**
     * So sánh địa điểm hiện tại với trung bình các địa điểm khác CÙNG CHỦ ĐỀ trong bán kính 4 km
     * (tính theo công thức Haversine; tuyệt đối không trả về tên các quán đối chiếu).
     *
     * @param array<int, array<string, mixed>> $placeCriteria
     * @return array<string, mixed>
     */
    private function buildPeerBenchmark(
        string $productCode,
        int $topicSetId,
        string $friendlyLabel,
        float $currentRating,
        array $placeCriteria,
        ?float $placeLat = null,
        ?float $placeLng = null
    ): array {
        $radiusKm = 4.0;
        $peerSetIds = $this->resolvePeerTopicSetIds($topicSetId, $friendlyLabel);
        if ($peerSetIds === []) {
            return [
                'has_peers' => false,
                'peer_count' => 0,
                'radius_km' => 4,
                'within_radius' => false,
                'peer_avg_rating' => 0.0,
                'rating_delta' => 0.0,
                'criteria_deltas' => [],
            ];
        }

        $ph = implode(',', array_fill(0, count($peerSetIds), '?'));
        $peers = [];
        $withinRadius = false;

        // Ưu tiên lọc các quán cùng chủ đề nằm trong bán kính 4 km quanh quán đang chọn
        if ($placeLat !== null && $placeLng !== null) {
            $geoSql = "
                SELECT p.product_code,
                       COALESCE(ROUND(AVG(rm.rating), 2), p.external_rating) AS eff_rating,
                       (6371 * ACOS(LEAST(1, GREATEST(-1,
                           COS(RADIANS(?)) * COS(RADIANS(p.latitude)) * COS(RADIANS(p.longitude) - RADIANS(?))
                           + SIN(RADIANS(?)) * SIN(RADIANS(p.latitude))
                       )))) AS dist_km
                  FROM products p
                  LEFT JOIN reviews r ON r.product_code = p.product_code
                  LEFT JOIN review_meta rm ON rm.review_id = r.id
                 WHERE p.source_url IS NOT NULL
                   AND p.product_code <> ?
                   AND p.topic_set_id IN ({$ph})
                   AND p.latitude IS NOT NULL
                   AND p.longitude IS NOT NULL
                 GROUP BY p.id
                HAVING eff_rating IS NOT NULL AND eff_rating > 0 AND dist_km <= ?
            ";
            $geoParams = array_merge([$placeLat, $placeLng, $placeLat, $productCode], $peerSetIds, [$radiusKm]);
            $gStmt = $this->pdo->prepare($geoSql);
            $gStmt->execute($geoParams);
            $peers = $gStmt->fetchAll();
            if ($peers !== []) {
                $withinRadius = true;
            }
        }

        // Nếu chưa có quán cùng chủ đề nào trong 4 km thì đối chiếu theo toàn khu vực cùng chủ đề
        if ($peers === []) {
            $params = array_merge([$productCode], $peerSetIds);
            $peerSql = "
                SELECT p.product_code,
                       COALESCE(ROUND(AVG(rm.rating), 2), p.external_rating) AS eff_rating
                  FROM products p
                  LEFT JOIN reviews r ON r.product_code = p.product_code
                  LEFT JOIN review_meta rm ON rm.review_id = r.id
                 WHERE p.source_url IS NOT NULL
                   AND p.product_code <> ?
                   AND p.topic_set_id IN ({$ph})
                 GROUP BY p.id
                HAVING eff_rating IS NOT NULL AND eff_rating > 0
            ";
            $stmt = $this->pdo->prepare($peerSql);
            $stmt->execute($params);
            $peers = $stmt->fetchAll();
        }

        $peerCount = count($peers);
        if ($peerCount === 0) {
            return [
                'has_peers' => false,
                'peer_count' => 0,
                'radius_km' => 4,
                'within_radius' => false,
                'peer_avg_rating' => 0.0,
                'rating_delta' => 0.0,
                'criteria_deltas' => [],
            ];
        }

        $sumRating = 0.0;
        $peerCodes = [];
        foreach ($peers as $pr) {
            $sumRating += (float) $pr['eff_rating'];
            $peerCodes[] = (string) $pr['product_code'];
        }
        $peerAvg = round($sumRating / $peerCount, 1);
        $delta = round($currentRating - $peerAvg, 1);

        // Tính tỷ lệ khen trung bình theo từng tiêu chí của đúng nhóm quán trong phạm vi đối chiếu
        $codePh = implode(',', array_fill(0, count($peerCodes), '?'));
        $critSql = "
            SELECT t.name AS topic_name,
                   SUM(CASE WHEN rl.sentiment = 'Positive' THEN 1 ELSE 0 END) AS pos_cnt,
                   COUNT(*) AS tot_cnt
              FROM review_labels rl
              JOIN reviews r ON r.id = rl.review_id
              JOIN topics t ON t.id = rl.topic_id
             WHERE r.product_code IN ({$codePh})
             GROUP BY t.name
        ";
        $cStmt = $this->pdo->prepare($critSql);
        $cStmt->execute($peerCodes);
        $peerTopicRates = [];
        foreach ($cStmt->fetchAll() as $cr) {
            $tot = (int) $cr['tot_cnt'];
            if ($tot > 0) {
                $key = mb_strtolower(trim((string) $cr['topic_name']), 'UTF-8');
                $peerTopicRates[$key] = (int) round(((int) $cr['pos_cnt'] / $tot) * 100);
            }
        }

        $criteriaDeltas = [];
        foreach ($placeCriteria as $c) {
            $tName = (string) $c['topic_name'];
            $tKey = mb_strtolower(trim($tName), 'UTF-8');
            if ($tKey === 'đánh giá chung' || (int) $c['total'] === 0) {
                continue;
            }
            $myRate = (int) $c['positive_rate'];
            $peerRate = $peerTopicRates[$tKey] ?? null;
            $criteriaDeltas[] = [
                'topic_name' => $tName,
                'place_positive_rate' => $myRate,
                'peer_positive_rate' => $peerRate,
                'rate_delta' => $peerRate !== null ? ($myRate - $peerRate) : null,
            ];
        }

        return [
            'has_peers' => true,
            'peer_count' => $peerCount,
            'radius_km' => 4,
            'within_radius' => $withinRadius,
            'topic_label' => $friendlyLabel,
            'place_avg_rating' => $currentRating,
            'peer_avg_rating' => $peerAvg,
            'rating_delta' => $delta,
            'criteria_deltas' => array_slice($criteriaDeltas, 0, 4),
        ];
    }

    public function updatePlaceCoords(string $productCode, float $lat, float $lng): bool
    {
        $code = trim($productCode);
        if ($code === '' || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new InvalidArgumentException('Tọa độ địa điểm không hợp lệ.');
        }
        $stmt = $this->pdo->prepare(
            'UPDATE products SET latitude = :lat, longitude = :lng WHERE product_code = :code'
        );
        $stmt->execute([':lat' => $lat, ':lng' => $lng, ':code' => $code]);
        return $stmt->rowCount() > 0;
    }

    // =========================================================================
    // 3. ĐÁNH GIÁ TIÊU BIỂU (FOCUS MODE) & PHÂN TRANG 20 BÀI/TRANG
    // =========================================================================

    /**
     * Lấy danh sách đánh giá tiêu biểu cho cột phải & Spotlight Focus Mode.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFeaturedReviews(string $productCode, string $sentiment = '', int $limit = 16): array
    {
        $code = trim($productCode);
        if ($code === '') {
            return [];
        }
        $safeLimit = max(1, min(50, $limit));
        $sentExpr = self::REVIEW_SENTIMENT_SQL;
        $aggJoin = self::LABEL_AGG_JOIN_SQL;

        $where = ['r.product_code = :code'];
        $params = [':code' => $code];

        if (in_array($sentiment, ['Positive', 'Neutral', 'Negative'], true)) {
            $where[] = "({$sentExpr}) = :sent";
            $params[':sent'] = $sentiment;
        }

        // Ưu tiên bài có nội dung chữ và có nhãn trích xuất để hiển thị <mark> nổi bật trước
        $sql = "
            SELECT r.*,
                   COALESCE(rm.author_name, 'Khách hàng') AS author_name,
                   COALESCE(rm.rating, 5) AS rating,
                   COALESCE(rm.variant_label, '') AS variant_label,
                   ({$sentExpr}) AS computed_sentiment,
                   (CASE WHEN r.analysis_status = 'star_only' OR r.content = '[Chỉ đánh giá sao]' THEN 1 ELSE 0 END) AS is_star_only_flag,
                   (COALESCE(lbl_agg.pos_cnt, 0) + COALESCE(lbl_agg.neg_cnt, 0) + COALESCE(lbl_agg.neu_cnt, 0)) AS label_total
              FROM reviews r
              LEFT JOIN review_meta rm ON rm.review_id = r.id
              {$aggJoin}
             WHERE " . implode(' AND ', $where) . "
             ORDER BY is_star_only_flag ASC,
                      (label_total > 0) DESC,
                      CHAR_LENGTH(r.content) DESC,
                      COALESCE(r.review_time, r.created_at) DESC
             LIMIT {$safeLimit}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return $this->hydrateSimpleReviews($rows);
    }

    /**
     * Truy vấn danh sách đánh giá chi tiết có lọc (star, sentiment, sort, q) & phân trang 20 bài/trang.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getPaginatedReviews(array $filters): array
    {
        $code = trim((string) ($filters['product_code'] ?? ''));
        $star = isset($filters['star']) ? (int) $filters['star'] : 0;
        $sentiment = trim((string) ($filters['sentiment'] ?? ''));
        $sort = strtolower(trim((string) ($filters['sort'] ?? 'newest'))) === 'oldest' ? 'oldest' : 'newest';
        $q = trim((string) ($filters['q'] ?? ''));
        $limit = isset($filters['limit']) ? max(1, min(50, (int) $filters['limit'])) : 20;
        $page = isset($filters['page']) ? max(1, (int) $filters['page']) : 1;

        if ($code === '') {
            return [
                'items' => [],
                'pagination' => [
                    'page' => 1,
                    'limit' => $limit,
                    'total_items' => 0,
                    'total_pages' => 1,
                    'from' => 0,
                    'to' => 0,
                ],
                'counts' => [
                    'all' => 0,
                    'stars' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
                    'sentiments' => ['all' => 0, 'Positive' => 0, 'Neutral' => 0, 'Negative' => 0],
                ],
            ];
        }

        $sentExpr = self::REVIEW_SENTIMENT_SQL;
        $aggJoin = self::LABEL_AGG_JOIN_SQL;

        // 1. Đếm số lượng theo mức sao và cảm xúc trên tập địa điểm (kèm từ khóa q nếu có)
        $baseWhere = ['r.product_code = :code'];
        $baseParams = [':code' => $code];
        if ($q !== '') {
            $baseWhere[] = '(r.content LIKE :q OR COALESCE(rm.author_name, "") LIKE :q)';
            $baseParams[':q'] = '%' . $q . '%';
        }
        $baseWhereSql = implode(' AND ', $baseWhere);

        $cntSql = "
            SELECT COUNT(*) AS total_all,
                   SUM(CASE WHEN COALESCE(rm.rating, 5) = 5 THEN 1 ELSE 0 END) AS s5,
                   SUM(CASE WHEN COALESCE(rm.rating, 5) = 4 THEN 1 ELSE 0 END) AS s4,
                   SUM(CASE WHEN COALESCE(rm.rating, 5) = 3 THEN 1 ELSE 0 END) AS s3,
                   SUM(CASE WHEN COALESCE(rm.rating, 5) = 2 THEN 1 ELSE 0 END) AS s2,
                   SUM(CASE WHEN COALESCE(rm.rating, 5) = 1 THEN 1 ELSE 0 END) AS s1,
                   SUM(CASE WHEN ({$sentExpr}) = 'Positive' THEN 1 ELSE 0 END) AS sent_pos,
                   SUM(CASE WHEN ({$sentExpr}) = 'Neutral'  THEN 1 ELSE 0 END) AS sent_neu,
                   SUM(CASE WHEN ({$sentExpr}) = 'Negative' THEN 1 ELSE 0 END) AS sent_neg
              FROM reviews r
              LEFT JOIN review_meta rm ON rm.review_id = r.id
              {$aggJoin}
             WHERE {$baseWhereSql}
        ";
        $cntStmt = $this->pdo->prepare($cntSql);
        $cntStmt->execute($baseParams);
        $cRow = $cntStmt->fetch() ?: [];

        $counts = [
            'all' => (int) ($cRow['total_all'] ?? 0),
            'stars' => [
                5 => (int) ($cRow['s5'] ?? 0),
                4 => (int) ($cRow['s4'] ?? 0),
                3 => (int) ($cRow['s3'] ?? 0),
                2 => (int) ($cRow['s2'] ?? 0),
                1 => (int) ($cRow['s1'] ?? 0),
            ],
            'sentiments' => [
                'all' => (int) ($cRow['total_all'] ?? 0),
                'Positive' => (int) ($cRow['sent_pos'] ?? 0),
                'Neutral' => (int) ($cRow['sent_neu'] ?? 0),
                'Negative' => (int) ($cRow['sent_neg'] ?? 0),
            ],
        ];

        // 2. Áp thêm bộ lọc sao & cảm xúc cho truy vấn danh sách phân trang
        $filterWhere = $baseWhere;
        $filterParams = $baseParams;

        if ($star >= 1 && $star <= 5) {
            $filterWhere[] = 'COALESCE(rm.rating, 5) = :star';
            $filterParams[':star'] = $star;
        }
        if (in_array($sentiment, ['Positive', 'Neutral', 'Negative'], true)) {
            $filterWhere[] = "({$sentExpr}) = :sent";
            $filterParams[':sent'] = $sentiment;
        }

        $filterWhereSql = implode(' AND ', $filterWhere);

        $totalFilteredStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
               {$aggJoin}
              WHERE {$filterWhereSql}"
        );
        $totalFilteredStmt->execute($filterParams);
        $totalItems = (int) $totalFilteredStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($totalItems / $limit));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $limit;

        $orderDir = $sort === 'oldest' ? 'ASC' : 'DESC';
        $listSql = "
            SELECT r.*,
                   COALESCE(rm.author_name, 'Khách hàng') AS author_name,
                   COALESCE(rm.rating, 5) AS rating,
                   COALESCE(rm.variant_label, '') AS variant_label,
                   ({$sentExpr}) AS computed_sentiment
              FROM reviews r
              LEFT JOIN review_meta rm ON rm.review_id = r.id
              {$aggJoin}
             WHERE {$filterWhereSql}
             ORDER BY COALESCE(r.review_time, r.created_at) {$orderDir}, r.id {$orderDir}
             LIMIT {$limit} OFFSET {$offset}
        ";

        $listStmt = $this->pdo->prepare($listSql);
        $listStmt->execute($filterParams);
        $rows = $listStmt->fetchAll();
        $items = $this->hydrateSimpleReviews($rows);

        $from = $totalItems > 0 ? ($offset + 1) : 0;
        $to = $totalItems > 0 ? min($totalItems, $offset + count($items)) : 0;

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
                'from' => $from,
                'to' => $to,
            ],
            'counts' => $counts,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateSimpleReviews(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $lStmt = $this->pdo->prepare(
            "SELECT rl.*, t.name AS topic_name
               FROM review_labels rl
               JOIN topics t ON t.id = rl.topic_id
              WHERE rl.review_id IN ({$ph})
              ORDER BY rl.evidence_start ASC, rl.id ASC"
        );
        $lStmt->execute($ids);
        $labelsByRev = [];
        foreach ($lStmt->fetchAll() as $lb) {
            $labelsByRev[(int) $lb['review_id']][] = [
                'id' => (int) $lb['id'],
                'topic_id' => (int) $lb['topic_id'],
                'topic_name' => (string) $lb['topic_name'],
                'sentiment' => (string) $lb['sentiment'],
                'evidence' => $lb['evidence'] !== null ? (string) $lb['evidence'] : '',
                'evidence_start' => $lb['evidence_start'] !== null ? (int) $lb['evidence_start'] : null,
                'evidence_end' => $lb['evidence_end'] !== null ? (int) $lb['evidence_end'] : null,
            ];
        }

        $out = [];
        foreach ($rows as $r) {
            $rid = (int) $r['id'];
            $labels = $labelsByRev[$rid] ?? [];
            $content = (string) $r['content'];
            $isStarOnly = ((string) $r['analysis_status'] === 'star_only') || ($content === '[Chỉ đánh giá sao]');

            $out[] = [
                'id' => $rid,
                'author_name' => (string) ($r['author_name'] ?? 'Khách hàng'),
                'rating' => (int) ($r['rating'] ?? 5),
                'sentiment' => (string) ($r['computed_sentiment'] ?? 'Neutral'),
                'content' => $content,
                'is_star_only' => $isStarOnly,
                'highlighted_html' => $isStarOnly
                    ? '<span class="star-only-note">Khách chỉ để lại điểm sao, không viết nhận xét.</span>'
                    : Highlighter::renderHighlightedContent($content, $labels),
                'labels' => $labels,
                'created_at' => substr((string) ($r['review_time'] ?? $r['created_at']), 0, 16),
            ];
        }
        return $out;
    }

    // =========================================================================
    // 4. BẢN ĐỒ SO SÁNH 2 BƯỚC & GIAO DIỆN SO SÁNH 2 CỘT
    // =========================================================================

    /**
     * Danh sách địa điểm có tọa độ cho bản đồ Leaflet chọn so sánh 2 bước.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getPlacesForCompare(array $params = []): array
    {
        $topicFilter = trim((string) ($params['topic_label'] ?? ''));
        $topicSetId = isset($params['topic_set_id']) ? (int) $params['topic_set_id'] : 0;
        $excludeCode = trim((string) ($params['exclude_product_code'] ?? ''));
        $q = trim((string) ($params['q'] ?? ''));

        $where = [
            'p.source_url IS NOT NULL',
            'p.latitude IS NOT NULL',
            'p.longitude IS NOT NULL',
        ];
        $sqlParams = [];

        if ($excludeCode !== '') {
            $where[] = 'p.product_code <> :ex';
            $sqlParams[':ex'] = $excludeCode;
        }
        if ($q !== '') {
            $where[] = '(p.name LIKE :q OR COALESCE(p.address, "") LIKE :q OR COALESCE(p.place_category, "") LIKE :q)';
            $sqlParams[':q'] = '%' . $q . '%';
        }

        $sql = "
            SELECT p.product_code, p.name, p.domain, p.place_category, p.address,
                   p.latitude, p.longitude, p.external_rating,
                   p.topic_set_id, ts.name AS topic_set_name,
                   COUNT(r.id) AS total_reviews,
                   ROUND(AVG(COALESCE(rm.rating, 5)), 1) AS sample_avg_rating
              FROM products p
              LEFT JOIN topic_sets ts ON ts.id = p.topic_set_id
              LEFT JOIN reviews r ON r.product_code = p.product_code
              LEFT JOIN review_meta rm ON rm.review_id = r.id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY p.id
             ORDER BY (p.last_viewed_at IS NULL) ASC, p.last_viewed_at DESC, p.id DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($sqlParams);
        $rows = $stmt->fetchAll();

        // Nếu truyền topic_set_id (VD từ Địa điểm 1 ở Bước 2), suy ra nhãn chủ đề chuẩn của Địa điểm 1
        $requiredTopicLabel = $topicFilter;
        if ($requiredTopicLabel === '' && $topicSetId > 0) {
            $tsRowStmt = $this->pdo->prepare('SELECT name, domain FROM topic_sets WHERE id = :id LIMIT 1');
            $tsRowStmt->execute([':id' => $topicSetId]);
            $tsRow = $tsRowStmt->fetch();
            if (is_array($tsRow)) {
                $requiredTopicLabel = $this->friendlyTopicSetLabel((string) $tsRow['name'], (string) $tsRow['domain']);
            }
        }

        $availableTopicsMap = [];
        $places = [];

        foreach ($rows as $r) {
            $tLabel = $this->friendlyTopicSetLabel(
                isset($r['topic_set_name']) ? (string) $r['topic_set_name'] : null,
                isset($r['domain']) ? (string) $r['domain'] : null
            );
            $availableTopicsMap[$tLabel] = ($availableTopicsMap[$tLabel] ?? 0) + 1;

            if ($requiredTopicLabel !== '' && $tLabel !== $requiredTopicLabel) {
                continue;
            }

            $sampleAvg = $r['sample_avg_rating'] !== null ? (float) $r['sample_avg_rating'] : 0.0;
            $ext = $r['external_rating'] !== null ? round((float) $r['external_rating'], 1) : null;

            $places[] = [
                'product_code' => (string) $r['product_code'],
                'name' => (string) $r['name'],
                'address' => (string) ($r['address'] ?? ''),
                'place_category' => (string) ($r['place_category'] ?? ''),
                'topic_set_id' => $r['topic_set_id'] !== null ? (int) $r['topic_set_id'] : null,
                'topic_label' => $tLabel,
                'lat' => (float) $r['latitude'],
                'lng' => (float) $r['longitude'],
                'avg_rating' => $sampleAvg > 0 ? $sampleAvg : ($ext ?? 0.0),
                'total_reviews' => (int) ($r['total_reviews'] ?? 0),
            ];
        }

        $topicFilters = [];
        foreach ($availableTopicsMap as $lbl => $cnt) {
            $topicFilters[] = ['label' => $lbl, 'count' => $cnt];
        }

        return [
            'places' => $places,
            'topic_filters' => $topicFilters,
            'active_topic_label' => $requiredTopicLabel,
        ];
    }

    /**
     * Dữ liệu so sánh đối xứng 2 địa điểm theo code1 và code2.
     *
     * @return array<string, mixed>
     */
    public function getComparison(string $code1, string $code2): array
    {
        $c1 = trim($code1);
        $c2 = trim($code2);
        if ($c1 === '' || $c2 === '') {
            throw new InvalidArgumentException('Vui lòng chọn đủ 2 địa điểm để so sánh.');
        }
        if ($c1 === $c2) {
            throw new InvalidArgumentException('Hai địa điểm so sánh phải khác nhau.');
        }

        $p1 = $this->buildPlaceCoreStats($c1);
        $p2 = $this->buildPlaceCoreStats($c2);
        if ($p1 === null || $p2 === null) {
            throw new InvalidArgumentException('Không tìm thấy dữ liệu của một trong hai địa điểm.');
        }

        // Hợp nhất danh sách tiêu chí theo tên chủ đề để đặt đối xứng 2 bên
        $criteriaMap = [];
        foreach ($p1['criteria'] as $item) {
            $name = (string) $item['topic_name'];
            $key = mb_strtolower($name, 'UTF-8');
            if ($key === 'đánh giá chung') {
                continue;
            }
            $criteriaMap[$key] = [
                'topic_name' => $name,
                'place1' => [
                    'positive' => (int) $item['positive'],
                    'neutral' => (int) $item['neutral'],
                    'negative' => (int) $item['negative'],
                    'total' => (int) $item['total'],
                    'positive_rate' => (int) $item['positive_rate'],
                    'aspect_score' => $item['aspect_score'],
                ],
                'place2' => [
                    'positive' => 0,
                    'neutral' => 0,
                    'negative' => 0,
                    'total' => 0,
                    'positive_rate' => 0,
                    'aspect_score' => null,
                ],
            ];
        }

        foreach ($p2['criteria'] as $item) {
            $name = (string) $item['topic_name'];
            $key = mb_strtolower($name, 'UTF-8');
            if ($key === 'đánh giá chung') {
                continue;
            }
            if (!isset($criteriaMap[$key])) {
                $criteriaMap[$key] = [
                    'topic_name' => $name,
                    'place1' => [
                        'positive' => 0,
                        'neutral' => 0,
                        'negative' => 0,
                        'total' => 0,
                        'positive_rate' => 0,
                        'aspect_score' => null,
                    ],
                    'place2' => [
                        'positive' => 0,
                        'neutral' => 0,
                        'negative' => 0,
                        'total' => 0,
                        'positive_rate' => 0,
                        'aspect_score' => null,
                    ],
                ];
            }
            $criteriaMap[$key]['place2'] = [
                'positive' => (int) $item['positive'],
                'neutral' => (int) $item['neutral'],
                'negative' => (int) $item['negative'],
                'total' => (int) $item['total'],
                'positive_rate' => (int) $item['positive_rate'],
                'aspect_score' => $item['aspect_score'],
            ];
        }

        return [
            'place1' => $p1,
            'place2' => $p2,
            'criteria_comparison' => array_values($criteriaMap),
        ];
    }

    // =========================================================================
    // 5. QUẢN TRỊ & DUYỆT NHÃN (CHỈ DÀNH CHO ADMIN)
    // =========================================================================

    /**
     * Danh sách đánh giá phục vụ trang Quản trị & Duyệt nhãn (lọc lệch pha sao/chữ, chưa duyệt, đã duyệt).
     *
     * @return array<string, mixed>
     */
    public function getAdminModerationReviews(
        string $productCode,
        string $filter = 'all',
        int $page = 1,
        int $limit = 20
    ): array {
        $code = trim($productCode);
        $safeLimit = max(1, min(50, $limit));
        $safePage = max(1, $page);

        if ($code === '') {
            return [
                'items' => [],
                'available_topics' => [],
                'counts' => ['all' => 0, 'mismatch' => 0, 'unverified' => 0, 'verified' => 0],
                'pagination' => ['page' => 1, 'limit' => $safeLimit, 'total_items' => 0, 'total_pages' => 1],
            ];
        }

        $pStmt = $this->pdo->prepare('SELECT topic_set_id FROM products WHERE product_code = :code LIMIT 1');
        $pStmt->execute([':code' => $code]);
        $tsId = (int) ($pStmt->fetchColumn() ?: 0);
        if ($tsId <= 0) {
            $tsId = (int) ($this->pdo->query("SELECT id FROM topic_sets WHERE name = 'Toàn năng (Google Maps)' LIMIT 1")->fetchColumn() ?: 0);
        }
        $tStmt = $this->pdo->prepare(
            'SELECT id, name FROM topics WHERE topic_set_id = :sid AND is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $tStmt->execute([':sid' => $tsId]);
        $availableTopics = array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $tStmt->fetchAll()
        );

        $aggJoin = "
            LEFT JOIN (
                SELECT review_id,
                       SUM(CASE WHEN sentiment = 'Positive' THEN 1 ELSE 0 END) AS pos_cnt,
                       SUM(CASE WHEN sentiment = 'Negative' THEN 1 ELSE 0 END) AS neg_cnt,
                       SUM(CASE WHEN sentiment = 'Neutral'  THEN 1 ELSE 0 END) AS neu_cnt,
                       SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS ver_cnt
                  FROM review_labels
                 GROUP BY review_id
            ) lbl_agg ON lbl_agg.review_id = r.id
        ";
        $mismatchCond = "((COALESCE(rm.rating, 5) >= 4 AND COALESCE(lbl_agg.neg_cnt, 0) > 0) OR (COALESCE(rm.rating, 5) <= 2 AND COALESCE(lbl_agg.pos_cnt, 0) > 0))";

        $cntStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS cnt_all,
                    SUM(CASE WHEN {$mismatchCond} THEN 1 ELSE 0 END) AS cnt_mismatch,
                    SUM(CASE WHEN COALESCE(lbl_agg.ver_cnt, 0) = 0 THEN 1 ELSE 0 END) AS cnt_unverified,
                    SUM(CASE WHEN COALESCE(lbl_agg.ver_cnt, 0) > 0 THEN 1 ELSE 0 END) AS cnt_verified
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
               {$aggJoin}
              WHERE r.product_code = :code"
        );
        $cntStmt->execute([':code' => $code]);
        $cRow = $cntStmt->fetch() ?: [];
        $counts = [
            'all' => (int) ($cRow['cnt_all'] ?? 0),
            'mismatch' => (int) ($cRow['cnt_mismatch'] ?? 0),
            'unverified' => (int) ($cRow['cnt_unverified'] ?? 0),
            'verified' => (int) ($cRow['cnt_verified'] ?? 0),
        ];

        $where = ['r.product_code = :code'];
        if ($filter === 'mismatch') {
            $where[] = $mismatchCond;
        } elseif ($filter === 'unverified') {
            $where[] = 'COALESCE(lbl_agg.ver_cnt, 0) = 0';
        } elseif ($filter === 'verified') {
            $where[] = 'COALESCE(lbl_agg.ver_cnt, 0) > 0';
        }
        $whereSql = implode(' AND ', $where);

        $totStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM reviews r LEFT JOIN review_meta rm ON rm.review_id = r.id {$aggJoin} WHERE {$whereSql}"
        );
        $totStmt->execute([':code' => $code]);
        $totalItems = (int) $totStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $safeLimit));
        if ($safePage > $totalPages) {
            $safePage = $totalPages;
        }
        $offset = ($safePage - 1) * $safeLimit;

        $sentExpr = self::REVIEW_SENTIMENT_SQL;
        $listStmt = $this->pdo->prepare(
            "SELECT r.*,
                    COALESCE(rm.author_name, 'Khách hàng') AS author_name,
                    COALESCE(rm.rating, 5) AS rating,
                    ({$sentExpr}) AS computed_sentiment,
                    (CASE WHEN {$mismatchCond} THEN 1 ELSE 0 END) AS is_mismatch,
                    (CASE WHEN COALESCE(lbl_agg.ver_cnt, 0) > 0 THEN 1 ELSE 0 END) AS has_verified
               FROM reviews r
               LEFT JOIN review_meta rm ON rm.review_id = r.id
               {$aggJoin}
              WHERE {$whereSql}
              ORDER BY is_mismatch DESC, has_verified ASC, COALESCE(r.review_time, r.created_at) DESC
              LIMIT {$safeLimit} OFFSET {$offset}"
        );
        $listStmt->execute([':code' => $code]);
        $rows = $listStmt->fetchAll();

        $hydrated = $this->hydrateSimpleReviews($rows);
        $revIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $verifiedMap = [];
        if ($revIds !== []) {
            $ph = implode(',', array_fill(0, count($revIds), '?'));
            $vStmt = $this->pdo->prepare("SELECT id, is_verified FROM review_labels WHERE review_id IN ({$ph})");
            $vStmt->execute($revIds);
            foreach ($vStmt->fetchAll() as $vr) {
                $verifiedMap[(int) $vr['id']] = (int) $vr['is_verified'] === 1;
            }
        }

        foreach ($hydrated as $idx => &$item) {
            $item['is_mismatch'] = (int) ($rows[$idx]['is_mismatch'] ?? 0) === 1;
            $item['has_verified'] = (int) ($rows[$idx]['has_verified'] ?? 0) === 1;
            foreach ($item['labels'] as &$lb) {
                $lb['is_verified'] = $verifiedMap[(int) $lb['id']] ?? false;
            }
            unset($lb);
        }
        unset($item);

        return [
            'items' => $hydrated,
            'available_topics' => $availableTopics,
            'counts' => $counts,
            'pagination' => [
                'page' => $safePage,
                'limit' => $safeLimit,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Admin lưu/sửa nhãn bình luận -> đặt is_verified = 1 và tính lại ngay `place_summary_cache`.
     *
     * @return array<string, mixed>
     */
    public function adminSaveReviewLabel(int $reviewId, int $topicId, string $sentiment, ?int $labelId = null): array
    {
        if ($reviewId <= 0 || $topicId <= 0) {
            throw new InvalidArgumentException('Thiếu mã bình luận hoặc chủ đề.');
        }
        if (!in_array($sentiment, ['Positive', 'Neutral', 'Negative'], true)) {
            throw new InvalidArgumentException('Cảm xúc không hợp lệ (chỉ nhận Positive, Neutral hoặc Negative).');
        }

        $rStmt = $this->pdo->prepare('SELECT product_code, content FROM reviews WHERE id = :id LIMIT 1');
        $rStmt->execute([':id' => $reviewId]);
        $rev = $rStmt->fetch();
        if (!is_array($rev)) {
            throw new InvalidArgumentException('Không tìm thấy bình luận cần duyệt.');
        }
        $productCode = (string) $rev['product_code'];

        $this->pdo->beginTransaction();
        try {
            if ($labelId !== null && $labelId > 0) {
                $dupStmt = $this->pdo->prepare(
                    'DELETE FROM review_labels WHERE review_id = :rid AND topic_id = :tid AND sentiment = :sent AND id <> :lid'
                );
                $dupStmt->execute([':rid' => $reviewId, ':tid' => $topicId, ':sent' => $sentiment, ':lid' => $labelId]);

                $upd = $this->pdo->prepare(
                    "UPDATE review_labels
                        SET topic_id = :tid,
                            sentiment = :sent,
                            source = 'manual',
                            is_confirmed = 1,
                            is_verified = 1
                      WHERE id = :lid AND review_id = :rid"
                );
                $upd->execute([
                    ':tid' => $topicId,
                    ':sent' => $sentiment,
                    ':lid' => $labelId,
                    ':rid' => $reviewId,
                ]);
            } else {
                $delUnverified = $this->pdo->prepare(
                    'DELETE FROM review_labels WHERE review_id = :rid AND is_verified = 0'
                );
                $delUnverified->execute([':rid' => $reviewId]);

                $ins = $this->pdo->prepare(
                    "INSERT INTO review_labels (review_id, topic_id, sentiment, evidence, source, is_confirmed, is_verified)
                     VALUES (:rid, :tid, :sent, :ev, 'manual', 1, 1)
                     ON DUPLICATE KEY UPDATE
                       source = 'manual',
                       is_confirmed = 1,
                       is_verified = 1"
                );
                $ins->execute([
                    ':rid' => $reviewId,
                    ':tid' => $topicId,
                    ':sent' => $sentiment,
                    ':ev' => mb_substr((string) $rev['content'], 0, 140, 'UTF-8'),
                ]);
            }

            $this->pdo->prepare(
                "UPDATE reviews SET analysis_status = 'done', ai_status = 'done' WHERE id = :rid"
            )->execute([':rid' => $reviewId]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        // Tính lại ngay place_summary_cache để phía User thấy số liệu khớp lập tức
        $freshPlace = $this->rebuildPlaceSummaryCache($productCode);

        return [
            'product_code' => $productCode,
            'place' => $freshPlace,
        ];
    }
}
