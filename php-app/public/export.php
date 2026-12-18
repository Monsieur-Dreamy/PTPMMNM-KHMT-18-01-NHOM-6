<?php

declare(strict_types=1);

/**
 * Xuất báo cáo CSV chuẩn UTF-8 BOM cho đúng quán ăn Google Maps đang chọn.
 * Cột bắt buộc: Tên quán, Tác giả, Số sao (1-5), Khía cạnh (PhoBERT), Đoạn bằng chứng (evidence), Nội dung gốc, Thời gian.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\StoreRepository;

$repo = new StoreRepository();

$productCode = trim((string) ($_GET['product_code'] ?? ''));
$ratingFilter = isset($_GET['rating']) ? (int) $_GET['rating'] : 0;
$topicIdFilter = isset($_GET['topic_id']) ? (int) $_GET['topic_id'] : 0;
$queryFilter = trim((string) ($_GET['q'] ?? ''));

$filters = [
    'product_code' => $productCode,
    'rating' => $ratingFilter >= 1 && $ratingFilter <= 5 ? $ratingFilter : 0,
    'topic_id' => $topicIdFilter > 0 ? $topicIdFilter : 0,
    'q' => $queryFilter,
    'limit' => 500,
];

$reviews = $repo->listReviews($filters);

$safeSlug = $productCode !== '' ? preg_replace('/[^A-Za-z0-9_-]+/', '_', $productCode) : 'tat_ca';
$fileName = sprintf('gmaps_phobert_%s_%s.csv', $safeSlug ?: 'place', date('Ymd_His'));

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Ghi UTF-8 BOM để mở trực tiếp tiếng Việt chuẩn trên Microsoft Excel
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
if ($out !== false) {
    fputcsv($out, [
        'Tên quán',
        'Tác giả',
        'Số sao (1-5)',
        'Khía cạnh (PhoBERT)',
        'Đoạn bằng chứng (evidence)',
        'Nội dung gốc',
        'Thời gian',
    ], ',', '"', '');

    foreach ($reviews as $r) {
        $labels = is_array($r['labels'] ?? null) ? $r['labels'] : [];
        if ($labels === []) {
            $aspectsStr = ((string) $r['content'] === '[Chỉ đánh giá sao]')
                ? 'Chỉ đánh giá sao'
                : 'Chưa phân loại';
            $evidenceStr = '';
        } else {
            $uniqueAspects = [];
            $evParts = [];
            foreach ($labels as $lb) {
                $tName = (string) ($lb['topic_name'] ?? '');
                if ($tName !== '' && !in_array($tName, $uniqueAspects, true)) {
                    $uniqueAspects[] = $tName;
                }
                $ev = trim((string) ($lb['evidence'] ?? ''));
                if ($ev !== '') {
                    $evParts[] = $tName . ': "' . $ev . '"';
                }
            }
            $aspectsStr = implode(' | ', $uniqueAspects);
            $evidenceStr = implode(' | ', $evParts);
        }

        fputcsv($out, [
            (string) ($r['product_name'] ?? $r['product_code']),
            (string) ($r['author_name'] ?? 'Khách Google Maps'),
            (int) ($r['rating'] ?? 5),
            $aspectsStr,
            $evidenceStr,
            (string) ($r['content'] ?? ''),
            (string) ($r['created_at'] ?? ''),
        ], ',', '"', '');
    }

    fclose($out);
}
