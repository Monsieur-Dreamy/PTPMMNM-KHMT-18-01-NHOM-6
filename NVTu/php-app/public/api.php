<?php

declare(strict_types=1);

/**
 * Endpoint AJAX/JSON & Xuất CSV nội bộ cho 2 trang PHP chính (`index.php` và `admin.php`).
 * Kết nối trực tiếp MySQL 8.4 (`feedback_db`) qua PDO và gọi Python FastAPI (`:8000`) qua cURL.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\PythonClient;
use App\StoreRepository;

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Xử lý tải ảnh đính kèm (JPG, PNG, WEBP <= 5MB, tối đa 5 ảnh) vào php-app/public/uploads/.
 *
 * @return array<int, string>
 */
function handle_uploaded_review_images(): array
{
    if (!isset($_FILES['images']) || !is_array($_FILES['images']['name'])) {
        return [];
    }

    $names = $_FILES['images']['name'];
    $tmpNames = $_FILES['images']['tmp_name'];
    $sizes = $_FILES['images']['size'];
    $errors = $_FILES['images']['error'];

    $count = count($names);
    $nonEmptyIndices = [];
    for ($i = 0; $i < $count; $i++) {
        if ((int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $nonEmptyIndices[] = $i;
        }
    }

    if (count($nonEmptyIndices) > 5) {
        throw new InvalidArgumentException('Chỉ được tải tối đa 5 hình ảnh cho mỗi đánh giá.');
    }

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    $savedPaths = [];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($nonEmptyIndices as $i) {
        $err = (int) ($errors[$i] ?? UPLOAD_ERR_OK);
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Lỗi khi tải tệp ảnh lên máy chủ (mã #' . $err . ').');
        }
        $size = (int) ($sizes[$i] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('Mỗi ảnh phải có dung lượng tối đa 5MB.');
        }

        $tmp = (string) ($tmpNames[$i] ?? '');
        $mime = (string) $finfo->file($tmp);
        if (!isset($allowedMime[$mime])) {
            throw new InvalidArgumentException('Ảnh sai định dạng. Chỉ chấp nhận JPG, PNG hoặc WEBP.');
        }

        $ext = $allowedMime[$mime];
        $fileName = 'rev_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $target = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('Không thể lưu tệp ảnh vào thư mục uploads.');
        }

        $savedPaths[] = 'uploads/' . $fileName;
    }

    return $savedPaths;
}

