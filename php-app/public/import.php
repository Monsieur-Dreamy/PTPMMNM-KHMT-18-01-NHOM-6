<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\FeedbackRepository;
use App\Highlighter;

$repo = new FeedbackRepository();
$batches = $repo->listBatchesWithStats();

$selectedBatchId = isset($_GET['batch_id']) ? (int) $_GET['batch_id'] : 0;
if ($selectedBatchId <= 0 && isset($_POST['batch_id'])) {
    $selectedBatchId = (int) $_POST['batch_id'];
}
if ($selectedBatchId <= 0 && $batches !== []) {
    $selectedBatchId = (int) $batches[0]['id'];
}

$currentBatch = $selectedBatchId > 0 ? $repo->getBatch($selectedBatchId) : null;
$previewData = null;
$previewToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Phiên biểu mẫu không hợp lệ (CSRF). Vui lòng thực hiện lại.');
        redirect_to('import.php' . ($selectedBatchId > 0 ? '?batch_id=' . $selectedBatchId : ''));
    }

    $postAction = (string) ($_POST['action'] ?? '');

    try {
        if ($postAction === 'preview_csv' || $postAction === 'preview_manual') {
            if ($currentBatch === null) {
                throw new InvalidArgumentException('Vui lòng chọn một đợt phân tích hợp lệ trước khi nhập liệu.');
            }

            if ($postAction === 'preview_csv') {
                if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file'])) {
                    throw new InvalidArgumentException('Không nhận được tệp CSV tải lên.');
                }
                $errCode = (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($errCode !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('Vui lòng chọn tệp CSV hợp lệ để tải lên (mã lỗi tải tệp #' . $errCode . ').');
                }
                $tmpPath = (string) ($_FILES['csv_file']['tmp_name'] ?? '');
                $rawCsv = is_file($tmpPath) ? file_get_contents($tmpPath) : false;
                if ($rawCsv === false || trim($rawCsv) === '') {
                    throw new InvalidArgumentException('Tệp CSV đang rỗng hoặc không đọc được nội dung.');
                }

                $rawRows = Highlighter::parseCsvString($rawCsv);
                $sourceMode = 'csv';
            } else {
                $defaultProductCode = trim((string) ($_POST['default_product_code'] ?? ''));
                $defaultReviewTime = trim((string) ($_POST['default_review_time'] ?? ''));
                $manualText = (string) ($_POST['manual_text'] ?? '');

                if (trim($manualText) === '') {
                    throw new InvalidArgumentException('Vui lòng nhập ít nhất 1 dòng nhận xét.');
                }

                $rawRows = Highlighter::parseManualLines($manualText, $defaultProductCode, $defaultReviewTime);
                $sourceMode = 'manual';
            }

            if ($rawRows === []) {
                throw new InvalidArgumentException('Không tìm thấy dòng dữ liệu nào để kiểm tra xem trước.');
            }

            $previewData = $repo->buildImportPreview((int) $currentBatch['id'], $rawRows, $sourceMode);
            $previewToken = bin2hex(random_bytes(16));

            if (!isset($_SESSION['import_previews']) || !is_array($_SESSION['import_previews'])) {
                $_SESSION['import_previews'] = [];
            }
            // Giữ tối đa 5 bản xem trước gần nhất trong session để tiết kiệm bộ nhớ
            if (count($_SESSION['import_previews']) >= 5) {
                array_shift($_SESSION['import_previews']);
            }
            $_SESSION['import_previews'][$previewToken] = [
                'batch_id' => (int) $currentBatch['id'],
                'valid_rows' => $previewData['valid_rows'],
                'summary' => [
                    'total_rows' => $previewData['total_rows'],
                    'valid_count' => $previewData['valid_count'],
                    'duplicate_count' => $previewData['duplicate_count'],
                    'missing_count' => $previewData['invalid_total_count'],
                ],
            ];
        } elseif ($postAction === 'confirm_save') {
            $token = (string) ($_POST['preview_token'] ?? '');
            $savedPreview = $_SESSION['import_previews'][$token] ?? null;

            if (!is_array($savedPreview)) {
                throw new InvalidArgumentException('Dữ liệu xem trước đã hết hạn hoặc đã được lưu. Vui lòng kiểm tra lại danh sách đợt.');
            }

            $targetBatchId = (int) $savedPreview['batch_id'];
            /** @var array<int, array<string, mixed>> $validRows */
            $validRows = $savedPreview['valid_rows'] ?? [];
            unset($_SESSION['import_previews'][$token]);

            if ($validRows === []) {
                set_flash('warning', 'Không có dòng hợp lệ nào để lưu vào MySQL.');
                redirect_to('import.php?batch_id=' . $targetBatchId);
            }

            $inserted = $repo->insertValidatedReviews($targetBatchId, $validRows);
            set_flash(
                'success',
                sprintf(
                    'Đã lưu thành công %d câu nhận xét hợp lệ vào đợt #%d. Bạn có thể bấm Phân tích AI ngay bên dưới.',
                    $inserted,
                    $targetBatchId
                )
            );
            redirect_to('analyze.php?batch_id=' . $targetBatchId);
        } elseif ($postAction === 'cancel_preview') {
            $token = (string) ($_POST['preview_token'] ?? '');
            unset($_SESSION['import_previews'][$token]);
            set_flash('info', 'Đã hủy phiên xem trước. Chưa có dữ liệu nào bị ghi vào MySQL.');
            redirect_to('import.php?batch_id=' . $selectedBatchId);
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect_to('import.php' . ($selectedBatchId > 0 ? '?batch_id=' . $selectedBatchId : ''));
    }
}

