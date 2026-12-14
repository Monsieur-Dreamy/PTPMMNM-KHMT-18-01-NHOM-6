<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Database;
use App\FeedbackRepository;
use App\Highlighter;
use App\PythonClient;

$repo = new FeedbackRepository();
$pyClient = new PythonClient();
$appCfg = Database::getAppConfig();
$chunkSize = (int) ($appCfg['python_service']['chunk_size'] ?? 5);

$batches = $repo->listBatchesWithStats();

$batchId = isset($_GET['batch_id']) ? (int) $_GET['batch_id'] : 0;
if ($batchId <= 0 && isset($_POST['batch_id'])) {
    $batchId = (int) $_POST['batch_id'];
}
if ($batchId <= 0 && $batches !== []) {
    $batchId = (int) $batches[0]['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Phiên biểu mẫu không hợp lệ (CSRF). Vui lòng thử lại.');
        redirect_to('analyze.php' . ($batchId > 0 ? '?batch_id=' . $batchId : ''));
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'run_analysis') {
            $mode = (string) ($_POST['mode'] ?? 'all_pending');
            $singleId = isset($_POST['single_review_id']) ? (int) $_POST['single_review_id'] : 0;
            $onlyIds = $singleId > 0 ? [$singleId] : null;

            $summary = $repo->runBatchAnalysis($batchId, $mode, $pyClient, $chunkSize, $onlyIds);

            if (!$summary['ran']) {
                set_flash($summary['ok'] ? 'info' : 'warning', (string) $summary['message']);
            } elseif ($summary['ok']) {
                set_flash('success', (string) $summary['message']);
            } elseif (((int) ($summary['ok_count'] ?? 0) + (int) ($summary['unclassified_count'] ?? 0)) > 0) {
                set_flash('warning', (string) $summary['message']);
            } else {
                set_flash('danger', (string) $summary['message']);
            }
            redirect_to('analyze.php?batch_id=' . $batchId);
        }

        if ($action === 'switch_manual') {
            $singleId = isset($_POST['single_review_id']) ? (int) $_POST['single_review_id'] : 0;
            if ($singleId > 0) {
                $repo->switchReviewsToManual($batchId, [$singleId]);
                set_flash('info', 'Đã chuyển câu #' . $singleId . ' sang chế độ Gán nhãn thủ công. Hãy thêm nhãn bên dưới.');
                redirect_to('review_detail.php?id=' . $singleId);
            }

            $switched = $repo->switchReviewsToManual($batchId, null);
            set_flash(
                'info',
                sprintf('Đã chuyển %d câu lỗi/chờ sang chế độ Gán nhãn thủ công. Bấm vào từng câu để gán nhãn.', $switched)
            );
            redirect_to('analyze.php?batch_id=' . $batchId . '&status=manual');
        }

        if ($action === 'change_topic_set') {
            $newSetId = (int) ($_POST['topic_set_id'] ?? 0);
            $repo->updateBatchTopicSet($batchId, $newSetId);
            set_flash('success', 'Đã cập nhật bộ chủ đề cho đợt phân tích #' . $batchId . '.');
            redirect_to('analyze.php?batch_id=' . $batchId);
        }

        if ($action === 'confirm_all_batch') {
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));
            $confirmedCount = $repo->confirmAllForBatch($batchId, $editor !== '' ? $editor : 'admin');
            if ($confirmedCount > 0) {
                set_flash('success', sprintf('Đã xác nhận %d nhãn trong đợt #%d để đưa vào báo cáo tổng hợp.', $confirmedCount, $batchId));
            } else {
                set_flash('info', 'Tất cả nhãn hiện có trong đợt đã ở trạng thái xác nhận.');
            }
            redirect_to('analyze.php?batch_id=' . $batchId);
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Thao tác không thành công: ' . $e->getMessage());
        redirect_to('analyze.php' . ($batchId > 0 ? '?batch_id=' . $batchId : ''));
    }
}

$currentBatch = $batchId > 0 ? $repo->getBatch($batchId) : null;
$topicSets = $repo->listTopicSetsWithTopics();
$health = $pyClient->checkHealth();

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) && $_GET['status'] !== ''
    ? $_GET['status']
    : null;
$keyword = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

$activeTopics = [];
$unclassifiedReviews = [];
$errorReviews = [];
$filteredReviews = [];
$analysisRuns = [];

