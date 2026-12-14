<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\FeedbackRepository;
use App\PythonClient;

$repo = new FeedbackRepository();
$pyClient = new PythonClient();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Phiên biểu mẫu không hợp lệ (CSRF). Vui lòng thao tác lại.');
        redirect_to('index.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_batch') {
            $batchName = trim((string) ($_POST['batch_name'] ?? ''));
            $note = trim((string) ($_POST['note'] ?? ''));
            $topicMode = (string) ($_POST['topic_mode'] ?? 'existing');

            if ($topicMode === 'new_set') {
                $setName = trim((string) ($_POST['new_set_name'] ?? ''));
                $domain = trim((string) ($_POST['new_set_domain'] ?? ''));
                $setDesc = trim((string) ($_POST['new_set_desc'] ?? ''));
                $rawTopicLines = (string) ($_POST['new_topics_text'] ?? '');

                $parsedTopics = [];
                $lines = preg_split('/\R/u', $rawTopicLines) ?: [];
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '') {
                        continue;
                    }
                    if (str_contains($trimmed, '|')) {
                        [$tName, $tDesc] = explode('|', $trimmed, 2);
                        $parsedTopics[] = ['name' => trim($tName), 'description' => trim($tDesc)];
                    } elseif (str_contains($trimmed, ':')) {
                        [$tName, $tDesc] = explode(':', $trimmed, 2);
                        $parsedTopics[] = ['name' => trim($tName), 'description' => trim($tDesc)];
                    } else {
                        $parsedTopics[] = ['name' => $trimmed, 'description' => $trimmed];
                    }
                }

                $topicSetId = $repo->createTopicSet($setName, $domain, $setDesc, $parsedTopics);
            } else {
                $topicSetId = (int) ($_POST['topic_set_id'] ?? 0);
                $ts = $topicSetId > 0 ? $repo->getTopicSet($topicSetId) : null;
                if ($ts === null) {
                    throw new InvalidArgumentException('Vui lòng chọn một bộ chủ đề hợp lệ.');
                }
                $domain = (string) $ts['domain'];
            }

            $newBatchId = $repo->createBatch($batchName, $domain, $topicSetId, $note);
            set_flash(
                'success',
                sprintf('Đã tạo đợt phân tích "%s" (#%d). Bây giờ bạn có thể tải CSV hoặc nhập nhận xét.', $batchName, $newBatchId)
            );
            redirect_to('import.php?batch_id=' . $newBatchId);
        }

        if ($action === 'add_topic') {
            $topicSetId = (int) ($_POST['topic_set_id'] ?? 0);
            $topicName = trim((string) ($_POST['topic_name'] ?? ''));
            $topicDesc = trim((string) ($_POST['topic_description'] ?? ''));
            $repo->addTopicToSet($topicSetId, $topicName, $topicDesc);
            set_flash('success', sprintf('Đã thêm chủ đề "%s" vào bộ chủ đề #%d.', $topicName, $topicSetId));
            redirect_to('index.php#topic-sets-section');
        }

        if ($action === 'toggle_topic') {
            $topicId = (int) ($_POST['topic_id'] ?? 0);
            $makeActive = ((int) ($_POST['make_active'] ?? 0)) === 1;
            $repo->toggleTopicActive($topicId, $makeActive);
            set_flash('info', $makeActive ? 'Đã kích hoạt lại chủ đề.' : 'Đã tạm ẩn chủ đề khỏi các lần chạy AI mới.');
            redirect_to('index.php#topic-sets-section');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Không thể thực hiện thao tác: ' . $e->getMessage());
        redirect_to('index.php');
    }
}

$batches = $repo->listBatchesWithStats();
$topicSets = $repo->listTopicSetsWithTopics();
$health = $pyClient->checkHealth();

$totalReviewsAll = 0;
$totalConfirmedAll = 0;
$totalNeedsAttention = 0;
foreach ($batches as $b) {
    $totalReviewsAll += (int) $b['total_reviews'];
    $totalConfirmedAll += (int) $b['confirmed_label_count'];
    $totalNeedsAttention += (int) $b['error_count'] + (int) $b['unclassified_count'];
}

