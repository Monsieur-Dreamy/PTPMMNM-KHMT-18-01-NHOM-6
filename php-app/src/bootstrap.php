<?php

declare(strict_types=1);

/**
 * Khởi tạo môi trường chung cho các trang Web PHP:
 * nạp cấu hình, nạp các lớp lõi, bật session, CSRF token và hàm tiện ích hiển thị.
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PythonClient.php';
require_once __DIR__ . '/Highlighter.php';
require_once __DIR__ . '/ReportFilter.php';
// FeedbackRepository.php là lớp cũ (bản batch); chỉ nạp khi tồn tại để không gây Fatal error trên toàn bộ trang.
if (is_file(__DIR__ . '/FeedbackRepository.php')) {
    require_once __DIR__ . '/FeedbackRepository.php';
}
require_once __DIR__ . '/StoreRepository.php';
// AdminChatbot.php (nhánh vthanh/chatbot) chỉ nạp khi đã có, tránh Fatal error.
if (is_file(__DIR__ . '/AdminChatbot.php')) {
    require_once __DIR__ . '/AdminChatbot.php';
}
require_once __DIR__ . '/DashboardService.php';

use App\Database;
use App\Highlighter;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$appConfig = Database::getAppConfig();

function e(?string $value): string
{
    return Highlighter::escape((string) ($value ?? ''));
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $posted = $_POST['csrf_token'] ?? '';
    if (!is_string($posted) || $posted === '') {
        return false;
    }
    return hash_equals(csrf_token(), $posted);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * @return array<int, array{type: string, message: string}>
 */
function consume_flashes(): array
{
    $msgs = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($msgs) ? $msgs : [];
}

function redirect_to(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function batch_status_badge(string $status): string
{
    [$label, $cls] = match ($status) {
        'draft' => ['Bản nháp (chưa nhập câu)', 'badge bg-secondary'],
        'imported' => ['Đã nhập dữ liệu (chờ AI)', 'badge bg-info text-dark'],
        'analyzing' => ['Đang chạy AI...', 'badge bg-primary'],
        'analyzed' => ['Đã phân tích hoàn tất', 'badge bg-success'],
        'partial' => ['Hoàn tất một phần (còn câu chờ/lỗi)', 'badge bg-warning text-dark'],
        'failed' => ['Phân tích lỗi (cần Thử lại / Gán tay)', 'badge bg-danger'],
        default => [$status, 'badge bg-secondary'],
    };
    return '<span class="' . $cls . '">' . e($label) . '</span>';
}

function review_status_badge(string $status): string
{
    [$label, $cls] = match ($status) {
        'pending' => ['Chờ phân tích', 'badge bg-secondary'],
        'processing' => ['Đang xử lý...', 'badge bg-primary'],
        'done' => ['Đã gán nhãn AI', 'badge bg-success'],
        'unclassified' => ['Chưa phân loại (cần rà soát)', 'badge bg-warning text-dark'],
        'error' => ['Lỗi kết nối / AI', 'badge bg-danger'],
        'manual' => ['Gán nhãn thủ công', 'badge bg-info text-dark'],
        default => [$status, 'badge bg-secondary'],
    };
    return '<span class="' . $cls . '">' . e($label) . '</span>';
}

function sentiment_badge(string $sentiment): string
{
    [$label, $cls] = match ($sentiment) {
        'Positive' => ['Positive (Khen)', 'badge badge-pos'],
        'Negative' => ['Negative (Chê)', 'badge badge-neg'],
        'Neutral' => ['Neutral (Trung tính)', 'badge badge-neu'],
        default => [$sentiment, 'badge bg-secondary'],
    };
    return '<span class="' . $cls . '">' . e($label) . '</span>';
}
