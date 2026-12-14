<?php

declare(strict_types=1);

namespace App;

/**
 * Client gọi dịch vụ AI Python FastAPI qua HTTP cURL JSON.
 * Tương thích hoàn toàn với PHP 8.5 (không gọi curl_close đã deprecated).
 */
final class PythonClient
{
    private string $analyzeUrl;
    private string $healthUrl;
    private int $timeout;
    private int $connectTimeout;

    /**
     * @param array<string, mixed>|null $serviceConfig
     */
    public function __construct(?array $serviceConfig = null)
    {
        if ($serviceConfig === null) {
            $appCfg = Database::getAppConfig();
            /** @var array<string, mixed> $serviceConfig */
            $serviceConfig = $appCfg['python_service'] ?? [];
        }

        $baseUrl = rtrim((string) ($serviceConfig['base_url'] ?? 'http://127.0.0.1:8000'), '/');
        $this->analyzeUrl = (string) ($serviceConfig['analyze_url'] ?? ($baseUrl . '/v1/analyze'));
        $this->healthUrl = (string) ($serviceConfig['health_url'] ?? ($baseUrl . '/health'));
        $this->timeout = max(1, (int) ($serviceConfig['timeout'] ?? 30));
        $this->connectTimeout = max(1, (int) ($serviceConfig['connect_timeout'] ?? 3));
    }

    public function getAnalyzeUrl(): string
    {
        return $this->analyzeUrl;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Kiểm tra trạng thái sẵn sàng của dịch vụ Python GET /health.
     *
     * @return array{
     *   reachable: bool,
     *   ready: bool,
     *   provider: string|null,
     *   model: string|null,
     *   message: string
     * }
     */
    public function checkHealth(): array
    {
        $ch = curl_init($this->healthUrl);
        if ($ch === false) {
            return [
                'reachable' => false,
                'ready' => false,
                'provider' => null,
                'model' => null,
                'message' => 'Không khởi tạo được cURL trong PHP.',
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ch = null;

        if ($rawBody === false || $errno !== 0) {
            return [
                'reachable' => false,
                'ready' => false,
                'provider' => null,
                'model' => null,
                'message' => sprintf(
                    'Dịch vụ AI Python đang tắt hoặc không kết nối được (%s — %s).',
                    $this->healthUrl,
                    $curlErr !== '' ? $curlErr : ('cURL #' . $errno)
                ),
            ];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) $rawBody, true);
        if ($httpCode !== 200 || !is_array($decoded)) {
            return [
                'reachable' => true,
                'ready' => false,
                'provider' => null,
                'model' => null,
                'message' => 'Dịch vụ AI Python phản hồi không hợp lệ tại /health (HTTP ' . $httpCode . ').',
            ];
        }

        $ready = !empty($decoded['ready']);
        $provider = isset($decoded['provider']) ? (string) $decoded['provider'] : null;
        $model = isset($decoded['model']) ? (string) $decoded['model'] : null;
        $errText = isset($decoded['error']) && $decoded['error'] !== null ? (string) $decoded['error'] : '';

        if ($ready) {
            $msg = sprintf('Sẵn sàng (provider: %s, model: %s)', $provider ?? '?', $model ?? '?');
        } else {
            $msg = sprintf(
                'Dịch vụ AI đang bật nhưng chưa sẵn sàng (%s): %s',
                $provider ?? '?',
                $errText !== '' ? $errText : 'Mô hình đang nạp'
            );
        }

        return [
            'reachable' => true,
            'ready' => $ready,
            'provider' => $provider,
            'model' => $model,
            'message' => $msg,
        ];
    }

    /**
     * Gửi lô câu nhận xét sang POST /v1/analyze.
     *
     * @param array<int, array{name: string, description: string}> $topics
     * @param array<int, array{id: int, text: string}> $reviews
     * @return array{
     *   ok: bool,
     *   http_code: int,
     *   error_type: string|null,
     *   error_message: string|null,
     *   data: array<string, mixed>|null
     * }
     */
    public function analyze(string $domain, array $topics, array $reviews, string $requestId = ''): array
    {
        $payload = [
            'domain' => $domain,
            'topics' => array_values($topics),
            'reviews' => array_values($reviews),
        ];

        $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonBody === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_type' => 'encode_error',
                'error_message' => 'Không thể mã hóa JSON UTF-8 để gửi sang dịch vụ AI.',
                'data' => null,
            ];
        }

        $ch = curl_init($this->analyzeUrl);
        if ($ch === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_type' => 'curl_init',
                'error_message' => 'Không khởi tạo được cURL để gọi dịch vụ AI.',
                'data' => null,
            ];
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
        ];
        if ($requestId !== '') {
            $headers[] = 'X-Request-Id: ' . $requestId;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonBody,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ch = null;

        if ($rawBody === false || $errno !== 0) {
            if ($errno === CURLE_OPERATION_TIMEDOUT || $errno === 28) {
                return [
                    'ok' => false,
                    'http_code' => 0,
                    'error_type' => 'timeout',
                    'error_message' => sprintf(
                        'Quá thời gian chờ dịch vụ AI Python phản hồi (%ds). Dữ liệu đã lưu vẫn an toàn — bạn có thể bấm Thử lại hoặc Gán nhãn thủ công.',
                        $this->timeout
                    ),
                    'data' => null,
                ];
            }

            return [
                'ok' => false,
                'http_code' => 0,
                'error_type' => 'connection',
                'error_message' => sprintf(
                    'Không kết nối được dịch vụ AI Python (%s). Hãy kiểm tra dịch vụ uvicorn đang chạy hoặc chuyển sang Gán nhãn thủ công. Chi tiết: %s',
                    $this->analyzeUrl,
                    $curlErr !== '' ? $curlErr : ('cURL #' . $errno)
                ),
                'data' => null,
            ];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) $rawBody, true);

