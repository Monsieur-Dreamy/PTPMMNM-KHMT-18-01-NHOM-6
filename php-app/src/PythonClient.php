<?php

declare(strict_types=1);

namespace App;

/**
 * Client gọi dịch vụ AI Python FastAPI qua HTTP cURL JSON.
 * Tương thích hoàn toàn với PHP 8.5 (không gọi curl_close đã deprecated).
 */
final class PythonClient
{
    private string $baseUrl;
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
        $this->baseUrl = $baseUrl;
        $this->analyzeUrl = (string) ($serviceConfig['analyze_url'] ?? ($baseUrl . '/v1/analyze'));
        $this->healthUrl = (string) ($serviceConfig['health_url'] ?? ($baseUrl . '/health'));
        $this->timeout = max(1, (int) ($serviceConfig['timeout'] ?? 90));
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
            if (is_file('/mnt/c/Windows/System32/curl.exe')) {
                $winRaw = @shell_exec('/mnt/c/Windows/System32/curl.exe -s --max-time 5 ' . escapeshellarg($this->healthUrl));
                if (is_string($winRaw) && $winRaw !== '') {
                    $rawBody = $winRaw;
                    $errno = 0;
                    $httpCode = 200;
                }
            }
        }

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
        $sentimentModel = isset($decoded['sentiment_model']) ? (string) $decoded['sentiment_model'] : $model;
        $biEncoderModel = isset($decoded['bi_encoder_model']) ? (string) $decoded['bi_encoder_model'] : null;
        $biEncoderReady = isset($decoded['bi_encoder_ready']) ? (bool) $decoded['bi_encoder_ready'] : null;
        $device = isset($decoded['device']) ? (string) $decoded['device'] : null;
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
            'sentiment_model' => $sentimentModel,
            'bi_encoder_model' => $biEncoderModel,
            'bi_encoder_ready' => $biEncoderReady,
            'device' => $device,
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
            if ($errno === 7 && is_file('/mnt/c/Windows/System32/curl.exe') && is_dir('/mnt/c/Users/viole/AppData/Local/Temp')) {
                $tmpName = 'cfa_php_py_' . bin2hex(random_bytes(6)) . '.json';
                $wslTmp = '/mnt/c/Users/viole/AppData/Local/Temp/' . $tmpName;
                $winTmp = 'C:\\Users\\viole\\AppData\\Local\\Temp\\' . $tmpName;
                if (@file_put_contents($wslTmp, $jsonBody) !== false) {
                    $cmd = sprintf(
                        '/mnt/c/Windows/System32/curl.exe -s --max-time %d -H "Content-Type: application/json; charset=utf-8" -H "Accept: application/json" --data-binary %s %s',
                        $this->timeout,
                        escapeshellarg('@' . $winTmp),
                        escapeshellarg($this->analyzeUrl)
                    );
                    $winOut = @shell_exec($cmd);
                    @unlink($wslTmp);
                    if (is_string($winOut) && $winOut !== '') {
                        $rawBody = $winOut;
                        $errno = 0;
                        $httpCode = 200;
                    }
                }
            }
        }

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

    /**
     * Gọi POST /v1/gmaps/reanalyze để đổi bộ chủ đề động & phân tích lại bằng Dual-Model AI.
     *
     * @return array{ok: bool, http_code: int, error_message: string|null, data: array<string, mixed>|null}
     */
    public function reanalyzeGmapsPlace(string $productCode, int $topicSetId): array
    {
        $url = $this->baseUrl . '/v1/gmaps/reanalyze';
        $payload = [
            'product_code' => trim($productCode),
            'topic_set_id' => $topicSetId,
        ];
        $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonBody === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_message' => 'Không mã hóa được JSON yêu cầu phân tích lại.',
                'data' => null,
            ];
        }

        [$rawBody, $httpCode, $errno, $curlErr] = $this->requestJson('POST', $url, $jsonBody, max($this->timeout, 90));
        if ($rawBody === false || $errno !== 0) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_message' => sprintf(
                    'Không kết nối được dịch vụ AI Python (%s). Hãy đảm bảo FastAPI đang chạy trên cổng 8000. Chi tiết: %s',
                    $url,
                    $curlErr !== '' ? $curlErr : ('cURL #' . $errno)
                ),
                'data' => null,
            ];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) $rawBody, true);
        if ($httpCode !== 200 || !is_array($decoded)) {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error_message' => $this->extractDetailMessage($decoded, (string) $rawBody),
                'data' => is_array($decoded) ? $decoded : null,
            ];
        }

        return [
            'ok' => true,
            'http_code' => 200,
            'error_message' => null,
            'data' => $decoded,
        ];
    }

    /**
     * Gọi POST /v1/chat tới FastAPI (Ollama Qwen2.5 + RAG MySQL) để trả lời tự nhiên.
     *
     * @param array<int, array{role: string, content: string}> $history
     * @return array{ok: bool, http_code: int, error_message: string|null, data: array<string, mixed>|null}
     */
    public function chatWithLlm(string $message, string $productCode = '', array $history = []): array
    {
        $url = $this->baseUrl . '/v1/chat';
        $payload = [
            'message' => trim($message),
            'product_code' => trim($productCode),
            'history' => array_values($history),
        ];
        $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonBody === false) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_message' => 'Không mã hóa được JSON câu hỏi chat.',
                'data' => null,
            ];
        }

        [$rawBody, $httpCode, $errno, $curlErr] = $this->requestJson('POST', $url, $jsonBody, max($this->timeout, 90));
        if ($rawBody === false || $errno !== 0) {
            return [
                'ok' => false,
                'http_code' => 0,
                'error_message' => sprintf(
                    'Không kết nối được dịch vụ AI Python (%s): %s',
                    $url,
                    $curlErr !== '' ? $curlErr : ('cURL #' . $errno)
                ),
                'data' => null,
            ];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) $rawBody, true);
        if ($httpCode !== 200 || !is_array($decoded)) {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error_message' => $this->extractDetailMessage($decoded, (string) $rawBody),
                'data' => is_array($decoded) ? $decoded : null,
            ];
        }

        return [
            'ok' => true,
            'http_code' => 200,
            'error_message' => null,
            'data' => $decoded,
        ];
    }

    /**
     * Thực hiện HTTP JSON request (hỗ trợ dự phòng gọi curl.exe từ WSL2 sang Windows FastAPI).
     *
     * @return array{0: string|false, 1: int, 2: int, 3: string}
     */
    private function requestJson(string $method, string $url, ?string $jsonBody, int $timeoutSec): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return [false, 0, -1, 'Không khởi tạo được cURL'];
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $jsonBody ?? '';
            $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json; charset=utf-8';
        } else {
            $opts[CURLOPT_HTTPGET] = true;
        }
        curl_setopt_array($ch, $opts);

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ch = null;

        if (($rawBody === false || $errno !== 0) && is_file('/mnt/c/Windows/System32/curl.exe')) {
            if ($method === 'POST' && is_dir('/mnt/c/Users/viole/AppData/Local/Temp')) {
                $tmpName = 'cfa_gmaps_' . bin2hex(random_bytes(6)) . '.json';
                $wslTmp = '/mnt/c/Users/viole/AppData/Local/Temp/' . $tmpName;
                $winTmp = 'C:\\Users\\viole\\AppData\\Local\\Temp\\' . $tmpName;
                if (@file_put_contents($wslTmp, $jsonBody ?? '') !== false) {
                    $cmd = sprintf(
                        '/mnt/c/Windows/System32/curl.exe -s -w "\n%%{http_code}" --max-time %d -H "Content-Type: application/json; charset=utf-8" -H "Accept: application/json" --data-binary %s %s',
                        $timeoutSec,
                        escapeshellarg('@' . $winTmp),
                        escapeshellarg($url)
                    );
                    $winOut = @shell_exec($cmd);
                    @unlink($wslTmp);
                    if (is_string($winOut) && $winOut !== '') {
                        [$parsedBody, $parsedCode] = $this->splitCurlStatusOutput($winOut);
                        if ($parsedCode > 0) {
                            return [$parsedBody, $parsedCode, 0, ''];
                        }
                    }
                }
            } elseif ($method === 'GET') {
                $cmd = sprintf(
                    '/mnt/c/Windows/System32/curl.exe -s -w "\n%%{http_code}" --max-time %d -H "Accept: application/json" %s',
                    $timeoutSec,
                    escapeshellarg($url)
                );
                $winOut = @shell_exec($cmd);
                if (is_string($winOut) && $winOut !== '') {
                    [$parsedBody, $parsedCode] = $this->splitCurlStatusOutput($winOut);
                    if ($parsedCode > 0) {
                        return [$parsedBody, $parsedCode, 0, ''];
                    }
                }
            }
        }

        return [$rawBody, $httpCode, $errno, $curlErr];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function splitCurlStatusOutput(string $raw): array
    {
        $trimmed = rtrim($raw, "\r\n");
        $pos = strrpos($trimmed, "\n");
        if ($pos === false) {
            return [$trimmed, ctype_digit($trimmed) ? (int) $trimmed : 0];
        }
        $codeStr = trim(substr($trimmed, $pos + 1));
        $body = substr($trimmed, 0, $pos);
        return [$body, ctype_digit($codeStr) ? (int) $codeStr : 0];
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
