<?php

declare(strict_types=1);

/**
 * Endpoint AJAX/JSON & Xuất CSV nội bộ cho 2 trang PHP chính (`index.php` và `admin.php`).
 * Kết nối trực tiếp MySQL 8.4 (`feedback_db`) qua PDO và gọi Python FastAPI (`:8000`) qua cURL.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\AdminChatbot;
use App\DashboardService;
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
    $dashService = new DashboardService();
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

        case 'gmaps_reanalyze':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $pcode = trim((string) ($body['product_code'] ?? ''));
            $topicSetId = (int) ($body['topic_set_id'] ?? 0);
            if ($pcode === '' || $topicSetId <= 0) {
                throw new InvalidArgumentException('Thiếu product_code hoặc topic_set_id hợp lệ.');
            }
            $resp = $pythonClient->reanalyzeGmapsPlace($pcode, $topicSetId);
            if (!$resp['ok'] || !is_array($resp['data'])) {
                json_response([
                    'ok' => false,
                    'error' => $resp['error_message'] ?? 'Không thể phân tích lại theo bộ chủ đề mới.',
                ], $resp['http_code'] >= 400 ? $resp['http_code'] : 502);
            }
            json_response([
                'ok' => true,
                'result' => $resp['data'],
                'recent_places' => $repo->listRecentGmapsPlaces(10),
                'place_dashboard' => $repo->getGmapsPlaceDashboard($pcode),
            ]);

        case 'gmaps_place_dashboard':
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            if ($pcode !== '' && !empty($_GET['touch'])) {
                $repo->touchProductViewed($pcode);
            }
            $recentPlaces = $repo->listRecentGmapsPlaces(10);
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

        case 'admin_chat':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $message = trim((string) ($body['message'] ?? ''));
            $pcode = trim((string) ($body['product_code'] ?? ''));
            $rawHistory = is_array($body['history'] ?? null) ? $body['history'] : [];
            $history = [];
            foreach (array_slice($rawHistory, -6) as $turn) {
                if (!is_array($turn)) {
                    continue;
                }
                $role = (string) ($turn['role'] ?? '');
                $content = trim((string) ($turn['content'] ?? ''));
                if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                    $history[] = ['role' => $role, 'content' => mb_substr($content, 0, 1500, 'UTF-8')];
                }
            }

            $recentPlaces = $repo->listRecentGmapsPlaces(10);
            if ($pcode === '' && $recentPlaces !== []) {
                $pcode = (string) $recentPlaces[0]['product_code'];
            }

            if ($message !== '') {
                $llmResp = $pythonClient->chatWithLlm($message, $pcode, $history);
                if (!empty($llmResp['ok']) && is_array($llmResp['data']) && !empty($llmResp['data']['reply'])) {
                    $llmData = $llmResp['data'];
                    json_response([
                        'ok' => true,
                        'reply' => (string) $llmData['reply'],
                        'suggestions' => is_array($llmData['suggestions'] ?? null) ? $llmData['suggestions'] : [],
                        'provider' => (string) ($llmData['provider'] ?? 'ollama'),
                        'model' => (string) ($llmData['model'] ?? 'qwen2.5'),
                        'timestamp' => date('H:i'),
                    ]);
                }
            }

            $placeDashboard = $pcode !== '' ? $repo->getGmapsPlaceDashboard($pcode) : null;
            $chatbot = new AdminChatbot();
            $chatResult = $chatbot->answer($message, $placeDashboard, $pythonClient->checkHealth(), $recentPlaces);
            json_response([
                'ok' => true,
                'reply' => $chatResult['reply'],
                'suggestions' => $chatResult['suggestions'],
                'provider' => 'fallback',
                'model' => 'rule-based',
                'intent' => $chatResult['intent'],
                'timestamp' => date('H:i'),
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

        // =====================================================================
        // ENDPOINTS DASHBOARD MỚI (OVERVIEW, FOCUS, PAGINATION, COMPARE, AUTH)
        // =====================================================================
        case 'overview':
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            $touch = !empty($_GET['touch']);
            $data = $dashService->getOverview($pcode, $touch);
            json_response(['ok' => true] + $data);

        case 'featured_reviews':
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            $sentiment = trim((string) ($_GET['sentiment'] ?? ''));
            $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 16;
            json_response([
                'ok' => true,
                'sentiment' => $sentiment,
                'items' => $dashService->getFeaturedReviews($pcode, $sentiment, $limit),
            ]);

        case 'reviews':
            $result = $dashService->getPaginatedReviews([
                'product_code' => $_GET['product_code'] ?? '',
                'star' => isset($_GET['star']) ? (int) $_GET['star'] : 0,
                'sentiment' => $_GET['sentiment'] ?? '',
                'sort' => $_GET['sort'] ?? 'newest',
                'q' => $_GET['q'] ?? '',
                'page' => isset($_GET['page']) ? (int) $_GET['page'] : 1,
                'limit' => isset($_GET['limit']) ? (int) $_GET['limit'] : 20,
            ]);
            json_response(['ok' => true] + $result);

        case 'places_for_compare':
            $result = $dashService->getPlacesForCompare([
                'topic_label' => $_GET['topic_label'] ?? '',
                'topic_set_id' => isset($_GET['topic_set_id']) ? (int) $_GET['topic_set_id'] : 0,
                'exclude_product_code' => $_GET['exclude_product_code'] ?? '',
                'q' => $_GET['q'] ?? '',
            ]);
            json_response(['ok' => true] + $result);

        case 'compare':
            $code1 = trim((string) ($_GET['code1'] ?? ''));
            $code2 = trim((string) ($_GET['code2'] ?? ''));
            $result = $dashService->getComparison($code1, $code2);
            json_response(['ok' => true] + $result);

        case 'update_place_coords':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $pcode = trim((string) ($body['product_code'] ?? ''));
            $lat = (float) ($body['lat'] ?? 0);
            $lng = (float) ($body['lng'] ?? 0);
            $dashService->updatePlaceCoords($pcode, $lat, $lng);
            json_response(['ok' => true]);

        case 'register':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $user = $dashService->registerUser(
                (string) ($body['full_name'] ?? ''),
                (string) ($body['email'] ?? ''),
                (string) ($body['password'] ?? '')
            );
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user'] = $user;
            json_response(['ok' => true, 'user' => $user]);

        case 'login':
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $user = $dashService->loginUser(
                (string) ($body['email'] ?? ''),
                (string) ($body['password'] ?? '')
            );
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user'] = $user;
            json_response(['ok' => true, 'user' => $user]);

        case 'logout':
            unset($_SESSION['user_id'], $_SESSION['user']);
            json_response(['ok' => true, 'user' => null]);

        case 'me':
            $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
            $meUser = $uid > 0 ? $dashService->getUserById($uid) : null;
            $_SESSION['user'] = $meUser;
            json_response([
                'ok' => true,
                'user' => $meUser,
            ]);

        case 'ai_status':
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            json_response(['ok' => true] + $dashService->getPlaceAiStatus($pcode));

        case 'admin_moderation_reviews':
            $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
            $curUser = $uid > 0 ? $dashService->getUserById($uid) : null;
            if ($curUser === null || ($curUser['role'] ?? 'user') !== 'admin') {
                json_response(['ok' => false, 'error' => 'Bạn không có quyền truy cập khu vực Quản trị & Duyệt nhãn.'], 403);
            }
            $pcode = trim((string) ($_GET['product_code'] ?? ''));
            $flt = trim((string) ($_GET['filter'] ?? 'all'));
            $pg = isset($_GET['page']) ? (int) $_GET['page'] : 1;
            $lim = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
            json_response(['ok' => true] + $dashService->getAdminModerationReviews($pcode, $flt, $pg, $lim));

        case 'admin_save_label':
            $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
            $curUser = $uid > 0 ? $dashService->getUserById($uid) : null;
            if ($curUser === null || ($curUser['role'] ?? 'user') !== 'admin') {
                json_response(['ok' => false, 'error' => 'Chỉ tài khoản quản trị viên (admin) mới được phép lưu duyệt nhãn.'], 403);
            }
            $body = $_POST !== [] ? $_POST : (json_decode((string) file_get_contents('php://input'), true) ?: []);
            $reviewId = (int) ($body['review_id'] ?? 0);
            $topicId = (int) ($body['topic_id'] ?? 0);
            $sentiment = trim((string) ($body['sentiment'] ?? ''));
            $labelId = isset($body['label_id']) && (int) $body['label_id'] > 0 ? (int) $body['label_id'] : null;
            $saved = $dashService->adminSaveReviewLabel($reviewId, $topicId, $sentiment, $labelId);
            json_response(['ok' => true] + $saved);

        default:
            json_response(['ok' => false, 'error' => 'Hành động API không hợp lệ.'], 400);
    }
} catch (InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Lỗi hệ thống: ' . $e->getMessage()], 500);
}