        if ($httpCode !== 200) {
            $detailMsg = $this->extractDetailMessage($decoded, (string) $rawBody);

            if ($httpCode === 429 || str_contains($detailMsg, '429') || stripos($detailMsg, 'quota') !== false) {
                return [
                    'ok' => false,
                    'http_code' => $httpCode,
                    'error_type' => 'rate_limit',
                    'error_message' => 'Dịch vụ AI đang bị giới hạn tần suất (HTTP 429 — vượt hạn mức gọi API). Vui lòng đợi ít giây rồi bấm Thử lại.',
                    'data' => null,
                ];
            }

            if ($httpCode === 504) {
                return [
                    'ok' => false,
                    'http_code' => 504,
                    'error_type' => 'timeout',
                    'error_message' => 'Dịch vụ AI quá thời gian chờ phản hồi từ mô hình (HTTP 504): ' . $detailMsg,
                    'data' => null,
                ];
            }

            if ($httpCode === 503) {
                return [
                    'ok' => false,
                    'http_code' => 503,
                    'error_type' => 'unavailable',
                    'error_message' => 'Dịch vụ AI hiện chưa sẵn sàng (HTTP 503): ' . $detailMsg,
                    'data' => null,
                ];
            }

            if ($httpCode === 422) {
                return [
                    'ok' => false,
                    'http_code' => 422,
                    'error_type' => 'validation',
                    'error_message' => 'Dữ liệu gửi sang dịch vụ AI không hợp lệ (HTTP 422): ' . $detailMsg,
                    'data' => null,
                ];
            }

            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error_type' => 'http_error',
                'error_message' => sprintf('Dịch vụ AI trả mã lỗi HTTP %d: %s', $httpCode, $detailMsg),
                'data' => null,
            ];
        }

        if (!is_array($decoded) || !isset($decoded['results']) || !is_array($decoded['results'])) {
            return [
                'ok' => false,
                'http_code' => 200,
                'error_type' => 'malformed_json',
                'error_message' => 'Dịch vụ AI trả phản hồi không đúng cấu trúc JSON hợp đồng (thiếu trường results).',
                'data' => null,
            ];
        }

        return [
            'ok' => true,
            'http_code' => 200,
            'error_type' => null,
            'error_message' => null,
            'data' => $decoded,
        ];
    }

    private function extractDetailMessage(mixed $decoded, string $fallbackRaw): string
    {
        if (is_array($decoded) && isset($decoded['detail'])) {
            $detail = $decoded['detail'];
            if (is_array($detail) && isset($detail['message'])) {
                return (string) $detail['message'];
            }
            if (is_string($detail)) {
                return $detail;
            }
            $encoded = json_encode($detail, JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                return $encoded;
            }
        }
        $trimmed = trim($fallbackRaw);
        return $trimmed !== '' ? mb_substr($trimmed, 0, 250, 'UTF-8') : 'Không có thông tin chi tiết.';
    }
}
