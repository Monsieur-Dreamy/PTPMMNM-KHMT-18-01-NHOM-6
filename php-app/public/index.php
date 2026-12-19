<?php

declare(strict_types=1);

/**
 * [1A] Trang Đánh giá Sản phẩm — phong cách PICCOLLO / Laravel eCommerce (#FAF9F6, #EA580C).
 * - Hiển thị sản phẩm, điểm trung bình và biểu đồ phân bố 5★ → 1★ (bấm vào thanh để lọc theo sao).
 * - Bộ lọc theo số sao, từ khóa tìm kiếm, "chỉ có ảnh".
 * - Empty State khi CSDL trống / chưa có đánh giá / không kết nối được CSDL.
 * - Tô đậm <mark> cụm evidence ngay trên câu gốc (Highlighter::renderHighlightedContent).
 * - Form gửi đánh giá (sao + nội dung + ảnh), chống trùng bằng dedup_hash (StoreRepository::submitReview),
 *   nút "Thử lại" an toàn (không tạo bản ghi trùng) khi AI gián đoạn.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\PythonClient;
use App\StoreRepository;

const PC_MAX_IMAGES = 3;
const PC_MAX_IMAGE_BYTES = 2097152; // 2 MB
const PC_IMAGE_DIR = 'uploads/reviews';

/** @return array<int, string> đường dẫn ảnh tương đối (so với public/) */
function pc_handle_uploads(): array
{
    $files = $_FILES['images'] ?? null;
    if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
        return [];
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $dir = __DIR__ . '/' . PC_IMAGE_DIR;
    $saved = [];
    $count = count($files['name']);

    for ($i = 0; $i < $count; $i++) {
        $err = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if (count($saved) >= PC_MAX_IMAGES) {
            throw new InvalidArgumentException('Chỉ được đính kèm tối đa ' . PC_MAX_IMAGES . ' ảnh.');
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Tải ảnh lên thất bại, vui lòng thử lại.');
        }
        $tmp = (string) $files['tmp_name'][$i];
        if ((int) $files['size'][$i] > PC_MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('Mỗi ảnh tối đa 2 MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!is_string($mime) || !isset($allowed[$mime])) {
            throw new InvalidArgumentException('Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.');
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Không tạo được thư mục lưu ảnh.');
        }
        $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
            throw new RuntimeException('Không lưu được ảnh tải lên.');
        }
        $saved[] = PC_IMAGE_DIR . '/' . $name;
    }

    return $saved;
}

function pc_stars(int $n): string
{
    $n = max(0, min(5, $n));
    return '<span class="pc-stars">' . str_repeat('★', $n) . '<span class="off">' . str_repeat('★', 5 - $n) . '</span></span>';
}

/** Chỉ cho phép ảnh nội bộ (uploads/...) hoặc http(s). */
function pc_safe_img(string $src): string
{
    if (preg_match('#^(uploads/[A-Za-z0-9_./-]+|https?://[^\s"\'<>]+)$#', $src) === 1 && !str_contains($src, '..')) {
        return $src;
    }
    return '';
}

/** @param array<string, mixed> $override */
function pc_url(array $override = []): string
{
    $keep = ['product_code', 'rating', 'q', 'only_photos'];
    $params = [];
    foreach ($keep as $k) {
        if (isset($_GET[$k]) && is_string($_GET[$k]) && $_GET[$k] !== '') {
            $params[$k] = $_GET[$k];
        }
    }
    foreach ($override as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = (string) $v;
        }
    }
    return 'index.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

// ---------------------------------------------------------------------------
// Kết nối dữ liệu (an toàn khi MySQL tắt hoặc CSDL trống)
// ---------------------------------------------------------------------------
$repo = null;
$dbError = null;
try {
    $repo = new StoreRepository();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}
$pythonClient = new PythonClient();

