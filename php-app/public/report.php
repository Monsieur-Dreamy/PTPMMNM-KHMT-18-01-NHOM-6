<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\FeedbackRepository;
use App\Highlighter;
use App\ReportFilter;

$repo = new FeedbackRepository();
$batches = $repo->listBatchesWithStats();

$filter = ReportFilter::fromQuery($_GET);
$productsMeta = $repo->listDistinctProductCodes($filter->batchId);
$topicsForFilter = $repo->listTopicsForReportFilter($filter->batchId);

$summary = $repo->getReportSummary($filter);
$drilldownReviews = $repo->getReportDrilldownReviews($filter);

$selectedBatch = $filter->batchId !== null ? $repo->getBatch($filter->batchId) : null;

// Tìm tên chủ đề đang chọn (nếu có) để hiển thị tiêu đề truy nguồn rõ ràng
$selectedTopicName = null;
if ($filter->topicId !== null) {
    foreach ($topicsForFilter as $tp) {
        if ((int) $tp['id'] === $filter->topicId) {
            $selectedTopicName = (string) $tp['name'];
            break;
        }
    }
    if ($selectedTopicName === null) {
        foreach ($summary['matrix_rows'] as $mr) {
            if ((int) $mr['topic_id'] === $filter->topicId) {
                $selectedTopicName = (string) $mr['topic_name'];
                break;
            }
        }
    }
}

$exportUrl = 'export.php' . ($filter->toQueryString() !== '' ? '?' . $filter->toQueryString() : '');
$embedParams = [];
if ($filter->batchId !== null) {
    $embedParams['batch_id'] = $filter->batchId;
}
if ($filter->productCode !== null) {
    $embedParams['product_code'] = $filter->productCode;
}
$embedUrl = 'embed.php' . ($embedParams !== [] ? '?' . http_build_query($embedParams) : '');

$pageTitle = 'Tra cứu, Tổng hợp & Truy nguồn câu gốc';
$activeNav = 'report';
require dirname(__DIR__) . '/views/layout_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1">Báo cáo Tổng hợp &amp; Truy nguồn câu nhận xét gốc</h1>
        <p class="text-muted small mb-0">
            Chỉ tính các nhãn <strong>Đã xác nhận (`is_confirmed = 1`)</strong>. Bấm vào <strong>bất kỳ ô số đếm nào</strong> để mở danh sách câu gốc tạo nên con số đó.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e($exportUrl) ?>" class="btn btn-sm btn-success fw-semibold">
            &darr; Xuất CSV (UTF-8 BOM) theo bộ lọc hiện tại
        </a>
        <a href="<?= e($embedUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
            Mở Biểu đồ nhúng (`embed.php`) ↗
        </a>
    </div>
</div>

