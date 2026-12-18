<?php

declare(strict_types=1);

/**
 * Trang biểu đồ Chart.js độc lập (nhúng qua <iframe> vào trang web bên ngoài như docs/embed-demo.html).
 * - Nhận tham số `batch_id` và `product_code` qua URL (hỗ trợ `format=json` để đồng bộ trực tiếp).
 * - Chỉ đếm các nhãn Đã xác nhận (is_confirmed = 1).
 * - Bấm vào bất kỳ cột nào trên biểu đồ (VD: "Chê Pin") hiển thị ngay danh sách các câu gốc tương ứng.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\FeedbackRepository;

$repo = new FeedbackRepository();

$rawBatchParam = $_GET['batch_id'] ?? null;
if ($rawBatchParam === null || $rawBatchParam === '') {
    $batchId = $repo->getFirstBatchId();
} elseif ((string) $rawBatchParam === '0' || (string) $rawBatchParam === 'all') {
    $batchId = null;
} else {
    $batchId = max(1, (int) $rawBatchParam);
}

$productCode = isset($_GET['product_code']) && is_string($_GET['product_code']) && trim($_GET['product_code']) !== ''
    ? trim($_GET['product_code'])
    : null;

$chartData = $repo->getEmbedChartData($batchId, $productCode);

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
// Cho phép nhúng an toàn trong <iframe> từ trang độc lập bên ngoài
header_remove('X-Frame-Options');

if (isset($_GET['format']) && strtolower((string) $_GET['format']) === 'json') {
    header('Access-Control-Allow-Origin: *');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$batches = $repo->listBatchesWithStats();
$productsMeta = $chartData['available_products'] ?? ['codes' => [], 'has_empty' => false];
$jsonPayload = json_encode(
    $chartData,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biểu đồ Nhúng ABSA — Chủ đề &amp; Cảm xúc</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/app.css" rel="stylesheet">
    <style>
        body.embed-body {
            background-color: #ffffff;
            padding: 0.9rem;
        }
        .embed-shell {
            border: 1px solid #dbe3ef;
            border-radius: 0.75rem;
            background: #fff;
            padding: 1rem 1.15rem;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        }
        .chart-stage {
            position: relative;
            width: 100%;
            min-height: 320px;
        }
        .quick-bar-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }
        .drilldown-panel {
            border-top: 2px solid #e2e8f0;
            margin-top: 1rem;
            padding-top: 1rem;
        }
    </style>
</head>
<body class="embed-body">
<div class="embed-shell">
    <!-- Thanh tiêu đề & bộ lọc nhanh trên widget nhúng -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h6 fw-bold mb-1" id="embed-title">
                <?php if ($chartData['batch'] !== null): ?>
                    Biểu đồ Cảm xúc theo Chủ đề — Đợt #<?= (int) $chartData['batch']['id'] ?>: <?= e((string) $chartData['batch']['name']) ?>
                <?php else: ?>
                    Biểu đồ Cảm xúc theo Chủ đề — Tất cả các đợt phân tích
                <?php endif; ?>
            </h1>
            <div class="small text-muted" id="embed-subtitle">
                Chỉ thống kê nhãn <strong>Đã xác nhận (`is_confirmed = 1`)</strong>
                · Câu có nhãn xác nhận: <strong id="stat-confirmed"><?= (int) $chartData['summary']['confirmed_review_count'] ?></strong>
                · Chưa phân loại: <strong id="stat-unclassified"><?= (int) $chartData['summary']['unclassified_count'] ?></strong>
                · Cập nhật lúc: <span id="stat-time"><?= e((string) $chartData['generated_at']) ?></span>
            </div>
        </div>

        <form method="get" action="embed.php" class="d-flex flex-wrap align-items-center gap-2">
            <label for="emb_batch" class="visually-hidden">Chọn đợt</label>
            <select id="emb_batch" name="batch_id" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                <option value="all" <?= $batchId === null ? 'selected' : '' ?>>Tất cả các đợt</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= (int) $b['id'] ?>" <?= ($batchId === (int) $b['id']) ? 'selected' : '' ?>>
                        #<?= (int) $b['id'] ?> — <?= e((string) $b['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="emb_prod" class="visually-hidden">Chọn mã sản phẩm</label>
            <select id="emb_prod" name="product_code" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                <option value="">Tất cả sản phẩm</option>
                <?php foreach ($productsMeta['codes'] as $code): ?>
                    <option value="<?= e((string) $code) ?>" <?= ($productCode === $code) ? 'selected' : '' ?>>
                        SP: <?= e((string) $code) ?>
                    </option>
                <?php endforeach; ?>
                <?php if (!empty($productsMeta['has_empty'])): ?>
                    <option value="__EMPTY__" <?= ($productCode === '__EMPTY__') ? 'selected' : '' ?>>
                        (Không mã SP)
                    </option>
                <?php endif; ?>
            </select>

            <button type="button" id="btn-live-sync" class="btn btn-sm btn-outline-primary fw-semibold" onclick="refreshEmbedData()">
                ↻ Đồng bộ số liệu
            </button>
        </form>
    </div>

    <!-- Cảnh báo khi chưa có nhãn xác nhận nào -->
    <div id="empty-chart-notice" class="alert alert-warning py-2 small"
         style="<?= ((int) $chartData['summary']['confirmed_review_count'] > 0) ? 'display:none;' : '' ?>">
        Hiện chưa có nhãn Đã xác nhận (`is_confirmed = 1`) nào cho bộ lọc này
        <?php if ((int) $chartData['summary']['unconfirmed_label_count'] > 0): ?>
            (đang có <strong><?= (int) $chartData['summary']['unconfirmed_label_count'] ?></strong> nhãn chờ xác nhận).
        <?php else: ?>
            — hãy chạy Phân tích AI và xác nhận nhãn trên ứng dụng chính.
        <?php endif; ?>
    </div>

    <!-- Vùng vẽ biểu đồ Chart.js -->
    <div class="chart-stage">
        <canvas id="absaChartCanvas" aria-label="Biểu đồ cột phân tích phản hồi theo chủ đề và cảm xúc" role="img"></canvas>
    </div>

    <!-- Thanh nút truy nguồn bằng bàn phím (song song với thao tác bấm trực tiếp lên cột biểu đồ) -->
    <div class="mt-3">
        <div class="small text-muted mb-1">
            <strong>Truy nguồn câu gốc:</strong> Bấm trực tiếp vào bất kỳ cột nào trên biểu đồ hoặc chọn nút bên dưới:
        </div>
        <div id="quick-drill-buttons" class="quick-bar-pills"></div>
    </div>

    <!-- Khung hiển thị câu nhận xét gốc khi bấm vào cột biểu đồ -->
    <div id="embed-drilldown" class="drilldown-panel" style="display: none;" aria-live="polite">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="fw-bold" id="drilldown-heading">Danh sách câu nhận xét gốc</div>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeDrilldown()">Đóng danh sách</button>
        </div>
        <div id="drilldown-list"></div>
    </div>
</div>

<!-- Tải Chart.js 4.x (nếu có mạng) và tự động chuyển sang bộ vẽ Canvas nội bộ khi chạy offline 100% -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script src="assets/vendor/chart.umd.min.js"></script>
<script>
var EMBED_STATE = <?= $jsonPayload !== false ? $jsonPayload : '{}' ?>;
var chartInstance = null;
var activeDrillKey = null;

var SENTIMENT_META = {
    Positive: { label: 'Positive (Khen)', bg: 'rgba(22, 163, 74, 0.82)', border: '#15803d', badgeCls: 'badge-pos' },
    Negative: { label: 'Negative (Chê)', bg: 'rgba(220, 38, 38, 0.82)', border: '#b91c1c', badgeCls: 'badge-neg' },
    Neutral:  { label: 'Neutral (Trung tính)', bg: 'rgba(202, 138, 4, 0.82)', border: '#a16207', badgeCls: 'badge-neu' }
};

function notifyParentResize() {
    if (window.parent && window.parent !== window) {
        var height = document.documentElement.scrollHeight || document.body.scrollHeight;
        window.parent.postMessage({ type: 'absa-embed-resize', height: height + 20 }, '*');
    }
}

function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}

function renderChartFromState() {
    var topics = EMBED_STATE.topics || [];
    var labels = topics.map(function (t) { return t.topic_name; });
    var posData = topics.map(function (t) { return Number(t.Positive || 0); });
    var negData = topics.map(function (t) { return Number(t.Negative || 0); });
    var neuData = topics.map(function (t) { return Number(t.Neutral || 0); });

    document.getElementById('stat-confirmed').textContent = String(EMBED_STATE.summary ? EMBED_STATE.summary.confirmed_review_count : 0);
    document.getElementById('stat-unclassified').textContent = String(EMBED_STATE.summary ? EMBED_STATE.summary.unclassified_count : 0);
    document.getElementById('stat-time').textContent = String(EMBED_STATE.generated_at || '');

    var emptyNotice = document.getElementById('empty-chart-notice');
    if (EMBED_STATE.summary && Number(EMBED_STATE.summary.confirmed_review_count) > 0) {
        emptyNotice.style.display = 'none';
    } else {
        emptyNotice.style.display = 'block';
    }

    renderQuickButtons(topics);

    var canvas = document.getElementById('absaChartCanvas');
    if (typeof window.Chart === 'undefined') {
        canvas.outerHTML = '<div class="alert alert-info small">Thư viện Chart.js chưa nạp — bạn vẫn có thể bấm các nút truy nguồn câu gốc ngay bên dưới.</div>';
        notifyParentResize();
        return;
    }

    var sentimentOrder = ['Positive', 'Negative', 'Neutral'];
    var datasets = [
        {
            label: SENTIMENT_META.Positive.label,
            sentimentKey: 'Positive',
            data: posData,
            backgroundColor: SENTIMENT_META.Positive.bg,
            borderColor: SENTIMENT_META.Positive.border,
            borderWidth: 1,
            borderRadius: 4
        },
        {
            label: SENTIMENT_META.Negative.label,
            sentimentKey: 'Negative',
            data: negData,
            backgroundColor: SENTIMENT_META.Negative.bg,
            borderColor: SENTIMENT_META.Negative.border,
            borderWidth: 1,
            borderRadius: 4
        },
        {
            label: SENTIMENT_META.Neutral.label,
            sentimentKey: 'Neutral',
            data: neuData,
            backgroundColor: SENTIMENT_META.Neutral.bg,
            borderColor: SENTIMENT_META.Neutral.border,
            borderWidth: 1,
            borderRadius: 4
        }
    ];

    if (chartInstance) {
        chartInstance.data.labels = labels;
        chartInstance.data.datasets = datasets;
        chartInstance.update();
    } else {
        chartInstance = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'nearest',
                    intersect: true
                },
                onHover: function (event, chartElements) {
                    event.native.target.style.cursor = chartElements.length ? 'pointer' : 'default';
                },
                onClick: function (_event, elements) {
                    if (!elements || !elements.length) {
                        return;
                    }
                    var first = elements[0];
                    var topicObj = (EMBED_STATE.topics || [])[first.index];
                    var sentKey = sentimentOrder[first.datasetIndex];
                    if (topicObj && sentKey) {
                        openDrilldown(topicObj.topic_id, topicObj.topic_name, sentKey);
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        title: { display: true, text: 'Số câu nhận xét (đã xác nhận)' }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            afterLabel: function () {
                                return 'Bấm vào cột này để xem các câu nhận xét gốc';
                            }
                        }
                    }
                }
            }
        });
    }

    if (activeDrillKey) {
        var parts = activeDrillKey.split(':');
        var tid = Number(parts[0]);
        var sKey = parts[1];
        var matchedTopic = topics.find(function (t) { return Number(t.topic_id) === tid; });
        if (matchedTopic) {
            openDrilldown(tid, matchedTopic.topic_name, sKey);
        }
    }

    notifyParentResize();
}

function renderQuickButtons(topics) {
    var container = document.getElementById('quick-drill-buttons');
    var html = [];
    topics.forEach(function (tp) {
        ['Positive', 'Negative', 'Neutral'].forEach(function (sent) {
            var count = Number(tp[sent] || 0);
            if (count <= 0) {
                return;
            }
            var btnCls = sent === 'Positive'
                ? 'btn-outline-success'
                : (sent === 'Negative' ? 'btn-outline-danger' : 'btn-outline-warning text-dark');
            var sentShort = sent === 'Positive' ? 'Khen' : (sent === 'Negative' ? 'Chê' : 'Trung tính');
            html.push(
                '<button type="button" class="btn btn-sm ' + btnCls + '" ' +
                'onclick="openDrilldown(' + Number(tp.topic_id) + ', ' + JSON.stringify(tp.topic_name).replace(/"/g, '&quot;') + ', \'' + sent + '\')">' +
                escapeHtml(sentShort + ' ' + tp.topic_name + ' (' + count + ')') +
                '</button>'
            );
        });
    });

    container.innerHTML = html.length
        ? html.join('')
        : '<span class="small text-muted">Chưa có cột nào lớn hơn 0.</span>';
}

function openDrilldown(topicId, topicName, sentiment) {
    var key = String(topicId) + ':' + String(sentiment);
    activeDrillKey = key;
    var items = (EMBED_STATE.drilldown && EMBED_STATE.drilldown[key]) ? EMBED_STATE.drilldown[key] : [];
    var panel = document.getElementById('embed-drilldown');
    var heading = document.getElementById('drilldown-heading');
    var listEl = document.getElementById('drilldown-list');

    var sentLabel = SENTIMENT_META[sentiment] ? SENTIMENT_META[sentiment].label : sentiment;
    heading.innerHTML = 'Câu gốc tạo nên cột: <span class="text-primary">' +
        escapeHtml(topicName) + ' — ' + escapeHtml(sentLabel) +
        '</span> (' + items.length + ' câu)';

    if (!items.length) {
        listEl.innerHTML = '<div class="alert alert-light border small mb-0">Cột này hiện có 0 câu nhận xét đã xác nhận.</div>';
    } else {
        var rowsHtml = items.map(function (it) {
            var prod = it.product_code ? escapeHtml(it.product_code) : '(không mã)';
            var timeStr = it.review_time ? ' · ' + escapeHtml(it.review_time) : '';
            return (
                '<div class="border rounded p-3 mb-2 bg-light-subtle">' +
                    '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1 small">' +
                        '<div><strong>Câu #' + Number(it.id) + '</strong> · Mã SP: <code>' + prod + '</code>' + timeStr + '</div>' +
                        '<a class="btn btn-sm btn-outline-primary" href="' + escapeHtml(it.detail_url) + '" target="_blank" rel="noopener">' +
                            'Sửa nhãn câu #' + Number(it.id) + ' ↗' +
                        '</a>' +
                    '</div>' +
                    '<div class="mt-1">' + it.highlighted_html + '</div>' +
                '</div>'
            );
        });
        listEl.innerHTML = rowsHtml.join('');
    }

    panel.style.display = 'block';
    notifyParentResize();
}

function closeDrilldown() {
    activeDrillKey = null;
    document.getElementById('embed-drilldown').style.display = 'none';
    notifyParentResize();
}

function refreshEmbedData() {
    var btn = document.getElementById('btn-live-sync');
    btn.disabled = true;
    btn.textContent = 'Đang đồng bộ...';

    var url = new URL(window.location.href);
    url.searchParams.set('format', 'json');
    url.searchParams.set('_ts', String(Date.now()));

    fetch(url.toString(), { cache: 'no-store' })
        .then(function (res) { return res.json(); })
        .then(function (freshData) {
            EMBED_STATE = freshData;
            renderChartFromState();
        })
        .catch(function () {
            window.location.reload();
        })
        .finally(function () {
            btn.disabled = false;
            btn.textContent = '↻ Đồng bộ số liệu';
        });
}

document.addEventListener('DOMContentLoaded', renderChartFromState);
window.addEventListener('resize', notifyParentResize);
</script>
</body>
</html>
