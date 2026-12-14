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

$reviewId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($reviewId <= 0 && isset($_POST['review_id'])) {
    $reviewId = (int) $_POST['review_id'];
}
$autoSelectedFirst = false;
if ($reviewId <= 0) {
    $firstId = $repo->getFirstReviewId();
    if ($firstId !== null) {
        $reviewId = $firstId;
        $autoSelectedFirst = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Phiên biểu mẫu không hợp lệ (CSRF). Vui lòng thao tác lại.');
        redirect_to('review_detail.php' . ($reviewId > 0 ? '?id=' . $reviewId : ''));
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'add_label') {
            $topicId = (int) ($_POST['topic_id'] ?? 0);
            $sentiment = (string) ($_POST['sentiment'] ?? '');
            $evidence = (string) ($_POST['evidence'] ?? '');
            $isConfirmed = isset($_POST['is_confirmed']) && (string) $_POST['is_confirmed'] === '1';
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));
            $note = trim((string) ($_POST['note'] ?? ''));

            $repo->saveManualLabel($reviewId, $topicId, $sentiment, $evidence, $isConfirmed, $editor, $note);
            set_flash('success', 'Đã lưu cặp nhãn {chủ đề, cảm xúc} và ghi lịch sử vào label_edit_logs.');
            redirect_to('review_detail.php?id=' . $reviewId);
        }

        if ($action === 'update_label') {
            $labelId = (int) ($_POST['label_id'] ?? 0);
            $topicId = (int) ($_POST['topic_id'] ?? 0);
            $sentiment = (string) ($_POST['sentiment'] ?? '');
            $evidence = (string) ($_POST['evidence'] ?? '');
            $isConfirmed = isset($_POST['is_confirmed']) && (string) $_POST['is_confirmed'] === '1';
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));
            $note = trim((string) ($_POST['note'] ?? ''));

            $repo->updateLabelById($labelId, $reviewId, $topicId, $sentiment, $evidence, $isConfirmed, $editor, $note);
            set_flash('success', 'Đã cập nhật nhãn #' . $labelId . ' và lưu nhật ký chỉnh sửa.');
            redirect_to('review_detail.php?id=' . $reviewId);
        }

        if ($action === 'delete_label') {
            $labelId = (int) ($_POST['label_id'] ?? 0);
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));
            $note = trim((string) ($_POST['note'] ?? 'Xóa nhãn không phù hợp'));

            $repo->deleteLabelById($labelId, $reviewId, $editor, $note);
            set_flash('info', 'Đã xóa nhãn #' . $labelId . ' và lưu vết vào label_edit_logs.');
            redirect_to('review_detail.php?id=' . $reviewId);
        }

        if ($action === 'toggle_confirm') {
            $labelId = (int) ($_POST['label_id'] ?? 0);
            $confirm = ((int) ($_POST['confirm'] ?? 1)) === 1;
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));

            $repo->setLabelConfirmation($labelId, $reviewId, $confirm, $editor);
            set_flash(
                'success',
                $confirm
                    ? 'Đã đánh dấu Xác nhận nhãn #' . $labelId . ' (được tính vào báo cáo).'
                    : 'Đã bỏ đánh dấu xác nhận nhãn #' . $labelId . ' (tạm loại khỏi báo cáo).'
            );
            redirect_to('review_detail.php?id=' . $reviewId);
        }

        if ($action === 'confirm_all_review') {
            $editor = trim((string) ($_POST['editor'] ?? 'admin'));
            $count = $repo->confirmAllForReview($reviewId, $editor);
            set_flash(
                'success',
                $count > 0
                    ? sprintf('Đã xác nhận toàn bộ %d nhãn của câu nhận xét #%d.', $count, $reviewId)
                    : 'Tất cả nhãn của câu nhận xét này đều đã được xác nhận.'
            );
            redirect_to('review_detail.php?id=' . $reviewId);
        }

        if ($action === 'retry_single_ai') {
            $detail = $repo->getReviewDetail($reviewId);
            if ($detail === null) {
                throw new InvalidArgumentException('Không tìm thấy câu nhận xét.');
            }
            $summary = $repo->runBatchAnalysis((int) $detail['batch_id'], 'all_pending', $pyClient, $chunkSize, [$reviewId]);
            set_flash($summary['ok'] ? 'success' : 'danger', (string) $summary['message']);
            redirect_to('review_detail.php?id=' . $reviewId);
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Không thể thực hiện thao tác: ' . $e->getMessage());
        redirect_to('review_detail.php' . ($reviewId > 0 ? '?id=' . $reviewId : ''));
    }
}

