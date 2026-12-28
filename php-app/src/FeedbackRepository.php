<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Tầng truy xuất CSDL tập trung khớp chính xác với 7 bảng trong database/schema.sql:
 * topic_sets, topics, batches, analysis_runs, reviews, review_labels, label_edit_logs.
 * Toàn bộ truy vấn dùng PDO Prepared Statements (ATTR_EMULATE_PREPARES = false).
 */
final class FeedbackRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    // =========================================================================
    // 1. BỘ CHỦ ĐỀ & CHỦ ĐỀ ĐỘNG (topic_sets, topics)
    // =========================================================================

    /**
     * Lấy danh sách tất cả bộ chủ đề kèm mảng các chủ đề con.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTopicSetsWithTopics(): array
    {
        $setsStmt = $this->pdo->query(
            'SELECT ts.*,
                    (SELECT COUNT(*) FROM batches b WHERE b.topic_set_id = ts.id) AS batch_count
               FROM topic_sets ts
              ORDER BY ts.id ASC'
        );
        /** @var array<int, array<string, mixed>> $sets */
        $sets = $setsStmt->fetchAll();
        if ($sets === []) {
            return [];
        }

        $topicsStmt = $this->pdo->query(
            'SELECT t.*
               FROM topics t
              ORDER BY t.topic_set_id ASC, t.sort_order ASC, t.id ASC'
        );
        /** @var array<int, array<string, mixed>> $allTopics */
        $allTopics = $topicsStmt->fetchAll();

        $bySet = [];
        foreach ($allTopics as $topic) {
            $sid = (int) $topic['topic_set_id'];
            $bySet[$sid][] = $topic;
        }

        foreach ($sets as &$set) {
            $sid = (int) $set['id'];
            $set['topics'] = $bySet[$sid] ?? [];
        }
        unset($set);

        return $sets;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getTopicSet(int $topicSetId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM topic_sets WHERE id = :id');
        $stmt->execute([':id' => $topicSetId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['topics'] = $this->getTopicsForSet($topicSetId, false);
        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTopicsForSet(int $topicSetId, bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM topics WHERE topic_set_id = :sid';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':sid' => $topicSetId]);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Tạo bộ chủ đề động mới kèm danh sách chủ đề ban đầu.
     *
     * @param array<int, array{name: string, description: string}> $topics
     */
    public function createTopicSet(string $name, string $domain, string $description, array $topics): int
    {
        $cleanName = trim($name);
        $cleanDomain = trim($domain);
        if ($cleanName === '' || $cleanDomain === '') {
            throw new InvalidArgumentException('Tên bộ chủ đề và tên ngành hàng không được để trống.');
        }

        $validTopics = [];
        $seenNames = [];
        foreach ($topics as $t) {
            $tName = trim($t['name']);
            $tDesc = trim($t['description']);
            if ($tName === '') {
                continue;
            }
            $canon = mb_strtolower($tName, 'UTF-8');
            if (isset($seenNames[$canon])) {
                continue;
            }
            $seenNames[$canon] = true;
            $validTopics[] = [
                'name' => mb_substr($tName, 0, 100, 'UTF-8'),
                'description' => mb_substr($tDesc, 0, 500, 'UTF-8'),
            ];
        }

        if ($validTopics === []) {
            throw new InvalidArgumentException('Bộ chủ đề phải có ít nhất 1 chủ đề hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO topic_sets (name, domain, description) VALUES (:name, :domain, :desc)'
            );
            $stmt->execute([
                ':name' => mb_substr($cleanName, 0, 150, 'UTF-8'),
                ':domain' => mb_substr($cleanDomain, 0, 100, 'UTF-8'),
                ':desc' => trim($description) !== '' ? trim($description) : null,
            ]);
            $setId = (int) $this->pdo->lastInsertId();

            $insTopic = $this->pdo->prepare(
                'INSERT INTO topics (topic_set_id, name, description, sort_order, is_active)
                 VALUES (:sid, :name, :desc, :ord, 1)'
            );
            foreach ($validTopics as $idx => $vt) {
                $insTopic->execute([
                    ':sid' => $setId,
                    ':name' => $vt['name'],
                    ':desc' => $vt['description'],
                    ':ord' => $idx + 1,
                ]);
            }

            $this->pdo->commit();
            return $setId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof PDOException && (string) $e->getCode() === '23000') {
                throw new InvalidArgumentException('Tên bộ chủ đề hoặc tên chủ đề bị trùng lặp.');
            }
            throw $e;
        }
    }

    public function addTopicToSet(int $topicSetId, string $name, string $description): int
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('Tên chủ đề không được để trống.');
        }

        $ordStmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM topics WHERE topic_set_id = :sid');
        $ordStmt->execute([':sid' => $topicSetId]);
        $nextOrder = (int) $ordStmt->fetchColumn();

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO topics (topic_set_id, name, description, sort_order, is_active)
                 VALUES (:sid, :name, :desc, :ord, 1)'
            );
            $stmt->execute([
                ':sid' => $topicSetId,
                ':name' => mb_substr($cleanName, 0, 100, 'UTF-8'),
                ':desc' => mb_substr(trim($description), 0, 500, 'UTF-8'),
                ':ord' => $nextOrder,
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new InvalidArgumentException('Chủ đề "' . $cleanName . '" đã tồn tại trong bộ chủ đề này.');
            }
            throw $e;
        }
    }

    public function toggleTopicActive(int $topicId, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE topics SET is_active = :act WHERE id = :id');
        $stmt->execute([
            ':act' => $active ? 1 : 0,
            ':id' => $topicId,
        ]);
    }

    // =========================================================================
    // 2. QUẢN LÝ ĐỢT PHÂN TÍCH (batches)
    // =========================================================================

    /**
     * Danh sách các đợt kèm thống kê số lượng câu nhận xét theo từng trạng thái.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBatchesWithStats(): array
    {
        $sql = "
            SELECT
                b.*,
                ts.name AS topic_set_name,
                COUNT(r.id) AS total_reviews,
                SUM(CASE WHEN r.analysis_status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN r.analysis_status = 'processing' THEN 1 ELSE 0 END) AS processing_count,
                SUM(CASE WHEN r.analysis_status = 'done' THEN 1 ELSE 0 END) AS done_count,
                SUM(CASE WHEN r.analysis_status = 'unclassified' THEN 1 ELSE 0 END) AS unclassified_count,
                SUM(CASE WHEN r.analysis_status = 'error' THEN 1 ELSE 0 END) AS error_count,
                SUM(CASE WHEN r.analysis_status = 'manual' THEN 1 ELSE 0 END) AS manual_count,
                (
                    SELECT COUNT(*)
                      FROM review_labels rl
                      JOIN reviews r2 ON r2.id = rl.review_id
                     WHERE r2.batch_id = b.id
                       AND rl.is_confirmed = 1
                ) AS confirmed_label_count,
                (
                    SELECT COUNT(*)
                      FROM review_labels rl
                      JOIN reviews r3 ON r3.id = rl.review_id
                     WHERE r3.batch_id = b.id
                ) AS total_label_count
            FROM batches b
            LEFT JOIN topic_sets ts ON ts.id = b.topic_set_id
            LEFT JOIN reviews r ON r.batch_id = b.id
            GROUP BY b.id, ts.name
            ORDER BY b.id DESC
        ";
        $stmt = $this->pdo->query($sql);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBatch(int $batchId): ?array
    {
        $sql = "
            SELECT
                b.*,
                ts.name AS topic_set_name,
                COUNT(r.id) AS total_reviews,
                SUM(CASE WHEN r.analysis_status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN r.analysis_status = 'processing' THEN 1 ELSE 0 END) AS processing_count,
                SUM(CASE WHEN r.analysis_status = 'done' THEN 1 ELSE 0 END) AS done_count,
                SUM(CASE WHEN r.analysis_status = 'unclassified' THEN 1 ELSE 0 END) AS unclassified_count,
                SUM(CASE WHEN r.analysis_status = 'error' THEN 1 ELSE 0 END) AS error_count,
                SUM(CASE WHEN r.analysis_status = 'manual' THEN 1 ELSE 0 END) AS manual_count
            FROM batches b
            LEFT JOIN topic_sets ts ON ts.id = b.topic_set_id
            LEFT JOIN reviews r ON r.batch_id = b.id
            WHERE b.id = :id
            GROUP BY b.id, ts.name
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $batchId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function getFirstBatchId(): ?int
    {
        $stmt = $this->pdo->query('SELECT id FROM batches ORDER BY id ASC LIMIT 1');
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : null;
    }

    public function createBatch(string $name, string $domain, ?int $topicSetId, string $note = ''): int
    {
        $cleanName = trim($name);
        $cleanDomain = trim($domain);
        if ($cleanName === '' || $cleanDomain === '') {
            throw new InvalidArgumentException('Tên đợt phân tích và ngành hàng không được để trống.');
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO batches (name, domain, topic_set_id, status, note)
             VALUES (:name, :domain, :tsid, 'draft', :note)"
        );
        $stmt->execute([
            ':name' => mb_substr($cleanName, 0, 255, 'UTF-8'),
            ':domain' => mb_substr($cleanDomain, 0, 100, 'UTF-8'),
            ':tsid' => $topicSetId,
            ':note' => trim($note) !== '' ? trim($note) : null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateBatchTopicSet(int $batchId, int $topicSetId): void
    {
        $batch = $this->getBatch($batchId);
        if ($batch === null) {
            throw new InvalidArgumentException('Không tìm thấy đợt phân tích.');
        }

        if ((int) ($batch['topic_set_id'] ?? 0) === $topicSetId) {
            return;
        }

        // Luật D4: Không cho đổi bộ chủ đề khi đợt đã có nhãn trong review_labels
        $check = $this->pdo->prepare(
            'SELECT EXISTS(
                SELECT 1 FROM review_labels rl
                JOIN reviews r ON r.id = rl.review_id
                WHERE r.batch_id = :bid
             )'
        );
        $check->execute([':bid' => $batchId]);
        if ((int) $check->fetchColumn() === 1) {
            throw new InvalidArgumentException(
                'Đợt này đã có nhãn phân tích nên không thể đổi sang bộ chủ đề khác (tránh lệch khóa chủ đề).'
            );
        }

        $ts = $this->getTopicSet($topicSetId);
        if ($ts === null) {
            throw new InvalidArgumentException('Bộ chủ đề được chọn không tồn tại.');
        }

        $upd = $this->pdo->prepare(
            'UPDATE batches SET topic_set_id = :tsid, domain = :dom WHERE id = :id'
        );
        $upd->execute([
            ':tsid' => $topicSetId,
            ':dom' => (string) $ts['domain'],
            ':id' => $batchId,
        ]);
    }

    public function recomputeBatchStatus(int $batchId): string
    {
        $batch = $this->getBatch($batchId);
        if ($batch === null) {
            return 'draft';
        }

        $total = (int) ($batch['total_reviews'] ?? 0);
        $pending = (int) ($batch['pending_count'] ?? 0);
        $processing = (int) ($batch['processing_count'] ?? 0);
        $error = (int) ($batch['error_count'] ?? 0);
        $done = (int) ($batch['done_count'] ?? 0)
              + (int) ($batch['unclassified_count'] ?? 0)
              + (int) ($batch['manual_count'] ?? 0);

        if ($total === 0) {
            $status = 'draft';
        } elseif ($processing > 0) {
            $status = 'analyzing';
        } elseif ($done === 0 && $error === 0) {
            $status = 'imported';
        } elseif ($done === 0 && $error > 0) {
            $status = 'failed';
        } elseif ($error > 0 || $pending > 0) {
            $status = 'partial';
        } else {
            $status = 'analyzed';
        }

        $upd = $this->pdo->prepare('UPDATE batches SET status = :st WHERE id = :id');
        $upd->execute([':st' => $status, ':id' => $batchId]);
        return $status;
    }

    // =========================================================================
    // 3. XEM TRƯỚC & NHẬP NHẬN XÉT (CSV / NHẬP TAY)
    // =========================================================================

    /**
     * Phân loại các dòng nhập vào 3 nhóm rõ ràng TRƯỚC KHI ghi vào MySQL:
     * - valid_rows: dòng hợp lệ, sẵn sàng lưu
     * - duplicate_rows: dòng trùng lặp (trong cùng file hoặc đã có trong đợt)
     * - missing_rows: dòng thiếu nội dung / vượt quá 2000 ký tự / sai ngày giờ
     *
     * @param array<int, array{line: int, product_code: string, review_time: string, content: string}> $rawRows
     * @return array<string, mixed>
     */
    public function buildImportPreview(int $batchId, array $rawRows, string $source): array
    {
        $srcMode = in_array($source, ['csv', 'manual'], true) ? $source : 'csv';

        $hashStmt = $this->pdo->prepare('SELECT dedup_hash, id FROM reviews WHERE batch_id = :bid');
        $hashStmt->execute([':bid' => $batchId]);
        $existingHashes = [];
        while ($r = $hashStmt->fetch()) {
            $existingHashes[(string) $r['dedup_hash']] = (int) $r['id'];
        }

        $seenInPayload = [];
        $previewItems = [];
        $validRows = [];
        $duplicateInDb = 0;
        $duplicateInFile = 0;
        $missingContent = 0;
        $invalidOther = 0;

        foreach ($rawRows as $row) {
            $lineNo = (int) ($row['line'] ?? 0);
            $productCode = mb_substr(trim((string) ($row['product_code'] ?? '')), 0, 64, 'UTF-8');
            $rawTime = trim((string) ($row['review_time'] ?? ''));
            $content = (string) ($row['content'] ?? '');
            $trimmedContent = trim($content);

            if ($trimmedContent === '') {
                $missingContent++;
                $previewItems[] = [
                    'line' => $lineNo,
                    'product_code' => $productCode,
                    'review_time' => $rawTime !== '' ? $rawTime : null,
                    'content' => $content,
                    'category' => 'missing',
                    'reason' => 'Thiếu nội dung nhận xét (dòng trống)',
                ];
                continue;
            }

            $charLen = mb_strlen($content, 'UTF-8');
            if ($charLen > 2000) {
                $invalidOther++;
                $previewItems[] = [
                    'line' => $lineNo,
                    'product_code' => $productCode,
                    'review_time' => $rawTime !== '' ? $rawTime : null,
                    'content' => mb_substr($content, 0, 120, 'UTF-8') . '…',
                    'category' => 'missing',
                    'reason' => 'Quá giới hạn 2000 ký tự (' . $charLen . ' ký tự)',
                ];
                continue;
            }

            [$parsedTime, $timeValid] = Highlighter::parseReviewTime($rawTime);
            if (!$timeValid) {
                $invalidOther++;
                $previewItems[] = [
                    'line' => $lineNo,
                    'product_code' => $productCode,
                    'review_time' => $rawTime,
                    'content' => $content,
                    'category' => 'missing',
                    'reason' => 'Thời gian không đúng định dạng ngày giờ (' . $rawTime . ')',
                ];
                continue;
            }

            $dedupHash = Highlighter::computeDedupHash($productCode, $content);

            if (isset($existingHashes[$dedupHash])) {
                $duplicateInDb++;
                $previewItems[] = [
                    'line' => $lineNo,
                    'product_code' => $productCode,
                    'review_time' => $parsedTime,
                    'content' => $content,
                    'category' => 'duplicate',
                    'reason' => 'Trùng với câu đã có trong đợt (ID #' . $existingHashes[$dedupHash] . ')',
                ];
                continue;
            }

            if (isset($seenInPayload[$dedupHash])) {
                $duplicateInFile++;
                $previewItems[] = [
                    'line' => $lineNo,
                    'product_code' => $productCode,
                    'review_time' => $parsedTime,
                    'content' => $content,
                    'category' => 'duplicate',
                    'reason' => 'Trùng lặp ngay trong dữ liệu vừa tải (trùng dòng ' . $seenInPayload[$dedupHash] . ')',
                ];
                continue;
            }

            $seenInPayload[$dedupHash] = $lineNo;
            $validRow = [
                'line' => $lineNo,
                'product_code' => $productCode,
                'review_time' => $parsedTime,
                'content' => $content,
                'dedup_hash' => $dedupHash,
                'source' => $srcMode,
            ];
            $validRows[] = $validRow;

            $previewItems[] = [
                'line' => $lineNo,
                'product_code' => $productCode,
                'review_time' => $parsedTime,
                'content' => $content,
                'category' => 'valid',
                'reason' => 'Hợp lệ — sẵn sàng lưu',
            ];
        }

        return [
            'batch_id' => $batchId,
            'source' => $srcMode,
            'total_rows' => count($rawRows),
            'valid_count' => count($validRows),
            'duplicate_count' => $duplicateInDb + $duplicateInFile,
            'duplicate_in_db_count' => $duplicateInDb,
            'duplicate_in_file_count' => $duplicateInFile,
            'missing_count' => $missingContent,
            'invalid_other_count' => $invalidOther,
            'invalid_total_count' => $missingContent + $invalidOther,
            'valid_rows' => $validRows,
            'preview_items' => $previewItems,
        ];
    }

    /**
     * Lưu các dòng hợp lệ đã được người dùng xác nhận từ màn hình xem trước vào MySQL.
     *
     * @param array<int, array<string, mixed>> $validRows
     */
    public function insertValidatedReviews(int $batchId, array $validRows): int
    {
        if ($validRows === []) {
            return 0;
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "INSERT IGNORE INTO reviews
                   (batch_id, product_code, review_time, content, dedup_hash, source, analysis_status)
                 VALUES
                   (:bid, :pcode, :rtime, :content, :dhash, :src, 'pending')"
            );

            $inserted = 0;
            foreach ($validRows as $row) {
                $stmt->execute([
                    ':bid' => $batchId,
                    ':pcode' => (string) ($row['product_code'] ?? ''),
                    ':rtime' => $row['review_time'] ?? null,
                    ':content' => (string) $row['content'],
                    ':dhash' => (string) $row['dedup_hash'],
                    ':src' => in_array(($row['source'] ?? 'csv'), ['csv', 'manual'], true)
                        ? (string) $row['source']
                        : 'csv',
                ]);
                $inserted += $stmt->rowCount();
            }

            $this->pdo->commit();
            $this->recomputeBatchStatus($batchId);
            return $inserted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 4. PHÂN TÍCH AI, THỬ LẠI (RETRY) & GÁN THỦ CÔNG
    // =========================================================================

    /**
     * Thực thi phân tích AI cho một đợt theo lô nhỏ (chunk), chống ghi trùng tuyệt đối (ADR-6)
     * và giữ an toàn dữ liệu khi Python tắt / lỗi / timeout.
     *
     * @param array<int>|null $onlyReviewIds
     * @return array<string, mixed>
     */
    public function runBatchAnalysis(
        int $batchId,
        string $mode,
        PythonClient $client,
        int $chunkSize = 5,
        ?array $onlyReviewIds = null
    ): array {
        $validMode = in_array($mode, ['all_pending', 'retry_errors', 'reanalyze'], true)
            ? $mode
            : 'all_pending';

        $batch = $this->getBatch($batchId);
        if ($batch === null) {
            return [
                'ran' => false,
                'ok' => false,
                'message' => 'Không tìm thấy đợt phân tích #' . $batchId . '.',
            ];
        }

        $topicSetId = isset($batch['topic_set_id']) && $batch['topic_set_id'] !== null
            ? (int) $batch['topic_set_id']
            : 0;
        if ($topicSetId <= 0) {
            return [
                'ran' => false,
                'ok' => false,
                'message' => 'Đợt phân tích này chưa được gắn bộ chủ đề. Vui lòng chọn bộ chủ đề trước khi chạy AI.',
            ];
        }

        $activeTopics = $this->getTopicsForSet($topicSetId, true);
        if ($activeTopics === []) {
            return [
                'ran' => false,
                'ok' => false,
                'message' => 'Bộ chủ đề đang chọn chưa có chủ đề nào được kích hoạt.',
            ];
        }

        if (count($activeTopics) > 30) {
            $activeTopics = array_slice($activeTopics, 0, 30);
        }

        $topicPayload = [];
        /** @var array<string, int> $topicNameMap */
        $topicNameMap = [];
        foreach ($activeTopics as $t) {
            $tName = (string) $t['name'];
            $topicPayload[] = [
                'name' => $tName,
                'description' => (string) ($t['description'] ?? ''),
            ];
            $topicNameMap[mb_strtolower(trim($tName), 'UTF-8')] = (int) $t['id'];
        }

        $targets = $this->selectReviewsForAnalysis($batchId, $validMode, $onlyReviewIds);
        if ($targets === []) {
            return [
                'ran' => false,
                'ok' => true,
                'message' => 'Không có câu nhận xét nào cần xử lý ở chế độ "' . $this->modeLabelVi($validMode) . '".',
            ];
        }

        if ($validMode === 'reanalyze') {
            $this->clearUnconfirmedAiLabels(array_map(static fn (array $r): int => (int) $r['id'], $targets));
        }

        $runId = $this->createAnalysisRun($batchId, $validMode, count($targets));
        $this->pdo->prepare("UPDATE batches SET status = 'analyzing' WHERE id = :id")
            ->execute([':id' => $batchId]);

        $effectiveChunk = max(1, min(20, $chunkSize));
        $chunks = array_chunk($targets, $effectiveChunk);

        $okCount = 0;
        $unclassifiedCount = 0;
        $errorCount = 0;
        $lastErrorMessage = null;
        $detectedProvider = null;
        $detectedModel = null;

        foreach ($chunks as $chunkIdx => $chunk) {
            $chunkIds = array_map(static fn (array $r): int => (int) $r['id'], $chunk);
            $this->markChunkProcessing($chunkIds, $runId);

            $reqReviews = array_map(
                static fn (array $r): array => [
                    'id' => (int) $r['id'],
                    'text' => (string) $r['content'],
                ],
                $chunk
            );

            $reqId = sprintf('run-%d-chunk-%d', $runId, $chunkIdx + 1);
            $apiResp = $client->analyze((string) $batch['domain'], $topicPayload, $reqReviews, $reqId);

            if (!$apiResp['ok'] || !is_array($apiResp['data'])) {
                $errMsg = (string) ($apiResp['error_message'] ?? 'Lỗi không xác định khi gọi dịch vụ AI.');
                $lastErrorMessage = $errMsg;
                $this->markReviewsError($chunkIds, $runId, $errMsg);
                $errorCount += count($chunkIds);

                // Nếu lỗi kết nối, dịch vụ chưa sẵn sàng, quá tải 429 hoặc timeout thì dừng ngay các lô tiếp theo
                if (in_array($apiResp['error_type'], ['connection', 'unavailable', 'rate_limit', 'timeout'], true)) {
                    $remainingIds = [];
                    for ($rest = $chunkIdx + 1, $totalChunks = count($chunks); $rest < $totalChunks; $rest++) {
                        foreach ($chunks[$rest] as $remRow) {
                            $remainingIds[] = (int) $remRow['id'];
                        }
                    }
                    if ($remainingIds !== []) {
                        $this->markReviewsError($remainingIds, $runId, $errMsg);
                        $errorCount += count($remainingIds);
                    }
                    break;
                }
                continue;
            }

            $data = $apiResp['data'];
            $detectedProvider = isset($data['provider']) ? (string) $data['provider'] : $detectedProvider;
            $detectedModel = isset($data['model']) ? (string) $data['model'] : $detectedModel;

            $resultsById = [];
            if (isset($data['results']) && is_array($data['results'])) {
                foreach ($data['results'] as $resItem) {
                    if (is_array($resItem) && isset($resItem['id'])) {
                        $resultsById[(int) $resItem['id']] = $resItem;
                    }
                }
            }

            foreach ($chunk as $revRow) {
                $rid = (int) $revRow['id'];
                if (!isset($resultsById[$rid])) {
                    $msg = 'Dịch vụ AI không trả kết quả cho câu nhận xét #' . $rid . '.';
                    $this->markReviewsError([$rid], $runId, $msg);
                    $lastErrorMessage = $msg;
                    $errorCount++;
                    continue;
                }

                $outcome = $this->saveSingleReviewAiResult(
                    $rid,
                    $runId,
                    $detectedProvider,
                    $detectedModel,
                    $resultsById[$rid],
                    $topicNameMap
                );

                if ($outcome === 'done') {
                    $okCount++;
                } elseif ($outcome === 'unclassified') {
                    $unclassifiedCount++;
                } else {
                    $errorCount++;
                    $lastErrorMessage = (string) ($resultsById[$rid]['error'] ?? 'Lỗi phân tích câu nhận xét.');
                }
            }
        }

        if ($errorCount === 0) {
            $runStatus = 'completed';
        } elseif ($okCount === 0 && $unclassifiedCount === 0) {
            $runStatus = 'failed';
        } else {
            $runStatus = 'partial';
        }

        $this->finishAnalysisRun(
            $runId,
            $runStatus,
            $detectedProvider,
            $detectedModel,
            $okCount,
            $unclassifiedCount,
            $errorCount,
            $lastErrorMessage
        );
        $batchStatus = $this->recomputeBatchStatus($batchId);

        return [
            'ran' => true,
            'ok' => $errorCount === 0,
            'run_id' => $runId,
            'run_status' => $runStatus,
            'batch_status' => $batchStatus,
            'provider' => $detectedProvider,
            'model' => $detectedModel,
            'total' => count($targets),
            'ok_count' => $okCount,
            'unclassified_count' => $unclassifiedCount,
            'error_count' => $errorCount,
            'error_message' => $lastErrorMessage,
            'message' => $this->buildRunSummaryMessage(
                count($targets),
                $okCount,
                $unclassifiedCount,
                $errorCount,
                $lastErrorMessage
            ),
        ];
    }

    /**
     * Chuyển các câu đang bị lỗi sang chế độ gán nhãn thủ công ('manual') khi Python tắt / lỗi.
     *
     * @param array<int>|null $reviewIds
     */
    public function switchReviewsToManual(int $batchId, ?array $reviewIds = null): int
    {
        if ($reviewIds !== null && $reviewIds !== []) {
            $cleanIds = array_values(array_unique(array_map('intval', $reviewIds)));
            $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
            $sql = "UPDATE reviews
                       SET analysis_status = 'manual', error_message = NULL
                     WHERE batch_id = ?
                       AND id IN ($placeholders)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_merge([$batchId], $cleanIds));
            $affected = $stmt->rowCount();
        } else {
            $stmt = $this->pdo->prepare(
                "UPDATE reviews
                    SET analysis_status = 'manual', error_message = NULL
                  WHERE batch_id = :bid
                    AND analysis_status IN ('error', 'pending')"
            );
            $stmt->execute([':bid' => $batchId]);
            $affected = $stmt->rowCount();
        }

        $this->recomputeBatchStatus($batchId);
        return $affected;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAnalysisRuns(int $batchId, int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM analysis_runs WHERE batch_id = :bid ORDER BY id DESC LIMIT :lim'
        );
        $stmt->bindValue(':bid', $batchId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    // =========================================================================
    // 5. TRA CỨU CÂU NHẬN XÉT, DUYỆT & SỬA NHÃN + GHI LOG (label_edit_logs)
    // =========================================================================

    /**
     * Lấy danh sách câu nhận xét trong đợt kèm toàn bộ nhãn đã gán.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listReviewsByBatch(int $batchId, ?string $statusFilter = null, string $keyword = ''): array
    {
        $sql = 'SELECT r.* FROM reviews r WHERE r.batch_id = ?';
        $params = [$batchId];

        $allowedStatuses = ['pending', 'processing', 'done', 'unclassified', 'error', 'manual'];
        if ($statusFilter !== null && in_array($statusFilter, $allowedStatuses, true)) {
            $sql .= ' AND r.analysis_status = ?';
            $params[] = $statusFilter;
        }

        $kw = trim($keyword);
        if ($kw !== '') {
            $sql .= ' AND (r.content LIKE ? OR r.product_code LIKE ?)';
            $like = '%' . $kw . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY r.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        /** @var array<int, array<string, mixed>> $reviews */
        $reviews = $stmt->fetchAll();

        if ($reviews === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $reviews);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $lbStmt = $this->pdo->prepare(
            "SELECT rl.*, t.name AS topic_name, t.is_active AS topic_active
               FROM review_labels rl
               JOIN topics t ON t.id = rl.topic_id
              WHERE rl.review_id IN ($placeholders)
              ORDER BY COALESCE(rl.evidence_start, 999999) ASC, rl.id ASC"
        );
        $lbStmt->execute($ids);
        /** @var array<int, array<string, mixed>> $allLabels */
        $allLabels = $lbStmt->fetchAll();

        $labelsByReview = [];
        foreach ($allLabels as $lb) {
            $rid = (int) $lb['review_id'];
            $labelsByReview[$rid][] = $lb;
        }

        foreach ($reviews as &$rev) {
            $rid = (int) $rev['id'];
            $rev['labels'] = $labelsByReview[$rid] ?? [];
        }
        unset($rev);

        return $reviews;
    }

    public function getFirstReviewId(?int $batchId = null): ?int
    {
        if ($batchId !== null && $batchId > 0) {
            $stmt = $this->pdo->prepare('SELECT id FROM reviews WHERE batch_id = :bid ORDER BY id ASC LIMIT 1');
            $stmt->execute([':bid' => $batchId]);
            $val = $stmt->fetchColumn();
            if ($val !== false) {
                return (int) $val;
            }
        }
        $stmt = $this->pdo->query('SELECT id FROM reviews ORDER BY id ASC LIMIT 1');
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : null;
    }

    /**
     * Lấy chi tiết đầy đủ một câu nhận xét kèm đợt, danh sách chủ đề, nhãn hiện tại,
     * lịch sử chỉnh sửa và ID câu trước / câu tiếp theo trong cùng đợt.
     *
     * @return array<string, mixed>|null
     */
    public function getReviewDetail(int $reviewId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, b.name AS batch_name, b.domain AS batch_domain, b.topic_set_id,
                    ts.name AS topic_set_name
               FROM reviews r
               JOIN batches b ON b.id = r.batch_id
               LEFT JOIN topic_sets ts ON ts.id = b.topic_set_id
              WHERE r.id = :id'
        );
        $stmt->execute([':id' => $reviewId]);
        $review = $stmt->fetch();
        if (!is_array($review)) {
            return null;
        }

        $lbStmt = $this->pdo->prepare(
            'SELECT rl.*, t.name AS topic_name, t.is_active AS topic_active
               FROM review_labels rl
               JOIN topics t ON t.id = rl.topic_id
              WHERE rl.review_id = :rid
              ORDER BY COALESCE(rl.evidence_start, 999999) ASC, rl.id ASC'
        );
        $lbStmt->execute([':rid' => $reviewId]);
        $review['labels'] = $lbStmt->fetchAll();

        $topicSetId = isset($review['topic_set_id']) && $review['topic_set_id'] !== null
            ? (int) $review['topic_set_id']
            : 0;
        $review['available_topics'] = $topicSetId > 0
            ? $this->getTopicsForSet($topicSetId, false)
            : [];

        $logStmt = $this->pdo->prepare(
            'SELECT * FROM label_edit_logs WHERE review_id = :rid ORDER BY id DESC LIMIT 50'
        );
        $logStmt->execute([':rid' => $reviewId]);
        $review['edit_logs'] = $logStmt->fetchAll();

        $batchId = (int) $review['batch_id'];
        $prevStmt = $this->pdo->prepare(
            'SELECT id FROM reviews WHERE batch_id = :bid AND id < :cur ORDER BY id DESC LIMIT 1'
        );
        $prevStmt->execute([':bid' => $batchId, ':cur' => $reviewId]);
        $prevVal = $prevStmt->fetchColumn();
        $review['prev_review_id'] = $prevVal !== false ? (int) $prevVal : null;

        $nextStmt = $this->pdo->prepare(
            'SELECT id FROM reviews WHERE batch_id = :bid AND id > :cur ORDER BY id ASC LIMIT 1'
        );
        $nextStmt->execute([':bid' => $batchId, ':cur' => $reviewId]);
        $nextVal = $nextStmt->fetchColumn();
        $review['next_review_id'] = $nextVal !== false ? (int) $nextVal : null;

        return $review;
    }

    /**
     * Thêm mới (hoặc cập nhật nếu đã tồn tại cùng chủ đề + cảm xúc) một nhãn thủ công,
     * hỗ trợ lưu đồng thời cả Positive và Negative trên cùng một chủ đề, và ghi log vào label_edit_logs.
     */
    public function saveManualLabel(
        int $reviewId,
        int $topicId,
        string $sentiment,
        ?string $evidence,
        bool $isConfirmed = true,
        string $editor = 'admin',
        string $note = ''
    ): int {
        if (!in_array($sentiment, ['Positive', 'Negative', 'Neutral'], true)) {
            throw new InvalidArgumentException('Nhãn cảm xúc không hợp lệ.');
        }

        $rev = $this->validateReviewAndTopic($reviewId, $topicId);
        $content = (string) $rev['review_content'];
        $topicName = (string) $rev['topic_name'];

        $cleanEv = $evidence !== null ? trim($evidence) : '';
        [$start, $end] = $cleanEv !== ''
            ? Highlighter::locateSubstringSpan($content, $cleanEv)
            : [null, null];
        [$start, $end] = $this->normalizeSpan($start, $end);

        // Nếu khớp được trên câu gốc thì lấy nguyên văn lát cắt câu gốc
        if ($start !== null && $end !== null) {
            $cleanEv = mb_substr($content, $start, $end - $start, 'UTF-8');
        }

        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';
        $cleanNote = trim($note) !== '' ? mb_substr(trim($note), 0, 255, 'UTF-8') : null;

        $this->pdo->beginTransaction();
        try {
            $findStmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name
                   FROM review_labels rl
                   JOIN topics t ON t.id = rl.topic_id
                  WHERE rl.review_id = :rid AND rl.topic_id = :tid AND rl.sentiment = :sent
                  FOR UPDATE'
            );
            $findStmt->execute([
                ':rid' => $reviewId,
                ':tid' => $topicId,
                ':sent' => $sentiment,
            ]);
            $existing = $findStmt->fetch();

            if (is_array($existing)) {
                $labelId = (int) $existing['id'];
                $oldSnapshot = $this->buildLabelSnapshot($existing);

                $upd = $this->pdo->prepare(
                    "UPDATE review_labels
                        SET evidence = :ev,
                            evidence_start = :estart,
                            evidence_end = :eend,
                            source = 'manual',
                            is_confirmed = :conf,
                            confirmed_at = :cat
                      WHERE id = :id"
                );
                $upd->execute([
                    ':ev' => $cleanEv !== '' ? mb_substr($cleanEv, 0, 2000, 'UTF-8') : null,
                    ':estart' => $start,
                    ':eend' => $end,
                    ':conf' => $isConfirmed ? 1 : 0,
                    ':cat' => $isConfirmed ? date('Y-m-d H:i:s') : null,
                    ':id' => $labelId,
                ]);

                $newSnapshot = [
                    'topic_id' => $topicId,
                    'topic_name' => $topicName,
                    'sentiment' => $sentiment,
                    'evidence' => $cleanEv !== '' ? $cleanEv : null,
                    'evidence_start' => $start,
                    'evidence_end' => $end,
                    'source' => 'manual',
                    'is_confirmed' => $isConfirmed ? 1 : 0,
                ];
                $this->insertEditLog($reviewId, $labelId, 'update', $oldSnapshot, $newSnapshot, $cleanEditor, $cleanNote);
            } else {
                $ins = $this->pdo->prepare(
                    "INSERT INTO review_labels
                       (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed, confirmed_at)
                     VALUES
                       (:rid, :tid, :sent, :ev, :estart, :eend, 'manual', :conf, :cat)"
                );
                $ins->execute([
                    ':rid' => $reviewId,
                    ':tid' => $topicId,
                    ':sent' => $sentiment,
                    ':ev' => $cleanEv !== '' ? mb_substr($cleanEv, 0, 2000, 'UTF-8') : null,
                    ':estart' => $start,
                    ':eend' => $end,
                    ':conf' => $isConfirmed ? 1 : 0,
                    ':cat' => $isConfirmed ? date('Y-m-d H:i:s') : null,
                ]);
                $labelId = (int) $this->pdo->lastInsertId();

                $newSnapshot = [
                    'topic_id' => $topicId,
                    'topic_name' => $topicName,
                    'sentiment' => $sentiment,
                    'evidence' => $cleanEv !== '' ? $cleanEv : null,
                    'evidence_start' => $start,
                    'evidence_end' => $end,
                    'source' => 'manual',
                    'is_confirmed' => $isConfirmed ? 1 : 0,
                ];
                $this->insertEditLog($reviewId, $labelId, 'create', null, $newSnapshot, $cleanEditor, $cleanNote);
            }

            // Nếu câu đang ở trạng thái pending / unclassified / error thì chuyển sang manual
            $this->pdo->prepare(
                "UPDATE reviews
                    SET analysis_status = CASE
                          WHEN analysis_status IN ('pending', 'unclassified', 'error') THEN 'manual'
                          ELSE analysis_status
                        END,
                        error_message = NULL
                  WHERE id = :rid"
            )->execute([':rid' => $reviewId]);

            $this->pdo->commit();
            $this->recomputeBatchStatus((int) $rev['batch_id']);
            return $labelId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Sửa trực tiếp một bản ghi nhãn đã tồn tại (đổi chủ đề, cảm xúc, bằng chứng hoặc trạng thái xác nhận).
     */
    public function updateLabelById(
        int $labelId,
        int $reviewId,
        int $topicId,
        string $sentiment,
        ?string $evidence,
        bool $isConfirmed,
        string $editor = 'admin',
        string $note = ''
    ): void {
        if (!in_array($sentiment, ['Positive', 'Negative', 'Neutral'], true)) {
            throw new InvalidArgumentException('Nhãn cảm xúc không hợp lệ.');
        }

        $rev = $this->validateReviewAndTopic($reviewId, $topicId);
        $content = (string) $rev['review_content'];
        $topicName = (string) $rev['topic_name'];

        $cleanEv = $evidence !== null ? trim($evidence) : '';
        [$start, $end] = $cleanEv !== ''
            ? Highlighter::locateSubstringSpan($content, $cleanEv)
            : [null, null];
        [$start, $end] = $this->normalizeSpan($start, $end);
        if ($start !== null && $end !== null) {
            $cleanEv = mb_substr($content, $start, $end - $start, 'UTF-8');
        }

        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';
        $cleanNote = trim($note) !== '' ? mb_substr(trim($note), 0, 255, 'UTF-8') : null;

        $this->pdo->beginTransaction();
        try {
            $curStmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name
                   FROM review_labels rl
                   JOIN topics t ON t.id = rl.topic_id
                  WHERE rl.id = :id AND rl.review_id = :rid
                  FOR UPDATE'
            );
            $curStmt->execute([':id' => $labelId, ':rid' => $reviewId]);
            $current = $curStmt->fetch();
            if (!is_array($current)) {
                throw new InvalidArgumentException('Không tìm thấy nhãn cần chỉnh sửa.');
            }

            // Kiểm tra xung đột UNIQUE(review_id, topic_id, sentiment) với nhãn khác trên cùng câu
            $dupStmt = $this->pdo->prepare(
                'SELECT id FROM review_labels
                  WHERE review_id = :rid AND topic_id = :tid AND sentiment = :sent AND id <> :id'
            );
            $dupStmt->execute([
                ':rid' => $reviewId,
                ':tid' => $topicId,
                ':sent' => $sentiment,
                ':id' => $labelId,
            ]);
            if ($dupStmt->fetchColumn() !== false) {
                throw new InvalidArgumentException(
                    sprintf('Cặp nhãn "%s — %s" đã tồn tại trên câu nhận xét này.', $topicName, $sentiment)
                );
            }

            $oldSnapshot = $this->buildLabelSnapshot($current);

            $upd = $this->pdo->prepare(
                "UPDATE review_labels
                    SET topic_id = :tid,
                        sentiment = :sent,
                        evidence = :ev,
                        evidence_start = :estart,
                        evidence_end = :eend,
                        source = 'manual',
                        is_confirmed = :conf,
                        confirmed_at = :cat
                  WHERE id = :id"
            );
            $upd->execute([
                ':tid' => $topicId,
                ':sent' => $sentiment,
                ':ev' => $cleanEv !== '' ? mb_substr($cleanEv, 0, 2000, 'UTF-8') : null,
                ':estart' => $start,
                ':eend' => $end,
                ':conf' => $isConfirmed ? 1 : 0,
                ':cat' => $isConfirmed ? date('Y-m-d H:i:s') : null,
                ':id' => $labelId,
            ]);

            $newSnapshot = [
                'topic_id' => $topicId,
                'topic_name' => $topicName,
                'sentiment' => $sentiment,
                'evidence' => $cleanEv !== '' ? $cleanEv : null,
                'evidence_start' => $start,
                'evidence_end' => $end,
                'source' => 'manual',
                'is_confirmed' => $isConfirmed ? 1 : 0,
            ];
            $this->insertEditLog($reviewId, $labelId, 'update', $oldSnapshot, $newSnapshot, $cleanEditor, $cleanNote);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Xóa một cặp nhãn và lưu vết JSON vào label_edit_logs (label_id không gắn FK để giữ log sau khi xóa).
     */
    public function deleteLabelById(int $labelId, int $reviewId, string $editor = 'admin', string $note = ''): void
    {
        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';
        $cleanNote = trim($note) !== '' ? mb_substr(trim($note), 0, 255, 'UTF-8') : null;

        $this->pdo->beginTransaction();
        try {
            $curStmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name, r.batch_id
                   FROM review_labels rl
                   JOIN topics t ON t.id = rl.topic_id
                   JOIN reviews r ON r.id = rl.review_id
                  WHERE rl.id = :id AND rl.review_id = :rid
                  FOR UPDATE'
            );
            $curStmt->execute([':id' => $labelId, ':rid' => $reviewId]);
            $current = $curStmt->fetch();
            if (!is_array($current)) {
                throw new InvalidArgumentException('Không tìm thấy nhãn cần xóa.');
            }

            $oldSnapshot = $this->buildLabelSnapshot($current);
            $batchId = (int) $current['batch_id'];

            $del = $this->pdo->prepare('DELETE FROM review_labels WHERE id = :id AND review_id = :rid');
            $del->execute([':id' => $labelId, ':rid' => $reviewId]);

            $this->insertEditLog($reviewId, $labelId, 'delete', $oldSnapshot, null, $cleanEditor, $cleanNote);

            // Nếu xóa hết toàn bộ nhãn của câu thì đưa về trạng thái unclassified để nhắc rà soát
            $cntStmt = $this->pdo->prepare('SELECT COUNT(*) FROM review_labels WHERE review_id = :rid');
            $cntStmt->execute([':rid' => $reviewId]);
            if ((int) $cntStmt->fetchColumn() === 0) {
                $this->pdo->prepare(
                    "UPDATE reviews SET analysis_status = 'unclassified' WHERE id = :rid AND analysis_status IN ('done', 'manual')"
                )->execute([':rid' => $reviewId]);
            }

            $this->pdo->commit();
            $this->recomputeBatchStatus($batchId);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Đánh dấu xác nhận (is_confirmed = 1) hoặc bỏ xác nhận (is_confirmed = 0) cho 1 nhãn.
     */
    public function setLabelConfirmation(int $labelId, int $reviewId, bool $confirm, string $editor = 'admin'): void
    {
        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';

        $this->pdo->beginTransaction();
        try {
            $curStmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name
                   FROM review_labels rl
                   JOIN topics t ON t.id = rl.topic_id
                  WHERE rl.id = :id AND rl.review_id = :rid
                  FOR UPDATE'
            );
            $curStmt->execute([':id' => $labelId, ':rid' => $reviewId]);
            $current = $curStmt->fetch();
            if (!is_array($current)) {
                throw new InvalidArgumentException('Không tìm thấy nhãn cần xác nhận.');
            }

            $oldSnapshot = $this->buildLabelSnapshot($current);
            $newVal = $confirm ? 1 : 0;

            $upd = $this->pdo->prepare(
                'UPDATE review_labels
                    SET is_confirmed = :conf,
                        confirmed_at = :cat
                  WHERE id = :id'
            );
            $upd->execute([
                ':conf' => $newVal,
                ':cat' => $confirm ? date('Y-m-d H:i:s') : null,
                ':id' => $labelId,
            ]);

            $newSnapshot = $oldSnapshot;
            $newSnapshot['is_confirmed'] = $newVal;
            $this->insertEditLog(
                $reviewId,
                $labelId,
                $confirm ? 'confirm' : 'unconfirm',
                $oldSnapshot,
                $newSnapshot,
                $cleanEditor,
                null
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Xác nhận toàn bộ nhãn chưa xác nhận của một câu nhận xét (ghi log đầy đủ).
     */
    public function confirmAllForReview(int $reviewId, string $editor = 'admin'): int
    {
        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name
                   FROM review_labels rl
                   JOIN topics t ON t.id = rl.topic_id
                  WHERE rl.review_id = :rid AND rl.is_confirmed = 0
                  FOR UPDATE'
            );
            $stmt->execute([':rid' => $reviewId]);
            /** @var array<int, array<string, mixed>> $unconfirmed */
            $unconfirmed = $stmt->fetchAll();
            if ($unconfirmed === []) {
                $this->pdo->commit();
                return 0;
            }

            $now = date('Y-m-d H:i:s');
            $upd = $this->pdo->prepare(
                'UPDATE review_labels SET is_confirmed = 1, confirmed_at = :cat WHERE id = :id'
            );

            foreach ($unconfirmed as $row) {
                $lid = (int) $row['id'];
                $oldSnap = $this->buildLabelSnapshot($row);
                $newSnap = $oldSnap;
                $newSnap['is_confirmed'] = 1;
                $upd->execute([':cat' => $now, ':id' => $lid]);
                $this->insertEditLog($reviewId, $lid, 'confirm', $oldSnap, $newSnap, $cleanEditor, 'Xác nhận tất cả nhãn trong câu');
            }

            $this->pdo->commit();
            return count($unconfirmed);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Xác nhận hàng loạt toàn bộ nhãn AI chưa xác nhận trong một đợt phân tích.
     */
    public function confirmAllForBatch(int $batchId, string $editor = 'admin'): int
    {
        $cleanEditor = trim($editor) !== '' ? mb_substr(trim($editor), 0, 100, 'UTF-8') : 'admin';

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT rl.*, t.name AS topic_name
                   FROM review_labels rl
                   JOIN reviews r ON r.id = rl.review_id
                   JOIN topics t ON t.id = rl.topic_id
                  WHERE r.batch_id = :bid AND rl.is_confirmed = 0
                  FOR UPDATE'
            );
            $stmt->execute([':bid' => $batchId]);
            /** @var array<int, array<string, mixed>> $rows */
            $rows = $stmt->fetchAll();
            if ($rows === []) {
                $this->pdo->commit();
                return 0;
            }

            $now = date('Y-m-d H:i:s');
            $upd = $this->pdo->prepare(
                'UPDATE review_labels SET is_confirmed = 1, confirmed_at = :cat WHERE id = :id'
            );
            foreach ($rows as $row) {
                $lid = (int) $row['id'];
                $rid = (int) $row['review_id'];
                $oldSnap = $this->buildLabelSnapshot($row);
                $newSnap = $oldSnap;
                $newSnap['is_confirmed'] = 1;
                $upd->execute([':cat' => $now, ':id' => $lid]);
                $this->insertEditLog($rid, $lid, 'confirm', $oldSnap, $newSnap, $cleanEditor, 'Xác nhận hàng loạt theo đợt');
            }

            $this->pdo->commit();
            return count($rows);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 6. BÁO CÁO TỔNG HỢP, TRUY NGUỒN CÂU GỐC, XUẤT CSV & BIỂU ĐỒ NHÚNG (ADR-7, ADR-8)
    // =========================================================================

    /**
     * Lấy danh sách mã sản phẩm khác nhau phục vụ bộ lọc báo cáo / biểu đồ nhúng.
     *
     * @return array{codes: array<int, string>, has_empty: bool}
     */
    public function listDistinctProductCodes(?int $batchId = null): array
    {
        if ($batchId !== null && $batchId > 0) {
            $stmt = $this->pdo->prepare(
                'SELECT DISTINCT product_code FROM reviews WHERE batch_id = :bid ORDER BY product_code ASC'
            );
            $stmt->execute([':bid' => $batchId]);
        } else {
            $stmt = $this->pdo->query('SELECT DISTINCT product_code FROM reviews ORDER BY product_code ASC');
        }

        $codes = [];
        $hasEmpty = false;
        while ($row = $stmt->fetch()) {
            $val = (string) ($row['product_code'] ?? '');
            if ($val === '') {
                $hasEmpty = true;
            } else {
                $codes[] = $val;
            }
        }

        return [
            'codes' => $codes,
            'has_empty' => $hasEmpty,
        ];
    }

    /**
     * Danh sách các chủ đề hiển thị trong dropdown lọc báo cáo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTopicsForReportFilter(?int $batchId = null): array
    {
        if ($batchId !== null && $batchId > 0) {
            $stmt = $this->pdo->prepare(
                'SELECT t.*, ts.name AS topic_set_name, ts.domain
                   FROM batches b
                   JOIN topic_sets ts ON ts.id = b.topic_set_id
                   JOIN topics t ON t.topic_set_id = ts.id
                  WHERE b.id = :bid
                  ORDER BY t.sort_order ASC, t.id ASC'
            );
            $stmt->execute([':bid' => $batchId]);
        } else {
            $stmt = $this->pdo->query(
                'SELECT t.*, ts.name AS topic_set_name, ts.domain
                   FROM topics t
                   JOIN topic_sets ts ON ts.id = t.topic_set_id
                  ORDER BY ts.id ASC, t.sort_order ASC, t.id ASC'
            );
        }

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Tính bảng tổng hợp ma trận Chủ đề × Cảm xúc CHỈ ĐẾM NHÃN ĐÃ XÁC NHẬN (is_confirmed = 1),
     * đồng thời tách riêng số câu chưa phân loại (unclassified) và nhãn chờ duyệt.
     *
     * @return array<string, mixed>
     */
    public function getReportSummary(ReportFilter $filter): array
    {
        [$whereSql, $whereParams] = $filter->buildReviewWhereClause('r', true);
        [$whereNoStatusSql, $whereNoStatusParams] = $filter->buildReviewWhereClause('r', false);

        // 1. Thống kê tổng câu khớp bộ lọc & câu chưa phân loại (unclassified)
        $revStatStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_reviews,
                COALESCE(SUM(CASE WHEN r.analysis_status = 'unclassified' THEN 1 ELSE 0 END), 0) AS unclassified_in_view
             FROM reviews r
             WHERE {$whereSql}"
        );
        $revStatStmt->execute($whereParams);
        /** @var array<string, mixed> $revStat */
        $revStat = $revStatStmt->fetch() ?: ['total_reviews' => 0, 'unclassified_in_view' => 0];

        $unclScopeStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM reviews r WHERE {$whereNoStatusSql} AND r.analysis_status = 'unclassified'"
        );
        $unclScopeStmt->execute($whereNoStatusParams);
        $unclassifiedScopeCount = (int) $unclScopeStmt->fetchColumn();

        // 2. Đếm số câu có ít nhất 1 nhãn đã xác nhận và số nhãn AI chưa xác nhận
        $confRevStmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT r.id)
               FROM reviews r
               JOIN review_labels rl ON rl.review_id = r.id
              WHERE {$whereSql} AND rl.is_confirmed = 1"
        );
        $confRevStmt->execute($whereParams);
        $confirmedReviewCount = (int) $confRevStmt->fetchColumn();

        $unconfLbStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              WHERE {$whereSql} AND rl.is_confirmed = 0"
        );
        $unconfLbStmt->execute($whereParams);
        $unconfirmedLabelCount = (int) $unconfLbStmt->fetchColumn();

        // 3. Lấy danh sách chủ đề cơ sở (nếu lọc theo 1 đợt thì hiển thị đủ các chủ đề của đợt đó kể cả ô = 0)
        $topicsList = $this->listTopicsForReportFilter($filter->batchId);
        /** @var array<int, array<string, mixed>> $matrixByTopic */
        $matrixByTopic = [];
        foreach ($topicsList as $tp) {
            $tid = (int) $tp['id'];
            $matrixByTopic[$tid] = [
                'topic_id' => $tid,
                'topic_name' => (string) $tp['name'],
                'domain' => (string) ($tp['domain'] ?? ''),
                'topic_set_name' => (string) ($tp['topic_set_name'] ?? ''),
                'is_active' => (int) ($tp['is_active'] ?? 1),
                'Positive' => 0,
                'Negative' => 0,
                'Neutral' => 0,
                'unique_reviews' => 0,
            ];
        }

        // 4. Đếm từng ô (topic_id, sentiment) với rl.is_confirmed = 1
        $cellStmt = $this->pdo->prepare(
            "SELECT
                t.id AS topic_id,
                t.name AS topic_name,
                ts.domain,
                ts.name AS topic_set_name,
                t.is_active,
                rl.sentiment,
                COUNT(DISTINCT r.id) AS cnt
             FROM review_labels rl
             JOIN reviews r ON r.id = rl.review_id
             JOIN topics t ON t.id = rl.topic_id
             JOIN topic_sets ts ON ts.id = t.topic_set_id
             WHERE rl.is_confirmed = 1 AND {$whereSql}
             GROUP BY t.id, t.name, ts.domain, ts.name, t.is_active, rl.sentiment"
        );
        $cellStmt->execute($whereParams);
        while ($cRow = $cellStmt->fetch()) {
            $tid = (int) $cRow['topic_id'];
            $sent = (string) $cRow['sentiment'];
            $cnt = (int) $cRow['cnt'];
            if (!isset($matrixByTopic[$tid])) {
                $matrixByTopic[$tid] = [
                    'topic_id' => $tid,
                    'topic_name' => (string) $cRow['topic_name'],
                    'domain' => (string) $cRow['domain'],
                    'topic_set_name' => (string) $cRow['topic_set_name'],
                    'is_active' => (int) $cRow['is_active'],
                    'Positive' => 0,
                    'Negative' => 0,
                    'Neutral' => 0,
                    'unique_reviews' => 0,
                ];
            }
            if (in_array($sent, ['Positive', 'Negative', 'Neutral'], true)) {
                $matrixByTopic[$tid][$sent] = $cnt;
            }
        }

        // 5. Đếm số câu gốc duy nhất theo từng chủ đề (vì 1 câu có thể vừa Positive vừa Negative trên cùng chủ đề)
        $topicTotStmt = $this->pdo->prepare(
            "SELECT rl.topic_id, COUNT(DISTINCT r.id) AS uniq_cnt
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              WHERE rl.is_confirmed = 1 AND {$whereSql}
              GROUP BY rl.topic_id"
        );
        $topicTotStmt->execute($whereParams);
        while ($tRow = $topicTotStmt->fetch()) {
            $tid = (int) $tRow['topic_id'];
            if (isset($matrixByTopic[$tid])) {
                $matrixByTopic[$tid]['unique_reviews'] = (int) $tRow['uniq_cnt'];
            }
        }

        // Khi xem tất cả các đợt (batchId = null), ẩn các chủ đề chưa có nhãn nào để bảng gọn gàng
        if ($filter->batchId === null) {
            $matrixByTopic = array_filter(
                $matrixByTopic,
                static fn (array $m): bool => $m['unique_reviews'] > 0 || $filter->topicId === $m['topic_id']
            );
        }

        // 6. Tổng số câu gốc duy nhất theo từng sắc thái cảm xúc (chân bảng tổng hợp)
        $sentTotals = ['Positive' => 0, 'Negative' => 0, 'Neutral' => 0];
        $sentTotStmt = $this->pdo->prepare(
            "SELECT rl.sentiment, COUNT(DISTINCT r.id) AS uniq_cnt
               FROM review_labels rl
               JOIN reviews r ON r.id = rl.review_id
              WHERE rl.is_confirmed = 1 AND {$whereSql}
              GROUP BY rl.sentiment"
        );
        $sentTotStmt->execute($whereParams);
        while ($sRow = $sentTotStmt->fetch()) {
            $sent = (string) $sRow['sentiment'];
            if (isset($sentTotals[$sent])) {
                $sentTotals[$sent] = (int) $sRow['uniq_cnt'];
            }
        }

        return [
            'total_reviews' => (int) $revStat['total_reviews'],
            'confirmed_review_count' => $confirmedReviewCount,
            'unclassified_count' => $unclassifiedScopeCount,
            'unconfirmed_label_count' => $unconfirmedLabelCount,
            'sentiment_review_totals' => $sentTotals,
            'matrix_rows' => array_values($matrixByTopic),
        ];
    }

    /**
     * Truy nguồn danh sách câu nhận xét gốc tạo nên con số của bất kỳ ô nào trên bảng tổng hợp
     * (hoặc phục vụ xuất CSV theo đúng bộ lọc hiện tại).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getReportDrilldownReviews(ReportFilter $filter): array
    {
        // Trường hợp đặc biệt: người dùng đang truy nguồn nhóm chưa có nhãn xác nhận (unclassified / pending / error)
        $isNonLabeledStatus = $filter->topicId === null
            && $filter->sentiment === null
            && in_array($filter->reviewStatus, ['unclassified', 'pending', 'error'], true);

        [$whereSql, $whereParams] = $filter->buildReviewWhereClause('r', true);

        if ($isNonLabeledStatus) {
            $sql = "
                SELECT r.*, b.name AS batch_name, b.domain AS batch_domain
                  FROM reviews r
                  JOIN batches b ON b.id = r.batch_id
                 WHERE {$whereSql}
                 ORDER BY r.id ASC
            ";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($whereParams);
        } else {
            $extraClauses = ['rl.is_confirmed = 1'];
            $params = $whereParams;

            if ($filter->topicId !== null) {
                $extraClauses[] = 'rl.topic_id = ?';
                $params[] = $filter->topicId;
            }
            if ($filter->sentiment !== null) {
                $extraClauses[] = 'rl.sentiment = ?';
                $params[] = $filter->sentiment;
            }

            $extraSql = implode(' AND ', $extraClauses);
            $sql = "
                SELECT DISTINCT r.*, b.name AS batch_name, b.domain AS batch_domain
                  FROM reviews r
                  JOIN batches b ON b.id = r.batch_id
                  JOIN review_labels rl ON rl.review_id = r.id
                 WHERE {$whereSql} AND {$extraSql}
                 ORDER BY r.id ASC
            ";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        }

        /** @var array<int, array<string, mixed>> $reviews */
        $reviews = $stmt->fetchAll();
        if ($reviews === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $reviews);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $lbStmt = $this->pdo->prepare(
            "SELECT rl.*, t.name AS topic_name
               FROM review_labels rl
               JOIN topics t ON t.id = rl.topic_id
              WHERE rl.review_id IN ({$placeholders})
                AND rl.is_confirmed = 1
              ORDER BY COALESCE(rl.evidence_start, 999999) ASC, rl.id ASC"
        );
        $lbStmt->execute($ids);
        /** @var array<int, array<string, mixed>> $confirmedLabels */
        $confirmedLabels = $lbStmt->fetchAll();

        $byReview = [];
        $matchedByReview = [];
        foreach ($confirmedLabels as $lb) {
            $rid = (int) $lb['review_id'];
            $byReview[$rid][] = $lb;

            $topicMatch = ($filter->topicId === null) || ((int) $lb['topic_id'] === $filter->topicId);
            $sentMatch = ($filter->sentiment === null) || ((string) $lb['sentiment'] === $filter->sentiment);
            if ($topicMatch && $sentMatch) {
                $matchedByReview[$rid][] = $lb;
            }
        }

        foreach ($reviews as &$rev) {
            $rid = (int) $rev['id'];
            $allConf = $byReview[$rid] ?? [];
            $matchedConf = $matchedByReview[$rid] ?? $allConf;
            $rev['confirmed_labels'] = $allConf;
            $rev['highlight_labels'] = ($filter->topicId !== null || $filter->sentiment !== null)
                ? $matchedConf
                : $allConf;
        }
        unset($rev);

        return $reviews;
    }

    /**
     * Sinh gói dữ liệu đầy đủ cho trang nhúng biểu đồ độc lập `embed.php` (kèm danh sách câu gốc từng cột).
     *
     * @return array<string, mixed>
     */
    public function getEmbedChartData(?int $batchId, ?string $productCode = null): array
    {
        $filter = new ReportFilter($batchId, $productCode);
        $summary = $this->getReportSummary($filter);
        $batch = ($batchId !== null && $batchId > 0) ? $this->getBatch($batchId) : null;
        $products = $this->listDistinctProductCodes($batchId);

        /** @var array<int, array<string, mixed>> $matrixRows */
        $matrixRows = $summary['matrix_rows'];

        // Dựng danh sách câu gốc truy nguồn sẵn cho từng cột (topic_id:sentiment)
        /** @var array<string, array<int, array<string, mixed>>> $drilldownMap */
        $drilldownMap = [];
        foreach ($matrixRows as $mRow) {
            $tid = (int) $mRow['topic_id'];
            foreach (['Positive', 'Negative', 'Neutral'] as $sent) {
                $cnt = (int) $mRow[$sent];
                $key = $tid . ':' . $sent;
                if ($cnt <= 0) {
                    $drilldownMap[$key] = [];
                    continue;
                }

                $cellFilter = $filter->withOverrides([
                    'topic_id' => $tid,
                    'sentiment' => $sent,
                ]);
                $cellReviews = $this->getReportDrilldownReviews($cellFilter);
                $items = [];
                foreach ($cellReviews as $cRev) {
                    /** @var array<int, array<string, mixed>> $hlLabels */
                    $hlLabels = $cRev['highlight_labels'] ?? [];
                    $evParts = [];
                    foreach ($hlLabels as $hl) {
                        if (!empty($hl['evidence'])) {
                            $evParts[] = (string) $hl['evidence'];
                        }
                    }
                    $items[] = [
                        'id' => (int) $cRev['id'],
                        'product_code' => (string) $cRev['product_code'],
                        'review_time' => $cRev['review_time'] !== null ? (string) $cRev['review_time'] : null,
                        'content' => (string) $cRev['content'],
                        'highlighted_html' => Highlighter::renderHighlightedContent((string) $cRev['content'], $hlLabels),
                        'evidence' => implode('; ', $evParts),
                        'detail_url' => 'review_detail.php?id=' . (int) $cRev['id'],
                    ];
                }
                $drilldownMap[$key] = $items;
            }
        }

        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'batch' => $batch !== null ? [
                'id' => (int) $batch['id'],
                'name' => (string) $batch['name'],
                'domain' => (string) $batch['domain'],
                'topic_set_name' => (string) ($batch['topic_set_name'] ?? ''),
            ] : null,
            'product_code' => $filter->productCode,
            'available_products' => $products,
            'summary' => [
                'total_reviews' => $summary['total_reviews'],
                'confirmed_review_count' => $summary['confirmed_review_count'],
                'unclassified_count' => $summary['unclassified_count'],
                'unconfirmed_label_count' => $summary['unconfirmed_label_count'],
                'sentiment_review_totals' => $summary['sentiment_review_totals'],
            ],
            'topics' => $matrixRows,
            'drilldown' => $drilldownMap,
        ];
    }

    // =========================================================================
    // CÁC PHƯƠNG THỨC NỘI BỘ (PRIVATE HELPERS)
    // =========================================================================

    /**
     * @param array<int>|null $onlyIds
     * @return array<int, array<string, mixed>>
     */
    private function selectReviewsForAnalysis(int $batchId, string $mode, ?array $onlyIds): array
    {
        $params = [$batchId];
        $sql = 'SELECT id, content, analysis_status FROM reviews WHERE batch_id = ?';

        if ($onlyIds !== null && $onlyIds !== []) {
            $cleanIds = array_values(array_unique(array_map('intval', $onlyIds)));
            $inSql = implode(',', array_fill(0, count($cleanIds), '?'));
            $sql .= " AND id IN ($inSql)";
            $params = array_merge($params, $cleanIds);
        } else {
            if ($mode === 'retry_errors') {
                $sql .= " AND (analysis_status = 'error' OR (analysis_status = 'processing' AND updated_at < NOW() - INTERVAL 10 MINUTE))";
            } elseif ($mode === 'reanalyze') {
                $sql .= " AND analysis_status <> 'manual'";
            } else {
                $sql .= " AND (analysis_status IN ('pending', 'error') OR (analysis_status = 'processing' AND updated_at < NOW() - INTERVAL 10 MINUTE))";
            }
        }

        $sql .= ' ORDER BY id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @param array<int> $reviewIds
     */
    private function clearUnconfirmedAiLabels(array $reviewIds): void
    {
        if ($reviewIds === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
        $stmt = $this->pdo->prepare(
            "DELETE FROM review_labels
              WHERE source = 'ai'
                AND is_confirmed = 0
                AND review_id IN ($placeholders)"
        );
        $stmt->execute($reviewIds);
    }

    private function createAnalysisRun(int $batchId, string $mode, int $total): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO analysis_runs (batch_id, mode, status, total)
             VALUES (:bid, :mode, 'running', :tot)"
        );
        $stmt->execute([
            ':bid' => $batchId,
            ':mode' => $mode,
            ':tot' => $total,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function finishAnalysisRun(
        int $runId,
        string $status,
        ?string $provider,
        ?string $model,
        int $okCount,
        int $unclassifiedCount,
        int $errorCount,
        ?string $errorMessage
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE analysis_runs
                SET status = :st,
                    provider = :prov,
                    model = :mod,
                    ok_count = :okc,
                    unclassified_count = :uncc,
                    error_count = :errc,
                    error_message = :errmsg,
                    finished_at = NOW()
              WHERE id = :id'
        );
        $stmt->execute([
            ':st' => $status,
            ':prov' => $provider !== null && $provider !== '' ? mb_substr($provider, 0, 30, 'UTF-8') : null,
            ':mod' => $model !== null && $model !== '' ? mb_substr($model, 0, 150, 'UTF-8') : null,
            ':okc' => $okCount,
            ':uncc' => $unclassifiedCount,
            ':errc' => $errorCount,
            ':errmsg' => $errorMessage !== null && $errorMessage !== '' ? mb_substr($errorMessage, 0, 500, 'UTF-8') : null,
            ':id' => $runId,
        ]);
    }

    /**
     * @param array<int> $reviewIds
     */
    private function markChunkProcessing(array $reviewIds, int $runId): void
    {
        if ($reviewIds === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
        $sql = "UPDATE reviews
                   SET analysis_status = 'processing',
                       attempt_count = attempt_count + 1,
                       last_run_id = ?,
                       error_message = NULL
                 WHERE id IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$runId], $reviewIds));
    }

    /**
     * @param array<int> $reviewIds
     */
    private function markReviewsError(array $reviewIds, int $runId, string $errorMessage): void
    {
        if ($reviewIds === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
        $sql = "UPDATE reviews
                   SET analysis_status = 'error',
                       last_run_id = ?,
                       error_message = ?
                 WHERE id IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge(
            [$runId, mb_substr($errorMessage, 0, 500, 'UTF-8')],
            $reviewIds
        ));
    }

    /**
     * Lưu kết quả phân tích của 1 câu nhận xét bằng câu lệnh Upsert ADR-6 chống trùng lặp,
     * tuyệt đối không ghi đè các nhãn đã xác nhận (is_confirmed = 1) hoặc nhãn thủ công (source = 'manual').
     *
     * @param array<string, mixed> $itemResult
     * @param array<string, int> $topicNameMap
     */
    private function saveSingleReviewAiResult(
        int $reviewId,
        int $runId,
        ?string $provider,
        ?string $model,
        array $itemResult,
        array $topicNameMap
    ): string {
        $itemStatus = (string) ($itemResult['status'] ?? 'error');
        if ($itemStatus === 'error') {
            $errMsg = (string) ($itemResult['error'] ?? 'Mô hình trả lỗi cho câu nhận xét này.');
            $this->markReviewsError([$reviewId], $runId, $errMsg);
            return 'error';
        }

        $this->pdo->beginTransaction();
        try {
            $upsert = $this->pdo->prepare(
                "INSERT INTO review_labels
                   (review_id, topic_id, sentiment, evidence, evidence_start, evidence_end, source, is_confirmed)
                 VALUES
                   (:rid, :tid, :sent, :ev, :estart, :eend, 'ai', 0) AS new
                 ON DUPLICATE KEY UPDATE
                   evidence       = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence, new.evidence),
                   evidence_start = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_start, new.evidence_start),
                   evidence_end   = IF(review_labels.is_confirmed = 1 OR review_labels.source = 'manual', review_labels.evidence_end, new.evidence_end)"
            );

            $rawLabels = isset($itemResult['labels']) && is_array($itemResult['labels'])
                ? $itemResult['labels']
                : [];

            foreach ($rawLabels as $lb) {
                if (!is_array($lb)) {
                    continue;
                }
                $tKey = mb_strtolower(trim((string) ($lb['topic'] ?? '')), 'UTF-8');
                if (!isset($topicNameMap[$tKey])) {
                    continue;
                }
                $sentiment = (string) ($lb['sentiment'] ?? '');
                if (!in_array($sentiment, ['Positive', 'Negative', 'Neutral'], true)) {
                    continue;
                }

                $ev = isset($lb['evidence']) && is_string($lb['evidence']) && trim($lb['evidence']) !== ''
                    ? mb_substr($lb['evidence'], 0, 2000, 'UTF-8')
                    : null;
                $start = isset($lb['start']) && is_int($lb['start']) ? $lb['start'] : null;
                $end = isset($lb['end']) && is_int($lb['end']) ? $lb['end'] : null;
                [$start, $end] = $this->normalizeSpan($start, $end);

                $upsert->execute([
                    ':rid' => $reviewId,
                    ':tid' => $topicNameMap[$tKey],
                    ':sent' => $sentiment,
                    ':ev' => $ev,
                    ':estart' => $start,
                    ':eend' => $end,
                ]);
            }

            $cntStmt = $this->pdo->prepare('SELECT COUNT(*) FROM review_labels WHERE review_id = :rid');
            $cntStmt->execute([':rid' => $reviewId]);
            $labelCount = (int) $cntStmt->fetchColumn();

            $finalStatus = $labelCount > 0 ? 'done' : 'unclassified';

            $updRev = $this->pdo->prepare(
                'UPDATE reviews
                    SET analysis_status = :st,
                        last_run_id = :runid,
                        error_message = NULL,
                        analyzed_at = NOW(),
                        provider = :prov,
                        model = :mod
                  WHERE id = :rid'
            );
            $updRev->execute([
                ':st' => $finalStatus,
                ':runid' => $runId,
                ':prov' => $provider !== null && $provider !== '' ? mb_substr($provider, 0, 30, 'UTF-8') : null,
                ':mod' => $model !== null && $model !== '' ? mb_substr($model, 0, 150, 'UTF-8') : null,
                ':rid' => $reviewId,
            ]);

            $this->pdo->commit();
            return $finalStatus;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->markReviewsError([$reviewId], $runId, 'Lỗi lưu nhãn MySQL: ' . $e->getMessage());
            return 'error';
        }
    }

    /**
     * @return array{batch_id: int, review_content: string, topic_name: string}
     */
    private function validateReviewAndTopic(int $reviewId, int $topicId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.batch_id, r.content AS review_content, b.topic_set_id
               FROM reviews r
               JOIN batches b ON b.id = r.batch_id
              WHERE r.id = :rid'
        );
        $stmt->execute([':rid' => $reviewId]);
        $rev = $stmt->fetch();
        if (!is_array($rev)) {
            throw new InvalidArgumentException('Không tìm thấy câu nhận xét #' . $reviewId . '.');
        }

        $tStmt = $this->pdo->prepare('SELECT id, topic_set_id, name FROM topics WHERE id = :tid');
        $tStmt->execute([':tid' => $topicId]);
        $topic = $tStmt->fetch();
        if (!is_array($topic)) {
            throw new InvalidArgumentException('Chủ đề được chọn không tồn tại.');
        }

        if ($rev['topic_set_id'] !== null && (int) $topic['topic_set_id'] !== (int) $rev['topic_set_id']) {
            throw new InvalidArgumentException('Chủ đề không thuộc bộ chủ đề của đợt phân tích này.');
        }

        return [
            'batch_id' => (int) $rev['batch_id'],
            'review_content' => (string) $rev['review_content'],
            'topic_name' => (string) $topic['name'],
        ];
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function normalizeSpan(?int $start, ?int $end): array
    {
        if ($start === null || $end === null || $start < 0 || $end <= $start) {
            return [null, null];
        }
        return [$start, $end];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function buildLabelSnapshot(array $row): array
    {
        return [
            'topic_id' => (int) $row['topic_id'],
            'topic_name' => (string) ($row['topic_name'] ?? ''),
            'sentiment' => (string) $row['sentiment'],
            'evidence' => $row['evidence'] !== null ? (string) $row['evidence'] : null,
            'evidence_start' => $row['evidence_start'] !== null ? (int) $row['evidence_start'] : null,
            'evidence_end' => $row['evidence_end'] !== null ? (int) $row['evidence_end'] : null,
            'source' => (string) $row['source'],
            'is_confirmed' => (int) $row['is_confirmed'],
        ];
    }

    /**
     * @param array<string, mixed>|null $oldValue
     * @param array<string, mixed>|null $newValue
     */
    private function insertEditLog(
        int $reviewId,
        ?int $labelId,
        string $action,
        ?array $oldValue,
        ?array $newValue,
        string $editor,
        ?string $note
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO label_edit_logs (review_id, label_id, action, old_value, new_value, editor, note)
             VALUES (:rid, :lid, :act, :oldv, :newv, :ed, :nt)'
        );
        $stmt->execute([
            ':rid' => $reviewId,
            ':lid' => $labelId,
            ':act' => $action,
            ':oldv' => $oldValue !== null
                ? json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            ':newv' => $newValue !== null
                ? json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            ':ed' => $editor,
            ':nt' => $note,
        ]);
    }

    private function modeLabelVi(string $mode): string
    {
        return match ($mode) {
            'retry_errors' => 'Thử lại các câu lỗi',
            'reanalyze' => 'Phân tích lại toàn bộ câu chưa xác nhận',
            default => 'Phân tích các câu chờ & lỗi',
        };
    }

    private function buildRunSummaryMessage(
        int $total,
        int $okCount,
        int $unclassifiedCount,
        int $errorCount,
        ?string $lastError
    ): string {
        $base = sprintf(
            'Đã xử lý %d câu nhận xét: %d câu gán nhãn thành công, %d câu chưa khớp chủ đề (cần rà soát), %d câu lỗi.',
            $total,
            $okCount,
            $unclassifiedCount,
            $errorCount
        );
        if ($errorCount > 0 && $lastError !== null && $lastError !== '') {
            $base .= ' Lý do lỗi: ' . $lastError;
        }
        return $base;
    }
}
