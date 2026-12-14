<?php

declare(strict_types=1);

namespace App;

/**
 * Tiện ích xử lý văn bản tiếng UTF-8:
 * - Tô đậm (highlight) bằng chứng dựa trên tọa độ code point [start, end) từ Python, dự phòng tìm chuỗi con.
 * - Tính dedup_hash khớp 100% với công thức SHA-256 trong MySQL seed_sample.sql.
 * - Phân tích CSV & dòng nhập tay an toàn trên PHP 8.5.
 */
final class Highlighter
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Tính mã băm chống trùng trong cùng đợt, khớp chính xác với MySQL:
     * SHA2(CONCAT(TRIM(product_code), '|', LOWER(TRIM(REGEXP_REPLACE(content, '[[:space:]]+', ' ')))), 256)
     */
    public static function computeDedupHash(string $productCode, string $content): string
    {
        $normProduct = trim($productCode);
        $collapsed = preg_replace('/\s+/u', ' ', $content) ?? $content;
        $normContent = mb_strtolower(trim($collapsed), 'UTF-8');
        return hash('sha256', $normProduct . '|' . $normContent);
    }

    /**
     * Định vị vị trí ký tự [start, end) (theo code point UTF-8) của cụm evidence trên câu gốc.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public static function locateSubstringSpan(string $content, ?string $evidence): array
    {
        if ($evidence === null) {
            return [null, null];
        }
        $needle = trim($evidence);
        if ($needle === '' || $content === '') {
            return [null, null];
        }

        $pos = mb_strpos($content, $needle, 0, 'UTF-8');
        if ($pos === false) {
            $pos = mb_stripos($content, $needle, 0, 'UTF-8');
        }
        if ($pos === false) {
            return [null, null];
        }

        $len = mb_strlen($needle, 'UTF-8');
        return [$pos, $pos + $len];
    }

    /**
     * Tô đậm tất cả cụm evidence của các nhãn trên câu nhận xét gốc.
     * Ưu tiên dùng tọa độ [evidence_start, evidence_end) do Python trả về; nếu thiếu thì tìm chuỗi con.
     *
     * @param array<int, array<string, mixed>> $labels
     */
    public static function renderHighlightedContent(string $content, array $labels): string
    {
        if ($content === '' || $labels === []) {
            return nl2br(self::escape($content));
        }

        $chars = preg_split('//u', $content, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars) || $chars === []) {
            return nl2br(self::escape($content));
        }
        $totalChars = count($chars);

        /** @var array<int, array{start: int, end: int, sentiment: string, topics: array<int, string>}> $spans */
        $spans = [];

        foreach ($labels as $lb) {
            $start = isset($lb['evidence_start']) && $lb['evidence_start'] !== null ? (int) $lb['evidence_start'] : null;
            $end = isset($lb['evidence_end']) && $lb['evidence_end'] !== null ? (int) $lb['evidence_end'] : null;
            $evText = isset($lb['evidence']) ? (string) $lb['evidence'] : '';

            $validRange = ($start !== null && $end !== null && $start >= 0 && $end > $start && $end <= $totalChars);
            if (!$validRange && $evText !== '') {
                [$start, $end] = self::locateSubstringSpan($content, $evText);
                $validRange = ($start !== null && $end !== null && $start >= 0 && $end > $start && $end <= $totalChars);
            }

            if (!$validRange || $start === null || $end === null) {
                continue;
            }

            $sentiment = (string) ($lb['sentiment'] ?? 'Neutral');
            $topicName = (string) ($lb['topic_name'] ?? $lb['topic'] ?? 'Chủ đề');
            $sentimentVi = self::sentimentLabelVi($sentiment);

            $spans[] = [
                'start' => $start,
                'end' => $end,
                'sentiment' => $sentiment,
                'topics' => [$topicName . ' (' . $sentimentVi . ')'],
            ];
        }

        if ($spans === []) {
            return nl2br(self::escape($content));
        }

        usort($spans, static function (array $a, array $b): int {
            if ($a['start'] !== $b['start']) {
                return $a['start'] <=> $b['start'];
            }
            return $b['end'] <=> $a['end'];
        });

        // Gộp các span trùng hoặc chồng lấn để sinh HTML hợp lệ, không lồng thẻ <mark> vỡ cấu trúc
        /** @var array<int, array{start: int, end: int, sentiments: array<string, bool>, topics: array<int, string>}> $merged */
        $merged = [];
        foreach ($spans as $sp) {
            $lastIdx = count($merged) - 1;
            if ($lastIdx >= 0 && $sp['start'] < $merged[$lastIdx]['end']) {
                if ($sp['end'] > $merged[$lastIdx]['end']) {
                    $merged[$lastIdx]['end'] = $sp['end'];
                }
                $merged[$lastIdx]['sentiments'][$sp['sentiment']] = true;
                foreach ($sp['topics'] as $t) {
                    if (!in_array($t, $merged[$lastIdx]['topics'], true)) {
                        $merged[$lastIdx]['topics'][] = $t;
                    }
                }
            } else {
                $merged[] = [
                    'start' => $sp['start'],
                    'end' => $sp['end'],
                    'sentiments' => [$sp['sentiment'] => true],
                    'topics' => $sp['topics'],
                ];
            }
        }

        $htmlParts = [];
        $cursor = 0;

        foreach ($merged as $seg) {
            if ($cursor < $seg['start']) {
                $plain = implode('', array_slice($chars, $cursor, $seg['start'] - $cursor));
                $htmlParts[] = nl2br(self::escape($plain));
            }

            $markedText = implode('', array_slice($chars, $seg['start'], $seg['end'] - $seg['start']));
            $sentKeys = array_keys($seg['sentiments']);
            if (count($sentKeys) > 1) {
                $cssClass = 'ev-mark ev-mixed';
            } else {
                $only = $sentKeys[0];
                $cssClass = match ($only) {
                    'Positive' => 'ev-mark ev-positive',
                    'Negative' => 'ev-mark ev-negative',
                    default => 'ev-mark ev-neutral',
                };
            }

            $tooltip = implode(' + ', $seg['topics']);
            $htmlParts[] = sprintf(
                '<mark class="%s" title="%s">%s<span class="ev-tag">%s</span></mark>',
                self::escape($cssClass),
                self::escape($tooltip),
                nl2br(self::escape($markedText)),
                self::escape($tooltip)
            );
            $cursor = $seg['end'];
        }

        if ($cursor < $totalChars) {
            $tail = implode('', array_slice($chars, $cursor));
            $htmlParts[] = nl2br(self::escape($tail));
        }

        return implode('', $htmlParts);
    }

    public static function sentimentLabelVi(string $sentiment): string
    {
        return match ($sentiment) {
            'Positive' => 'Khen / Tích cực',
            'Negative' => 'Chê / Tiêu cực',
            'Neutral' => 'Trung tính',
            default => $sentiment,
        };
    }

    /**
     * Chuẩn hóa chuỗi thời gian về định dạng DATETIME MySQL (Y-m-d H:i:s).
     * Trả về [datetime|null, bool $isValid]. Rỗng được xem là hợp lệ (NULL).
     *
     * @return array{0: string|null, 1: bool}
     */
    public static function parseReviewTime(?string $raw): array
    {
        if ($raw === null) {
            return [null, true];
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [null, true];
        }

        // Đổi dấu 'T' của input datetime-local thành khoảng trắng
        $normalized = str_replace('T', ' ', $trimmed);
        $ts = strtotime($normalized);
        if ($ts === false) {
            return [null, false];
        }
        return [date('Y-m-d H:i:s', $ts), true];
    }

    /**
     * Đọc nội dung CSV thành mảng dòng thô [{line, product_code, review_time, content}].
     * Tương thích PHP 8.5 (truyền tường minh tham số $escape = '' cho fgetcsv).
     *
     * @return array<int, array{line: int, product_code: string, review_time: string, content: string}>
     */
    public static function parseCsvString(string $csvContent): array
    {
        // Bóc UTF-8 BOM nếu có
        if (str_starts_with($csvContent, "\xEF\xBB\xBF")) {
            $csvContent = substr($csvContent, 3);
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $csvContent);
        rewind($stream);

        $rows = [];
        $lineNum = 0;
        $headerMap = null;

        while (($cols = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $lineNum++;
            // fgetcsv trả [null] cho dòng trống hoàn toàn
            if ($cols === [null]) {
                $rows[] = [
                    'line' => $lineNum,
                    'product_code' => '',
                    'review_time' => '',
                    'content' => '',
                ];
                continue;
            }

            /** @var array<int, string> $cleanCols */
            $cleanCols = array_map(static fn ($v): string => is_string($v) ? $v : '', $cols);

            if ($headerMap === null && $lineNum === 1 && self::looksLikeHeader($cleanCols)) {
                $headerMap = self::buildHeaderMap($cleanCols);
                continue;
            }

            if ($headerMap !== null) {
                $productCode = isset($headerMap['product_code'], $cleanCols[$headerMap['product_code']])
                    ? trim($cleanCols[$headerMap['product_code']])
                    : '';
                $reviewTime = isset($headerMap['review_time'], $cleanCols[$headerMap['review_time']])
                    ? trim($cleanCols[$headerMap['review_time']])
                    : '';
                $content = isset($headerMap['content'], $cleanCols[$headerMap['content']])
                    ? $cleanCols[$headerMap['content']]
                    : '';
            } else {
                $count = count($cleanCols);
                if ($count === 1) {
                    $productCode = '';
                    $reviewTime = '';
                    $content = $cleanCols[0];
                } elseif ($count === 2) {
                    $productCode = trim($cleanCols[0]);
                    $reviewTime = '';
                    $content = $cleanCols[1];
                } else {
                    $productCode = trim($cleanCols[0]);
                    $reviewTime = trim($cleanCols[1]);
                    $content = implode(',', array_slice($cleanCols, 2));
                }
            }

            $rows[] = [
                'line' => $lineNum,
                'product_code' => $productCode,
                'review_time' => $reviewTime,
                'content' => $content,
            ];
        }

        fclose($stream);
        return $rows;
    }

    /**
     * Phân tích văn bản dán nhiều dòng (hỗ trợ dạng `product_code | review_time | content` hoặc mỗi dòng 1 câu).
     *
     * @return array<int, array{line: int, product_code: string, review_time: string, content: string}>
     */
    public static function parseManualLines(string $rawText, string $defaultProductCode = '', string $defaultReviewTime = ''): array
    {
        $lines = preg_split('/\R/u', $rawText);
        if (!is_array($lines)) {
            return [];
        }
        // Bỏ phần tử rỗng sinh ra do ký tự xuống dòng cuối cùng của textarea
        if (count($lines) > 1 && $lines[count($lines) - 1] === '') {
            array_pop($lines);
        }

        $rows = [];
        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;
            if (trim($line) === '') {
                $rows[] = [
                    'line' => $lineNo,
                    'product_code' => $defaultProductCode,
                    'review_time' => $defaultReviewTime,
                    'content' => '',
                ];
                continue;
            }

            if (str_contains($line, '|')) {
                $parts = explode('|', $line, 3);
                if (count($parts) === 3) {
                    $pCode = trim($parts[0]) !== '' ? trim($parts[0]) : $defaultProductCode;
                    $rTime = trim($parts[1]) !== '' ? trim($parts[1]) : $defaultReviewTime;
                    $content = trim($parts[2]);
                } else {
                    $pCode = trim($parts[0]) !== '' ? trim($parts[0]) : $defaultProductCode;
                    $rTime = $defaultReviewTime;
                    $content = trim($parts[1]);
                }
            } else {
                $pCode = $defaultProductCode;
                $rTime = $defaultReviewTime;
                $content = $line;
            }

            $rows[] = [
                'line' => $lineNo,
                'product_code' => $pCode,
                'review_time' => $rTime,
                'content' => $content,
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, string> $cols
     */
    private static function looksLikeHeader(array $cols): bool
    {
        $known = [
            'content', 'text', 'comment', 'review', 'nhan_xet', 'nhận xét', 'nội dung', 'noi_dung',
            'product_code', 'product', 'ma_sp', 'mã sản phẩm', 'review_time', 'created_at', 'thoi_gian',
        ];
        foreach ($cols as $col) {
            $norm = mb_strtolower(trim($col), 'UTF-8');
            if (in_array($norm, $known, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, string> $cols
     * @return array<string, int>
     */
    private static function buildHeaderMap(array $cols): array
    {
        $map = [];
        foreach ($cols as $idx => $col) {
            $norm = mb_strtolower(trim($col), 'UTF-8');
            if (in_array($norm, ['product_code', 'product', 'ma_sp', 'mã sp', 'mã sản phẩm', 'sku'], true)) {
                $map['product_code'] = $idx;
            } elseif (in_array($norm, ['review_time', 'time', 'date', 'created_at', 'thoi_gian', 'thời gian'], true)) {
                $map['review_time'] = $idx;
            } elseif (in_array($norm, ['content', 'text', 'comment', 'review', 'nhan_xet', 'nhận xét', 'nội dung', 'noi_dung'], true)) {
                $map['content'] = $idx;
            }
        }
        if (!isset($map['content'])) {
            $map['content'] = count($cols) - 1;
        }
        return $map;
    }
}