$review = $reviewId > 0 ? $repo->getReviewDetail($reviewId) : null;

$pageTitle = $review !== null
    ? 'Duyệt & Sửa nhãn Câu #' . (int) $review['id']
    : 'Duyệt & Sửa nhãn nhận xét';
$activeNav = 'review_detail';
require dirname(__DIR__) . '/views/layout_header.php';

/**
 * Định dạng bản ghi JSON trong label_edit_logs thành chuỗi dễ đọc bằng tiếng Việt.
 */
function format_log_snapshot(?string $rawJson): string
{
    if ($rawJson === null || trim($rawJson) === '') {
        return '—';
    }
    /** @var mixed $arr */
    $arr = json_decode($rawJson, true);
    if (!is_array($arr)) {
        return e($rawJson);
    }
    $topic = (string) ($arr['topic_name'] ?? ('Topic #' . ($arr['topic_id'] ?? '?')));
    $sent = (string) ($arr['sentiment'] ?? '?');
    $ev = isset($arr['evidence']) && $arr['evidence'] !== null && $arr['evidence'] !== ''
        ? '"' . (string) $arr['evidence'] . '"'
        : '(không có bằng chứng)';
    $conf = !empty($arr['is_confirmed']) ? 'Đã xác nhận' : 'Chưa xác nhận';
    return sprintf('<strong>%s</strong> · %s · %s · <em>%s</em>', e($topic), e($sent), e($ev), e($conf));
}
?>

<?php if ($review === null): ?>
    <div class="alert alert-warning">
        Hiện chưa có câu nhận xét nào để hiển thị chi tiết. Vui lòng <a href="import.php" class="alert-link">nhập dữ liệu nhận xét</a> trước.
    </div>