// ---------------------------------------------------------------------------
// Xử lý POST: gửi đánh giá / thử lại phân tích (PRG)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = pc_url();
    if ($repo === null) {
        set_flash('danger', 'Chưa kết nối được CSDL nên chưa thể thao tác.');
        redirect_to($back);
    }
    if (!verify_csrf()) {
        set_flash('danger', 'Phiên biểu mẫu không hợp lệ (CSRF). Vui lòng thử lại.');
        redirect_to($back);
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'submit_review') {
            $input = [
                'product_code' => (string) ($_POST['product_code'] ?? ''),
                'author_name' => (string) ($_POST['author_name'] ?? ''),
                'rating' => (int) ($_POST['rating'] ?? 0),
                'variant_label' => (string) ($_POST['variant_label'] ?? 'Tiêu chuẩn'),
                'content' => (string) ($_POST['content'] ?? ''),
            ];
            $images = pc_handle_uploads();
            $result = $repo->submitReview($input, $images, $pythonClient);
            if ($result['ai_ok']) {
                set_flash('success', 'Cảm ơn bạn! Đánh giá đã được ghi nhận và phân tích xong.');
            } else {
                set_flash('warning', 'Đánh giá đã được lưu an toàn. AI đang gián đoạn nên chưa phân tích — bạn có thể bấm "Thử lại" sau. (' . (string) $result['ai_message'] . ')');
            }
            $back = pc_url(['product_code' => $input['product_code'] !== '' ? $input['product_code'] : ($_GET['product_code'] ?? null)]);
        } elseif ($action === 'retry_review') {
            $rid = (int) ($_POST['review_id'] ?? 0);
            if ($rid <= 0) {
                throw new InvalidArgumentException('Đánh giá không hợp lệ.');
            }
            $out = $repo->analyzeSingleReview($rid, $pythonClient);
            if ($out['ok']) {
                set_flash('success', 'Đã phân tích lại thành công (không tạo bản ghi trùng).');
            } else {
                set_flash('warning', 'AI vẫn chưa sẵn sàng: ' . (string) $out['message'] . ' Quản trị viên có thể gán nhãn thủ công tại admin.php.');
            }
        }
    } catch (InvalidArgumentException $e) {
        set_flash('danger', $e->getMessage());
    } catch (Throwable $e) {
        set_flash('danger', 'Có lỗi hệ thống khi xử lý yêu cầu. Vui lòng thử lại sau.');
    }
    redirect_to($back);
}