<!-- Bộ lọc đa tiêu chí -->
<div class="card mb-4">
    <div class="card-header">Bộ lọc Tra cứu &amp; Báo cáo đa tiêu chí</div>
    <div class="card-body">
        <form method="get" action="report.php" class="row g-3 align-items-end">
            <div class="col-md-4 col-lg-3">
                <label for="f_batch_id" class="form-label small fw-semibold mb-1">Đợt phân tích</label>
                <select id="f_batch_id" name="batch_id" class="form-select form-select-sm">
                    <option value="">-- Tất cả các đợt --</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= ($filter->batchId === (int) $b['id']) ? 'selected' : '' ?>>
                            #<?= (int) $b['id'] ?> — <?= e((string) $b['name']) ?> (<?= e((string) $b['domain']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-lg-2">
                <label for="f_product_code" class="form-label small fw-semibold mb-1">Mã sản phẩm</label>
                <select id="f_product_code" name="product_code" class="form-select form-select-sm">
                    <option value="">-- Tất cả mã SP --</option>
                    <?php foreach ($productsMeta['codes'] as $code): ?>
                        <option value="<?= e($code) ?>" <?= ($filter->productCode === $code) ? 'selected' : '' ?>>
                            <?= e($code) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if ($productsMeta['has_empty']): ?>
                        <option value="__EMPTY__" <?= ($filter->productCode === '__EMPTY__') ? 'selected' : '' ?>>
                            (Không có mã SP)
                        </option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="col-md-4 col-lg-2">
                <label for="f_topic_id" class="form-label small fw-semibold mb-1">Chủ đề</label>
                <select id="f_topic_id" name="topic_id" class="form-select form-select-sm">
                    <option value="">-- Tất cả chủ đề --</option>
                    <?php foreach ($topicsForFilter as $tp): ?>
                        <option value="<?= (int) $tp['id'] ?>" <?= ($filter->topicId === (int) $tp['id']) ? 'selected' : '' ?>>
                            <?= e((string) $tp['name']) ?>
                            <?= ($filter->batchId === null) ? ' (' . e((string) $tp['domain']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-lg-2">
                <label for="f_sentiment" class="form-label small fw-semibold mb-1">Cảm xúc</label>
                <select id="f_sentiment" name="sentiment" class="form-select form-select-sm">
                    <option value="">-- Tất cả cảm xúc --</option>
                    <option value="Positive" <?= $filter->sentiment === 'Positive' ? 'selected' : '' ?>>Positive (Khen)</option>
                    <option value="Negative" <?= $filter->sentiment === 'Negative' ? 'selected' : '' ?>>Negative (Chê)</option>
                    <option value="Neutral"  <?= $filter->sentiment === 'Neutral' ? 'selected' : '' ?>>Neutral (Trung tính)</option>
                </select>
            </div>

            <div class="col-md-4 col-lg-3">
                <label for="f_status" class="form-label small fw-semibold mb-1">Trạng thái câu</label>
                <select id="f_status" name="status" class="form-select form-select-sm">
                    <option value="">-- Mọi trạng thái --</option>
                    <option value="done" <?= $filter->reviewStatus === 'done' ? 'selected' : '' ?>>Đã gán nhãn AI (done)</option>
                    <option value="manual" <?= $filter->reviewStatus === 'manual' ? 'selected' : '' ?>>Gán thủ công (manual)</option>
                    <option value="unclassified" <?= $filter->reviewStatus === 'unclassified' ? 'selected' : '' ?>>Chưa phân loại (unclassified)</option>
                    <option value="pending" <?= $filter->reviewStatus === 'pending' ? 'selected' : '' ?>>Chờ phân tích (pending)</option>
                    <option value="error" <?= $filter->reviewStatus === 'error' ? 'selected' : '' ?>>Lỗi (error)</option>
                </select>
            </div>

            <div class="col-md-8 col-lg-6">
                <label for="f_q" class="form-label small fw-semibold mb-1">Từ khóa trong câu nhận xét / mã SP</label>
                <input type="search" id="f_q" name="q" value="<?= e($filter->keyword) ?>" class="form-control form-control-sm"
                       placeholder="Nhập từ khóa cần tìm (VD: pin, sạc, sập nguồn...)">
            </div>

            <div class="col-md-4 col-lg-6 d-flex flex-wrap gap-2 justify-content-lg-end">
                <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Áp dụng bộ lọc</button>
                <a href="report.php<?= $filter->batchId !== null ? '?batch_id=' . $filter->batchId : '' ?>"
                   class="btn btn-sm btn-outline-secondary">Xóa lọc chi tiết</a>
                <a href="report.php" class="btn btn-sm btn-outline-dark">Đặt lại toàn bộ</a>
            </div>
        </form>
    </div>
</div>

<?php if ((int) $summary['unconfirmed_label_count'] > 0): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>Lưu ý kiểm duyệt:</strong> Hiện còn <strong><?= (int) $summary['unconfirmed_label_count'] ?></strong> nhãn gợi ý đang ở trạng thái <em>Chờ xác nhận (`is_confirmed = 0`)</em> nên chưa được tính vào bảng tổng hợp bên dưới.
        </div>
        <a href="analyze.php<?= $filter->batchId !== null ? '?batch_id=' . $filter->batchId : '' ?>" class="btn btn-sm btn-warning fw-semibold">
            Đi tới trang Duyệt &amp; Xác nhận nhãn &rarr;
        </a>
    </div>
<?php endif; ?>

<!-- Thẻ chỉ số tổng quan (mọi con số đều bấm truy nguồn được) -->
<?php
$allConfirmedUrl = 'report.php?' . $filter->withOverrides(['topic_id' => null, 'sentiment' => null, 'status' => null])->toQueryString() . '#drilldown-section';
$unclassifiedUrl = 'report.php?' . $filter->withOverrides(['topic_id' => null, 'sentiment' => null, 'status' => 'unclassified'])->toQueryString() . '#drilldown-section';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-value"><?= (int) $summary['total_reviews'] ?></div>
            <div class="stat-label">Tổng số câu trong phạm vi lọc</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-valid">
            <div class="stat-value">
                <a href="<?= e($allConfirmedUrl) ?>" class="text-success text-decoration-none">
                    <?= (int) $summary['confirmed_review_count'] ?>
                </a>
            </div>
            <div class="stat-label">Câu có nhãn đã xác nhận (bấm để xem)</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-dup">
            <div class="stat-value">
                <a href="<?= e($unclassifiedUrl) ?>" class="text-warning-emphasis text-decoration-none">
                    <?= (int) $summary['unclassified_count'] ?>
                </a>
            </div>
            <div class="stat-label">Câu chưa phân loại (`unclassified` — bấm rà soát)</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card <?= (int) $summary['unconfirmed_label_count'] > 0 ? 'stat-err' : '' ?>">
            <div class="stat-value"><?= (int) $summary['unconfirmed_label_count'] ?></div>
            <div class="stat-label">Nhãn AI đang chờ xác nhận</div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- BẢNG TỔNG HỢP MA TRẬN CHỦ ĐỀ × CẢM XÚC (MỌI Ô SỐ ĐẾM ĐỀU TRUY NGUỒN)    -->
<!-- ======================================================================= -->
<div class="card mb-4 shadow-sm">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            Bảng tổng hợp theo Chủ đề &amp; Cảm xúc
            <?= $selectedBatch !== null ? '— Đợt #' . (int) $selectedBatch['id'] . ': ' . e((string) $selectedBatch['name']) : '(Tất cả các đợt)' ?>
        </span>
        <span class="small text-muted">Mẹo: Bấm vào bất kỳ ô số đếm nào để mở đúng các câu gốc tạo nên con số đó</span>
    </div>
    <div class="card-body p-0">
        <?php if ($summary['matrix_rows'] === []): ?>
            <div class="p-4 text-center text-muted">
                Chưa có nhãn đã xác nhận nào khớp với phạm vi lọc hiện tại. Hãy phân tích AI và xác nhận nhãn ở mục <strong>3. Phân tích AI</strong> hoặc <strong>4. Duyệt &amp; Sửa nhãn</strong>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Chủ đề (`topic`)</th>
                            <th class="text-center" style="width: 18%;">Positive (Khen)</th>
                            <th class="text-center" style="width: 18%;">Negative (Chê)</th>
                            <th class="text-center" style="width: 18%;">Neutral (Trung tính)</th>
                            <th class="text-center" style="width: 18%;">Số câu gốc (theo chủ đề)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary['matrix_rows'] as $row): ?>
                            <?php
                            $tid = (int) $row['topic_id'];
                            $posCnt = (int) $row['Positive'];
                            $negCnt = (int) $row['Negative'];
                            $neuCnt = (int) $row['Neutral'];
                            $uniqCnt = (int) $row['unique_reviews'];

                            $baseCellFilter = ($filter->reviewStatus === 'unclassified')
                                ? $filter->withOverrides(['status' => null])
                                : $filter;

                            $posUrl = 'report.php?' . $baseCellFilter->withOverrides(['topic_id' => $tid, 'sentiment' => 'Positive'])->toQueryString() . '#drilldown-section';
                            $negUrl = 'report.php?' . $baseCellFilter->withOverrides(['topic_id' => $tid, 'sentiment' => 'Negative'])->toQueryString() . '#drilldown-section';
                            $neuUrl = 'report.php?' . $baseCellFilter->withOverrides(['topic_id' => $tid, 'sentiment' => 'Neutral'])->toQueryString() . '#drilldown-section';
                            $totUrl = 'report.php?' . $baseCellFilter->withOverrides(['topic_id' => $tid, 'sentiment' => null])->toQueryString() . '#drilldown-section';

                            $isPosSelected = ($filter->topicId === $tid && $filter->sentiment === 'Positive');
                            $isNegSelected = ($filter->topicId === $tid && $filter->sentiment === 'Negative');
                            $isNeuSelected = ($filter->topicId === $tid && $filter->sentiment === 'Neutral');
                            $isTotSelected = ($filter->topicId === $tid && $filter->sentiment === null);
                            ?>
                            <tr>
                                <td>
                                    <span class="fw-bold"><?= e((string) $row['topic_name']) ?></span>
                                    <?php if ($filter->batchId === null && $row['domain'] !== ''): ?>
                                        <span class="badge bg-light text-secondary border ms-1"><?= e((string) $row['domain']) ?></span>
                                    <?php endif; ?>
                                    <?php if ((int) $row['is_active'] === 0): ?>
                                        <span class="badge bg-secondary ms-1">Ngừng dùng</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="<?= e($posUrl) ?>"
                                       class="count-cell <?= $posCnt > 0 ? 'cell-pos' : 'cell-zero' ?> <?= $isPosSelected ? 'is-selected' : '' ?>"
                                       title="Xem <?= $posCnt ?> câu khen chủ đề <?= e((string) $row['topic_name']) ?>">
                                        <?= $posCnt ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <a href="<?= e($negUrl) ?>"
                                       class="count-cell <?= $negCnt > 0 ? 'cell-neg' : 'cell-zero' ?> <?= $isNegSelected ? 'is-selected' : '' ?>"
                                       title="Xem <?= $negCnt ?> câu chê chủ đề <?= e((string) $row['topic_name']) ?>">
                                        <?= $negCnt ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <a href="<?= e($neuUrl) ?>"
                                       class="count-cell <?= $neuCnt > 0 ? 'cell-neu' : 'cell-zero' ?> <?= $isNeuSelected ? 'is-selected' : '' ?>"
                                       title="Xem <?= $neuCnt ?> câu trung tính chủ đề <?= e((string) $row['topic_name']) ?>">
                                        <?= $neuCnt ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <a href="<?= e($totUrl) ?>"
                                       class="count-cell <?= $uniqCnt > 0 ? 'cell-tot' : 'cell-zero' ?> <?= $isTotSelected ? 'is-selected' : '' ?>"
                                       title="Xem tất cả <?= $uniqCnt ?> câu gốc nói về <?= e((string) $row['topic_name']) ?>">
                                        <?= $uniqCnt ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <?php
                        $sentTotals = $summary['sentiment_review_totals'];
                        $baseFooterFilter = ($filter->reviewStatus === 'unclassified')
                            ? $filter->withOverrides(['status' => null])
                            : $filter;
                        $allPosUrl = 'report.php?' . $baseFooterFilter->withOverrides(['topic_id' => null, 'sentiment' => 'Positive'])->toQueryString() . '#drilldown-section';
                        $allNegUrl = 'report.php?' . $baseFooterFilter->withOverrides(['topic_id' => null, 'sentiment' => 'Negative'])->toQueryString() . '#drilldown-section';
                        $allNeuUrl = 'report.php?' . $baseFooterFilter->withOverrides(['topic_id' => null, 'sentiment' => 'Neutral'])->toQueryString() . '#drilldown-section';
                        $isAllPos = ($filter->topicId === null && $filter->sentiment === 'Positive');
                        $isAllNeg = ($filter->topicId === null && $filter->sentiment === 'Negative');
                        $isAllNeu = ($filter->topicId === null && $filter->sentiment === 'Neutral');
                        $isAllConf = ($filter->topicId === null && $filter->sentiment === null && $filter->reviewStatus === null);
                        ?>
                        <tr class="table-light fw-bold">
                            <td>Tổng số câu gốc duy nhất (theo cảm xúc)</td>
                            <td class="text-center">
                                <a href="<?= e($allPosUrl) ?>" class="count-cell cell-pos <?= $isAllPos ? 'is-selected' : '' ?>">
                                    <?= (int) $sentTotals['Positive'] ?>
                                </a>
                            </td>
                            <td class="text-center">
                                <a href="<?= e($allNegUrl) ?>" class="count-cell cell-neg <?= $isAllNeg ? 'is-selected' : '' ?>">
                                    <?= (int) $sentTotals['Negative'] ?>
                                </a>
                            </td>
                            <td class="text-center">
                                <a href="<?= e($allNeuUrl) ?>" class="count-cell cell-neu <?= $isAllNeu ? 'is-selected' : '' ?>">
                                    <?= (int) $sentTotals['Neutral'] ?>
                                </a>
                            </td>
                            <td class="text-center">
                                <a href="<?= e($allConfirmedUrl) ?>" class="count-cell cell-tot <?= $isAllConf ? 'is-selected' : '' ?>">
                                    <?= (int) $summary['confirmed_review_count'] ?>
                                </a>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ======================================================================= -->