try {
    $repo = new StoreRepository();
    $pythonClient = new PythonClient();

    // Xuất CSV chuẩn UTF-8 BOM cho Microsoft Excel
    if ($action === 'export_csv') {
        $filters = [
            'product_code' => $_GET['product_code'] ?? '',
            'sentiment' => $_GET['sentiment'] ?? '',
            'topic_id' => isset($_GET['topic_id']) ? (int) $_GET['topic_id'] : 0,
            'status' => $_GET['status'] ?? '',
            'q' => $_GET['q'] ?? '',
            'limit' => 500,
        ];
        $reviews = $repo->listReviews($filters);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="feedback_absa_' . date('Ymd_His') . '.csv"');
        header('Cache-Control: no-store');

        // UTF-8 BOM để mở đúng tiếng Việt trên Excel
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fputcsv($out, [
                'ID', 'Ngày tạo', 'Mã SP', 'Tên sản phẩm', 'Ngành hàng', 'Khách hàng',
                'Số sao', 'Cảm xúc tổng', 'Trạng thái AI', 'Nhãn Chủ đề & Cảm xúc',
                'Bằng chứng (Evidence)', 'Nội dung gốc', 'Trạng thái xử lý', 'Phản hồi Admin',
            ], ',', '"', '');

            foreach ($reviews as $r) {
                $pairsStr = implode(' | ', array_map(
                    static fn (array $lb): string => $lb['topic_name'] . ':' . $lb['sentiment'] . ($lb['is_confirmed'] ? ' [Đã duyệt]' : ''),
                    $r['labels']
                ));
                $evStr = implode(' | ', array_map(
                    static fn (array $lb): string => $lb['topic_name'] . '="' . $lb['evidence'] . '"',
                    $r['labels']
                ));

                fputcsv($out, [
                    $r['id'],
                    $r['created_at'],
                    $r['product_code'],
                    $r['product_name'],
                    $r['domain'],
                    $r['author_name'],
                    $r['rating'],
                    $r['overall_sentiment'],
                    $r['analysis_status'],
                    $pairsStr,
                    $evStr,
                    $r['content'],
                    $r['workflow_status'],
                    $r['admin_reply'] ?? '',
                ], ',', '"', '');
            }
            fclose($out);
        }
        exit;
    }

    switch ($action) {
        case 'health':
            json_response([
                'ok' => true,
                'db' => ['online' => true, 'database' => 'feedback_db'],
                'ai' => $pythonClient->checkHealth(),
            ]);

        case 'list_products':
            json_response([
                'ok' => true,
                'products' => $repo->listProducts(),
                'topic_sets' => $repo->listTopicSets(),
            ]);

        case 'create_product':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $created = $repo->createProduct(is_array($body) ? $body : []);
            json_response(['ok' => true, 'product' => $created]);

        case 'add_topic':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $topicId = $repo->addTopic(
                (int) ($body['topic_set_id'] ?? 0),
                (string) ($body['name'] ?? ''),
                (string) ($body['description'] ?? ''),
                (string) ($body['domain'] ?? 'Sản phẩm chung')
            );
            json_response(['ok' => true, 'topic_id' => $topicId, 'topic_sets' => $repo->listTopicSets()]);

        case 'list_reviews':
            $filters = [
                'product_code' => $_GET['product_code'] ?? '',
                'rating' => isset($_GET['rating']) ? (int) $_GET['rating'] : 0,
                'only_photos' => !empty($_GET['only_photos']),
                'sentiment' => $_GET['sentiment'] ?? '',
                'topic_id' => isset($_GET['topic_id']) ? (int) $_GET['topic_id'] : 0,
                'status' => $_GET['status'] ?? '',
                'q' => $_GET['q'] ?? '',
                'limit' => isset($_GET['limit']) ? (int) $_GET['limit'] : 200,
            ];
            json_response([
                'ok' => true,
                'reviews' => $repo->listReviews($filters),
                'products' => $repo->listProducts(),
            ]);

        case 'submit_review':
            $uploaded = handle_uploaded_review_images();
            $res = $repo->submitReview($_POST, $uploaded, $pythonClient);
            json_response([
                'ok' => true,
                'review' => $res['review'],
                'ai_ok' => $res['ai_ok'],
                'ai_message' => $res['ai_message'],
                'products' => $repo->listProducts(),
            ]);

        case 'retry_ai':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $reviewId = (int) ($body['review_id'] ?? 0);
            if ($reviewId <= 0) {
                throw new InvalidArgumentException('Thiếu review_id hợp lệ.');
            }
            $outcome = $repo->analyzeSingleReview($reviewId, $pythonClient);
            json_response([
                'ok' => true,
                'ai_ok' => $outcome['ok'],
                'ai_message' => $outcome['message'],
                'review' => $repo->getReviewById($reviewId),
            ]);

        case 'analyze_pending':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $limit = isset($body['limit']) ? (int) $body['limit'] : 3;
            $batchSummary = $repo->analyzePendingBatch($limit, $pythonClient);
            json_response([
                'ok' => true,
                'summary' => $batchSummary,
            ]);

        case 'dashboard':
            json_response([
                'ok' => true,
                'dashboard' => $repo->getAdminDashboardData(),
                'products' => $repo->listProducts(),
                'topic_sets' => $repo->listTopicSets(),
                'ai_health' => $pythonClient->checkHealth(),
            ]);

        case 'gmaps_analyze':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $gmapsUrl = trim((string) ($body['gmaps_url'] ?? ''));
            if ($gmapsUrl === '') {
                throw new InvalidArgumentException('Vui lòng dán đường dẫn Google Maps của quán ăn.');
            }
            $forceRefresh = !empty($body['force_refresh']);
            $maxReviews = isset($body['max_reviews']) ? (int) $body['max_reviews'] : 30;
            $resp = $pythonClient->analyzeGmapsPlace($gmapsUrl, $forceRefresh, $maxReviews);
            if (!$resp['ok'] || !is_array($resp['data'])) {
                json_response([
                    'ok' => false,
                    'error' => $resp['error_message'] ?? 'Không thể khởi chạy phân tích Google Maps.',
                ], $resp['http_code'] >= 400 ? $resp['http_code'] : 502);
            }
            json_response([
                'ok' => true,
                'http_code' => $resp['http_code'],
                'result' => $resp['data'],
            ], $resp['http_code']);

        case 'gmaps_job':
            $jobId = trim((string) ($_GET['job_id'] ?? ''));
            if ($jobId === '') {
                throw new InvalidArgumentException('Thiếu tham số job_id.');
            }
            $resp = $pythonClient->getGmapsJob($jobId);
            if (!$resp['ok'] || !is_array($resp['data'])) {
                json_response([
                    'ok' => false,
                    'error' => $resp['error_message'] ?? 'Không lấy được trạng thái tiến trình.',
                ], $resp['http_code'] >= 400 ? $resp['http_code'] : 502);
            }
            json_response([
                'ok' => true,
                'job' => $resp['data'],
            ]);

        case 'gmaps_place_dashboard':
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            if ($pcode !== '' && !empty($_GET['touch'])) {
                $repo->touchProductViewed($pcode);
            }
            $recentPlaces = $repo->listRecentGmapsPlaces(8);
            if ($pcode === '' && $recentPlaces !== []) {
                $pcode = (string) $recentPlaces[0]['product_code'];
            }
            $placeDashboard = $pcode !== '' ? $repo->getGmapsPlaceDashboard($pcode) : null;
            json_response([
                'ok' => true,
                'selected_code' => $pcode,
                'recent_places' => $recentPlaces,
                'place_dashboard' => $placeDashboard,
                'ai_health' => $pythonClient->checkHealth(),
            ]);

        case 'review_detail':
            $reviewId = (int) ($_GET['review_id'] ?? 0);
            $detail = $repo->getReviewById($reviewId);
            if ($detail === null) {
                json_response(['ok' => false, 'error' => 'Không tìm thấy đánh giá.'], 404);
            }
            json_response(['ok' => true, 'review' => $detail]);

        case 'save_label':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $topicId = (int) ($body['topic_id'] ?? 0);
            $sentiment = (string) ($body['sentiment'] ?? '');
            $evidence = isset($body['evidence']) ? (string) $body['evidence'] : null;
            $confirm = !isset($body['is_confirmed']) || !empty($body['is_confirmed']);
            $labelId = $repo->upsertManualLabel($reviewId, $topicId, $sentiment, $evidence, $confirm);
            json_response([
                'ok' => true,
                'label_id' => $labelId,
                'review' => $repo->getReviewById($reviewId),
            ]);

        case 'confirm_label':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $labelId = (int) ($body['label_id'] ?? 0);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $confirmed = !empty($body['is_confirmed']);
            $repo->setLabelConfirmed($labelId, $confirmed);
            json_response([
                'ok' => true,
                'review' => $reviewId > 0 ? $repo->getReviewById($reviewId) : null,
            ]);

        case 'delete_label':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $labelId = (int) ($body['label_id'] ?? 0);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $repo->deleteLabel($labelId);
            json_response([
                'ok' => true,
                'review' => $reviewId > 0 ? $repo->getReviewById($reviewId) : null,
            ]);

        case 'save_reply':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $replyText = (string) ($body['admin_reply'] ?? '');
            $wfStatus = (string) ($body['workflow_status'] ?? 'Resolved');
            $repo->saveAdminReply($reviewId, $replyText, $wfStatus);
            json_response([
                'ok' => true,
                'review' => $repo->getReviewById($reviewId),
            ]);

        case 'delete_review':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $repo->deleteReview($reviewId);
            json_response(['ok' => true]);

        default:
            json_response(['ok' => false, 'error' => 'Hành động API không hợp lệ.'], 400);
    }
} catch (InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Lỗi hệ thống: ' . $e->getMessage()], 500);
}
