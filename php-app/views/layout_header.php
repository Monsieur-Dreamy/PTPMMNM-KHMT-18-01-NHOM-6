<?php

declare(strict_types=1);

/**
 * Header giao diện dùng chung (Bootstrap 5.3 + offline stylesheet).
 * Biến đầu vào tùy chọn: $pageTitle (string), $activeNav (string).
 */
$pageTitle = isset($pageTitle) ? (string) $pageTitle : 'Phân tích Phản hồi Khách hàng (ABSA)';
$activeNav = isset($activeNav) ? (string) $activeNav : 'batches';
$flashes = consume_flashes();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — ABSA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/app.css" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main-content">Chuyển tới nội dung chính</a>

<header class="cfa-navbar mb-4">
    <div class="container-xl d-flex justify-content-between align-items-center nav-wrap">
        <a class="brand-title" href="index.php">
            ABSA — Phân tích Phản hồi Khách hàng
        </a>
        <nav class="cfa-nav-links" aria-label="Điều hướng chính">
            <a href="index.php" class="<?= $activeNav === 'batches' ? 'active' : '' ?>">
                1. Đợt &amp; Chủ đề
            </a>
            <a href="import.php" class="<?= $activeNav === 'import' ? 'active' : '' ?>">
                2. Nhập CSV / Nhập tay
            </a>
            <a href="analyze.php" class="<?= $activeNav === 'analyze' ? 'active' : '' ?>">
                3. Phân tích AI &amp; Xử lý lỗi
            </a>
            <a href="review_detail.php" class="<?= $activeNav === 'review_detail' ? 'active' : '' ?>">
                4. Duyệt &amp; Sửa nhãn
            </a>
            <a href="report.php" class="<?= $activeNav === 'report' ? 'active' : '' ?>">
                5. Báo cáo &amp; Truy nguồn
            </a>
            <a href="embed.php" target="_blank" rel="noopener" class="<?= $activeNav === 'embed' ? 'active' : '' ?>">
                6. Biểu đồ nhúng ↗
            </a>
        </nav>
    </div>
</header>

<main id="main-content" class="container-xl pb-5">
    <div id="global-busy-banner" class="alert alert-primary busy-banner shadow-sm" role="status" aria-live="polite">
        <strong>Đang xử lý yêu cầu...</strong> Hệ thống đang giao tiếp với dịch vụ AI Python hoặc lưu dữ liệu vào MySQL, vui lòng không đóng trình duyệt.
    </div>

    <?php foreach ($flashes as $flash): ?>
        <?php
        $alertClass = match ($flash['type']) {
            'success' => 'alert-success',
            'warning' => 'alert-warning',
            'danger', 'error' => 'alert-danger',
            default => 'alert-info',
        };
        ?>
        <div class="alert <?= e($alertClass) ?> border shadow-sm" role="alert">
            <?= e($flash['message']) ?>
        </div>
    <?php endforeach; ?>
