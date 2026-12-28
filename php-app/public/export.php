<?php

declare(strict_types=1);

/**
 * Xuất báo cáo CSV chuẩn UTF-8 BOM cho đúng địa điểm Google Maps đang xem.
 * Đủ 11 cột chuẩn Đa lĩnh vực:
 * Tên địa điểm, Danh mục, Tác giả, Số sao, Trạng thái nội dung, Chủ đề, Cảm xúc AI, Lệch pha, Evidence, Nội dung gốc, Thời gian.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\StoreRepository;

$repo = new StoreRepository();

$productCode = trim((string) ($_GET['product_code'] ?? ''));
$ratingFilter = isset($_GET['rating']) ? (int) $_GET['rating'] : 0;
$topicIdFilter = isset($_GET['topic_id']) ? (int) $_GET['topic_id'] : 0;
$sentimentFilter = trim((string) ($_GET['sentiment'] ?? ''));
$queryFilter = trim((string) ($_GET['q'] ?? ''));

$filters = [
    'product_code' => $productCode,
    'rating' => $ratingFilter >= 1 && $ratingFilter <= 5 ? $ratingFilter : 0,
    'topic_id' => $topicIdFilter > 0 ? $topicIdFilter : 0,
    'sentiment' => in_array($sentimentFilter, ['Positive', 'Neutral', 'Negative'], true) ? $sentimentFilter : '',
    'q' => $queryFilter,
    'limit' => 500,
];

$reviews = $repo->listReviews($filters);

$safeSlug = $productCode !== '' ? preg_replace('/[^A-Za-z0-9_-]+/', '_', $productCode) : 'tat_ca';
$fileName = sprintf('gmaps_absa_%s_%s.csv', $safeSlug ?: 'place', date('Ymd_His'));

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Ghi UTF-8 BOM để mở trực tiếp tiếng Việt chuẩn trên Microsoft Excel
echo "\xEF\xBB\xBF";

$sentimentViMap = [
    'Positive' => 'Tích cực',
    'Neutral' => 'Trung lập',
    'Negative' => 'Tiêu cực',
];

$out = fopen('php://output', 'w');
if ($out !== false) {
    fputcsv($out, [
        'Tên địa điểm',
        'Danh mục',
        'Tác giả',
        'Số sao',
        'Trạng thái nội dung',
        'Chủ đề',
        'Cảm xúc AI',
        'Lệch pha',
        'Evidence',
        'Nội dung gốc',
        'Thời gian',
    ], ',', '"', '');

    foreach ($reviews as $r) {
        $labels = is_array($r['labels'] ?? null) ? $r['labels'] : [];
        $isStarOnly = !empty($r['is_star_only']);
        $contentStatus = $isStarOnly
            ? 'Chỉ chấm sao'
            : ($labels !== [] ? 'Có phân tích AI' : 'Chưa phân loại');
        $mismatchLabel = !empty($r['is_mismatch'])
            ? ('Có (' . (string) ($r['mismatch_reason'] ?? '') . ')')
            : 'Không';

        $placeName = (string) ($r['product_name'] ?? $r['product_code']);
        $category = (string) (($r['place_category'] ?? '') !== '' ? $r['place_category'] : ($r['domain'] ?? ''));

        if ($labels === []) {
            fputcsv($out, [
                $placeName,
                $category,
                (string) ($r['author_name'] ?? 'Khách Google Maps'),
                (int) ($r['rating'] ?? 5),
                $contentStatus,
                $isStarOnly ? 'Chỉ đánh giá sao' : 'Chưa phân loại',
                '—',
                $mismatchLabel,
                '',
                (string) ($r['content'] ?? ''),
                (string) ($r['created_at'] ?? ''),
            ], ',', '"', '');
            continue;
        }

        $topicParts = [];
        $sentParts = [];
        $evParts = [];
        foreach ($labels as $lb) {
            $tName = (string) ($lb['topic_name'] ?? '');
            $sRaw = (string) ($lb['sentiment'] ?? '');
            $sVi = $sentimentViMap[$sRaw] ?? $sRaw;
            $topicParts[] = $tName;
            $sentParts[] = $tName . ': ' . $sVi;
            $ev = trim((string) ($lb['evidence'] ?? ''));
            if ($ev !== '') {
                $evParts[] = $tName . ' (' . $sVi . '): "' . $ev . '"';
            }
        }

        fputcsv($out, [
            $placeName,
            $category,
            (string) ($r['author_name'] ?? 'Khách Google Maps'),
            (int) ($r['rating'] ?? 5),
            $contentStatus,
            implode(' | ', array_unique($topicParts)),
            implode(' | ', $sentParts),
            $mismatchLabel,
            implode(' | ', $evParts),
            (string) ($r['content'] ?? ''),
            (string) ($r['created_at'] ?? ''),
        ], ',', '"', '');
    }

    fclose($out);
}
