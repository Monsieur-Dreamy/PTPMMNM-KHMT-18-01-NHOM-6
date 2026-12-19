<?php

declare(strict_types=1);

/**
 * Cấu hình mẫu cho ứng dụng Web PHP (Customer Feedback Analyzer).
 * Sao chép thành config.php hoặc cấu hình qua file .env ở gốc dự án.
 */

$envFile = dirname(__DIR__) . '/.env';
$envVars = [];
if (is_file($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            $val = trim($val, "\"'");
            if ($key !== '') {
                $envVars[$key] = $val;
            }
        }
    }
}

$readEnv = static function (string $key, string $default) use ($envVars): string {
    $sys = getenv($key);
    if ($sys !== false && trim((string) $sys) !== '') {
        return trim((string) $sys);
    }
    if (isset($envVars[$key]) && $envVars[$key] !== '') {
        return $envVars[$key];
    }
    return $default;
};

$baseUrl = rtrim($readEnv('ANALYZER_URL', 'http://127.0.0.1:8000'), '/');

return [
    'app_name' => 'Hệ thống Phân tích Phản hồi Khách hàng (ABSA)',
    'db' => [
        'host' => $readEnv('DB_HOST', '127.0.0.1'),
        'port' => (int) $readEnv('DB_PORT', '3306'),
        'name' => $readEnv('DB_NAME', 'feedback_db'),
        'user' => $readEnv('DB_USER', 'feedback_user'),
        'pass' => $readEnv('DB_PASS', '123456'),
        'charset' => 'utf8mb4',
    ],
    'python_service' => [
        'base_url' => $baseUrl,
        'analyze_url' => $baseUrl . '/v1/analyze',
        'health_url' => $baseUrl . '/health',
        'timeout' => (int) $readEnv('PHP_PYTHON_TIMEOUT', '30'),
        'connect_timeout' => (int) $readEnv('ANALYZER_CONNECT_TIMEOUT', '3'),
        'chunk_size' => max(1, min(20, (int) $readEnv('ANALYZER_CHUNK_SIZE', '5'))),
    ],
];