<?php else: ?>
    <?php
    $rid = (int) $review['id'];
    $batchId = (int) $review['batch_id'];
    /** @var array<int, array<string, mixed>> $labels */
    $labels = $review['labels'] ?? [];
    /** @var array<int, array<string, mixed>> $availableTopics */
    $availableTopics = $review['available_topics'] ?? [];
    /** @var array<int, array<string, mixed>> $editLogs */
    $editLogs = $review['edit_logs'] ?? [];
    $prevId = $review['prev_review_id'] ?? null;
    $nextId = $review['next_review_id'] ?? null;
    ?>

    <?php if ($autoSelectedFirst): ?>
        <div class="alert alert-info py-2 small">
            Đang mở mặc định câu nhận xét đầu tiên (#<?= $rid ?>). Bạn có thể chuyển qua lại bằng nút <strong>Câu trước / Câu tiếp theo</strong> hoặc chọn từ danh sách đợt.
        </div>
    <?php endif; ?>

    <!-- Thanh điều hướng đầu trang (hỗ trợ phím tắt Alt+P / Alt+N) -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <a href="analyze.php?batch_id=<?= $batchId ?>" class="btn btn-sm btn-outline-secondary">
                &larr; Quay lại Đợt #<?= $batchId ?> (<?= e((string) $review['batch_name']) ?>)
            </a>
        </div>
        <div class="d-flex gap-2">
            <?php if ($prevId !== null): ?>
                <a href="review_detail.php?id=<?= (int) $prevId ?>" accesskey="p" class="btn btn-sm btn-outline-dark" title="Phím tắt: Alt+P">
                    &laquo; Câu trước (#<?= (int) $prevId ?>)
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" disabled>&laquo; Câu đầu đợt</button>
            <?php endif; ?>

            <?php if ($nextId !== null): ?>
                <a href="review_detail.php?id=<?= (int) $nextId ?>" accesskey="n" class="btn btn-sm btn-outline-dark" title="Phím tắt: Alt+N">
                    Câu tiếp theo (#<?= (int) $nextId ?>) &raquo;
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Câu cuối đợt &raquo;</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Khối hiển thị câu nhận xét gốc + tô đậm bằng chứng (Evidence Highlight) -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-bold">Câu nhận xét #<?= $rid ?></span>
                <span class="text-muted small ms-2">
                    Ngành: <strong><?= e((string) $review['batch_domain']) ?></strong>
                    · Mã SP: <code><?= $review['product_code'] !== '' ? e((string) $review['product_code']) : '(không mã)' ?></code>
                    · Thời gian: <?= $review['review_time'] !== null ? e((string) $review['review_time']) : '—' ?>
                </span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?= review_status_badge((string) $review['analysis_status']) ?>
                <?php if ($review['provider'] !== null): ?>
                    <span class="badge bg-light text-dark border">
                        <?= e((string) $review['provider']) ?>: <?= e((string) ($review['model'] ?? '')) ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <div class="small text-muted mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Nội dung gốc (các cụm <code>evidence</code> được tô màu tự động theo vị trí ký tự <code>[start:end]</code>):</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copySelectionToEvidence()">
                    Dùng đoạn văn bản đang bôi đen làm Bằng chứng
                </button>
            </div>

            <div id="original-review-text" class="review-content-box" data-raw="<?= e((string) $review['content']) ?>">
                <?= Highlighter::renderHighlightedContent((string) $review['content'], $labels) ?>
            </div>

            <?php if (!empty($review['error_message'])): ?>
                <div class="alert alert-danger mt-3 mb-0 py-2 small">
                    <strong>Lỗi phân tích gần nhất:</strong> <?= e((string) $review['error_message']) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4">
        <!-- Cột trái: Danh sách nhãn hiện có + Sửa / Xóa / Xác nhận -->
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Các cặp nhãn hiện tại của câu #<?= $rid ?> (<?= count($labels) ?> nhãn)</span>
                    <div class="d-flex gap-2">
                        <form method="post" action="review_detail.php?id=<?= $rid ?>"
                              data-busy-text="Đang gọi lại dịch vụ AI Python cho câu #<?= $rid ?>...">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="retry_single_ai">
                            <input type="hidden" name="review_id" value="<?= $rid ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary">Chạy lại AI câu này</button>
                        </form>
                        <?php if ($labels !== []): ?>
                            <form method="post" action="review_detail.php?id=<?= $rid ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="confirm_all_review">
                                <input type="hidden" name="review_id" value="<?= $rid ?>">
                                <button type="submit" class="btn btn-sm btn-success">Xác nhận tất cả nhãn</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($labels === []): ?>
                        <div class="text-center text-muted py-4">
                            Câu nhận xét này hiện chưa có nhãn nào. Bạn có thể bấm <strong>Chạy lại AI câu này</strong> hoặc thêm nhãn thủ công ở khung bên phải.
                        </div>
                    <?php else: ?>
                        <?php foreach ($labels as $lb): ?>
                            <?php
                            $lid = (int) $lb['id'];
                            $isConf = ((int) $lb['is_confirmed']) === 1;
                            ?>
                            <div class="border rounded p-3 mb-3 <?= $isConf ? 'bg-white' : 'bg-light-subtle' ?>">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <span class="fw-bold me-1"><?= e((string) $lb['topic_name']) ?></span>
                                        <?= sentiment_badge((string) $lb['sentiment']) ?>
                                        <span class="badge <?= $lb['source'] === 'manual' ? 'bg-info text-dark' : 'bg-secondary' ?> ms-1">
                                            Nguồn: <?= $lb['source'] === 'manual' ? 'Thủ công' : 'AI' ?>
                                        </span>
                                        <?php if ($isConf): ?>
                                            <span class="badge bg-success ms-1">Đã xác nhận (tính vào báo cáo)</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark ms-1">Chờ xác nhận</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="d-flex gap-1">
                                        <form method="post" action="review_detail.php?id=<?= $rid ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_confirm">
                                            <input type="hidden" name="review_id" value="<?= $rid ?>">
                                            <input type="hidden" name="label_id" value="<?= $lid ?>">
                                            <input type="hidden" name="confirm" value="<?= $isConf ? 0 : 1 ?>">
                                            <button type="submit" class="btn btn-sm <?= $isConf ? 'btn-outline-secondary' : 'btn-success' ?>">
                                                <?= $isConf ? 'Bỏ xác nhận' : '✓ Xác nhận' ?>
                                            </button>
                                        </form>

                                        <form method="post" action="review_detail.php?id=<?= $rid ?>"
                                              onsubmit="return confirm('Xóa cặp nhãn này khỏi câu nhận xét?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_label">
                                            <input type="hidden" name="review_id" value="<?= $rid ?>">
                                            <input type="hidden" name="label_id" value="<?= $lid ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
                                        </form>
                                    </div>
                                </div>

                                <div class="small mt-2">
                                    <strong>Bằng chứng (`evidence`):</strong>
                                    <?php if ($lb['evidence'] !== null && $lb['evidence'] !== ''): ?>
                                        <q class="fw-semibold"><?= e((string) $lb['evidence']) ?></q>
                                        <?php if ($lb['evidence_start'] !== null && $lb['evidence_end'] !== null): ?>
                                            <code class="ms-1">[<?= (int) $lb['evidence_start'] ?>:<?= (int) $lb['evidence_end'] ?>]</code>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">(Không có cụm trích dẫn)</span>
                                    <?php endif; ?>
                                </div>

                                <!-- Khung mở rộng Sửa trực tiếp nhãn (thuần HTML <details>, hỗ trợ 100% bàn phím) -->
                                <details class="mt-2">
                                    <summary class="small text-primary fw-semibold" style="cursor: pointer;">
                                        Chỉnh sửa nhãn #<?= $lid ?>
                                    </summary>
                                    <form method="post" action="review_detail.php?id=<?= $rid ?>" class="mt-2 pt-2 border-top row g-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_label">
                                        <input type="hidden" name="review_id" value="<?= $rid ?>">
                                        <input type="hidden" name="label_id" value="<?= $lid ?>">

                                        <div class="col-sm-6">
                                            <label class="form-label small mb-1" for="edit-topic-<?= $lid ?>">Chủ đề</label>
                                            <select id="edit-topic-<?= $lid ?>" name="topic_id" class="form-select form-select-sm" required>
                                                <?php foreach ($availableTopics as $tp): ?>
                                                    <option value="<?= (int) $tp['id'] ?>" <?= ((int) $tp['id'] === (int) $lb['topic_id']) ? 'selected' : '' ?>>
                                                        <?= e((string) $tp['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="col-sm-6">
                                            <label class="form-label small mb-1" for="edit-sent-<?= $lid ?>">Cảm xúc</label>
                                            <select id="edit-sent-<?= $lid ?>" name="sentiment" class="form-select form-select-sm" required>
                                                <option value="Positive" <?= $lb['sentiment'] === 'Positive' ? 'selected' : '' ?>>Positive (Khen / Tích cực)</option>
                                                <option value="Negative" <?= $lb['sentiment'] === 'Negative' ? 'selected' : '' ?>>Negative (Chê / Tiêu cực)</option>
                                                <option value="Neutral"  <?= $lb['sentiment'] === 'Neutral' ? 'selected' : '' ?>>Neutral (Trung tính)</option>
                                            </select>
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label small mb-1" for="edit-ev-<?= $lid ?>">Cụm từ bằng chứng trong câu gốc</label>
                                            <input type="text" id="edit-ev-<?= $lid ?>" name="evidence"
                                                   value="<?= e((string) ($lb['evidence'] ?? '')) ?>"
                                                   class="form-control form-control-sm"
                                                   placeholder="Trích nguyên văn cụm từ trong câu">
                                        </div>

                                        <div class="col-sm-6">
                                            <label class="form-label small mb-1" for="edit-note-<?= $lid ?>">Lý do sửa (ghi log)</label>
                                            <input type="text" id="edit-note-<?= $lid ?>" name="note"
                                                   class="form-control form-control-sm" placeholder="VD: Đổi sang Negative do châm biếm">
                                        </div>

                                        <div class="col-sm-6 d-flex align-items-end justify-content-between">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="is_confirmed" value="1"
                                                       id="edit-conf-<?= $lid ?>" checked>
                                                <label class="form-check-label small" for="edit-conf-<?= $lid ?>">Xác nhận luôn</label>
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-primary">Lưu thay đổi</button>
                                        </div>
                                    </form>
                                </details>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Cột phải: Thêm cặp nhãn mới (hỗ trợ cả Positive & Negative cùng chủ đề) -->
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">Thêm cặp nhãn mới (Thủ công)</div>
                <div class="card-body">
                    <div class="alert alert-light border small py-2 mb-3">
                        <strong>Quy tắc đa nhãn:</strong> Nếu cùng một chủ đề vừa có ý khen vừa có ý chê (VD: <em>"Pin trâu nhưng sạc chậm"</em>), hãy thêm <strong>2 nhãn độc lập</strong> (1 <code>Positive</code> và 1 <code>Negative</code>), không gộp thành <code>Neutral</code>.
                    </div>

                    <?php if ($availableTopics === []): ?>
                        <div class="alert alert-warning mb-0">
                            Đợt phân tích này chưa gắn bộ chủ đề nào. Hãy gắn bộ chủ đề tại trang Phân tích AI.
                        </div>
                    <?php else: ?>
                        <form method="post" action="review_detail.php?id=<?= $rid ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="add_label">
                            <input type="hidden" name="review_id" value="<?= $rid ?>">

                            <div class="mb-3">
                                <label for="new_topic_id" class="form-label fw-semibold">Chủ đề (`topic`) <span class="text-danger">*</span></label>
                                <select id="new_topic_id" name="topic_id" class="form-select" required>
                                    <?php foreach ($availableTopics as $tp): ?>
                                        <option value="<?= (int) $tp['id'] ?>">
                                            <?= e((string) $tp['name']) ?>
                                            <?= ((int) $tp['is_active'] === 0) ? '(đã ẩn)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="new_sentiment" class="form-label fw-semibold">Cảm xúc (`sentiment`) <span class="text-danger">*</span></label>
                                <select id="new_sentiment" name="sentiment" class="form-select" required>
                                    <option value="Positive">Positive — Khen / Tích cực</option>
                                    <option value="Negative">Negative — Chê / Tiêu cực</option>
                                    <option value="Neutral">Neutral — Trung tính thật sự (bình thường, tạm ổn)</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="new_evidence" class="form-label fw-semibold">Cụm từ bằng chứng (`evidence`)</label>
                                <input type="text" id="new_evidence" name="evidence" class="form-control"
                                       placeholder="Trích cụm từ nguyên văn trong câu nhận xét">
                                <div class="form-text">Hệ thống sẽ tự động xác định tọa độ <code>[start:end]</code> để tô đậm trên câu gốc.</div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-5">
                                    <label for="editor_name" class="form-label small fw-semibold">Người duyệt (`editor`)</label>
                                    <input type="text" id="editor_name" name="editor" value="admin" class="form-control form-control-sm" maxlength="100">
                                </div>
                                <div class="col-sm-7">
                                    <label for="add_note" class="form-label small fw-semibold">Ghi chú lịch sử</label>
                                    <input type="text" id="add_note" name="note" class="form-control form-control-sm" placeholder="VD: Bổ sung khía cạnh bị sót" maxlength="255">
                                </div>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="is_confirmed" value="1" id="new_is_confirmed" checked>
                                <label class="form-check-label fw-semibold" for="new_is_confirmed">
                                    Đánh dấu Đã xác nhận (`is_confirmed = 1`) để dùng cho báo cáo
                                </label>
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary fw-semibold">
                                    + Lưu cặp nhãn
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bảng Lịch sử chỉnh sửa nhãn (label_edit_logs) -->
    <div class="card mt-4">
        <div class="card-header">Lịch sử duyệt &amp; chỉnh sửa nhãn (`label_edit_logs` — <?= count($editLogs) ?> bản ghi)</div>
        <div class="card-body p-0">
            <?php if ($editLogs === []): ?>
                <div class="p-3 text-muted small">Chưa có thao tác chỉnh sửa thủ công nào trên câu nhận xét này.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 165px;">Thời điểm</th>
                                <th style="width: 120px;">Hành động</th>
                                <th style="width: 110px;">Người sửa</th>
                                <th>Giá trị cũ &rarr; Giá trị mới</th>
                                <th style="width: 210px;">Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($editLogs as $log): ?>
                                <?php
                                $act = (string) $log['action'];
                                [$actVi, $actCls] = match ($act) {
                                    'create' => ['Thêm mới', 'bg-success'],
                                    'update' => ['Cập nhật', 'bg-primary'],
                                    'delete' => ['Xóa nhãn', 'bg-danger'],
                                    'confirm' => ['Xác nhận', 'bg-info text-dark'],
                                    'unconfirm' => ['Bỏ xác nhận', 'bg-secondary'],
                                    default => [$act, 'bg-secondary'],
                                };
                                ?>
                                <tr>
                                    <td class="small text-muted"><?= e((string) $log['created_at']) ?></td>
                                    <td><span class="badge <?= $actCls ?>"><?= e($actVi) ?></span></td>
                                    <td class="small"><code><?= e((string) $log['editor']) ?></code></td>
                                    <td class="small">
                                        <?php if ($log['old_value'] !== null): ?>
                                            <div><span class="text-muted">Cũ:</span> <?= format_log_snapshot((string) $log['old_value']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($log['new_value'] !== null): ?>
                                            <div><span class="text-muted">Mới:</span> <?= format_log_snapshot((string) $log['new_value']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= $log['note'] !== null ? e((string) $log['note']) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script>
function copySelectionToEvidence() {
    var sel = window.getSelection ? window.getSelection().toString().trim() : '';
    var input = document.getElementById('new_evidence');
    if (!input) {
        return;
    }
    if (!sel) {
        alert('Hãy bôi đen cụm từ cần trích dẫn ngay trên hộp Nội dung gốc rồi bấm nút này.');
        return;
    }
    input.value = sel;
    input.focus();
}
</script>

<?php require dirname(__DIR__) . '/views/layout_footer.php'; ?>