// ---------------------------------------------------------------------------
// Đọc dữ liệu hiển thị
// ---------------------------------------------------------------------------
$products = [];
$reviews = [];
if ($repo !== null) {
    try {
        $products = $repo->listProducts();
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

$selectedCode = isset($_GET['product_code']) && is_string($_GET['product_code']) ? trim($_GET['product_code']) : '';
$selected = null;
foreach ($products as $p) {
    if ($p['product_code'] === $selectedCode) {
        $selected = $p;
        break;
    }
}
if ($selected === null && $products !== []) {
    $selected = $products[0];
    $selectedCode = (string) $selected['product_code'];
}

$ratingFilter = isset($_GET['rating']) && ctype_digit((string) $_GET['rating']) ? (int) $_GET['rating'] : 0;
if ($ratingFilter < 1 || $ratingFilter > 5) {
    $ratingFilter = 0;
}
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$onlyPhotos = !empty($_GET['only_photos']);
$hasFilter = $ratingFilter > 0 || $q !== '' || $onlyPhotos;

if ($repo !== null && $selected !== null && $dbError === null) {
    try {
        $reviews = $repo->listReviews([
            'product_code' => $selectedCode,
            'rating' => $ratingFilter,
            'q' => $q,
            'only_photos' => $onlyPhotos,
            'limit' => 50,
        ]);
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

$flashes = consume_flashes();
$totalReviews = $selected !== null ? (int) $selected['total_reviews'] : 0;
?><!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đánh giá sản phẩm · PICCOLLO</title>
    <link rel="stylesheet" href="assets/piccollo.css">
</head>
<body>
<header class="pc-header">
    <div class="pc-wrap">
        <a class="pc-brand" href="index.php">PICC<span>O</span>LLO</a>
        <nav class="pc-nav"><a href="index.php">Đánh giá</a><a href="admin.php">Quản trị</a></nav>
    </div>
</header>

<main class="pc-wrap">
    <?php foreach ($flashes as $f): ?>
        <div class="pc-flash <?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
    <?php endforeach; ?>

    <?php if ($dbError !== null): ?>
        <section class="pc-card pc-empty">
            <div class="ico">⚠</div>
            <h3>Chưa kết nối được cơ sở dữ liệu</h3>
            <p>Hãy kiểm tra MySQL đang chạy và cấu hình trong <code>php-app/config.php</code>, rồi tải lại trang.</p>
        </section>
    <?php elseif ($products === []): ?>
        <section class="pc-card pc-empty">
            <div class="ico">☆</div>
            <h3>Chưa có sản phẩm hoặc đánh giá nào</h3>
            <p>Cơ sở dữ liệu đang trống. Nạp dữ liệu mẫu bằng <code>database/seed_rag_data.sql</code> hoặc thêm sản phẩm trong trang quản trị.</p>
            <a class="pc-btn ghost" href="admin.php">Mở trang quản trị</a>
        </section>
    <?php else: ?>
        <div class="pc-products">
            <?php foreach ($products as $p): ?>
                <a class="pc-product <?= $p['product_code'] === $selectedCode ? 'active' : '' ?>"
                   href="<?= e(pc_url(['product_code' => $p['product_code'], 'rating' => null, 'q' => null, 'only_photos' => null])) ?>">
                    <strong><?= e($p['name']) ?></strong>
                    <small><?= e($p['domain']) ?> · <?= (int) $p['total_reviews'] ?> đánh giá</small>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="pc-grid">
            <aside>
                <section class="pc-card">
                    <div class="pc-score">
                        <div class="num"><?= $totalReviews > 0 ? e(number_format((float) $selected['avg_rating'], 1)) : '–' ?></div>
                        <div>
                            <?= pc_stars((int) round((float) $selected['avg_rating'])) ?>
                            <div class="pc-meta"><?= $totalReviews ?> đánh giá</div>
                        </div>
                    </div>
                    <div class="pc-dist">
                        <?php foreach ([5, 4, 3, 2, 1] as $s):
                            $cnt = (int) ($selected['stars'][$s] ?? 0);
                            $pct = $totalReviews > 0 ? (int) round($cnt * 100 / $totalReviews) : 0; ?>
                            <a class="<?= $ratingFilter === $s ? 'active' : '' ?>"
                               href="<?= e(pc_url(['rating' => $ratingFilter === $s ? null : $s])) ?>">
                                <span><?= $s ?> ★</span>
                                <span class="pc-bar"><i style="width: <?= $pct ?>%"></i></span>
                                <span class="pc-meta"><?= $cnt ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="pc-card" id="form">
                    <h2>Viết đánh giá</h2>
                    <form method="post" enctype="multipart/form-data" action="<?= e(pc_url()) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="submit_review">
                        <input type="hidden" name="product_code" value="<?= e($selectedCode) ?>">
                        <div class="pc-field">
                            <label>Số sao</label>
                            <span class="pc-rate">
                                <?php for ($s = 5; $s >= 1; $s--): ?>
                                    <input type="radio" id="rate<?= $s ?>" name="rating" value="<?= $s ?>" required>
                                    <label for="rate<?= $s ?>" title="<?= $s ?> sao">★</label>
                                <?php endfor; ?>
                            </span>
                        </div>
                        <div class="pc-field">
                            <label for="author_name">Tên hiển thị</label>
                            <input type="text" id="author_name" name="author_name" minlength="2" maxlength="120" required>
                        </div>
                        <div class="pc-field">
                            <label for="content">Nội dung (10–2000 ký tự)</label>
                            <textarea id="content" name="content" rows="5" minlength="10" maxlength="2000" required></textarea>
                        </div>
                        <div class="pc-field">
                            <label for="images">Ảnh (tối đa <?= PC_MAX_IMAGES ?>, JPG/PNG/WebP, ≤ 2 MB)</label>
                            <input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
                            <div class="pc-help">Đánh giá trùng nội dung trên cùng sản phẩm sẽ bị từ chối.</div>
                        </div>
                        <button class="pc-btn" type="submit">Gửi đánh giá</button>
                    </form>
                </section>
            </aside>

            <section class="pc-card">
                <h2><?= e($selected['name']) ?> — Đánh giá của khách hàng</h2>

                <form class="pc-filter" method="get" action="index.php">
                    <input type="hidden" name="product_code" value="<?= e($selectedCode) ?>">
                    <?php if ($ratingFilter > 0): ?><input type="hidden" name="rating" value="<?= $ratingFilter ?>"><?php endif; ?>
                    <a class="pc-chip <?= $ratingFilter === 0 ? 'active' : '' ?>" href="<?= e(pc_url(['rating' => null])) ?>">Tất cả</a>
                    <?php foreach ([5, 4, 3, 2, 1] as $s): ?>
                        <a class="pc-chip <?= $ratingFilter === $s ? 'active' : '' ?>" href="<?= e(pc_url(['rating' => $s])) ?>"><?= $s ?> ★</a>
                    <?php endforeach; ?>
                    <label class="pc-chip"><input type="checkbox" name="only_photos" value="1" <?= $onlyPhotos ? 'checked' : '' ?> onchange="this.form.submit()"> Có ảnh</label>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm trong đánh giá…" maxlength="100">
                    <button class="pc-btn ghost" type="submit">Tìm</button>
                </form>

                <?php if ($reviews === []): ?>
                    <div class="pc-empty">
                        <div class="ico">☆</div>
                        <?php if ($hasFilter): ?>
                            <h3>Không có đánh giá nào khớp bộ lọc</h3>
                            <p>Thử đổi số sao hoặc từ khóa.</p>
                            <a class="pc-btn ghost" href="<?= e(pc_url(['rating' => null, 'q' => null, 'only_photos' => null])) ?>">Xóa bộ lọc</a>
                        <?php else: ?>
                            <h3>Chưa có đánh giá nào cho sản phẩm này</h3>
                            <p>Hãy là người đầu tiên viết đánh giá.</p>
                            <a class="pc-btn" href="#form">Viết đánh giá</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($reviews as $rv): ?>
                        <article class="pc-review">
                            <div class="pc-review-head">
                                <div>
                                    <span class="pc-author"><?= e($rv['author_name']) ?></span>
                                    <?= pc_stars((int) $rv['rating']) ?>
                                </div>
                                <div class="pc-meta"><?= e(substr((string) $rv['created_at'], 0, 16)) ?> · <?= e($rv['variant_label']) ?></div>
                            </div>
                            <div class="pc-content"><?= $rv['highlighted_html'] /* đã escape trong Highlighter */ ?></div>

                            <?php if ($rv['labels'] !== []): ?>
                                <div class="pc-tags">
                                    <?php foreach ($rv['labels'] as $lb): ?>
                                        <span class="pc-tag <?= e($lb['sentiment']) ?>"><?= e($lb['topic_name']) ?> · <?= e(\App\Highlighter::sentimentLabelVi($lb['sentiment'])) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php $imgs = array_values(array_filter(array_map('pc_safe_img', $rv['images']))); ?>
                            <?php if ($imgs !== []): ?>
                                <div class="pc-imgs"><?php foreach ($imgs as $im): ?><img src="<?= e($im) ?>" alt="Ảnh đánh giá" loading="lazy"><?php endforeach; ?></div>
                            <?php endif; ?>

                            <?php if (!empty($rv['admin_reply'])): ?>
                                <div class="pc-reply"><strong>Phản hồi từ cửa hàng:</strong> <?= e($rv['admin_reply']) ?></div>
                            <?php endif; ?>

                            <?php if (in_array($rv['analysis_status'], ['error', 'pending'], true)): ?>
                                <form method="post" action="<?= e(pc_url()) ?>" style="margin-top:8px">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="retry_review">
                                    <input type="hidden" name="review_id" value="<?= (int) $rv['id'] ?>">
                                    <span class="pc-status <?= e($rv['analysis_status']) ?>"><?= $rv['analysis_status'] === 'error' ? 'AI gián đoạn' : 'Chờ phân tích' ?></span>
                                    <button class="pc-btn ghost" type="submit">Thử lại</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
