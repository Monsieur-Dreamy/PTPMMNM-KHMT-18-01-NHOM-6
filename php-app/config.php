<?php

declare(strict_types=1);

/**
 * Cấu hình thực thi chính thức cho Web PHP 8.5.
 * Tự động đọc biến môi trường từ ../.env (nếu có) và áp giá trị mặc định chuẩn của dự án:
 * - MySQL: 127.0.0.1:3306, DB feedback_db, user feedback_user, pass 123456
 * - Python API: http://127.0.0.1:8000/v1/analyze, timeout 30s
 */

return require __DIR__ . '/config.example.php';