$pageTitle = 'Nhập nhận xét (CSV / Nhập tay) & Xem trước';
$activeNav = 'import';
require dirname(__DIR__) . '/views/layout_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1">Nhập tập nhận xét khách hàng (có Màn hình Xem trước)</h1>
        <p class="text-muted small mb-0">
            Hệ thống kiểm tra dòng hợp lệ, dòng trùng lặp và dòng thiếu nội dung trước khi lưu chính thức vào MySQL.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-sm btn-outline-secondary">&larr; Danh sách đợt</a>
        <?php if ($currentBatch !== null): ?>
            <a href="analyze.php?batch_id=<?= (int) $currentBatch['id'] ?>" class="btn btn-sm btn-outline-primary">
                Đi tới Phân tích AI đợt #<?= (int) $currentBatch['id'] ?> &rarr;
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($batches === []): ?>
    <div class="alert alert-warning">
        Hiện chưa có đợt phân tích nào. Vui lòng <a href="index.php" class="alert-link">tạo đợt phân tích mới</a> trước khi nhập nhận xét.
    </div>
<?php else: ?>
    <!-- Bộ chọn đợt phân tích -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="get" action="import.php" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <label for="select_batch_id" class="form-label fw-semibold mb-0">Đợt phân tích đích:</label>
                </div>
                <div class="col-md-7">
                    <select id="select_batch_id" name="batch_id" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int) $b['id'] ?>" <?= ((int) $b['id'] === $selectedBatchId) ? 'selected' : '' ?>>
                                #<?= (int) $b['id'] ?> — <?= e((string) $b['name']) ?>
                                (Ngành: <?= e((string) $b['domain']) ?> · Hiện có <?= (int) $b['total_reviews'] ?> câu)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-outline-secondary">Chuyển đợt</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (is_array($previewData)): ?>
        <!-- =============================================================== -->
        <!-- MÀN HÌNH XEM TRƯỚC BẮT BUỘC TRƯỚC KHI GHI VÀO MYSQL             -->
        <!-- =============================================================== -->
        <div class="card border-primary shadow-sm mb-4">
            <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>BƯỚC XÁC NHẬN XEM TRƯỚC — Chưa ghi vào MySQL (Đợt #<?= (int) $currentBatch['id'] ?>: <?= e((string) $currentBatch['name']) ?>)</span>
                <span class="badge bg-light text-dark">Tổng số dòng đọc được: <?= (int) $previewData['total_rows'] ?></span>
            </div>
            <div class="card-body">
                <!-- Bảng thống kê 3 chỉ số bắt buộc -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="stat-card stat-valid">
                            <div class="stat-value text-success"><?= (int) $previewData['valid_count'] ?></div>
                            <div class="stat-label fw-semibold text-dark">Dòng hợp lệ (sẽ được lưu vào MySQL)</div>
                            <div class="small text-muted mt-1">Đủ nội dung (1–2000 ký tự), không trùng lặp.</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card stat-dup">
                            <div class="stat-value text-warning-emphasis"><?= (int) $previewData['duplicate_count'] ?></div>
                            <div class="stat-label fw-semibold text-dark">Dòng trùng lặp (tự động bỏ qua)</div>
                            <div class="small text-muted mt-1">
                                Đã có trong đợt: <strong><?= (int) $previewData['duplicate_in_db_count'] ?></strong>
                                · Trùng ngay trong dữ liệu tải lên: <strong><?= (int) $previewData['duplicate_in_file_count'] ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card stat-err">
                            <div class="stat-value text-danger"><?= (int) $previewData['invalid_total_count'] ?></div>
                            <div class="stat-label fw-semibold text-dark">Dòng thiếu nội dung / sai định dạng</div>
                            <div class="small text-muted mt-1">
                                Thiếu nội dung (trống): <strong><?= (int) $previewData['missing_count'] ?></strong>
                                <?php if ((int) $previewData['invalid_other_count'] > 0): ?>
                                    · Quá 2000 ký tự / sai ngày giờ: <strong><?= (int) $previewData['invalid_other_count'] ?></strong>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Nút Xác nhận lưu hoặc Hủy -->
                <div class="d-flex flex-wrap gap-2 mb-4 p-3 rounded bg-light border">
                    <form method="post" action="import.php?batch_id=<?= (int) $currentBatch['id'] ?>"
                          data-busy-text="Đang lưu <?= (int) $previewData['valid_count'] ?> dòng hợp lệ vào MySQL...">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm_save">
                        <input type="hidden" name="batch_id" value="<?= (int) $currentBatch['id'] ?>">
                        <input type="hidden" name="preview_token" value="<?= e($previewToken) ?>">
                        <button type="submit" class="btn btn-success fw-semibold" <?= ((int) $previewData['valid_count'] === 0) ? 'disabled' : '' ?>>
                            Xác nhận lưu <?= (int) $previewData['valid_count'] ?> dòng hợp lệ vào MySQL
                        </button>
                    </form>

                    <form method="post" action="import.php?batch_id=<?= (int) $currentBatch['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel_preview">
                        <input type="hidden" name="batch_id" value="<?= (int) $currentBatch['id'] ?>">
                        <input type="hidden" name="preview_token" value="<?= e($previewToken) ?>">
                        <button type="submit" class="btn btn-outline-secondary">
                            Hủy bỏ &amp; Nhập lại
                        </button>
                    </form>
                </div>

                <!-- Bảng chi tiết từng dòng xem trước -->
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 70px;">Dòng</th>
                                <th style="width: 130px;">Mã SP</th>
                                <th style="width: 160px;">Thời gian</th>
                                <th>Nội dung nhận xét</th>
                                <th style="width: 240px;">Kết quả kiểm tra</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($previewData['preview_items'] as $item): ?>
                                <?php
                                $cat = (string) $item['category'];
                                $rowClass = match ($cat) {
                                    'valid' => '',
                                    'duplicate' => 'table-warning',
                                    default => 'table-danger',
                                };
                                $badgeHtml = match ($cat) {
                                    'valid' => '<span class="badge bg-success">Hợp lệ</span>',
                                    'duplicate' => '<span class="badge bg-warning text-dark">Dòng trùng</span>',
                                    default => '<span class="badge bg-danger">Thiếu / Lỗi</span>',
                                };
                                ?>
                                <tr class="<?= $rowClass ?>">
                                    <td class="text-center fw-semibold">#<?= (int) $item['line'] ?></td>
                                    <td><code><?= $item['product_code'] !== '' ? e((string) $item['product_code']) : '(trống)' ?></code></td>
                                    <td class="small text-muted"><?= $item['review_time'] !== null ? e((string) $item['review_time']) : '—' ?></td>
                                    <td>
                                        <?php if (trim((string) $item['content']) === ''): ?>
                                            <em class="text-danger">(Dòng không có nội dung)</em>
                                        <?php else: ?>
                                            <?= e((string) $item['content']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?= $badgeHtml ?>
                                        <div class="mt-1"><?= e((string) $item['reason']) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Hai cách nhập liệu: Tải CSV hoặc Dán/Nhập tay -->
    <div class="row g-4">
        <!-- Cách 1: Tải file CSV -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Cách 1: Nhập từ tệp CSV</div>
                <div class="card-body">
                    <form method="post" action="import.php?batch_id=<?= (int) $selectedBatchId ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="preview_csv">
                        <input type="hidden" name="batch_id" value="<?= (int) $selectedBatchId ?>">

                        <div class="mb-3">
                            <label for="csv_file" class="form-label fw-semibold">Chọn tệp CSV (UTF-8) <span class="text-danger">*</span></label>
                            <input type="file" id="csv_file" name="csv_file" class="form-control" accept=".csv,text/csv" required>
                        </div>

                        <div class="p-3 rounded bg-light border small mb-3">
                            <div class="fw-semibold mb-1">Định dạng cột CSV được hỗ trợ tự động:</div>
                            <ul class="mb-2 ps-3">
                                <li>Chuẩn 3 cột (có hoặc không có dòng tiêu đề): <code>product_code,review_time,content</code></li>
                                <li>2 cột: <code>product_code,content</code> hoặc 1 cột: <code>content</code></li>
                            </ul>
                            <div class="text-muted">Ví dụ nội dung CSV:</div>
                            <pre class="mb-0 mt-1 p-2 bg-white border rounded">product_code,review_time,content
DT-A15,2026-12-01 09:30:00,"Máy chạy nhanh nhưng pin yếu"
DT-A15,2026-12-01 10:15:00,"Camera chụp đẹp, giao hàng nhanh"</pre>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                Đọc tệp CSV &amp; Xem trước thống kê
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Cách 2: Dán hoặc nhập tay -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Cách 2: Nhập tay / Dán nhiều dòng nhận xét</div>
                <div class="card-body">
                    <form method="post" action="import.php?batch_id=<?= (int) $selectedBatchId ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="preview_manual">
                        <input type="hidden" name="batch_id" value="<?= (int) $selectedBatchId ?>">

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label for="default_product_code" class="form-label small fw-semibold">Mã sản phẩm mặc định (`product_code`)</label>
                                <input type="text" id="default_product_code" name="default_product_code" class="form-control"
                                       maxlength="64" placeholder="VD: DT-A15">
                            </div>
                            <div class="col-sm-6">
                                <label for="default_review_time" class="form-label small fw-semibold">Thời gian nhận xét (`review_time`)</label>
                                <input type="datetime-local" id="default_review_time" name="default_review_time" class="form-control"
                                       value="<?= date('Y-m-d\TH:i') ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="manual_text" class="form-label fw-semibold">
                                Danh sách câu nhận xét (mỗi dòng 1 câu, hoặc <code>mã_sp | thời_gian | nội_dung</code>) <span class="text-danger">*</span>
                            </label>
                            <textarea id="manual_text" name="manual_text" rows="6" class="form-control" required
                                      placeholder="Máy chạy nhanh nhưng pin yếu&#10;DT-S24 | 2026-12-01 08:30:00 | Màn hình sáng đẹp nhưng loa hơi nhỏ"></textarea>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-outline-primary fw-semibold">
                                Kiểm tra &amp; Xem trước trước khi lưu
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/views/layout_footer.php'; ?>