<!-- KHUNG TRUY NGUỒN DANH SÁCH CÂU NHẬN XÉT GỐC (DRILL-DOWN)                -->
<!-- ======================================================================= -->
<div class="card shadow-sm" id="drilldown-section">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-bold">Danh sách câu nhận xét gốc truy nguồn:</span>
            <?php if ($selectedTopicName !== null): ?>
                <span class="badge bg-dark ms-1">Chủ đề: <?= e($selectedTopicName) ?></span>
            <?php endif; ?>
            <?php if ($filter->sentiment !== null): ?>
                <span class="ms-1"><?= sentiment_badge($filter->sentiment) ?></span>
            <?php endif; ?>
            <?php if ($filter->productCode !== null): ?>
                <span class="badge bg-secondary ms-1">
                    Mã SP: <?= $filter->productCode === '__EMPTY__' ? '(không mã)' : e($filter->productCode) ?>
                </span>
            <?php endif; ?>
            <?php if ($filter->reviewStatus !== null): ?>
                <span class="ms-1"><?= review_status_badge($filter->reviewStatus) ?></span>
            <?php endif; ?>
            <span class="badge bg-primary ms-1"><?= count($drilldownReviews) ?> câu</span>
        </div>

        <div class="d-flex gap-2">
            <?php if ($filter->topicId !== null || $filter->sentiment !== null || $filter->reviewStatus !== null): ?>
                <a href="<?= e($allConfirmedUrl) ?>" class="btn btn-sm btn-outline-secondary">
                    Xem tất cả câu đã xác nhận
                </a>
            <?php endif; ?>
            <a href="<?= e($exportUrl) ?>" class="btn btn-sm btn-outline-success">
                &darr; Xuất CSV đúng <?= count($drilldownReviews) ?> câu này
            </a>
        </div>
    </div>

    <div class="card-body p-0">
        <?php if ($drilldownReviews === []): ?>
            <div class="p-4 text-center text-muted">
                Không có câu nhận xét gốc nào thuộc ô số đếm / tiêu chí lọc đang chọn (số đếm = 0).
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 75px;">ID</th>
                            <th style="width: 175px;">Đợt &amp; Mã SP</th>
                            <th>Câu nhận xét gốc (tô đậm `evidence`) &amp; Nhãn đã xác nhận</th>
                            <th style="width: 170px;" class="text-end">Kiểm duyệt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($drilldownReviews as $rev): ?>
                            <?php
                            $rid = (int) $rev['id'];
                            /** @var array<int, array<string, mixed>> $hlLabels */
                            $hlLabels = $rev['highlight_labels'] ?? [];
                            /** @var array<int, array<string, mixed>> $confLabels */
                            $confLabels = $rev['confirmed_labels'] ?? [];
                            ?>
                            <tr>
                                <td class="fw-bold">#<?= $rid ?></td>
                                <td class="small">
                                    <div class="fw-semibold"><?= e((string) $rev['batch_name']) ?></div>
                                    <div>Mã SP: <code><?= $rev['product_code'] !== '' ? e((string) $rev['product_code']) : '(không mã)' ?></code></div>
                                    <div class="text-muted"><?= $rev['review_time'] !== null ? e((string) $rev['review_time']) : '—' ?></div>
                                </td>
                                <td>
                                    <div class="mb-2">
                                        <?= Highlighter::renderHighlightedContent((string) $rev['content'], $hlLabels) ?>
                                    </div>
                                    <?php if ($confLabels !== []): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach ($confLabels as $lb): ?>
                                                <?php
                                                $sent = (string) $lb['sentiment'];
                                                $cls = match ($sent) {
                                                    'Positive' => 'badge-pos',
                                                    'Negative' => 'badge-neg',
                                                    default => 'badge-neu',
                                                };
                                                ?>
                                                <span class="badge <?= $cls ?>">
                                                    <?= e((string) $lb['topic_name']) ?>: <?= e($sent) ?>
                                                    <?php if (!empty($lb['evidence'])): ?>
                                                        — "<?= e((string) $lb['evidence']) ?>"
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Chưa có nhãn xác nhận (<?= e((string) $rev['analysis_status']) ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="review_detail.php?id=<?= $rid ?>" class="btn btn-sm btn-outline-primary">
                                        Mở trang Sửa nhãn &rarr;
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/views/layout_footer.php'; ?>