if ($currentBatch !== null) {
    $tsId = isset($currentBatch['topic_set_id']) && $currentBatch['topic_set_id'] !== null
        ? (int) $currentBatch['topic_set_id']
        : 0;
    if ($tsId > 0) {
        $activeTopics = $repo->getTopicsForSet($tsId, true);
    }
    $unclassifiedReviews = $repo->listReviewsByBatch($batchId, 'unclassified');
    $errorReviews = $repo->listReviewsByBatch($batchId, 'error');
    $filteredReviews = $repo->listReviewsByBatch($batchId, $statusFilter, $keyword);
    $analysisRuns = $repo->listAnalysisRuns($batchId, 6);
}

$pageTitle = 'Phân tích AI, Xử lý lỗi & Rà soát câu nhận xét';
$activeNav = 'analyze';
require dirname(__DIR__) . '/views/layout_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1">Điều phối Phân tích AI &amp; Rà soát kết quả</h1>
        <p class="text-muted small mb-0">
            Gửi câu nhận xét sang dịch vụ Python theo lô <?= $chunkSize ?> câu, chống ghi trùng khi Thử lại và tách riêng câu chưa phân loại.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-sm btn-outline-secondary">&larr; Danh sách đợt</a>
        <?php if ($currentBatch !== null): ?>
            <a href="import.php?batch_id=<?= (int) $currentBatch['id'] ?>" class="btn btn-sm btn-outline-primary">
                + Nhập thêm nhận xét
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Thông báo trạng thái dịch vụ Python bằng chữ rõ ràng -->
<div class="alert <?= $health['ready'] ? 'alert-success' : ($health['reachable'] ? 'alert-warning' : 'alert-danger') ?> d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
    <div>
        <strong>Kết nối Dịch vụ AI Python:</strong> <?= e($health['message']) ?>
    </div>
    <span class="small">URL: <code><?= e($pyClient->getAnalyzeUrl()) ?></code></span>
</div>

<?php if ($currentBatch === null): ?>
    <div class="alert alert-warning">
        Chưa có đợt phân tích nào trong hệ thống. Vui lòng <a href="index.php" class="alert-link">tạo đợt mới tại trang chủ</a>.
    </div>
