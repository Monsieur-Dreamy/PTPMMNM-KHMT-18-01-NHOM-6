<?php

declare(strict_types=1);

/**
 * Điểm vào mặc định chuyển hướng thẳng về Dashboard Phân tích Quán ăn Google Maps (admin.php).
 */

$qs = trim((string) ($_SERVER['QUERY_STRING'] ?? ''));
$target = 'admin.php' . ($qs !== '' ? '?' . $qs : '');

header('Location: ' . $target, true, 302);
exit;
