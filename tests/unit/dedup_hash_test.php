<?php

declare(strict_types=1);

/**
 * Kiểm thử chống trùng: Highlighter::computeDedupHash phải cho cùng mã băm khi chỉ khác
 * khoảng trắng/hoa-thường, và khác mã băm khi khác sản phẩm hoặc khác nội dung.
 * Chạy: php tests/unit/dedup_hash_test.php
 */

require_once dirname(__DIR__, 2) . '/php-app/src/Highlighter.php';

use App\Highlighter;

$fail = 0;
$check = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? 'PASS' : 'FAIL') . '  ' . $name . PHP_EOL;
    if (!$ok) {
        $fail++;
    }
};

$base = Highlighter::computeDedupHash('SP1', 'Pin trâu, màn hình đẹp');
$check('64 ký tự hex SHA-256', preg_match('/^[0-9a-f]{64}$/', $base) === 1);
$check('khác hoa/thường -> cùng hash', $base === Highlighter::computeDedupHash('SP1', 'PIN TRÂU, MÀN HÌNH ĐẸP'));
$check('thừa khoảng trắng/xuống dòng -> cùng hash', $base === Highlighter::computeDedupHash(' SP1 ', "  Pin   trâu,\n màn hình\tđẹp "));
$check('khác sản phẩm -> khác hash', $base !== Highlighter::computeDedupHash('SP2', 'Pin trâu, màn hình đẹp'));
$check('khác nội dung -> khác hash', $base !== Highlighter::computeDedupHash('SP1', 'Pin yếu, màn hình đẹp'));

exit($fail === 0 ? 0 : 1);
