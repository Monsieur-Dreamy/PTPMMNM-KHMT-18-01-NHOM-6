<?php

declare(strict_types=1);

/**
 * Kịch bản Kiểm thử Tự động End-to-End (E2E) xuyên suốt:
 *   Web PHP (127.0.0.1:8080) <-> Dịch vụ AI Python FastAPI (127.0.0.1:8000) <-> MySQL 8.4 (feedback_db)
 *
 * Tự động bật uvicorn (PROVIDER=mock) và PHP built-in server nếu chưa chạy,
 * thực thi đủ 6 bước kiểm thử nghiệp vụ bắt buộc, và dọn sạch dữ liệu test trong khối finally.
 */

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/php-app/src/Database.php';
require_once $rootDir . '/php-app/src/PythonClient.php';
require_once $rootDir . '/php-app/src/Highlighter.php';
require_once $rootDir . '/php-app/src/ReportFilter.php';
require_once $rootDir . '/php-app/src/FeedbackRepository.php';

use App\Database;
use App\FeedbackRepository;
use App\Highlighter;
use App\PythonClient;
use App\ReportFilter;

function e2e_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "[PASS] " . $message . PHP_EOL;
}

/**
 * @return array{code: int, body: string}
 */
function http_get(string $url, int $timeoutSec = 5): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        return ['code' => 0, 'body' => ''];
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => $timeoutSec,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ch = null;

    return [
        'code' => $body === false ? 0 : $code,
        'body' => is_string($body) ? $body : '',
    ];
}

function wait_until_http_ok(string $url, int $maxWaitMs = 8000): bool
{
    $elapsed = 0;
    while ($elapsed < $maxWaitMs) {
        $res = http_get($url, 2);
        if ($res['code'] === 200) {
            return true;
        }
        usleep(200_000);
        $elapsed += 200;
    }
    return false;
}

/** @var resource|null $pyProc */
$pyProc = null;
/** @var resource|null $phpProc */
$phpProc = null;
$testBatchId = null;

$pdo = Database::getConnection();
$repo = new FeedbackRepository($pdo);

