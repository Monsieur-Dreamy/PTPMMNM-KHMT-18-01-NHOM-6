<?php

declare(strict_types=1);

/**
 * Trang Bảng điều khiển Phân tích Đánh giá Địa điểm (PHP 8.x + MySQL PDO).
 * Khung giao diện tinh gọn; tải dữ liệu động qua api.php bằng fetch.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\DashboardService;
use App\StoreRepository;

$repo = new StoreRepository();
$dashService = new DashboardService();

$requestedCode = isset($_GET['product_code']) && is_string($_GET['product_code'])
    ? trim($_GET['product_code'])
    : '';

if ($requestedCode !== '') {
    $repo->touchProductViewed($requestedCode);
}

$sessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$currentUser = $sessionUserId > 0 ? $dashService->getUserById($sessionUserId) : null;
if ($sessionUserId > 0 && $currentUser === null) {
    unset($_SESSION['user_id']);
}

$bootPayload = json_encode(
    [
        'productCode' => $requestedCode,
        'currentUser' => $currentUser,
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Bảng phân tích đánh giá địa điểm</title>
  <link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css" />
  <link rel="stylesheet" href="assets/vendor/leaflet/MarkerCluster.css" />
  <link rel="stylesheet" href="assets/vendor/leaflet/MarkerCluster.Default.css" />
  <link rel="stylesheet" href="assets/dashboard.css?v=4" />
</head>
<body>
  <!-- Lớp nền làm mờ khi kích hoạt Spotlight Focus Mode -->
  <div id="spotlight-backdrop" aria-hidden="true"></div>

  <div class="app-layout">
    <!-- ==================== SIDEBAR THU GỌN (240px <-> 72px) ==================== -->
    <aside id="app-sidebar" class="app-sidebar">
      <button id="btn-sidebar-toggle" class="sidebar-half-toggle" type="button" aria-label="Thu gọn hoặc mở rộng thanh bên" title="Thu gọn / Mở rộng">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
      </button>

      <!-- Khối Tài khoản trên cùng -->
      <div class="account-box">
        <div id="account-avatar" class="account-avatar" role="button" tabindex="0" aria-label="Tài khoản"></div>
        <div id="account-details" class="account-details"></div>
      </div>

      <!-- Điều hướng 1 trang -->
      <nav class="sidebar-nav" aria-label="Điều hướng chính">
        <button type="button" class="sidebar-nav-link is-active" data-nav-target="home" title="Trang chủ">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"></path>
          </svg>
          <span class="sidebar-nav-label">Trang chủ</span>
        </button>

        <button type="button" class="sidebar-nav-link" data-nav-target="reviews" title="Đánh giá">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
          </svg>
          <span class="sidebar-nav-label">Đánh giá</span>
        </button>

        <button id="nav-admin-moderation" type="button" class="sidebar-nav-link hidden" data-nav-target="admin_moderation" title="Quản trị & Duyệt nhãn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
            <polyline points="9 12 11 14 15 10"></polyline>
          </svg>
          <span class="sidebar-nav-label">Quản trị &amp; Duyệt nhãn</span>
        </button>
      </nav>
    </aside>

    <!-- ==================== VÙNG NỘI DUNG CHÍNH ==================== -->
    <div id="section-home" class="app-main">
      <!-- Thanh Header trên cùng (đã bỏ dropdown chọn quán, thay bằng Bản đồ toàn quán bên dưới) -->
      <header class="top-header">
        <div class="top-header-inner">
          <div class="header-left-group">
            <!-- Nút hiển thị & chuyển đổi Chủ đề hiện tại -->
            <div class="dropdown-anchor">
              <button id="btn-topic-current" type="button" class="minimal-btn" title="Chủ đề đánh giá hiện tại">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                  <line x1="7" y1="7" x2="7.01" y2="7"></line>
                </svg>
                <span id="current-topic-label">Chủ đề</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
              </button>
              <div id="menu-topic-current" class="floating-menu topic-menu hidden"></div>
            </div>

            <!-- Nút So sánh (cùng kiểu màu sắc tối giản với nút Chủ đề) -->
            <button id="btn-open-compare" type="button" class="minimal-btn">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
              </svg>
              <span>So sánh</span>
            </button>
          </div>

          <!-- Bên phải: Nút Vị trí của tôi -->
          <div>
            <button id="btn-my-location" type="button" class="minimal-btn">
              <span class="loc-dot"></span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M12 2v3m0 14v3M2 12h3m14 0h3"></path>
                <circle cx="12" cy="12" r="8"></circle>
              </svg>
              <span id="my-location-label">Vị trí của tôi</span>
            </button>
          </div>
        </div>
      </header>

      <!-- Khung nội dung chính -->
      <main class="page-container">
        <!-- Trạng thái trống khi chưa có địa điểm nào trong CSDL -->
        <section id="empty-state-card" class="card hidden" style="padding: 48px 24px; text-align: center;">
          <h2 style="margin: 0 0 8px; font-size: 17px; font-weight: 700;">Chưa có dữ liệu địa điểm</h2>
          <p style="margin: 0; font-size: 13.5px; color: #64748B;">Hãy thu thập đánh giá từ một địa điểm bất kỳ trên bản đồ để bắt đầu xem báo cáo phân tích.</p>
        </section>

        <!-- Chế độ xem Bảng điều khiển chính -->
        <div id="dashboard-main-view" class="dashboard-stack">
          <!-- 0. KHU VỰC BẢN ĐỒ TOÀN BỘ QUÁN (~68%) + DANH SÁCH ĐỊA ĐIỂM (~32%) -->
          <section id="places-explorer-section" class="card explorer-grid">
            <div id="explorer-map-pane" class="explorer-map-pane">
              <div class="explorer-map-toolbar">
                <div class="map-layer-seg">
                  <button id="btn-map-layer-road" type="button" class="map-ctrl-btn is-active">Bản đồ</button>
                  <button id="btn-map-layer-sat" type="button" class="map-ctrl-btn">Vệ tinh</button>
                </div>
                <button id="btn-map-show-all" type="button" class="map-ctrl-btn">Hiện tất cả</button>
                <button id="btn-map-expand" type="button" class="map-ctrl-btn" title="Phóng to / Thu nhỏ bản đồ">Phóng to</button>
              </div>
              <div id="explorer-leaflet-map" class="explorer-leaflet-box"></div>
            </div>

            <div class="explorer-list-pane">
              <div class="explorer-list-head">
                <div class="explorer-list-title-row">
                  <h2 class="explorer-list-title">Địa điểm đã phân tích</h2>
                  <span id="explorer-places-count" class="explorer-count-pill">0</span>
                </div>
                <div class="search-input-wrap" style="width: 100%;">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                  </svg>
                  <input id="explorer-search-input" type="search" class="text-input" style="width: 100%;" placeholder="Tìm nhanh tên quán, địa chỉ..." autocomplete="off" />
                </div>
              </div>
              <div id="explorer-places-list" class="explorer-places-scroll"></div>
            </div>
          </section>

          <!-- Thanh tiến độ phân tích ngầm (chỉ hiện khi quán có bài ai_status = 'pending') -->
          <section id="ai-bg-progress-banner" class="card ai-progress-banner hidden">
            <div class="ai-progress-top">
              <span id="ai-bg-progress-text">Đang phân tích ngầm các đánh giá mới...</span>
              <strong id="ai-bg-progress-pct">0%</strong>
            </div>
            <div class="sent-track">
              <div id="ai-bg-progress-fill" class="sent-fill" style="width: 0%; background: #0F766E;"></div>
            </div>
          </section>

          <!-- Khung giữ chiều cao khi Hero Card chuyển sang fixed Spotlight Focus Mode -->
          <div id="hero-placeholder" aria-hidden="true"></div>

          <!-- 1. KHỐI CHÍNH 2 CỘT: BIỂU ĐỒ DONUT 2D SVG & ĐÁNH GIÁ TIÊU BIỂU -->
          <section id="hero-card" class="card hero-grid-card">
            <button id="btn-exit-focus" class="focus-close-x" type="button" aria-label="Đóng" title="Đóng">✕</button>

            <!-- Cột trái: Biểu đồ Donut 2D SVG + 3 thanh tỷ lệ -->
            <div class="hero-left-col">
              <div class="hero-title-row">
                <div>
                  <h1 id="hero-place-title" class="hero-title">Biểu đồ đánh giá</h1>
                  <p id="hero-place-address" class="hero-sub-address"></p>
                </div>
                <span id="hero-avg-rating" class="rating-pill">0.0 ★</span>
              </div>

              <div class="donut-workspace">
                <div id="hero-donut-svg-host" class="donut-svg-wrap"></div>
                <div id="hero-sentiment-bars" class="donut-bars-col"></div>
              </div>
            </div>

            <!-- Cột phải: Đánh giá tiêu biểu -->
            <div class="hero-right-col">
              <div class="featured-header">
                <h2 id="featured-col-title" class="featured-title">Đánh giá tiêu biểu</h2>
                <button id="btn-see-all-reviews" class="see-all-link" type="button">Xem tất cả →</button>
              </div>
              <div id="featured-reviews-list" class="featured-scroll-list"></div>
            </div>
          </section>

          <!-- 2. KHỐI PHÂN TÍCH TỔNG QUAN QUÁN (3 THẺ NGANG) -->
          <section id="overview-trio-wrap" class="overview-section-wrap">
            <div class="overview-section-head">
              <h2 class="overview-section-title">Phân tích tổng quan</h2>
              <p class="overview-section-sub">Điểm nổi bật, khoảng cách thực tế và đối chiếu với khu vực bán kính 4 km xung quanh</p>
            </div>
            <div id="overview-trio" class="trio-grid">
              <article class="card trio-card">
                <div class="trio-head">
                  <span class="trio-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                    </svg>
                  </span>
                  <h3 class="trio-title">Điểm nổi bật</h3>
                </div>
                <div id="card-highlights-body"></div>
              </article>

              <article class="card trio-card">
                <div class="trio-head">
                  <span class="trio-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"></path>
                      <circle cx="12" cy="10" r="3"></circle>
                    </svg>
                  </span>
                  <h3 class="trio-title">Khoảng cách địa lí</h3>
                </div>
                <div id="card-distance-body"></div>
              </article>

              <article class="card trio-card">
                <div class="trio-head">
                  <span class="trio-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <line x1="18" y1="20" x2="18" y2="10"></line>
                      <line x1="12" y1="20" x2="12" y2="4"></line>
                      <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                  </span>
                  <h3 class="trio-title">So với khu vực xung quanh</h3>
                </div>
                <div id="card-benchmark-body"></div>
              </article>
            </div>
          </section>

          <!-- 3. DANH SÁCH ĐÁNH GIÁ CHI TIẾT (LỌC ĐA ĐIỀU KIỆN + PHÂN TRANG 20 BÀI/TRANG) -->
          <section id="section-reviews" class="card reviews-section">
            <div class="reviews-top-bar">
              <h2 class="section-heading">Danh sách đánh giá chi tiết</h2>

              <div class="reviews-controls-right">
                <div class="search-input-wrap">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                  </svg>
                  <input id="reviews-search-input" type="search" class="text-input" placeholder="Tìm từ khóa trong đánh giá..." autocomplete="off" />
                </div>

                <select id="reviews-sort-select" class="sort-select" aria-label="Sắp xếp thời gian">
                  <option value="newest">Gần nhất</option>
                  <option value="oldest">Cũ nhất</option>
                </select>
              </div>
            </div>

            <div class="filter-rows">
              <div id="filter-stars-row" class="chip-row" aria-label="Lọc theo mức sao"></div>
              <div id="filter-sentiments-row" class="chip-row" aria-label="Lọc theo sắc thái đánh giá"></div>
            </div>

            <div id="detailed-reviews-list" class="reviews-cards-list"></div>

            <div class="pagination-bar">
              <div id="pagination-info" class="pagination-info"></div>
              <div id="pagination-btns" class="pagination-btns"></div>
            </div>
          </section>
        </div>

        <!-- Chế độ xem So sánh 2 cột -->
        <section id="compare-main-view" class="hidden"></section>

        <!-- Chế độ xem Quản trị & Duyệt nhãn (chỉ hiển thị với tài khoản role === 'admin') -->
        <section id="admin-moderation-view" class="card admin-mod-section hidden">
          <div class="admin-mod-head">
            <div>
              <h2 class="section-heading">Quản trị &amp; Duyệt nhãn đánh giá</h2>
              <p class="overview-section-sub" style="margin-top: 3px;">Rà soát bình luận lệch pha sao &amp; chữ, chỉnh sửa nhãn và tự động đồng bộ lại số liệu hiển thị.</p>
            </div>
            <div class="admin-mod-controls">
              <select id="admin-mod-place-select" class="sort-select" style="max-width: 300px;" aria-label="Chọn địa điểm rà soát"></select>
              <button id="btn-admin-back-home" type="button" class="minimal-btn">← Về trang tổng quan</button>
            </div>
          </div>

          <div id="admin-mod-filter-row" class="chip-row"></div>
          <div id="admin-mod-list" class="admin-mod-list"></div>
          <div class="pagination-bar">
            <div id="admin-mod-pg-info" class="pagination-info"></div>
            <div id="admin-mod-pg-btns" class="pagination-btns"></div>
          </div>
        </section>
      </main>
    </div>
  </div>

  <!-- ==================== MODAL ĐĂNG NHẬP / ĐĂNG KÝ ==================== -->
  <div id="auth-modal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="auth-modal-heading">
    <div class="modal-box modal-auth-sm">
      <div class="modal-header">
        <h3 id="auth-modal-heading" class="modal-title">Tài khoản người dùng</h3>
        <button id="btn-close-auth-modal" type="button" class="modal-close-btn" aria-label="Đóng">✕</button>
      </div>
      <div class="modal-body">
        <div class="auth-tabs">
          <button id="tab-auth-login" type="button" class="auth-tab-btn is-active">Đăng nhập</button>
          <button id="tab-auth-register" type="button" class="auth-tab-btn">Đăng ký</button>
        </div>

        <form id="auth-form" data-mode="login" style="display: flex; flex-direction: column; gap: 12px;">
          <div id="field-register-name" class="form-field hidden">
            <label for="auth-input-name">Họ và tên</label>
            <input id="auth-input-name" type="text" placeholder="Nguyễn Văn A" autocomplete="name" />
          </div>

          <div class="form-field">
            <label for="auth-input-email">Địa chỉ Email</label>
            <input id="auth-input-email" type="email" placeholder="ban@example.com" required autocomplete="email" />
          </div>

          <div class="form-field">
            <label for="auth-input-password">Mật khẩu</label>
            <input id="auth-input-password" type="password" placeholder="Tối thiểu 6 ký tự" required autocomplete="current-password" />
          </div>

          <div id="auth-error-msg" class="form-error"></div>

          <button id="auth-submit-btn" type="submit" class="primary-teal-btn">Đăng nhập</button>
        </form>
      </div>
    </div>
  </div>

  <!-- ==================== MODAL VỊ TRÍ CỦA TÔI (GPS + LEAFLET) ==================== -->
  <div id="location-modal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="location-modal-title">
    <div class="modal-box modal-map-lg">
      <div class="modal-header">
        <h3 id="location-modal-title" class="modal-title">Vị trí của tôi</h3>
        <button id="btn-close-location-modal" type="button" class="modal-close-btn" aria-label="Đóng">✕</button>
      </div>
      <div class="modal-body">
        <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
          <button id="btn-use-browser-gps" type="button" class="minimal-btn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="3"></circle>
              <path d="M12 2v3m0 14v3M2 12h3m14 0h3"></path>
              <circle cx="12" cy="12" r="8"></circle>
            </svg>
            <span>Dùng GPS hiện tại</span>
          </button>

          <form id="location-search-form" style="flex: 1; min-width: 220px; display: flex; gap: 6px;">
            <div class="search-input-wrap" style="flex: 1;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
              </svg>
              <input id="location-search-input" type="text" class="text-input" style="width: 100%; height: 38px;" placeholder="Tìm đường phố, quận hoặc địa chỉ..." />
            </div>
            <button type="submit" class="minimal-btn">Tìm</button>
          </form>
        </div>

        <div id="location-leaflet-map" class="leaflet-box"></div>

        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
          <span id="location-coords-preview" style="font-size: 12.5px; color: #64748B;">Chạm lên bản đồ để ghim vị trí</span>
          <button id="btn-save-location" type="button" class="primary-teal-btn">Lưu vị trí này</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ==================== MODAL SO SÁNH 2 BƯỚC TRÊN BẢN ĐỒ LEAFLET ==================== -->
  <div id="compare-modal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="compare-modal-heading">
    <div class="modal-box modal-map-lg">
      <div class="modal-header">
        <h3 id="compare-modal-heading" class="modal-title">Chọn địa điểm so sánh</h3>
        <button id="btn-close-compare-modal" type="button" class="modal-close-btn" aria-label="Đóng">✕</button>
      </div>
      <div class="modal-body">
        <div id="compare-step-banner" class="compare-step-bar"></div>

        <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
          <div class="search-input-wrap" style="flex: 1; min-width: 210px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input id="compare-search-input" type="search" class="text-input" style="width: 100%; height: 38px;" placeholder="Tìm tên hoặc địa chỉ địa điểm..." autocomplete="off" />
          </div>

          <div class="dropdown-anchor">
            <button id="btn-compare-topic-filter" type="button" class="minimal-btn">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
              </svg>
              <span id="compare-topic-btn-label">Chủ đề</span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 12 15 18 9"></polyline>
              </svg>
            </button>
            <div id="menu-compare-topic-filter" class="floating-menu topic-menu hidden" style="right: 0; left: auto;"></div>
          </div>
        </div>

        <div id="compare-leaflet-map" class="leaflet-box"></div>
      </div>
    </div>
  </div>

  <!-- ==================== MINI CHATBOT Ở GÓC DƯỚI BÊN TRÁI ("Trợ lí") ==================== -->
  <div id="mini-chat-root">
    <div id="mini-chat-panel" class="mini-chat-panel hidden" role="dialog" aria-label="Trợ lí">
      <div class="mini-chat-header">
        <h3 class="mini-chat-title">Trợ lí</h3>
        <button id="btn-mini-chat-close" class="mini-chat-close" type="button" aria-label="Đóng khung trò chuyện">✕</button>
      </div>
      <div id="mini-chat-messages" class="mini-chat-messages"></div>
      <form id="mini-chat-form" class="mini-chat-form">
        <input id="mini-chat-input" type="text" class="mini-chat-input" placeholder="Nhập câu hỏi của bạn..." autocomplete="off" />
        <button type="submit" class="mini-chat-send" aria-label="Gửi">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="22" y1="2" x2="11" y2="13"></line>
            <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
          </svg>
        </button>
      </form>
    </div>

    <button id="btn-mini-chat-toggle" type="button" class="mini-chat-launcher">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
      </svg>
      <span>Trợ lí</span>
    </button>
  </div>

  <!-- Khung thông báo nhanh -->
  <div id="toast-container" aria-live="polite"></div>

  <script>
    window.__DASHBOARD_BOOT__ = <?= $bootPayload ?>;
  </script>
  <script src="assets/vendor/leaflet/leaflet.js"></script>
  <script src="assets/vendor/leaflet/leaflet.markercluster.js"></script>
  <script src="assets/dashboard.js?v=4"></script>
</body>
</html>