$pageTitle = 'Quản lý Đợt phân tích & Bộ chủ đề động';
$activeNav = 'batches';
require dirname(__DIR__) . '/views/layout_header.php';
?>

<!-- Trạng thái dịch vụ AI Python bằng chữ rõ ràng -->
<div class="alert <?= $health['ready'] ? 'alert-success' : ($health['reachable'] ? 'alert-warning' : 'alert-secondary') ?> d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
    <div>
        <strong>Trạng thái dịch vụ AI Python:</strong>
        <?= e($health['message']) ?>
    </div>
    <span class="small">Endpoint: <code><?= e($pyClient->getAnalyzeUrl()) ?></code> (timeout <?= (int) $pyClient->getTimeout() ?>s)</span>
</div>

<!-- Thẻ tổng quan -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-value"><?= count($batches) ?></div>
            <div class="stat-label">Đợt phân tích hiện có</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-valid">
            <div class="stat-value"><?= $totalReviewsAll ?></div>
            <div class="stat-label">Tổng số câu nhận xét</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-value"><?= $totalConfirmedAll ?></div>
            <div class="stat-label">Nhãn đã xác nhận cho báo cáo</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card <?= $totalNeedsAttention > 0 ? 'stat-dup' : '' ?>">
            <div class="stat-value"><?= $totalNeedsAttention ?></div>
            <div class="stat-label">Câu lỗi / chưa phân loại cần rà soát</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Cột trái: Danh sách đợt phân tích -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Danh sách Đợt phân tích (Batches)</span>
                <span class="badge bg-dark"><?= count($batches) ?> đợt</span>
            </div>
            <div class="card-body p-0">
                <?php if ($batches === []): ?>
                    <div class="p-4 text-center text-muted">
                        Chưa có đợt phân tích nào trong cơ sở dữ liệu. Hãy tạo đợt mới ở biểu mẫu bên phải để bắt đầu.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Đợt &amp; Ngành hàng</th>
                                    <th>Trạng thái</th>
                                    <th class="text-center">Thống kê câu</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($batches as $batch): ?>
                                    <?php
                                    $bid = (int) $batch['id'];
                                    $tot = (int) $batch['total_reviews'];
                                    $pend = (int) $batch['pending_count'];
                                    $done = (int) $batch['done_count'] + (int) $batch['manual_count'];
                                    $uncl = (int) $batch['unclassified_count'];
                                    $err = (int) $batch['error_count'];
                                    $conf = (int) $batch['confirmed_label_count'];
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold">
                                                #<?= $bid ?> — <?= e((string) $batch['name']) ?>
                                            </div>
                                            <div class="small text-muted">
                                                Ngành: <strong><?= e((string) $batch['domain']) ?></strong>
                                                · Bộ chủ đề: <?= e((string) ($batch['topic_set_name'] ?? 'Chưa gắn')) ?>
                                            </div>
                                            <?php if (!empty($batch['note'])): ?>
                                                <div class="small text-secondary mt-1"><?= e((string) $batch['note']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= batch_status_badge((string) $batch['status']) ?>
                                            <div class="small text-muted mt-1">
                                                Nhãn xác nhận: <strong><?= $conf ?></strong> / <?= (int) $batch['total_label_count'] ?>
                                            </div>
                                        </td>
                                        <td class="small">
                                            <div>Tổng: <strong><?= $tot ?></strong> câu</div>
                                            <div class="text-muted">
                                                Chờ: <?= $pend ?> · Xong: <?= $done ?>
                                                <?php if ($uncl > 0): ?>
                                                    · <span class="text-warning-emphasis fw-semibold">Chưa phân loại: <?= $uncl ?></span>
                                                <?php endif; ?>
                                                <?php if ($err > 0): ?>
                                                    · <span class="text-danger fw-semibold">Lỗi: <?= $err ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-flex flex-wrap justify-content-end gap-1">
                                                <a class="btn btn-sm btn-outline-primary" href="import.php?batch_id=<?= $bid ?>">
                                                    Nhập liệu
                                                </a>
                                                <a class="btn btn-sm btn-primary" href="analyze.php?batch_id=<?= $bid ?>">
                                                    Phân tích &amp; Rà soát
                                                </a>
                                                <a class="btn btn-sm btn-outline-success" href="report.php?batch_id=<?= $bid ?>">
                                                    Báo cáo
                                                </a>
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

        <!-- Quản lý Bộ chủ đề động đa ngành hàng -->
        <div class="card" id="topic-sets-section">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Bộ chủ đề động đa ngành hàng (Dynamic Topic Sets)</span>
                <span class="badge bg-secondary"><?= count($topicSets) ?> bộ chủ đề</span>
            </div>
            <div class="card-body">
                <?php if ($topicSets === []): ?>
                    <p class="text-muted mb-0">Chưa có bộ chủ đề nào. Bạn có thể tạo bộ chủ đề mới ngay trong biểu mẫu Tạo đợt phân tích.</p>
                <?php else: ?>
                    <div class="accordion" id="topicSetsAccordion">
                        <?php foreach ($topicSets as $idx => $set): ?>
                            <?php $sid = (int) $set['id']; ?>
                            <div class="border rounded mb-3 p-3 bg-light-subtle">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div>
                                        <span class="fw-bold"><?= e((string) $set['name']) ?></span>
                                        <span class="badge bg-info text-dark ms-1">Ngành: <?= e((string) $set['domain']) ?></span>
                                        <span class="small text-muted ms-2">(<?= count($set['topics']) ?> chủ đề · đang dùng cho <?= (int) $set['batch_count'] ?> đợt)</span>
                                    </div>
                                </div>
                                <?php if (!empty($set['description'])): ?>
                                    <p class="small text-muted mb-2"><?= e((string) $set['description']) ?></p>
                                <?php endif; ?>

                                <div class="table-responsive mb-2">
                                    <table class="table table-sm table-bordered bg-white mb-0">
                                        <thead>
                                            <tr>
                                                <th style="width: 26%;">Tên chủ đề</th>
                                                <th>Từ khóa / Mô tả gửi cho AI</th>
                                                <th style="width: 18%;" class="text-center">Trạng thái</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($set['topics'] as $tp): ?>
                                                <?php $isAct = ((int) $tp['is_active']) === 1; ?>
                                                <tr class="<?= $isAct ? '' : 'text-muted' ?>">
                                                    <td class="fw-semibold"><?= e((string) $tp['name']) ?></td>
                                                    <td class="small"><?= e((string) $tp['description']) ?></td>
                                                    <td class="text-center">
                                                        <form method="post" action="index.php" class="d-inline">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="action" value="toggle_topic">
                                                            <input type="hidden" name="topic_id" value="<?= (int) $tp['id'] ?>">
                                                            <input type="hidden" name="make_active" value="<?= $isAct ? 0 : 1 ?>">
                                                            <button type="submit" class="btn btn-sm <?= $isAct ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                                                <?= $isAct ? 'Đang bật (Tắt)' : 'Đã ẩn (Bật lại)' ?>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Thêm nhanh 1 chủ đề vào bộ hiện có -->
                                <form method="post" action="index.php" class="row g-2 align-items-end mt-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="add_topic">
                                    <input type="hidden" name="topic_set_id" value="<?= $sid ?>">
                                    <div class="col-sm-4">
                                        <label class="form-label small mb-1" for="tname-<?= $sid ?>">Thêm chủ đề mới</label>
                                        <input type="text" id="tname-<?= $sid ?>" name="topic_name" class="form-control form-control-sm" placeholder="VD: Bảo hành" required maxlength="100">
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label small mb-1" for="tdesc-<?= $sid ?>">Mô tả / từ khóa gợi ý</label>
                                        <input type="text" id="tdesc-<?= $sid ?>" name="topic_description" class="form-control form-control-sm" placeholder="bảo hành, đổi trả, trung tâm hỗ trợ" maxlength="500">
                                    </div>
                                    <div class="col-sm-2 d-grid">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">+ Thêm</button>
                                    </div>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Cột phải: Biểu mẫu tạo Đợt phân tích mới -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Tạo Đợt phân tích mới</div>
            <div class="card-body">
                <form method="post" action="index.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_batch">

                    <div class="mb-3">
                        <label for="batch_name" class="form-label fw-semibold">Tên đợt phân tích <span class="text-danger">*</span></label>
                        <input type="text" id="batch_name" name="batch_name" class="form-control" required maxlength="255"
                               placeholder="VD: Khảo sát Điện thoại Tháng 12">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold d-block">Thiết lập bộ chủ đề</label>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="radio" name="topic_mode" id="mode_existing" value="existing" checked
                                   onchange="toggleTopicMode()">
                            <label class="form-check-label" for="mode_existing">Chọn bộ chủ đề có sẵn</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="topic_mode" id="mode_new_set" value="new_set"
                                   onchange="toggleTopicMode()">
                            <label class="form-check-label" for="mode_new_set">Tạo bộ chủ đề động mới</label>
                        </div>
                    </div>

                    <div id="existing-set-box" class="mb-3">
                        <label for="topic_set_id" class="form-label">Bộ chủ đề <span class="text-danger">*</span></label>
                        <select id="topic_set_id" name="topic_set_id" class="form-select">
                            <?php foreach ($topicSets as $ts): ?>
                                <option value="<?= (int) $ts['id'] ?>">
                                    <?= e((string) $ts['name']) ?> (Ngành: <?= e((string) $ts['domain']) ?> — <?= count($ts['topics']) ?> chủ đề)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="new-set-box" class="border rounded p-3 mb-3 bg-light" style="display: none;">
                        <div class="mb-2">
                            <label for="new_set_name" class="form-label small fw-semibold">Tên bộ chủ đề mới <span class="text-danger">*</span></label>
                            <input type="text" id="new_set_name" name="new_set_name" class="form-control form-control-sm"
                                   placeholder="VD: Tai nghe Bluetooth">
                        </div>
                        <div class="mb-2">
                            <label for="new_set_domain" class="form-label small fw-semibold">Ngành hàng (Domain) <span class="text-danger">*</span></label>
                            <input type="text" id="new_set_domain" name="new_set_domain" class="form-control form-control-sm"
                                   placeholder="VD: Phụ kiện âm thanh">
                        </div>
                        <div class="mb-2">
                            <label for="new_set_desc" class="form-label small fw-semibold">Mô tả ngắn</label>
                            <input type="text" id="new_set_desc" name="new_set_desc" class="form-control form-control-sm"
                                   placeholder="Bộ chủ đề đánh giá tai nghe">
                        </div>
                        <div>
                            <label for="new_topics_text" class="form-label small fw-semibold">
                                Danh sách chủ đề (mỗi dòng `Tên | Từ khóa mô tả`) <span class="text-danger">*</span>
                            </label>
                            <textarea id="new_topics_text" name="new_topics_text" rows="5" class="form-control form-control-sm"
                                      placeholder="Chất âm | âm thanh, bass, treble, nghe nhạc&#10;Pin | pin, sạc, thời lượng&#10;Kết nối | bluetooth, chập chờn, độ trễ"></textarea>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="note" class="form-label">Ghi chú đợt phân tích</label>
                        <textarea id="note" name="note" rows="2" class="form-control"
                                  placeholder="Nguồn dữ liệu, phạm vi sản phẩm..."></textarea>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            Tạo đợt &amp; Chuyển sang Nhập liệu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function toggleTopicMode() {
    var isNew = document.getElementById('mode_new_set').checked;
    document.getElementById('existing-set-box').style.display = isNew ? 'none' : 'block';
    document.getElementById('new-set-box').style.display = isNew ? 'block' : 'none';
}
</script>

<?php require dirname(__DIR__) . '/views/layout_footer.php'; ?>
