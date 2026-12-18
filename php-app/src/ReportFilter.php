<?php

declare(strict_types=1);

namespace App;

/**
 * Bộ lọc dùng chung cho Bảng tổng hợp, Truy nguồn (Drill-down), Xuất CSV và Biểu đồ nhúng (ADR-8).
 * Đảm bảo mọi con số trên bảng tổng hợp khớp tuyệt đối 100% với danh sách câu gốc khi bấm vào ô.
 */
final class ReportFilter
{
    public ?int $batchId;
    public ?string $productCode;
    public ?int $topicId;
    public ?string $sentiment;
    public ?string $reviewStatus;
    public ?string $keyword;

    public function __construct(
        ?int $batchId = null,
        ?string $productCode = null,
        ?int $topicId = null,
        ?string $sentiment = null,
        ?string $reviewStatus = null,
        ?string $keyword = null
    ) {
        $this->batchId = ($batchId !== null && $batchId > 0) ? $batchId : null;

        $cleanProd = $productCode !== null ? trim($productCode) : '';
        $this->productCode = $cleanProd !== '' ? $cleanProd : null;

        $this->topicId = ($topicId !== null && $topicId > 0) ? $topicId : null;

        $cleanSent = $sentiment !== null ? trim($sentiment) : '';
        $this->sentiment = in_array($cleanSent, ['Positive', 'Negative', 'Neutral'], true)
            ? $cleanSent
            : null;

        $cleanStatus = $reviewStatus !== null ? trim($reviewStatus) : '';
        $this->reviewStatus = in_array(
            $cleanStatus,
            ['pending', 'processing', 'done', 'unclassified', 'error', 'manual'],
            true
        ) ? $cleanStatus : null;

        $cleanKw = $keyword !== null ? trim($keyword) : '';
        $this->keyword = $cleanKw !== '' ? $cleanKw : null;
    }

    /**
     * Khởi tạo bộ lọc an toàn từ mảng $_GET.
     *
     * @param array<string, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        $batchId = isset($query['batch_id']) && $query['batch_id'] !== '' ? (int) $query['batch_id'] : null;
        $productCode = isset($query['product_code']) && is_string($query['product_code']) ? $query['product_code'] : null;
        $topicId = isset($query['topic_id']) && $query['topic_id'] !== '' ? (int) $query['topic_id'] : null;
        $sentiment = isset($query['sentiment']) && is_string($query['sentiment']) ? $query['sentiment'] : null;
        $reviewStatus = isset($query['status']) && is_string($query['status']) ? $query['status'] : null;
        $keyword = isset($query['q']) && is_string($query['q']) ? $query['q'] : null;

        return new self($batchId, $productCode, $topicId, $sentiment, $reviewStatus, $keyword);
    }

    /**
     * Tạo bản sao bộ lọc với các tham số ghi đè (dùng để sinh URL truy nguồn cho từng ô số đếm).
     *
     * @param array<string, mixed> $overrides
     */
    public function withOverrides(array $overrides): self
    {
        $batchId = array_key_exists('batch_id', $overrides)
            ? ($overrides['batch_id'] !== null ? (int) $overrides['batch_id'] : null)
            : $this->batchId;

        $productCode = array_key_exists('product_code', $overrides)
            ? ($overrides['product_code'] !== null ? (string) $overrides['product_code'] : null)
            : $this->productCode;

        $topicId = array_key_exists('topic_id', $overrides)
            ? ($overrides['topic_id'] !== null ? (int) $overrides['topic_id'] : null)
            : $this->topicId;

        $sentiment = array_key_exists('sentiment', $overrides)
            ? ($overrides['sentiment'] !== null ? (string) $overrides['sentiment'] : null)
            : $this->sentiment;

        $reviewStatus = array_key_exists('status', $overrides)
            ? ($overrides['status'] !== null ? (string) $overrides['status'] : null)
            : $this->reviewStatus;

        $keyword = array_key_exists('q', $overrides)
            ? ($overrides['q'] !== null ? (string) $overrides['q'] : null)
            : $this->keyword;

        return new self($batchId, $productCode, $topicId, $sentiment, $reviewStatus, $keyword);
    }

    /**
     * Sinh mệnh đề điều kiện SQL trên bảng `reviews r` (dùng placeholder dấu hỏi `?` tương thích native prepare).
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public function buildReviewWhereClause(string $reviewAlias = 'r', bool $includeStatus = true): array
    {
        $clauses = ['1 = 1'];
        $params = [];

        if ($this->batchId !== null) {
            $clauses[] = "{$reviewAlias}.batch_id = ?";
            $params[] = $this->batchId;
        }

        if ($this->productCode !== null) {
            if ($this->productCode === '__EMPTY__') {
                $clauses[] = "{$reviewAlias}.product_code = ''";
            } else {
                $clauses[] = "{$reviewAlias}.product_code = ?";
                $params[] = $this->productCode;
            }
        }

        if ($includeStatus && $this->reviewStatus !== null) {
            $clauses[] = "{$reviewAlias}.analysis_status = ?";
            $params[] = $this->reviewStatus;
        }

        if ($this->keyword !== null) {
            $clauses[] = "({$reviewAlias}.content LIKE ? OR {$reviewAlias}.product_code LIKE ?)";
            $like = '%' . $this->keyword . '%';
            $params[] = $like;
            $params[] = $like;
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * Sinh chuỗi query string cho liên kết HTML / CSV export.
     *
     * @param array<string, int|string|null> $extra
     */
    public function toQueryString(array $extra = []): string
    {
        $data = [
            'batch_id' => $this->batchId,
            'product_code' => $this->productCode,
            'topic_id' => $this->topicId,
            'sentiment' => $this->sentiment,
            'status' => $this->reviewStatus,
            'q' => $this->keyword,
        ];

        foreach ($extra as $k => $v) {
            $data[$k] = $v;
        }

        $filtered = [];
        foreach ($data as $k => $v) {
            if ($v !== null && $v !== '') {
                $filtered[$k] = $v;
            }
        }

        return http_build_query($filtered);
    }
}