$initialBatchCount = (int) $pdo->query('SELECT COUNT(*) FROM batches')->fetchColumn();
$initialReviewCount = (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();

try {
    echo "==================================================================" . PHP_EOL;
    echo " BẮT ĐẦU KIỂM THỬ E2E XUYÊN SUỐT: PHP 8.5 -> PYTHON -> MYSQL 8.4 " . PHP_EOL;
    echo "==================================================================" . PHP_EOL;

    // 0. Đảm bảo dịch vụ Python FastAPI (127.0.0.1:8000) và PHP Server (127.0.0.1:8080) đang hoạt động
    $pyBaseUrl = 'http://127.0.0.1:8000';
    $phpBaseUrl = 'http://127.0.0.1:8080';

    $healthProbe = http_get($pyBaseUrl . '/health', 2);
    $needStartPython = ($healthProbe['code'] !== 200);
    if (!$needStartPython) {
        $probeJson = json_decode($healthProbe['body'], true);
        if (!is_array($probeJson) || empty($probeJson['ready'])) {
            // Nếu đang chạy ở chế độ chưa ready thì dùng cổng kiểm thử riêng 18000
            $pyBaseUrl = 'http://127.0.0.1:18000';
            $needStartPython = true;
        }
    }

    if ($needStartPython) {
        $pyPort = parse_url($pyBaseUrl, PHP_URL_PORT) ?: 8000;
        $venvUvicorn = $rootDir . '/python-service/.venv/bin/uvicorn';
        $uvicornCmd = is_executable($venvUvicorn) ? escapeshellarg($venvUvicorn) : 'uvicorn';
        $cmd = sprintf(
            'exec %s main:app --host 127.0.0.1 --port %d --log-level warning',
            $uvicornCmd,
            (int) $pyPort
        );
        $env = array_merge(getenv(), ['PROVIDER' => 'mock']);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', sys_get_temp_dir() . '/e2e_uvicorn.log', 'a'],
            2 => ['file', sys_get_temp_dir() . '/e2e_uvicorn.log', 'a'],
        ];
        $pyProc = proc_open($cmd, $descriptors, $pyPipes, $rootDir . '/python-service', $env);
        foreach ($pyPipes as $p) {
            fclose($p);
        }
        e2e_assert(
            is_resource($pyProc) && wait_until_http_ok($pyBaseUrl . '/health', 10000),
            'Khởi động thành công dịch vụ Python FastAPI tại ' . $pyBaseUrl
        );
    } else {
        echo "[INFO] Sử dụng dịch vụ Python đang chạy sẵn tại {$pyBaseUrl}" . PHP_EOL;
    }

    $phpProbe = http_get($phpBaseUrl . '/index.php', 2);
    if ($phpProbe['code'] !== 200) {
        $phpPort = 8080;
        $cmdPhp = sprintf(
            'exec %s -d error_reporting=E_ALL -d display_errors=1 -S 127.0.0.1:%d -t %s',
            escapeshellarg(PHP_BINARY),
            $phpPort,
            escapeshellarg($rootDir . '/php-app/public')
        );
        $descriptorsPhp = [
            0 => ['pipe', 'r'],
            1 => ['file', sys_get_temp_dir() . '/e2e_php_server.log', 'a'],
            2 => ['file', sys_get_temp_dir() . '/e2e_php_server.log', 'a'],
        ];
        $phpProc = proc_open($cmdPhp, $descriptorsPhp, $phpPipes, $rootDir);
        foreach ($phpPipes as $p) {
            fclose($p);
        }
        e2e_assert(
            is_resource($phpProc) && wait_until_http_ok($phpBaseUrl . '/index.php', 8000),
            'Khởi động thành công máy chủ Web PHP tại ' . $phpBaseUrl
        );
    } else {
        echo "[INFO] Sử dụng máy chủ Web PHP đang chạy sẵn tại {$phpBaseUrl}" . PHP_EOL;
    }

    $liveClient = new PythonClient([
        'base_url' => $pyBaseUrl,
        'analyze_url' => $pyBaseUrl . '/v1/analyze',
        'health_url' => $pyBaseUrl . '/health',
        'timeout' => 30,
        'connect_timeout' => 3,
    ]);

    // -------------------------------------------------------------------------
    // BƯỚC 1: Tạo đợt phân tích test & Nhập câu bắt buộc "Máy chạy nhanh nhưng pin yếu"
    // -------------------------------------------------------------------------
    $tsStmt = $pdo->prepare("SELECT id FROM topic_sets WHERE name = 'Điện thoại (UIT-ViSFD)' LIMIT 1");
    $tsStmt->execute();
    $phoneSetId = (int) $tsStmt->fetchColumn();
    e2e_assert($phoneSetId > 0, 'Tìm thấy bộ chủ đề chuẩn "Điện thoại (UIT-ViSFD)"');

    $testBatchId = $repo->createBatch(
        '__E2E_Automated_Test__',
        'Điện thoại',
        $phoneSetId,
        'Đợt kiểm thử tự động E2E (tự động xóa sau khi hoàn tất)'
    );
    e2e_assert($testBatchId > 0, 'Bước 1a: Tạo đợt phân tích E2E thành công (batch_id=' . $testBatchId . ')');

    $rawInput = Highlighter::parseManualLines(
        "E2E-DT01 | 2026-12-01 09:00:00 | Máy chạy nhanh nhưng pin yếu\n" .
        "E2E-DT01 | 2026-12-01 09:00:00 | Máy chạy nhanh nhưng pin yếu\n" .
        "E2E-DT02 | 2026-12-01 09:05:00 | Đã nhận hàng hôm qua\n" .
        "   \n"
    );
    $preview = $repo->buildImportPreview($testBatchId, $rawInput, 'manual');
    e2e_assert(
        $preview['valid_count'] === 2 && $preview['duplicate_count'] === 1 && $preview['missing_count'] === 1,
        'Bước 1b: Màn hình xem trước phân loại chuẩn (2 hợp lệ, 1 trùng lặp, 1 thiếu nội dung)'
    );

    $insertedCount = $repo->insertValidatedReviews($testBatchId, $preview['valid_rows']);
    e2e_assert($insertedCount === 2, 'Bước 1c: Lưu thành công 2 câu nhận xét hợp lệ vào MySQL');

    $batchReviews = $repo->listReviewsByBatch($testBatchId);
    $mandatoryReviewId = (int) $batchReviews[0]['id'];
    $unclassReviewId = (int) $batchReviews[1]['id'];

    // -------------------------------------------------------------------------
    // BƯỚC 2: Gọi luồng phân tích PHP -> Python -> MySQL
    // -------------------------------------------------------------------------
    $runRes = $repo->runBatchAnalysis($testBatchId, 'all_pending', $liveClient, 5);
    e2e_assert(
        $runRes['ok'] === true && $runRes['ok_count'] === 1 && $runRes['unclassified_count'] === 1,
        'Bước 2a: Phân tích AI thành công (1 câu có nhãn, 1 câu tách riêng unclassified)'
    );

    $detail1 = $repo->getReviewDetail($mandatoryReviewId);
    e2e_assert(is_array($detail1) && count($detail1['labels']) === 2, 'Bước 2b: Câu "Máy chạy nhanh nhưng pin yếu" sinh đúng 2 nhãn độc lập');

    $labelSummary = [];
    $perfTopicId = 0;
    $pinTopicId = 0;
    foreach ($detail1['labels'] as $lb) {
        $tName = (string) $lb['topic_name'];
        $sent = (string) $lb['sentiment'];
        $ev = (string) $lb['evidence'];
        e2e_assert($sent !== 'Neutral', 'Bước 2c: Không gộp khen + chê thành Neutral (nhãn: ' . $tName . '/' . $sent . ')');
        $labelSummary[$tName . ':' . $sent] = [
            'ev' => $ev,
            'start' => (int) $lb['evidence_start'],
            'end' => (int) $lb['evidence_end'],
        ];
        if ($tName === 'Hiệu năng') {
            $perfTopicId = (int) $lb['topic_id'];
        }
        if ($tName === 'Pin') {
            $pinTopicId = (int) $lb['topic_id'];
        }
    }

    e2e_assert(
        isset($labelSummary['Hiệu năng:Positive'])
        && $labelSummary['Hiệu năng:Positive']['ev'] === 'Máy chạy nhanh'
        && $labelSummary['Hiệu năng:Positive']['start'] === 0
        && $labelSummary['Hiệu năng:Positive']['end'] === 14,
        'Bước 2d: Tạo đúng 1 Khen Hiệu năng với evidence="Máy chạy nhanh" [0:14]'
    );
    e2e_assert(
        isset($labelSummary['Pin:Negative'])
        && $labelSummary['Pin:Negative']['ev'] === 'pin yếu'
        && $labelSummary['Pin:Negative']['start'] === 21
        && $labelSummary['Pin:Negative']['end'] === 28,
        'Bước 2e: Tạo đúng 1 Chê Pin với evidence="pin yếu" [21:28]'
    );

    // -------------------------------------------------------------------------
    // BƯỚC 3: Xác nhận nhãn & Kiểm tra Báo cáo tổng hợp + Truy nguồn + Xuất CSV
    // -------------------------------------------------------------------------
    $confirmed = $repo->confirmAllForBatch($testBatchId, 'e2e_bot');
    e2e_assert($confirmed === 2, 'Bước 3a: Xác nhận 2 nhãn để đưa vào báo cáo tổng hợp');

    $drillPerf = $repo->getReportDrilldownReviews(new ReportFilter($testBatchId, null, $perfTopicId, 'Positive'));
    $drillPin = $repo->getReportDrilldownReviews(new ReportFilter($testBatchId, null, $pinTopicId, 'Negative'));
    e2e_assert(
        count($drillPerf) === 1 && (int) $drillPerf[0]['id'] === $mandatoryReviewId,
        'Bước 3b: Truy nguồn ô "Khen Hiệu năng" mở ra đúng câu gốc #' . $mandatoryReviewId
    );
    e2e_assert(
        count($drillPin) === 1 && (int) $drillPin[0]['id'] === $mandatoryReviewId,
        'Bước 3c: Truy nguồn ô "Chê Pin" mở ra đúng câu gốc #' . $mandatoryReviewId
    );

    $reportHttp = http_get(sprintf(
        '%s/report.php?batch_id=%d&topic_id=%d&sentiment=Negative',
        $phpBaseUrl,
        $testBatchId,
        $pinTopicId
    ));
    e2e_assert(
        $reportHttp['code'] === 200
        && str_contains($reportHttp['body'], 'mark class="ev-mark ev-negative"')
        && str_contains($reportHttp['body'], 'pin yếu'),
        'Bước 3d: Trang report.php trả HTTP 200 và tô đậm <mark> "pin yếu" trên câu gốc truy nguồn'
    );

    $csvHttp = http_get(sprintf('%s/export.php?batch_id=%d', $phpBaseUrl, $testBatchId));
    e2e_assert(
        $csvHttp['code'] === 200
        && str_starts_with($csvHttp['body'], "\xEF\xBB\xBF")
        && str_contains($csvHttp['body'], 'Máy chạy nhanh nhưng pin yếu'),
        'Bước 3e: Trang export.php xuất CSV chuẩn UTF-8 BOM chứa đúng dữ liệu bộ lọc'
    );

    // -------------------------------------------------------------------------
    // BƯỚC 4: Sửa/thêm nhãn thủ công & Kiểm tra đồng bộ 100% với embed.php
    // -------------------------------------------------------------------------
    $embedBeforeResp = http_get(sprintf('%s/embed.php?batch_id=%d&format=json', $phpBaseUrl, $testBatchId));
    $embedBefore = json_decode($embedBeforeResp['body'], true);
    e2e_assert(is_array($embedBefore), 'Bước 4a: Lấy JSON ban đầu từ embed.php thành công');

    // Giả lập gán thêm 1 nhãn Khen Pin thủ công cho câu thứ 2 -> Pin Positive tăng lên 1 trên cả Report & Embed
    $addedLabelId = $repo->saveManualLabel(
        $unclassReviewId,
        $pinTopicId,
        'Positive',
        'nhận hàng',
        true,
        'e2e_reviewer',
        'Gán thủ công kiểm tra đồng bộ biểu đồ nhúng'
    );
    e2e_assert($addedLabelId > 0, 'Bước 4b: Thêm/xác nhận nhãn thủ công cho câu #' . $unclassReviewId . ' và lưu log');

    $summaryAfterEdit = $repo->getReportSummary(new ReportFilter($testBatchId));
    $embedAfterResp = http_get(sprintf('%s/embed.php?batch_id=%d&format=json', $phpBaseUrl, $testBatchId));
    $embedAfter = json_decode($embedAfterResp['body'], true);
    $embedHtmlResp = http_get(sprintf('%s/embed.php?batch_id=%d', $phpBaseUrl, $testBatchId));

    $reportPinPos = -1;
    $reportPinNeg = -1;
    foreach ($summaryAfterEdit['matrix_rows'] as $mr) {
        if ((int) $mr['topic_id'] === $pinTopicId) {
            $reportPinPos = (int) $mr['Positive'];
            $reportPinNeg = (int) $mr['Negative'];
        }
    }

    $embedPinPos = -2;
    $embedPinNeg = -2;
    foreach (($embedAfter['topics'] ?? []) as $et) {
        if ((int) $et['topic_id'] === $pinTopicId) {
            $embedPinPos = (int) $et['Positive'];
            $embedPinNeg = (int) $et['Negative'];
        }
    }

    e2e_assert(
        $reportPinPos === 1 && $embedPinPos === 1 && $reportPinNeg === 1 && $embedPinNeg === 1,
        'Bước 4c: Số đếm trên Bảng tổng hợp và JSON của embed.php tự động đồng bộ khớp 100% (Pin Pos=1, Neg=1)'
    );
    e2e_assert(
        $embedHtmlResp['code'] === 200
        && str_contains($embedHtmlResp['body'], 'absaChartCanvas')
        && str_contains($embedHtmlResp['body'], 'nhận hàng'),
        'Bước 4d: HTML trang nhúng embed.php cập nhật ngay danh sách câu gốc mới sau khi sửa nhãn'
    );

    // -------------------------------------------------------------------------
    // BƯỚC 5: Kịch bản lỗi khi Python không phản hồi & Thử lại (Retry) chống trùng
    // -------------------------------------------------------------------------
    $deadClient = new PythonClient([
        'base_url' => 'http://127.0.0.1:18999',
        'analyze_url' => 'http://127.0.0.1:18999/v1/analyze',
        'health_url' => 'http://127.0.0.1:18999/health',
        'timeout' => 2,
        'connect_timeout' => 1,
    ]);

    $failRun = $repo->runBatchAnalysis($testBatchId, 'all_pending', $deadClient, 5, [$mandatoryReviewId]);
    e2e_assert(
        $failRun['ran'] === true
        && $failRun['ok'] === false
        && $failRun['error_count'] === 1
        && str_contains((string) $failRun['error_message'], 'Không kết nối được dịch vụ AI Python'),
        'Bước 5a: Khi Python không phản hồi, PHP không crash và trả thông báo lỗi tiếng Việt rõ ràng'
    );

    // Khôi phục kết nối Python thật và bấm Thử lại 2 lần liên tiếp
    $retry1 = $repo->runBatchAnalysis($testBatchId, 'retry_errors', $liveClient, 5);
    $retry2 = $repo->runBatchAnalysis($testBatchId, 'reanalyze', $liveClient, 5, [$mandatoryReviewId]);
    e2e_assert($retry1['ok'] === true && $retry2['ok'] === true, 'Bước 5b: Bấm Thử lại thành công sau khi Python hoạt động trở lại');

    $afterRetryDetail = $repo->getReviewDetail($mandatoryReviewId);
    e2e_assert(
        is_array($afterRetryDetail) && count($afterRetryDetail['labels']) === 2,
        'Bước 5c: Không sinh bản ghi trùng sau nhiều lần Thử lại (vẫn giữ đúng 2 nhãn trên câu bắt buộc)'
    );
} catch (Throwable $e2eErr) {
    fwrite(STDERR, '[FAIL] ' . $e2eErr->getMessage() . PHP_EOL);
    $exitFailure = true;
} finally {
    // -------------------------------------------------------------------------
    // BƯỚC 6: Dọn dẹp sạch dữ liệu test để bảo toàn nguyên trạng DB demo
    // -------------------------------------------------------------------------
    if ($testBatchId !== null && $testBatchId > 0) {
        $del = $pdo->prepare('DELETE FROM batches WHERE id = :id');
        $del->execute([':id' => $testBatchId]);
    }

    if (is_resource($phpProc)) {
        proc_terminate($phpProc);
        proc_close($phpProc);
    }
    if (is_resource($pyProc)) {
        proc_terminate($pyProc);
        proc_close($pyProc);
    }
}

if (!empty($exitFailure)) {
    exit(1);
}

$finalBatchCount = (int) $pdo->query('SELECT COUNT(*) FROM batches')->fetchColumn();
$finalReviewCount = (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
e2e_assert(
    $finalBatchCount === $initialBatchCount && $finalReviewCount === $initialReviewCount,
    sprintf(
        'Bước 6: Đã dọn sạch dữ liệu kiểm thử, DB demo giữ nguyên trạng (%d đợt, %d câu nhận xét)',
        $finalBatchCount,
        $finalReviewCount
    )
);

echo "==================================================================" . PHP_EOL;
echo " HOÀN TẤT: TẤT CẢ CÁC BƯỚC KIỂM THỬ E2E ĐỀU ĐẠT 100%!            " . PHP_EOL;
echo "==================================================================" . PHP_EOL;
