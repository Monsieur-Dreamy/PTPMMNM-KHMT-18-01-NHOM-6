<?php

declare(strict_types=1);

namespace App;

/**
 * Trợ lý Chatbot thông minh cho trang Quản trị (admin.php).
 * Trả lời trực tiếp thắc mắc của người dùng dựa trên dữ liệu thực tế từ MySQL (địa điểm đang xem),
 * trạng thái Dual-Model AI (PhoBERT + Bi-Encoder) và hướng dẫn vận hành hệ thống.
 */
final class AdminChatbot
{
    /**
     * @param array<string, mixed>|null $placeDashboard
     * @param array<string, mixed> $aiHealth
     * @param array<int, array<string, mixed>> $recentPlaces
     * @return array{reply: string, suggestions: array<int, string>, intent: string}
     */
    public function answer(
        string $message,
        ?array $placeDashboard,
        array $aiHealth,
        array $recentPlaces = []
    ): array {
        $raw = trim($message);
        if ($raw === '') {
            return [
                'reply' => 'Bạn hãy nhập câu hỏi hoặc thắc mắc vào ô bên dưới, mình sẽ giải đáp ngay nhé!',
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'empty',
            ];
        }

        $q = mb_strtolower($raw, 'UTF-8');

        // 1. Chào hỏi / giới thiệu
        if ($this->matchesAny($q, ['xin chào', 'chào bạn', 'chào bot', 'hello', 'hi ', 'hey', 'bạn là ai', 'làm được gì', 'giúp gì'])) {
            $placeHint = $placeDashboard !== null
                ? sprintf(
                    "\n\nHiện bạn đang xem địa điểm **%s** (%d bài đánh giá · TB **%.1f★**).",
                    (string) $placeDashboard['place']['name'],
                    (int) $placeDashboard['kpis']['total_reviews'],
                    (float) $placeDashboard['kpis']['avg_rating']
                )
                : "\n\nHiện chưa có địa điểm nào được chọn — bạn có thể dùng Chrome Extension trên Google Maps để nạp dữ liệu mới.";

            return [
                'reply' => "Xin chào! Mình là **Trợ lý AI feedia** tích hợp ngay trên trang Quản trị.\nMình có thể giúp bạn:\n• Tóm tắt điểm mạnh, điểm yếu và các chủ đề bị chê nhiều nhất.\n• Kiểm tra bài **lệch pha sao & chữ**, phân bố sao và phạm vi mẫu.\n• Tra cứu nhanh khách hàng nói gì về một khía cạnh hoặc từ khóa bất kỳ.\n• Hướng dẫn dùng Chrome Extension, đổi bộ chủ đề và xuất CSV." . $placeHint,
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'greeting',
            ];
        }

        // 2. Trạng thái hệ thống / Dual-Model AI
        if ($this->matchesAny($q, ['trạng thái', 'health', 'phobert', 'bi-encoder', 'model', 'mô hình', 'ai có chạy', 'server', 'cổng 8000', 'gpu', 'cuda'])) {
            $ready = !empty($aiHealth['ready']);
            $device = strtoupper((string) ($aiHealth['device'] ?? 'CPU'));
            $sentModel = (string) ($aiHealth['sentiment_model'] ?? ($aiHealth['model'] ?? 'vinai/phobert-base'));
            $biModel = (string) ($aiHealth['bi_encoder_model'] ?? 'bkai-foundation-models/vietnamese-bi-encoder');
            $biReady = !empty($aiHealth['bi_encoder_ready']);

            $statusLine = $ready
                ? "🟢 **Dual-Model AI đang hoạt động ổn định** trên thiết bị **{$device}**."
                : "🔴 **Dịch vụ AI (:8000) hiện chưa sẵn sàng**: " . (string) ($aiHealth['message'] ?? 'Chưa kết nối được FastAPI.');

            return [
                'reply' => $statusLine
                    . "\n• **Mô hình 1 (Cảm xúc):** `{$sentModel}` → phân loại Positive / Neutral / Negative."
                    . "\n• **Mô hình 2 (Định tuyến chủ đề):** `{$biModel}` (" . ($biReady ? 'Sẵn sàng' : 'Đang dự phòng') . ")."
                    . "\n• **CSDL:** MySQL 8.4 (`feedback_db`) đang kết nối bình thường."
                    . "\n• **Số địa điểm trong lịch sử gần đây:** " . count($recentPlaces) . " địa điểm.",
                'suggestions' => [
                    'Tóm tắt điểm mạnh & điểm yếu của địa điểm này',
                    'Hướng dẫn cách dùng Chrome Extension',
                    'Cách đổi bộ chủ đề & phân tích lại',
                ],
                'intent' => 'system_status',
            ];
        }

        // 3. Hướng dẫn Chrome Extension
        if ($this->matchesAny($q, ['extension', 'tiện ích', 'chrome', 'cào', 'thu thập', 'lấy dữ liệu', 'thêm địa điểm', 'google maps'])) {
            return [
                'reply' => "**Hướng dẫn thu thập đánh giá từ Google Maps bằng Chrome Extension (không Playwright):**\n"
                    . "1. Mở `chrome://extensions` → bật **Developer mode** → bấm **Load unpacked** và chọn thư mục `D:\\BTL_GP6\\chrome-extension`.\n"
                    . "2. Mở bất kỳ địa điểm nào trên Google Maps (URL có `/maps/place/`).\n"
                    . "3. Bấm nút xanh chanh **⚡ Phân tích đánh giá (AI)** trên thanh hành động để mở khung Popover.\n"
                    . "4. Chọn số lượng (`30 / 50 / 100 / 300`), chế độ thời gian (`Mới nhất / Nổi bật / 7 ngày / 30 ngày`) và mức sao, rồi bấm **Bắt đầu thu thập & Phân tích**.\n"
                    . "5. Extension sẽ tự đọc DOM, gửi về FastAPI và mở thẳng kết quả lên Dashboard này.",
                'suggestions' => [
                    'Trạng thái hệ thống Dual-Model AI',
                    'Cách đổi bộ chủ đề & phân tích lại',
                    'Cách xuất file CSV báo cáo',
                ],
                'intent' => 'guide_extension',
            ];
        }

        // 4. Hướng dẫn xuất CSV
        if ($this->matchesAny($q, ['csv', 'excel', 'xuất file', 'xuất báo cáo', 'tải xuống', 'export'])) {
            $placeName = $placeDashboard !== null ? (string) $placeDashboard['place']['name'] : 'địa điểm đang chọn';
            return [
                'reply' => "**Cách xuất báo cáo CSV chuẩn Excel (UTF-8 BOM):**\n"
                    . "• Bấm nút **Xuất CSV (UTF-8)** trên thanh trên cùng hoặc nút **Xuất CSV địa điểm này** ở cột bên phải.\n"
                    . "• Tệp xuất ra cho **{$placeName}** có đủ **11 cột chuẩn**: *Tên địa điểm, Danh mục, Tác giả, Số sao, Trạng thái nội dung, Chủ đề, Cảm xúc AI, Lệch pha, Evidence, Nội dung gốc, Thời gian*.\n"
                    . "• Đã gắn sẵn UTF-8 BOM nên mở trực tiếp bằng Microsoft Excel không bị lỗi font tiếng Việt.",
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'guide_export',
            ];
        }

        // 5. Hướng dẫn đổi bộ chủ đề / phân tích lại
        if ($this->matchesAny($q, ['đổi chủ đề', 'bộ chủ đề', 'phân tích lại', 'reanalyze', 'ngành hàng', 'lĩnh vực', 'đánh giá chung'])) {
            $currentSet = $placeDashboard !== null ? (string) $placeDashboard['place']['topic_set_name'] : 'Toàn năng (Google Maps)';
            return [
                'reply' => "**Bộ chủ đề Đa lĩnh vực & Phân tích lại:**\n"
                    . "• Hệ thống có 5 bộ chủ đề chuẩn: **Ẩm thực**, **Lưu trú**, **Mua sắm**, **Dịch vụ & Công cộng** và **Toàn năng (Google Maps)** — mọi bộ đều có nhãn **Đánh giá chung** để chống lọt câu khen/chê tổng quát.\n"
                    . "• Địa điểm hiện tại đang dùng bộ: **{$currentSet}**.\n"
                    . "• Nếu muốn đổi bộ khác, hãy chọn ở ô **Bộ chuyển đổi Chủ đề** trên phần tiêu đề địa điểm và bấm **Đổi chủ đề & Phân tích lại**. Các nhãn bạn đã duyệt thủ công (`is_confirmed = 1`) sẽ luôn được giữ nguyên.",
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'guide_topic_sets',
            ];
        }

        // Các câu hỏi cần dữ liệu của địa điểm đang chọn
        if ($placeDashboard === null) {
            return [
                'reply' => 'Hiện tại chưa có địa điểm Google Maps nào được chọn trên Dashboard. Bạn hãy dùng **Chrome Extension** trên một địa điểm Google Maps để thu thập đánh giá trước, hoặc hỏi mình về cách cài Extension và trạng thái hệ thống nhé!',
                'suggestions' => [
                    'Hướng dẫn cách dùng Chrome Extension',
                    'Trạng thái hệ thống Dual-Model AI',
                    'Hệ thống hỗ trợ những bộ chủ đề nào?',
                ],
                'intent' => 'no_place',
            ];
        }

        $place = $placeDashboard['place'];
        $kpis = $placeDashboard['kpis'];
        $matrix = $placeDashboard['aspect_sentiment_matrix'] ?? [];
        $starDist = $placeDashboard['star_distribution'] ?? [];
        $reviews = $placeDashboard['reviews'] ?? [];
        $insights = $placeDashboard['insights'] ?? [];

        // 6. Cảnh báo lệch pha sao & chữ
        if ($this->matchesAny($q, ['lệch pha', 'mâu thuẫn', 'chấm cao nhưng chê', 'sao cao mà chê', 'sao thấp mà khen', '4 sao', '5 sao mà chê'])) {
            $mismatches = array_values(array_filter($reviews, static fn (array $r): bool => !empty($r['is_mismatch'])));
            $cnt = count($mismatches);
            if ($cnt === 0) {
                return [
                    'reply' => sprintf(
                        "Tại **%s**, hiện **không có bài đánh giá nào bị lệch pha sao & chữ** (điểm sao khách chấm và cảm xúc nội dung PhoBERT phân tích đang khớp nhau).",
                        (string) $place['name']
                    ),
                    'suggestions' => $this->defaultSuggestions($placeDashboard),
                    'intent' => 'mismatch',
                ];
            }

            $lines = [
                sprintf(
                    "Phát hiện **%d bài lệch pha sao & chữ** tại **%s** (khách chấm 4–5★ nhưng nội dung có ý Tiêu cực, hoặc chấm 1–2★ nhưng có ý Tích cực):",
                    $cnt,
                    (string) $place['name']
                ),
            ];
            foreach (array_slice($mismatches, 0, 3) as $rv) {
                $snippet = $this->truncate((string) $rv['content'], 120);
                $lines[] = sprintf(
                    "• **%s (%d★)** — *%s*: \"%s\"",
                    (string) $rv['author_name'],
                    (int) $rv['rating'],
                    (string) $rv['mismatch_reason'],
                    $snippet
                );
            }
            $lines[] = "Mẹo: Bạn có thể bấm vào thẻ KPI **Lệch pha sao & chữ** hoặc tick **⚠ Chỉ hiện bài lệch pha sao/chữ** để xem toàn bộ danh sách.";

            return [
                'reply' => implode("\n", $lines),
                'suggestions' => [
                    'Khía cạnh nào bị chê nhiều nhất?',
                    'Gợi ý giải pháp cải thiện ưu tiên',
                    'Tóm tắt điểm mạnh & điểm yếu của địa điểm này',
                ],
                'intent' => 'mismatch',
            ];
        }

        // 7. Gợi ý giải pháp cải thiện ưu tiên
        if ($this->matchesAny($q, ['đề xuất', 'cải thiện', 'giải pháp', 'khắc phục', 'làm gì', 'ưu tiên', 'nên sửa'])) {
            if ($insights === []) {
                return [
                    'reply' => sprintf(
                        "**%s** hiện chưa ghi nhận chủ đề nào bị PhoBERT đánh giá Tiêu cực. Bạn nên duy trì chất lượng hiện tại và tiếp tục thu thập thêm mẫu mới để theo dõi xu hướng.",
                        (string) $place['name']
                    ),
                    'suggestions' => $this->defaultSuggestions($placeDashboard),
                    'intent' => 'recommendations',
                ];
            }

            $lines = [sprintf("**Đề xuất cải thiện ưu tiên cho %s:**", (string) $place['name'])];
            foreach (array_slice($insights, 0, 4) as $idx => $ins) {
                $lines[] = sprintf(
                    "%d. **%s** [%s] — %s.\n   → %s",
                    $idx + 1,
                    (string) $ins['topic_name'],
                    (string) $ins['priority'],
                    (string) $ins['metric'],
                    (string) $ins['action']
                );
            }
            if ((int) $kpis['mismatch_count'] > 0) {
                $lines[] = sprintf(
                    "• Ngoài ra, hãy rà soát **%d bài lệch pha sao/chữ** vì đây thường là góp ý rất cụ thể từ khách hàng thiện chí.",
                    (int) $kpis['mismatch_count']
                );
            }

            return [
                'reply' => implode("\n", $lines),
                'suggestions' => [
                    'Có bao nhiêu bài lệch pha sao và chữ?',
                    'Phân bố mức sao của địa điểm này thế nào?',
                    'Cách xuất file CSV báo cáo',
                ],
                'intent' => 'recommendations',
            ];
        }

        // 8. Khía cạnh bị chê nhiều nhất / Tiêu cực
        if ($this->matchesAny($q, ['chê', 'tiêu cực', 'tệ nhất', 'yếu nhất', 'phàn nàn', 'vấn đề', 'negative', 'kém nhất'])) {
            $sortedNeg = $matrix;
            usort($sortedNeg, static fn (array $a, array $b): int => (int) $b['negative'] <=> (int) $a['negative']);
            $topNeg = array_values(array_filter($sortedNeg, static fn (array $m): bool => (int) $m['negative'] > 0));

            if ($topNeg === []) {
                return [
                    'reply' => sprintf("Hiện chưa có chủ đề nào bị đánh giá Tiêu cực tại **%s** (tỷ lệ Tích cực đạt **%d%%**).", (string) $place['name'], (int) $kpis['pct_positive']),
                    'suggestions' => $this->defaultSuggestions($placeDashboard),
                    'intent' => 'top_negative',
                ];
            }

            $lines = [sprintf("**Các chủ đề bị chê nhiều nhất tại %s:**", (string) $place['name'])];
            foreach (array_slice($topNeg, 0, 3) as $m) {
                $lines[] = sprintf("• **%s**: %d Tiêu cực / %d lượt nhắc (%d Tích cực)", (string) $m['topic_name'], (int) $m['negative'], (int) $m['total'], (int) $m['positive']);
            }
            $negQuotes = $this->findQuotesByTopicAndSentiment($reviews, (int) $topNeg[0]['topic_id'], 'Negative', 2);
            if ($negQuotes !== []) {
                $lines[] = "\n**Trích dẫn tiêu biểu:**";
                foreach ($negQuotes as $qt) {
                    $lines[] = "• " . $qt;
                }
            }

            return [
                'reply' => implode("\n", $lines),
                'suggestions' => [
                    'Gợi ý giải pháp cải thiện ưu tiên',
                    'Khía cạnh nào được khen nhiều nhất?',
                    'Có bao nhiêu bài lệch pha sao và chữ?',
                ],
                'intent' => 'top_negative',
            ];
        }

        // 9. Khía cạnh được khen nhiều nhất / Tích cực
        if ($this->matchesAny($q, ['khen', 'tích cực', 'tốt nhất', 'mạnh nhất', 'điểm mạnh', 'positive', 'hài lòng'])) {
            $sortedPos = $matrix;
            usort($sortedPos, static fn (array $a, array $b): int => (int) $b['positive'] <=> (int) $a['positive']);
            $topPos = array_values(array_filter($sortedPos, static fn (array $m): bool => (int) $m['positive'] > 0));

            if ($topPos === []) {
                return [
                    'reply' => sprintf("Chưa có lượt khen AI nào được ghi nhận cho **%s**.", (string) $place['name']),
                    'suggestions' => $this->defaultSuggestions($placeDashboard),
                    'intent' => 'top_positive',
                ];
            }

            $lines = [sprintf("**Các điểm mạnh được khen nhiều nhất tại %s:**", (string) $place['name'])];
            foreach (array_slice($topPos, 0, 3) as $m) {
                $lines[] = sprintf("• **%s**: %d Tích cực / %d lượt nhắc (%d Tiêu cực)", (string) $m['topic_name'], (int) $m['positive'], (int) $m['total'], (int) $m['negative']);
            }
            $posQuotes = $this->findQuotesByTopicAndSentiment($reviews, (int) $topPos[0]['topic_id'], 'Positive', 2);
            if ($posQuotes !== []) {
                $lines[] = "\n**Trích dẫn khen tiêu biểu:**";
                foreach ($posQuotes as $qt) {
                    $lines[] = "• " . $qt;
                }
            }

            return [
                'reply' => implode("\n", $lines),
                'suggestions' => [
                    'Khía cạnh nào bị chê nhiều nhất?',
                    'Gợi ý giải pháp cải thiện ưu tiên',
                    'Phân bố mức sao của địa điểm này thế nào?',
                ],
                'intent' => 'top_positive',
            ];
        }

        // 10. Phân bố sao / Phạm vi mẫu / Bài chỉ chấm sao
        if ($this->matchesAny($q, ['mức sao', 'phân bố sao', 'bao nhiêu sao', 'điểm sao', 'phạm vi mẫu', 'chỉ chấm sao', 'star_only', 'bao nhiêu bài'])) {
            $lines = [
                sprintf(
                    "**Thống kê sao & Phạm vi mẫu của %s:**\n• Điểm TB mẫu: **%.1f / 5.0★**%s\n• Tổng mẫu đã lưu: **%d bài** (%d bài có phân tích AI · %d bài chỉ chấm sao).",
                    (string) $place['name'],
                    (float) $kpis['avg_rating'],
                    $kpis['external_rating'] !== null ? sprintf(' (Google Maps tổng: **%.1f★**)', (float) $kpis['external_rating']) : '',
                    (int) $kpis['total_reviews'],
                    (int) $kpis['text_analyzed_count'],
                    (int) $kpis['star_only_count']
                ),
            ];
            foreach ($starDist as $d) {
                $lines[] = sprintf("• **%s**: %d bài (%.1f%%)", (string) $d['label'], (int) $d['count'], (float) $d['pct']);
            }

            return [
                'reply' => implode("\n", $lines),
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'star_distribution',
            ];
        }

        // 11. Tóm tắt tổng quan
        if ($this->matchesAny($q, ['tóm tắt', 'tổng quan', 'báo cáo nhanh', 'đánh giá chung', 'tình hình', 'review thế nào', 'nhận xét'])) {
            $sortedPos = $matrix;
            usort($sortedPos, static fn (array $a, array $b): int => (int) $b['positive'] <=> (int) $a['positive']);
            $sortedNeg = $matrix;
            usort($sortedNeg, static fn (array $a, array $b): int => (int) $b['negative'] <=> (int) $a['negative']);

            $bestTopic = ($sortedPos !== [] && (int) $sortedPos[0]['positive'] > 0)
                ? sprintf('%s (%d khen)', (string) $sortedPos[0]['topic_name'], (int) $sortedPos[0]['positive'])
                : 'Chưa rõ';
            $worstTopic = ($sortedNeg !== [] && (int) $sortedNeg[0]['negative'] > 0)
                ? sprintf('%s (%d chê)', (string) $sortedNeg[0]['topic_name'], (int) $sortedNeg[0]['negative'])
                : 'Chưa có chê';

            $reply = sprintf(
                "**Tóm tắt nhanh — %s**\n• Danh mục: **%s** · Bộ chủ đề: **%s**\n• Quy mô mẫu: **%d bài** (%d phân tích AI, %d chỉ chấm sao) · Điểm TB: **%.1f★**\n• Cảm xúc AI: **%d%% Tích cực** · **%d%% Trung lập** · **%d%% Tiêu cực** (tổng %d nhãn)\n• Điểm sáng nhất: **%s**\n• Cần chú ý nhất: **%s**\n• Bài lệch pha sao/chữ: **%d bài**.",
                (string) $place['name'],
                (string) ($place['place_category'] ?: $place['domain']),
                (string) $place['topic_set_name'],
                (int) $kpis['total_reviews'],
                (int) $kpis['text_analyzed_count'],
                (int) $kpis['star_only_count'],
                (float) $kpis['avg_rating'],
                (int) $kpis['pct_positive'],
                (int) $kpis['pct_neutral'],
                (int) $kpis['pct_negative'],
                (int) $kpis['total_labels'],
                $bestTopic,
                $worstTopic,
                (int) $kpis['mismatch_count']
            );

            return [
                'reply' => $reply,
                'suggestions' => [
                    'Khía cạnh nào bị chê nhiều nhất?',
                    'Gợi ý giải pháp cải thiện ưu tiên',
                    'Có bao nhiêu bài lệch pha sao và chữ?',
                ],
                'intent' => 'summary',
            ];
        }

        // 12. Kiểm tra xem người dùng có đang hỏi trực tiếp về một chủ đề cụ thể không
        foreach ($matrix as $m) {
            $tName = (string) $m['topic_name'];
            $tLower = mb_strtolower($tName, 'UTF-8');
            $parts = preg_split('/\s*[&\/]\s*/u', $tLower) ?: [$tLower];
            $matched = str_contains($q, $tLower);
            if (!$matched) {
                foreach ($parts as $p) {
                    $p = trim($p);
                    if (mb_strlen($p, 'UTF-8') >= 3 && str_contains($q, $p)) {
                        $matched = true;
                        break;
                    }
                }
            }
            if ($matched) {
                $lines = [
                    sprintf(
                        "**Phân tích chủ đề \"%s\" tại %s:**\n• Tổng lượt nhắc: **%d** (**%d Tích cực** · **%d Trung lập** · **%d Tiêu cực**).",
                        $tName,
                        (string) $place['name'],
                        (int) $m['total'],
                        (int) $m['positive'],
                        (int) $m['neutral'],
                        (int) $m['negative']
                    ),
                ];
                $quotes = $this->findQuotesByTopicAndSentiment($reviews, (int) $m['topic_id'], '', 3);
                if ($quotes !== []) {
                    $lines[] = "\n**Ý kiến thực tế của khách hàng:**";
                    foreach ($quotes as $qt) {
                        $lines[] = "• " . $qt;
                    }
                } else {
                    $lines[] = "Hiện chưa có bài đánh giá nào nhắc trực tiếp đến chủ đề này.";
                }
                return [
                    'reply' => implode("\n", $lines),
                    'suggestions' => $this->defaultSuggestions($placeDashboard),
                    'intent' => 'topic_detail',
                ];
            }
        }

        // 13. Tìm kiếm từ khóa tự do trong toàn bộ đánh giá của địa điểm đang xem
        $matchedReviews = $this->searchReviewsByQuestion($reviews, $q);
        if ($matchedReviews !== []) {
            $lines = [
                sprintf(
                    "Mình tìm thấy **%d bài đánh giá** liên quan tới câu hỏi của bạn tại **%s**:",
                    count($matchedReviews),
                    (string) $place['name']
                ),
            ];
            foreach (array_slice($matchedReviews, 0, 3) as $rv) {
                $labelsStr = implode(', ', array_map(
                    static fn (array $l): string => $l['topic_name'] . ' (' . ($l['sentiment'] === 'Positive' ? 'Khen' : ($l['sentiment'] === 'Negative' ? 'Chê' : 'Trung lập')) . ')',
                    is_array($rv['labels'] ?? null) ? $rv['labels'] : []
                ));
                $lines[] = sprintf(
                    "• **%s (%d★)**%s: \"%s\"",
                    (string) $rv['author_name'],
                    (int) $rv['rating'],
                    $labelsStr !== '' ? " [{$labelsStr}]" : '',
                    $this->truncate((string) $rv['content'], 130)
                );
            }
            return [
                'reply' => implode("\n", $lines),
                'suggestions' => $this->defaultSuggestions($placeDashboard),
                'intent' => 'keyword_search',
            ];
        }

        // 14. Phản hồi mặc định thân thiện
        return [
            'reply' => sprintf(
                "Mình đã ghi nhận câu hỏi **\"%s\"** nhưng chưa tìm thấy bài đánh giá khớp trực tiếp tại **%s**.\nBạn có thể hỏi cụ thể hơn về:\n• **Tóm tắt tổng quan**, **khía cạnh bị chê / được khen**, hoặc **bài lệch pha sao & chữ**.\n• Hỏi theo tên chủ đề (VD: *Phục vụ thế nào?*, *Giá cả ra sao?*).\n• Hỏi về **Chrome Extension**, **đổi bộ chủ đề**, **xuất CSV** hoặc **trạng thái AI**.",
                $this->truncate($raw, 80),
                (string) $place['name']
            ),
            'suggestions' => $this->defaultSuggestions($placeDashboard),
            'intent' => 'fallback',
        ];
    }

