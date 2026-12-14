<?php

declare(strict_types=1);

/**
 * Xuất báo cáo ra tệp CSV chuẩn UTF-8 BOM (mở đúng tiếng Việt trên Microsoft Excel)
 * khớp chính xác 100% với bộ lọc hiện tại trên report.php.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\FeedbackRepository;
use App\ReportFilter;

$repo = new FeedbackRepository();
$filter = ReportFilter::fromQuery($_GET);
$reviews = $repo->getReportDrilldownReviews($filter);

$filename = sprintf('absa_report_%s.csv', date('Ymd_His'));

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
if ($out === false) {
    http_response_code(500);
    echo 'Không mở được luồng xuất CSV.';
    exit;
}

// Ghi UTF-8 BOM để Excel nhận diện đúng bảng mã tiếng Việt
fwrite($out, "\xEF\xBB\xBF");

// Dòng tiêu đề cột CSV (truyền tường minh $escape = '' chuẩn PHP 8.5)
fputcsv(
    $out,
    [
        'review_id',
        'batch_id',
        'batch_name',
        'domain',
        'product_code',
        'review_time',
        'analysis_status',
        'content',
        'confirmed_labels',
        'evidences',
    ],
    ',',
    '"',
    ''
);

foreach ($reviews as $rev) {
    /** @var array<int, array<string, mixed>> $labels */
    $labels = $rev['highlight_labels'] ?? ($rev['confirmed_labels'] ?? []);

    $labelPairs = [];
    $evidences = [];
    foreach ($labels as $lb) {
        $labelPairs[] = (string) $lb['topic_name'] . ':' . (string) $lb['sentiment'];
        if (!empty($lb['evidence'])) {
            $evidences[] = (string) $lb['topic_name'] . '="' . (string) $lb['evidence'] . '"';
        }
    }

    fputcsv(
        $out,
        [
            (string) $rev['id'],
            (string) $rev['batch_id'],
            (string) $rev['batch_name'],
            (string) ($rev['batch_domain'] ?? ''),
            (string) $rev['product_code'],
            $rev['review_time'] !== null ? (string) $rev['review_time'] : '',
            (string) $rev['analysis_status'],
            (string) $rev['content'],
            implode(' | ', $labelPairs),
            implode(' | ', $evidences),
        ],
        ',',
        '"',
        ''
    );
}

fclose($out);