<?php else: ?>
    <!-- Bộ chọn đợt & cấu hình bộ chủ đề -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <form method="get" action="analyze.php">
                        <label for="batch_selector" class="form-label fw-semibold small mb-1">Đang làm việc với Đợt phân tích:</label>
                        <select id="batch_selector" name="batch_id" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($batches as $b): ?>
                                <option value="<?= (int) $b['id'] ?>" <?= ((int) $b['id'] === $batchId) ? 'selected' : '' ?>>
                                    #<?= (int) $b['id'] ?> — <?= e((string) $b['name']) ?> (<?= (int) $b['total_reviews'] ?> câu)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>

                <div class="col-lg-5">
                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>" class="row g-2 align-items-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_topic_set">
                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                        <div class="col-sm-8">
                            <label for="topic_set_select" class="form-label fw-semibold small mb-1">Bộ chủ đề áp dụng (Ngành: <?= e((string) $currentBatch['domain']) ?>):</label>
                            <select id="topic_set_select" name="topic_set_id" class="form-select">
                                <?php foreach ($topicSets as $ts): ?>
                                    <option value="<?= (int) $ts['id'] ?>"
                                        <?= ((int) ($currentBatch['topic_set_id'] ?? 0) === (int) $ts['id']) ? 'selected' : '' ?>>
                                        <?= e((string) $ts['name']) ?> (<?= count($ts['topics']) ?> chủ đề)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-4 d-grid">
                            <button type="submit" class="btn btn-outline-secondary">Đổi bộ chủ đề</button>
                        </div>
                    </form>
                </div>

                <div class="col-lg-2 text-lg-end">
                    <?= batch_status_badge((string) $currentBatch['status']) ?>
                </div>
            </div>

            <!-- Danh sách chủ đề động sẽ gửi kèm sang Python -->
            <div class="mt-3 pt-3 border-top small">
                <span class="fw-semibold text-muted me-1">Chủ đề đang bật gửi sang Python (<?= count($activeTopics) ?>):</span>
                <?php if ($activeTopics === []): ?>
                    <span class="text-danger">Chưa có chủ đề nào đang bật! Hãy bật chủ đề ở trang chủ.</span>
                <?php else: ?>
                    <?php foreach ($activeTopics as $tp): ?>
                        <span class="badge bg-light text-dark border me-1 mb-1" title="<?= e((string) $tp['description']) ?>">
                            <?= e((string) $tp['name']) ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Thanh điều khiển chạy phân tích AI / Thử lại / Xác nhận hàng loạt -->
    <div class="card mb-4">
        <div class="card-header">Bảng điều khiển Phân tích AI</div>
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="analyze.php?batch_id=<?= $batchId ?>"
                      data-busy-text="Đang gửi các câu chờ &amp; lỗi của đợt #<?= $batchId ?> sang dịch vụ AI Python...">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="run_analysis">
                    <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                    <input type="hidden" name="mode" value="all_pending">
                    <button type="submit" class="btn btn-primary fw-semibold">
                        Chạy Phân tích AI (<?= (int) $currentBatch['pending_count'] + (int) $currentBatch['error_count'] ?> câu chờ/lỗi)
                    </button>
                </form>

                <?php if ((int) $currentBatch['error_count'] > 0): ?>
                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>"
                          data-busy-text="Đang thử lại <?= (int) $currentBatch['error_count'] ?> câu bị lỗi (không tạo bản ghi trùng)...">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="run_analysis">
                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                        <input type="hidden" name="mode" value="retry_errors">
                        <button type="submit" class="btn btn-warning fw-semibold">
                            Thử lại (Retry) <?= (int) $currentBatch['error_count'] ?> câu lỗi
                        </button>
                    </form>
                <?php endif; ?>

                <form method="post" action="analyze.php?batch_id=<?= $batchId ?>"
                      data-busy-text="Đang phân tích lại toàn bộ các câu (giữ nguyên nhãn đã xác nhận &amp; nhãn thủ công)...">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="run_analysis">
                    <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                    <input type="hidden" name="mode" value="reanalyze">
                    <button type="submit" class="btn btn-outline-primary">
                        Phân tích lại (giữ nhãn đã xác nhận)
                    </button>
                </form>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="analyze.php?batch_id=<?= $batchId ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="confirm_all_batch">
                    <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                    <button type="submit" class="btn btn-outline-success">
                        Xác nhận tất cả nhãn hiện có trong đợt
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- KHỐI XỬ LÝ SỰ CỐ PYTHON - PHP KHI CÓ CÂU BỊ LỖI / TIMEOUT / TẮT     -->
    <!-- =================================================================== -->
    <?php if ($errorReviews !== []): ?>
        <div class="card border-danger mb-4 shadow-sm" role="region" aria-label="Xử lý lỗi kết nối dịch vụ AI">
            <div class="card-header bg-danger text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Phát hiện <?= count($errorReviews) ?> câu nhận xét gặp lỗi khi gọi Dịch vụ AI Python</span>
                <span class="badge bg-light text-danger">Dữ liệu gốc &amp; nhãn đã xác nhận vẫn an toàn 100%</span>
            </div>
            <div class="card-body">
                <p class="mb-2">
                    <strong>Trạng thái lỗi ghi nhận:</strong>
                    <?= e((string) ($errorReviews[0]['error_message'] ?? 'Không kết nối được hoặc quá thời gian chờ dịch vụ AI Python.')) ?>
                </p>
                <p class="small text-muted mb-3">
                    Bạn có thể bấm <strong>Thử lại (Retry)</strong> sau khi khởi động lại dịch vụ Python (khóa <code>UNIQUE(review_id, topic_id, sentiment)</code> đảm bảo tuyệt đối không sinh bản ghi trùng), hoặc bấm <strong>Chuyển sang Gán nhãn thủ công</strong> để tiếp tục công việc ngay không cần chờ AI.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>"
                          data-busy-text="Đang thử lại các câu bị lỗi...">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="run_analysis">
                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                        <input type="hidden" name="mode" value="retry_errors">
                        <button type="submit" class="btn btn-danger fw-semibold">
                            Thử lại ngay (<?= count($errorReviews) ?> câu lỗi)
                        </button>
                    </form>

                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="switch_manual">
                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                        <button type="submit" class="btn btn-outline-dark fw-semibold">
                            Chuyển <?= count($errorReviews) ?> câu lỗi sang Gán nhãn thủ công
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- =================================================================== -->
    <!-- KHỐI TÁCH RIÊNG CÁC CÂU CHƯA PHÂN LOẠI ĐƯỢC (UNCLASSIFIED)          -->
    <!-- =================================================================== -->
    <?php if ($unclassifiedReviews !== [] && $statusFilter === null): ?>
        <div class="card border-warning mb-4" role="region" aria-label="Danh sách câu chưa phân loại được">
            <div class="card-header bg-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Danh sách tách riêng: <?= count($unclassifiedReviews) ?> câu chưa khớp chủ đề nào (Unclassified — cần người dùng rà soát)</span>
                <a href="analyze.php?batch_id=<?= $batchId ?>&amp;status=unclassified" class="btn btn-sm btn-outline-dark">
                    Chỉ lọc nhóm này
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 75px;">ID</th>
                                <th style="width: 120px;">Mã SP</th>
                                <th>Nội dung câu chưa phân loại được</th>
                                <th style="width: 190px;" class="text-end">Thao tác rà soát</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unclassifiedReviews as $uRev): ?>
                                <tr>
                                    <td class="fw-semibold">#<?= (int) $uRev['id'] ?></td>
                                    <td><code><?= $uRev['product_code'] !== '' ? e((string) $uRev['product_code']) : '(không mã)' ?></code></td>
                                    <td><?= e((string) $uRev['content']) ?></td>
                                    <td class="text-end">
                                        <a href="review_detail.php?id=<?= (int) $uRev['id'] ?>" class="btn btn-sm btn-warning fw-semibold">
                                            Gán nhãn thủ công
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Bảng danh sách toàn bộ câu nhận xét trong đợt + Bộ lọc trạng thái -->
    <div class="card mb-4">
        <div class="card-header">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Danh sách câu nhận xét trong Đợt #<?= $batchId ?> (<?= count($filteredReviews) ?> câu hiển thị)</span>
                <form method="get" action="analyze.php" class="d-flex gap-2">
                    <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                    <?php if ($statusFilter !== null): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <label for="search_q" class="visually-hidden">Tìm theo nội dung hoặc mã sản phẩm</label>
                    <input type="search" id="search_q" name="q" value="<?= e($keyword) ?>" class="form-control form-control-sm"
                           placeholder="Tìm nội dung / mã SP...">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Lọc</button>
                </form>
            </div>

            <!-- Tabs lọc theo trạng thái -->
            <div class="d-flex flex-wrap gap-1 mt-2">
                <?php
                $tabs = [
                    '' => 'Tất cả (' . (int) $currentBatch['total_reviews'] . ')',
                    'pending' => 'Chờ AI (' . (int) $currentBatch['pending_count'] . ')',
                    'done' => 'Đã gán nhãn AI (' . (int) $currentBatch['done_count'] . ')',
                    'unclassified' => 'Chưa phân loại (' . (int) $currentBatch['unclassified_count'] . ')',
                    'error' => 'Lỗi (' . (int) $currentBatch['error_count'] . ')',
                    'manual' => 'Gán thủ công (' . (int) $currentBatch['manual_count'] . ')',
                ];
                ?>
                <?php foreach ($tabs as $tabKey => $tabLabel): ?>
                    <?php
                    $isActive = ($statusFilter === null && $tabKey === '') || ($statusFilter === $tabKey && $tabKey !== '');
                    $tabUrl = 'analyze.php?batch_id=' . $batchId . ($tabKey !== '' ? '&status=' . urlencode($tabKey) : '');
                    ?>
                    <a href="<?= e($tabUrl) ?>" class="btn btn-sm <?= $isActive ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        <?= e($tabLabel) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card-body p-0">
            <?php if ($filteredReviews === []): ?>
                <div class="p-4 text-center text-muted">
                    Không có câu nhận xét nào khớp với bộ lọc hiện tại.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 75px;">ID</th>
                                <th style="width: 135px;">SP &amp; Thời gian</th>
                                <th>Câu nhận xét gốc (tô đậm bằng chứng) &amp; Nhãn</th>
                                <th style="width: 165px;">Trạng thái</th>
                                <th style="width: 185px;" class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filteredReviews as $rev): ?>
                                <?php
                                $rid = (int) $rev['id'];
                                /** @var array<int, array<string, mixed>> $labels */
                                $labels = $rev['labels'] ?? [];
                                ?>
                                <tr>
                                    <td class="fw-bold">#<?= $rid ?></td>
                                    <td class="small">
                                        <div><code><?= $rev['product_code'] !== '' ? e((string) $rev['product_code']) : '(không mã)' ?></code></div>
                                        <div class="text-muted"><?= $rev['review_time'] !== null ? e((string) $rev['review_time']) : '—' ?></div>
                                    </td>
                                    <td>
                                        <div class="mb-2">
                                            <?= Highlighter::renderHighlightedContent((string) $rev['content'], $labels) ?>
                                        </div>

                                        <?php if ($labels !== []): ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($labels as $lb): ?>
                                                    <?php
                                                    $sent = (string) $lb['sentiment'];
                                                    $cls = match ($sent) {
                                                        'Positive' => 'badge-pos',
                                                        'Negative' => 'badge-neg',
                                                        default => 'badge-neu',
                                                    };
                                                    $isConf = ((int) $lb['is_confirmed']) === 1;
                                                    ?>
                                                    <span class="badge <?= $cls ?>">
                                                        <?= e((string) $lb['topic_name']) ?>: <?= e($sent) ?>
                                                        <?= $isConf ? ' ✓' : ' (chờ duyệt)' ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($rev['error_message'])): ?>
                                            <div class="small text-danger mt-1">
                                                <strong>Chi tiết lỗi:</strong> <?= e((string) $rev['error_message']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?= review_status_badge((string) $rev['analysis_status']) ?>
                                        <div class="text-muted mt-1">Lần thử: <?= (int) $rev['attempt_count'] ?></div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex flex-column gap-1 align-items-end">
                                            <a href="review_detail.php?id=<?= $rid ?>" class="btn btn-sm btn-outline-primary w-100">
                                                Duyệt &amp; Sửa nhãn
                                            </a>
                                            <?php if ($rev['analysis_status'] === 'error' || $rev['analysis_status'] === 'pending'): ?>
                                                <div class="d-flex gap-1 w-100">
                                                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>" class="flex-fill"
                                                          data-busy-text="Đang thử lại câu #<?= $rid ?>...">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="run_analysis">
                                                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                                                        <input type="hidden" name="single_review_id" value="<?= $rid ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning w-100">Thử lại</button>
                                                    </form>
                                                    <form method="post" action="analyze.php?batch_id=<?= $batchId ?>" class="flex-fill">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="switch_manual">
                                                        <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                                                        <input type="hidden" name="single_review_id" value="<?= $rid ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-dark w-100">Gán tay</button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Nhật ký các lần chạy phân tích AI gần nhất -->
    <div class="card">
        <div class="card-header">Nhật ký các lần chạy Phân tích AI gần nhất (`analysis_runs`)</div>
        <div class="card-body p-0">
            <?php if ($analysisRuns === []): ?>
                <div class="p-3 text-muted small">Đợt này chưa có lần chạy phân tích AI nào.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Run #</th>
                                <th>Chế độ</th>
                                <th>Provider / Model</th>
                                <th>Trạng thái</th>
                                <th>Kết quả (Tổng / OK / Chưa phân loại / Lỗi)</th>
                                <th>Thời gian</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($analysisRuns as $run): ?>
                                <tr>
                                    <td class="fw-semibold">#<?= (int) $run['id'] ?></td>
                                    <td class="small"><code><?= e((string) $run['mode']) ?></code></td>
                                    <td class="small">
                                        <?= $run['provider'] !== null ? e((string) $run['provider']) . ' / ' . e((string) ($run['model'] ?? '')) : '—' ?>
                                    </td>
                                    <td class="small fw-semibold"><?= e((string) $run['status']) ?></td>
                                    <td class="small">
                                        <?= (int) $run['total'] ?> /
                                        <span class="text-success fw-semibold"><?= (int) $run['ok_count'] ?></span> /
                                        <span class="text-warning-emphasis"><?= (int) $run['unclassified_count'] ?></span> /
                                        <span class="text-danger"><?= (int) $run['error_count'] ?></span>
                                        <?php if (!empty($run['error_message'])): ?>
                                            <div class="text-danger"><?= e((string) $run['error_message']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= e((string) $run['started_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/views/layout_footer.php'; ?>