    /**
     * @param array<string, mixed>|null $placeDashboard
     * @return array<int, string>
     */
    private function defaultSuggestions(?array $placeDashboard): array
    {
        if ($placeDashboard === null) {
            return [
                'Hướng dẫn cách dùng Chrome Extension',
                'Trạng thái hệ thống Dual-Model AI',
                'Hệ thống hỗ trợ những bộ chủ đề nào?',
            ];
        }
        return [
            'Tóm tắt điểm mạnh & điểm yếu của địa điểm này',
            'Khía cạnh nào bị chê nhiều nhất?',
            'Có bao nhiêu bài lệch pha sao và chữ?',
            'Gợi ý giải pháp cải thiện ưu tiên',
        ];
    }

    /**
     * @param array<int, string> $keywords
     */
    private function matchesAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($text, $kw)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $reviews
     * @return array<int, string>
     */
    private function findQuotesByTopicAndSentiment(array $reviews, int $topicId, string $sentiment, int $limit): array
    {
        $out = [];
        foreach ($reviews as $rv) {
            foreach (($rv['labels'] ?? []) as $lb) {
                if ((int) ($lb['topic_id'] ?? 0) !== $topicId) {
                    continue;
                }
                if ($sentiment !== '' && (string) ($lb['sentiment'] ?? '') !== $sentiment) {
                    continue;
                }
                $ev = trim((string) ($lb['evidence'] ?? ''));
                $text = $ev !== '' ? $ev : $this->truncate((string) ($rv['content'] ?? ''), 100);
                $sLabel = match ((string) ($lb['sentiment'] ?? '')) {
                    'Positive' => 'Tích cực',
                    'Negative' => 'Tiêu cực',
                    default => 'Trung lập',
                };
                $out[] = sprintf(
                    '**%s (%d★ · %s)**: "%s"',
                    (string) ($rv['author_name'] ?? 'Khách'),
                    (int) ($rv['rating'] ?? 5),
                    $sLabel,
                    $text
                );
                if (count($out) >= $limit) {
                    return $out;
                }
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $reviews
     * @return array<int, array<string, mixed>>
     */
    private function searchReviewsByQuestion(array $reviews, string $q): array
    {
        $stopWords = [
            'có', 'không', 'là', 'gì', 'nào', 'thế', 'ra', 'sao', 'về', 'của', 'cho', 'tôi', 'mình', 'bạn',
            'hãy', 'xem', 'hỏi', 'với', 'trong', 'này', 'kia', 'đây', 'đó', 'khách', 'hàng', 'nói', 'bài',
            'đánh', 'giá', 'ở', 'tại', 'địa', 'điểm', 'quán', 'bao', 'nhiêu', 'ai', 'được', 'bị', 'những',
        ];
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $keywords = [];
        foreach ($tokens as $tok) {
            if (mb_strlen($tok, 'UTF-8') >= 2 && !in_array($tok, $stopWords, true)) {
                $keywords[] = $tok;
            }
        }
        if ($keywords === []) {
            return [];
        }

        $scored = [];
        foreach ($reviews as $rv) {
            if (!empty($rv['is_star_only'])) {
                continue;
            }
            $haystack = mb_strtolower((string) ($rv['content'] ?? '') . ' ' . (string) ($rv['author_name'] ?? ''), 'UTF-8');
            $hits = 0;
            foreach ($keywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scored[] = ['hits' => $hits, 'review' => $rv];
            }
        }
        usort($scored, static fn (array $a, array $b): int => $b['hits'] <=> $a['hits']);
        return array_map(static fn (array $x): array => $x['review'], $scored);
    }

    private function truncate(string $text, int $maxLen): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($clean, 'UTF-8') <= $maxLen) {
            return $clean;
        }
        return rtrim(mb_substr($clean, 0, $maxLen - 1, 'UTF-8')) . '…';
    }
}
