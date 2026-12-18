<?php

declare(strict_types=1);

/**
 * Dashboard Phân tích Đánh giá Quán ăn Google Maps (feedia Style · Thang 1 sao -> 5 sao · PhoBERT)
 * - Nhận trực tiếp URL từ Chrome Extension (`?gmaps_url=...&auto_analyze=1`) hoặc dán tay link Chia sẻ.
 * - Dropdown CHỈ hiển thị tối đa 8 quán ăn Google Maps vừa mới xem gần đây (`source_url IS NOT NULL AND last_viewed_at IS NOT NULL`).
 * - Toàn bộ KPI, Sơ đồ cột 5 Khía cạnh × 5 Mức sao, Phân bố sao và Bộ lọc chạy 100% theo thang `1 sao` -> `5 sao`.
 * - Truy vấn trực tiếp MySQL 8.4 (`feedback_db`) và gọi Python FastAPI (`:8000`, `PROVIDER=phobert`, `vinai/phobert-base`).
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\PythonClient;
use App\StoreRepository;

$repo = new StoreRepository();
$pythonClient = new PythonClient();

$requestedCode = isset($_GET['product_code']) && is_string($_GET['product_code']) ? trim($_GET['product_code']) : '';
$incomingGmapsUrl = isset($_GET['gmaps_url']) && is_string($_GET['gmaps_url']) ? trim($_GET['gmaps_url']) : '';
$autoAnalyze = !empty($_GET['auto_analyze']) && $incomingGmapsUrl !== '';

// Khi mở admin.php?product_code=<id>, cập nhật last_viewed_at = NOW() để đưa quán lên vị trí đầu tiên của dropdown
if ($requestedCode !== '') {
    $repo->touchProductViewed($requestedCode);
}

$recentPlaces = $repo->listRecentGmapsPlaces(8);

$selectedCode = $requestedCode;
if ($selectedCode === '' && $recentPlaces !== []) {
    $selectedCode = (string) $recentPlaces[0]['product_code'];
}

$placeDashboard = $selectedCode !== '' ? $repo->getGmapsPlaceDashboard($selectedCode) : null;
if ($placeDashboard === null && $recentPlaces !== []) {
    $selectedCode = (string) $recentPlaces[0]['product_code'];
    $placeDashboard = $repo->getGmapsPlaceDashboard($selectedCode);
}

$aiHealth = $pythonClient->checkHealth();

$initialPayload = json_encode(
    [
        'selected_code' => $selectedCode,
        'recent_places' => $recentPlaces,
        'place_dashboard' => $placeDashboard,
        'ai_health' => $aiHealth,
        'incoming_gmaps_url' => $incomingGmapsUrl,
        'auto_analyze' => $autoAnalyze,
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>feedia — Phân tích Đánh giá Quán ăn Google Maps (PhoBERT)</title>
  <link rel="stylesheet" href="assets/tailwind.min.css" />
  <script src="assets/vendor/lucide.min.js"></script>
  <script src="assets/vendor/chart.umd.min.js"></script>
  <style>
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background-color: #F7F9FB;
      color: #0F172A;
    }
    mark.ev-mark {
      padding: 1px 6px;
      border-radius: 6px;
      font-weight: 700;
      background-color: #FEF08A;
      color: #181A20;
      border-bottom: 2px solid #A5E838;
    }
    mark.ev-positive {
      background-color: #DCFCE7;
      color: #14532D;
      border-bottom: 2px solid #16A34A;
    }
    mark.ev-negative {
      background-color: #FEE2E2;
      color: #7F1D1D;
      border-bottom: 2px solid #EF4444;
    }
    mark.ev-neutral {
      background-color: #FEF3C7;
      color: #78350F;
      border-bottom: 2px solid #EAB308;
    }
    mark.ev-mixed {
      background-color: #EDE9FE;
      color: #4C1D95;
      border-bottom: 2px solid #8B5CF6;
    }
    mark .ev-tag { display: none; }
    .place-dropdown-menu {
      box-shadow: 0 20px 45px rgba(15, 23, 42, 0.14);
    }
  </style>
</head>
<body class="min-h-screen flex">

  <!-- SIDEBAR TRÁI (feedia Style · #A5E838) -->
  <aside class="w-64 bg-white border-r border-[#EEF2F6] hidden lg:flex flex-col justify-between shrink-0 sticky top-0 h-screen">
    <div class="flex flex-col flex-1 overflow-y-auto">
      <!-- Brand -->
      <div class="h-16 px-5 flex items-center gap-2.5 border-b border-[#EEF2F6]">
        <div class="w-9 h-9 rounded-xl bg-[#A5E838] flex items-center justify-center shadow-sm">
          <i data-lucide="map-pin" class="w-5 h-5 text-[#181A20]"></i>
        </div>
        <div class="leading-tight">
          <span class="font-extrabold text-lg tracking-tight text-[#181A20]">feedia</span>
          <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Maps · PhoBERT AI</span>
        </div>
      </div>

      <!-- Main Menu -->
      <div class="p-3 space-y-1">
        <p class="px-3 mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Phân tích Quán ăn</p>
        <button type="button" data-tab="overview" onclick="switchTab('overview')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-bold transition bg-[#A5E838] text-[#181A20] shadow-sm">
          <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
          Tổng quan Quán ăn
        </button>
        <button type="button" data-tab="matrix" onclick="switchTab('matrix')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 hover:bg-[#F7F9FB] transition">
          <i data-lucide="grid-3x3" class="w-4 h-4"></i>
          Ma trận 5 Khía cạnh
        </button>
        <button type="button" data-tab="extension" onclick="switchTab('extension')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 hover:bg-[#F7F9FB] transition">
          <i data-lucide="puzzle" class="w-4 h-4"></i>
          Chrome Extension
        </button>
      </div>

      <!-- Thang màu 5 mức sao -->
      <div class="px-4 py-3 border-t border-[#EEF2F6] space-y-2">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Thang mức sao</p>
        <div class="space-y-1.5 text-xs font-semibold text-slate-600">
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#16A34A"></span><span>5 sao — Rất hài lòng</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#84CC16"></span><span>4 sao — Hài lòng</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#EAB308"></span><span>3 sao — Tạm ổn</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#F97316"></span><span>2 sao — Không hài lòng</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#EF4444"></span><span>1 sao — Rất tệ</span></div>
        </div>
      </div>

      <!-- Data Sources Live Status -->
      <div class="px-4 py-3 border-t border-[#EEF2F6] space-y-2">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Trạng thái Hệ thống</p>
        <div class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center gap-2.5">
          <span class="w-2.5 h-2.5 rounded-full bg-[#16A34A] shrink-0"></span>
          <div class="min-w-0">
            <p class="text-xs font-bold text-slate-800 truncate">MySQL feedback_db</p>
            <p class="text-[11px] text-slate-500">PDO 8.4 Connected</p>
          </div>
        </div>
        <div class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center gap-2.5">
          <span id="ai-dot" class="w-2.5 h-2.5 rounded-full <?= $aiHealth['ready'] ? 'bg-[#16A34A]' : 'bg-[#EF4444]' ?> shrink-0"></span>
          <div class="min-w-0">
            <p class="text-xs font-bold text-slate-800 truncate">PhoBERT AI (:8000)</p>
            <p id="ai-status-text" class="text-[11px] text-slate-500 truncate">
              <?= e($aiHealth['ready'] ? (($aiHealth['provider'] ?? 'phobert') . ' · ' . ($aiHealth['model'] ?? 'vinai/phobert-base')) : 'Offline / Chưa sẵn sàng') ?>
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom CTA -->
    <div class="p-3.5 border-t border-[#EEF2F6] space-y-2">
      <a href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer"
        class="w-full flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition">
        <i data-lucide="map" class="w-4 h-4 text-[#A5E838]"></i>
        Mở Google Maps ↗
      </a>
    </div>
  </aside>

  <!-- MAIN AREA -->
  <div class="flex-1 flex flex-col min-w-0">
    <!-- TOP HEADER: Dropdown Quán vừa xem + Thanh dán link Chia sẻ + Đồng bộ lại + Xuất CSV -->
    <header class="bg-white/95 backdrop-blur border-b border-[#EEF2F6] px-4 sm:px-6 lg:px-8 py-3 sticky top-0 z-30">
      <div class="max-w-[1440px] mx-auto flex flex-wrap items-center justify-between gap-3">
        <!-- Dropdown CHỈ hiển thị quán ăn Google Maps vừa mới xem -->
        <div class="relative flex items-center gap-2.5 min-w-0">
          <button id="place-dropdown-btn" type="button" onclick="togglePlaceDropdown()"
            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] hover:border-slate-300 text-xs sm:text-sm font-extrabold text-[#181A20] max-w-[320px] sm:max-w-[380px] transition">
            <span class="shrink-0">📍</span>
            <span id="place-dropdown-label" class="truncate">Chưa có quán vừa xem</span>
            <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500 shrink-0"></i>
          </button>

          <div id="place-dropdown-menu"
            class="hidden place-dropdown-menu absolute left-0 top-full mt-2 w-80 sm:w-96 bg-white rounded-2xl border border-[#EEF2F6] p-2 z-50">
            <div class="px-3 py-2 border-b border-[#EEF2F6] flex items-center justify-between">
              <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Quán ăn vừa mới xem (tối đa 8)</span>
              <span id="recent-places-count" class="text-[11px] font-bold text-slate-500">0 quán</span>
            </div>
            <div id="place-dropdown-list" class="max-h-80 overflow-y-auto divide-y divide-[#F1F5F9] mt-1"></div>
          </div>
        </div>

        <!-- Thanh dán link Chia sẻ Google Maps + Nút Phân tích + Đồng bộ lại + Xuất CSV -->
        <form id="gmaps-url-form" onsubmit="handleUrlSubmit(event)" class="flex-1 min-w-[260px] max-w-2xl flex items-center gap-2">
          <div class="relative flex-1">
            <i data-lucide="link" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input id="gmaps-url-input" type="url" required
              value="<?= e($incomingGmapsUrl) ?>"
              placeholder="Dán link Chia sẻ Google Maps (https://maps.app.goo.gl/... hoặc /maps/place/...)"
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#A5E838]" />
          </div>
          <button type="submit"
            class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#A5E838] hover:bg-[#95D82C] text-[#181A20] text-xs font-extrabold shadow-sm transition">
            <i data-lucide="zap" class="w-3.5 h-3.5"></i>
            Phân tích
          </button>
          <button id="btn-force-sync" type="button" onclick="handleForceRefresh()"
            title="Cào mới lại đánh giá từ Google Maps (bỏ qua cache 24h)"
            class="hidden shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#EEF2F6] bg-white hover:bg-[#F7F9FB] text-xs font-bold text-slate-700 transition">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
            <span class="hidden sm:inline">Đồng bộ lại</span>
          </button>
          <a id="btn-export-csv" href="export.php"
            class="hidden shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition">
            <i data-lucide="download" class="w-3.5 h-3.5 text-[#A5E838]"></i>
            <span class="hidden sm:inline">Xuất CSV</span>
          </a>
        </form>
      </div>

      <!-- Mobile Tab Bar -->
      <div class="lg:hidden flex items-center gap-1.5 mt-2.5 pt-2.5 border-t border-[#EEF2F6]">
        <button type="button" onclick="switchTab('overview')" class="px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20] text-xs font-bold">Tổng quan</button>
        <button type="button" onclick="switchTab('matrix')" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">Ma trận 5 Khía cạnh</button>
        <button type="button" onclick="switchTab('extension')" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">Extension</button>
      </div>
    </header>

    <!-- TOAST -->
    <div id="admin-toast" class="fixed top-20 right-5 z-[100] flex flex-col gap-2 max-w-md w-full pointer-events-none px-4 sm:px-0"></div>

    <!-- CONTENT -->
    <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-[1440px] w-full mx-auto space-y-6">

      <!-- =============================================================== -->
      <!-- EMPTY STATE: KHI CHƯA CÓ QUÁN NÀO TRONG LỊCH SỬ VỪA XEM -->
      <!-- =============================================================== -->
      <section id="empty-place-onboarding" class="hidden bg-white rounded-2xl border border-[#EEF2F6] p-8 sm:p-12 text-center space-y-6">
        <div class="w-16 h-16 rounded-2xl bg-[#A5E838]/30 text-[#181A20] mx-auto flex items-center justify-center">
          <i data-lucide="map-pinned" class="w-8 h-8"></i>
        </div>
        <div class="max-w-2xl mx-auto space-y-2">
          <span class="inline-block px-3 py-1 rounded-full bg-[#A5E838]/30 text-[#365314] text-[11px] font-extrabold uppercase tracking-wider">
            Google Maps · Playwright · PhoBERT (vinai/phobert-base)
          </span>
          <h1 class="text-2xl sm:text-3xl font-extrabold text-[#181A20]">
            Chưa có quán ăn nào trong danh sách vừa xem
          </h1>
          <p class="text-sm text-slate-600 leading-relaxed">
            Bắt đầu phân tích ngay bất kỳ quán ăn nào tại Việt Nam trên thang <strong>1 sao → 5 sao</strong> theo 5 khía cạnh tiếng Việt chuẩn bằng một trong hai cách dưới đây:
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl mx-auto text-left">
          <div class="p-5 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-2">
            <div class="flex items-center gap-2 font-extrabold text-sm text-[#181A20]">
              <span class="w-6 h-6 rounded-lg bg-[#A5E838] flex items-center justify-center text-xs">1</span>
              Bấm nút trên Google Maps qua Chrome Extension
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
              Mở <code>chrome://extensions</code> → bật <strong>Developer mode</strong> → bấm <strong>Load unpacked</strong> chọn thư mục <code>D:\BTL_GP6\chrome-extension</code>. Khi xem một quán trên Google Maps, bấm nút <strong>⚡ Phân tích đánh giá (AI)</strong>.
            </p>
          </div>
          <div class="p-5 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-2">
            <div class="flex items-center gap-2 font-extrabold text-sm text-[#181A20]">
              <span class="w-6 h-6 rounded-lg bg-[#181A20] text-[#A5E838] flex items-center justify-center text-xs">2</span>
              Dán link Chia sẻ Google Maps vào ô phía trên
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
              Bấm <strong>Chia sẻ</strong> trên quán ăn Google Maps để lấy link dạng <code>https://maps.app.goo.gl/...</code> hoặc copy trực tiếp URL <code>/maps/place/...</code>, dán vào ô trên cùng rồi bấm <strong>Phân tích</strong>.
            </p>
          </div>
        </div>
      </section>

      <!-- =============================================================== -->
      <!-- DASHBOARD QUÁN ĂN ĐANG CHỌN -->
      <!-- =============================================================== -->
      <div id="active-place-wrapper" class="hidden space-y-6">

        <!-- Banner Thông tin Quán ăn đang xem -->
        <section id="place-banner" class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-wrap items-center justify-between gap-4"></section>

        <!-- TAB 1: TỔNG QUAN QUÁN ĂN -->
        <div id="tab-overview" class="space-y-6">
          <!-- Hàng 1: 4 Thẻ KPI (lọc riêng cho quán đang chọn) -->
          <section id="kpi-cards-root" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4"></section>

          <!-- Hàng 2: Sơ đồ cột 5 Khía cạnh × 5 Mức sao (8/12) + Phân bố mức sao của quán (4/12) -->
          <section class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <div class="xl:col-span-8 bg-white rounded-2xl border border-[#EEF2F6] p-6">
              <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                  <h2 class="text-base font-extrabold text-[#181A20]">Phân tích 5 Khía cạnh theo Mức sao (1 sao → 5 sao)</h2>
                  <p class="text-xs text-slate-500">PhoBERT (<code>vinai/phobert-base</code>) trích xuất khía cạnh · Bấm trực tiếp vào bất kỳ cột sao nào để lọc câu gốc bên dưới</p>
                </div>
                <div class="inline-flex bg-[#F7F9FB] p-1 rounded-xl border border-[#EEF2F6] text-xs font-bold">
                  <button id="btn-mode-grouped" type="button" onclick="setBarChartMode('grouped')"
                    class="px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]">Cột Nhóm</button>
                  <button id="btn-mode-stacked" type="button" onclick="setBarChartMode('stacked')"
                    class="px-3 py-1.5 rounded-lg text-slate-600">Cột Chồng</button>
                </div>
              </div>
              <div class="h-80 relative">
                <canvas id="aspect-star-chart"></canvas>
              </div>
            </div>

            <div class="xl:col-span-4 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between gap-4">
              <div>
                <h2 class="text-base font-extrabold text-[#181A20]">Phân bố Mức sao của quán</h2>
                <p class="text-xs text-slate-500">Bấm vào thanh mức sao để lọc nhanh danh sách bài đánh giá</p>
              </div>
              <div class="h-44 relative">
                <canvas id="star-dist-chart"></canvas>
              </div>
              <div id="star-dist-list" class="space-y-1.5 pt-2 border-t border-[#EEF2F6]"></div>
            </div>
          </section>

          <!-- Hàng 3: Danh sách bài đánh giá Google Maps (8/12) + Điểm cần cải thiện 1★-2★ (4/12) -->
          <section class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <div id="reviews-anchor" class="xl:col-span-8 bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2 class="text-base font-extrabold text-[#181A20]">Danh sách Bài đánh giá Google Maps</h2>
                  <p class="text-xs text-slate-500">Tô đậm <code>&lt;mark&gt;</code> cụm bằng chứng PhoBERT · Bấm vào thẻ để xem / chỉnh sửa nhãn</p>
                </div>
                <div class="relative w-full sm:w-64">
                  <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                  <input id="review-search-input" type="search" oninput="renderReviewsList()"
                    placeholder="Tìm từ khóa, tác giả..."
                    class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#A5E838]" />
                </div>
              </div>

              <!-- Thanh lọc sao: Tất cả | 5 sao | 4 sao | 3 sao | 2 sao | 1 sao -->
              <div class="space-y-2.5">
                <div id="star-filter-bar" class="flex flex-wrap items-center gap-1.5"></div>
                <div id="aspect-filter-bar" class="flex flex-wrap items-center gap-1.5"></div>
              </div>

              <!-- Banner trạng thái lọc drill-down khi bấm từ biểu đồ -->
              <div id="drilldown-banner" class="hidden px-4 py-2.5 rounded-xl bg-[#A5E838]/25 border border-[#A5E838] flex items-center justify-between gap-2 text-xs">
                <span id="drilldown-banner-text" class="font-bold text-[#181A20]"></span>
                <button type="button" onclick="clearAllFilters()" class="px-2.5 py-1 rounded-lg bg-[#181A20] text-white font-bold text-[11px]">Xóa lọc</button>
              </div>

              <div id="reviews-list-root" class="space-y-3"></div>
            </div>

            <!-- Cột phải: Đề xuất cải thiện theo mức 1★–2★ + Xuất CSV -->
            <div class="xl:col-span-4 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between gap-5">
              <div class="space-y-4">
                <div class="flex items-center gap-2.5">
                  <div class="w-9 h-9 rounded-xl bg-[#A5E838] flex items-center justify-center">
                    <i data-lucide="sparkles" class="w-4 h-4 text-[#181A20]"></i>
                  </div>
                  <div>
                    <h2 class="text-base font-extrabold text-[#181A20]">Điểm cần cải thiện (1★–2★)</h2>
                    <p class="text-xs text-slate-500">Tổng hợp tự động từ khía cạnh bị chấm 1–2 sao</p>
                  </div>
                </div>
                <div id="insights-root" class="space-y-3"></div>
              </div>

              <div class="pt-4 border-t border-[#EEF2F6] space-y-2">
                <a id="sidebar-export-csv" href="export.php"
                  class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-[#A5E838] hover:bg-[#95D82C] text-[#181A20] font-extrabold text-xs sm:text-sm shadow-sm transition">
                  <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                  Xuất CSV quán này (UTF-8 BOM)
                </a>
                <p class="text-[11px] text-slate-400 text-center">
                  Gồm đủ 7 cột: Tên quán, Tác giả, Số sao, Khía cạnh (PhoBERT), Bằng chứng, Nội dung, Thời gian.
                </p>
              </div>
            </div>
          </section>
        </div>

        <!-- TAB 2: MA TRẬN 5 KHÍA CẠNH × 5 MỨC SAO -->
        <div id="tab-matrix" class="hidden space-y-6">
          <section class="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
            <div>
              <h2 class="text-base font-extrabold text-[#181A20]">Bảng Ma trận 5 Khía cạnh × 5 Mức sao (1 sao → 5 sao)</h2>
              <p class="text-xs text-slate-500">Bấm vào bất kỳ ô số đếm nào để chuyển ngay sang danh sách bài đánh giá tương ứng kèm bằng chứng <code>evidence</code>.</p>
            </div>
            <div id="aspect-matrix-table" class="overflow-x-auto"></div>
          </section>
        </div>
      </div>

      <!-- TAB 3: HƯỚNG DẪN CHROME EXTENSION (Luôn mở được kể cả khi chưa có quán) -->
      <div id="tab-extension" class="hidden space-y-6">
        <section class="bg-white rounded-2xl border border-[#EEF2F6] p-6 sm:p-8 space-y-5">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-[#A5E838] flex items-center justify-center">
              <i data-lucide="puzzle" class="w-6 h-6 text-[#181A20]"></i>
            </div>
            <div>
              <h2 class="text-lg font-extrabold text-[#181A20]">Cài đặt Chrome Extension trên Google Maps thật</h2>
              <p class="text-xs text-slate-500">Manifest V3 · Thư mục <code>D:\BTL_GP6\chrome-extension\</code></p>
            </div>
          </div>

          <ol class="space-y-3 text-sm text-slate-700 list-decimal pl-5">
            <li>Mở trình duyệt Google Chrome, gõ vào thanh địa chỉ: <code>chrome://extensions</code>.</li>
            <li>Bật công tắc <strong>Developer mode (Chế độ dành cho nhà phát triển)</strong> ở góc trên bên phải.</li>
            <li>Bấm nút <strong>Load unpacked (Tải tiện ích đã giải nén)</strong> và chọn thư mục <code>D:\BTL_GP6\chrome-extension</code>.</li>
            <li>Truy cập <a href="https://www.google.com/maps" target="_blank" class="text-emerald-700 font-bold underline">Google Maps</a>, chọn bất kỳ quán ăn nào (URL chứa <code>/maps/place/</code>).</li>
            <li>Bấm nút xanh chanh <strong>⚡ Phân tích đánh giá (AI)</strong> ngay thanh hành động của quán (hoặc mở Popup tiện ích để bật công tắc ẩn các nút thừa).</li>
          </ol>
        </section>
      </div>

    </main>
  </div>

  <!-- MODAL TIẾN TRÌNH CÀO PLAYWRIGHT -> PHOBERT -> MYSQL -->
  <div id="progress-modal" class="hidden fixed inset-0 z-[90] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-[#EEF2F6] overflow-hidden">
      <div class="px-6 py-4 bg-[#181A20] text-white flex items-center justify-between">
        <div class="flex items-center gap-2.5">
          <span class="w-8 h-8 rounded-xl bg-[#A5E838] text-[#181A20] flex items-center justify-center font-black">⚡</span>
          <div>
            <h3 class="font-extrabold text-sm">Đang phân tích Quán ăn Google Maps</h3>
            <p class="text-[11px] text-slate-300">Playwright Scraper → PhoBERT (vinai/phobert-base) → MySQL</p>
          </div>
        </div>
        <button id="btn-close-progress" type="button" onclick="closeProgressModal()" class="text-slate-400 hover:text-white p-1">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>

      <div class="p-6 space-y-5">
        <div class="space-y-2">
          <div class="flex items-center justify-between text-xs font-extrabold">
            <span id="progress-step-msg" class="text-slate-800">Đang khởi tạo tiến trình...</span>
            <span id="progress-pct-text" class="text-[#16A34A]">5%</span>
          </div>
          <div class="w-full h-3 rounded-full bg-slate-100 overflow-hidden">
            <div id="progress-bar-fill" class="h-full rounded-full bg-[#A5E838] transition-all duration-500" style="width: 5%"></div>
          </div>
        </div>

        <div class="grid grid-cols-3 gap-2 text-center text-[11px] font-bold">
          <div id="stage-1" class="p-2.5 rounded-xl border border-[#A5E838] bg-[#A5E838]/20 text-[#181A20]">1. Playwright Cào Maps</div>
          <div id="stage-2" class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] text-slate-400">2. PhoBERT 5 Khía cạnh</div>
          <div id="stage-3" class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] text-slate-400">3. Lưu MySQL &amp; Biểu đồ</div>
        </div>

        <div id="progress-error-box" class="hidden p-3.5 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700 font-semibold space-y-2">
          <p id="progress-error-text"></p>
          <div class="flex items-center justify-end gap-2">
            <button type="button" onclick="closeProgressModal()" class="px-3 py-1.5 rounded-lg bg-white border border-red-200 text-red-700 font-bold">Đóng</button>
            <button type="button" onclick="retryLastAnalyze()" class="px-3.5 py-1.5 rounded-lg bg-red-600 text-white font-bold">Thử lại</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- DRAWER CHI TIẾT BÀI ĐÁNH GIÁ (Xem bằng chứng, sửa/xác nhận nhãn khía cạnh, phản hồi) -->
  <div id="feedback-drawer" onclick="closeDrawer()" class="hidden fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex justify-end">
    <aside onclick="event.stopPropagation()" class="w-full max-w-xl bg-white h-full shadow-2xl border-l border-[#EEF2F6] flex flex-col overflow-hidden">
      <div class="px-6 py-4 border-b border-[#EEF2F6] bg-[#F7F9FB] flex items-center justify-between">
        <div>
          <h3 id="drawer-title" class="font-extrabold text-sm text-[#181A20]">Chi tiết đánh giá</h3>
          <p id="drawer-subtitle" class="text-xs text-slate-500"></p>
        </div>
        <button type="button" onclick="closeDrawer()" class="p-2 rounded-xl text-slate-500 hover:bg-slate-200/70">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>
      <div id="drawer-body" class="flex-1 overflow-y-auto p-6 space-y-5"></div>
    </aside>
  </div>

  <script>
    let STATE = <?= $initialPayload ?>;
    let activeTab = 'overview';
    let barChartMode = 'grouped'; // 'grouped' | 'stacked'
    let starFilter = 0;           // 0 = Tất cả, 1..5 = lọc đúng số sao
    let topicFilter = 0;          // 0 = Tất cả khía cạnh, >0 = topic_id
    let openReviewId = null;
    let aspectChartInstance = null;
    let starDistChartInstance = null;
    let activePollTimer = null;
    let lastAnalyzeParams = null;

    const STAR_COLORS = {
      5: '#16A34A',
      4: '#84CC16',
      3: '#EAB308',
      2: '#F97316',
      1: '#EF4444',
    };

    const STAR_BADGE_STYLES = {
      5: 'background:#DCFCE7;color:#14532D;border-color:#86EFAC;',
      4: 'background:#ECFCCB;color:#365314;border-color:#BEF264;',
      3: 'background:#FEF9C3;color:#713F12;border-color:#FDE047;',
      2: 'background:#FFEDD5;color:#7C2D12;border-color:#FDBA74;',
      1: 'background:#FEE2E2;color:#7F1D1D;border-color:#FCA5A5;',
    };

    function esc(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function toast(type, title, desc = '') {
      const root = document.getElementById('admin-toast');
      const cls = type === 'error'
        ? 'bg-red-600 text-white border-red-700'
        : type === 'warning'
        ? 'bg-amber-500 text-slate-950 border-amber-600'
        : 'bg-[#181A20] text-white border-slate-700';
      const el = document.createElement('div');
      el.className = `pointer-events-auto px-4 py-3 rounded-xl border shadow-xl text-xs ${cls}`;
      el.innerHTML = `<p class="font-bold">${esc(title)}</p>${desc ? `<p class="opacity-85 mt-0.5">${esc(desc)}</p>` : ''}`;
      root.appendChild(el);
      setTimeout(() => el.remove(), 4500);
    }

    function togglePlaceDropdown() {
      document.getElementById('place-dropdown-menu').classList.toggle('hidden');
    }

    document.addEventListener('click', (ev) => {
      const btn = document.getElementById('place-dropdown-btn');
      const menu = document.getElementById('place-dropdown-menu');
      if (menu && !menu.classList.contains('hidden') && !btn.contains(ev.target) && !menu.contains(ev.target)) {
        menu.classList.add('hidden');
      }
    });

    function switchTab(tab) {
      activeTab = tab;
      document.querySelectorAll('.nav-tab').forEach(btn => {
        const isAct = btn.dataset.tab === tab;
        btn.className = `nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm transition ${
          isAct ? 'bg-[#A5E838] text-[#181A20] font-bold shadow-sm' : 'text-slate-600 hover:bg-[#F7F9FB] font-semibold'
        }`;
      });

      const hasPlace = !!STATE.place_dashboard;
      document.getElementById('tab-extension').classList.toggle('hidden', tab !== 'extension');
      if (tab === 'extension') {
        document.getElementById('empty-place-onboarding').classList.add('hidden');
        document.getElementById('active-place-wrapper').classList.add('hidden');
      } else {
        document.getElementById('empty-place-onboarding').classList.toggle('hidden', hasPlace);
        document.getElementById('active-place-wrapper').classList.toggle('hidden', !hasPlace);
        document.getElementById('tab-overview').classList.toggle('hidden', tab !== 'overview');
        document.getElementById('tab-matrix').classList.toggle('hidden', tab !== 'matrix');
        if (hasPlace && tab === 'overview') {
          renderAspectStarChart();
          renderStarDistribution();
        }
      }
    }

    function renderDropdown() {
      const places = STATE.recent_places || [];
      const active = STATE.place_dashboard ? STATE.place_dashboard.place : null;
      const lbl = document.getElementById('place-dropdown-label');
      const cnt = document.getElementById('recent-places-count');
      const listEl = document.getElementById('place-dropdown-list');

      cnt.textContent = `${places.length} quán`;

      if (active) {
        const starVal = active.external_rating != null ? active.external_rating.toFixed(1) : (STATE.place_dashboard.kpis.avg_rating || 0).toFixed(1);
        lbl.textContent = `${active.name} (${starVal}★)`;
      } else {
        lbl.textContent = 'Chưa có quán vừa xem';
      }

      if (places.length === 0) {
        listEl.innerHTML = `
          <div class="p-4 text-center text-xs text-slate-500">
            Chưa có quán Google Maps nào trong lịch sử vừa xem.<br/>Dán link Chia sẻ ở ô bên cạnh để bắt đầu.
          </div>`;
        return;
      }

      listEl.innerHTML = places.map(p => {
        const isCurrent = active && p.product_code === active.product_code;
        const ratingTxt = p.display_rating > 0 ? `${Number(p.display_rating).toFixed(1)}★` : '—';
        return `
          <a href="admin.php?product_code=${encodeURIComponent(p.product_code)}"
            class="flex items-start justify-between gap-2 px-3 py-2.5 rounded-xl transition ${isCurrent ? 'bg-[#A5E838]/25' : 'hover:bg-[#F7F9FB]'}">
            <div class="min-w-0">
              <p class="text-xs font-extrabold text-[#181A20] truncate">${esc(p.name)}</p>
              <p class="text-[11px] text-slate-500 truncate mt-0.5">${esc(p.address || p.product_code)}</p>
            </div>
            <div class="shrink-0 text-right">
              <span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-extrabold bg-[#181A20] text-[#A5E838]">${esc(ratingTxt)}</span>
              <span class="block text-[10px] text-slate-400 mt-0.5">${p.total_reviews} bài</span>
            </div>
          </a>`;
      }).join('');
    }

    function renderPlaceBanner() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const p = pd.place;
      const k = pd.kpis;
      const exportUrl = `export.php?product_code=${encodeURIComponent(p.product_code)}`;

      document.getElementById('btn-force-sync').classList.remove('hidden');
      const topExport = document.getElementById('btn-export-csv');
      topExport.href = exportUrl;
      topExport.classList.remove('hidden');
      document.getElementById('sidebar-export-csv').href = exportUrl;

      document.getElementById('place-banner').innerHTML = `
        <div class="flex items-center gap-4 min-w-0">
          ${p.image_url
            ? `<img src="${esc(p.image_url)}" alt="${esc(p.name)}" class="w-16 h-16 rounded-2xl object-cover border border-[#EEF2F6] shrink-0" />`
            : `<div class="w-16 h-16 rounded-2xl bg-[#A5E838]/25 text-[#181A20] flex items-center justify-center shrink-0"><i data-lucide="utensils" class="w-7 h-7"></i></div>`
          }
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="text-lg sm:text-xl font-extrabold text-[#181A20] truncate">${esc(p.name)}</h1>
              <span class="px-2.5 py-0.5 rounded-full bg-[#181A20] text-[#A5E838] text-xs font-extrabold">${k.avg_rating.toFixed(1)} / 5.0 ★</span>
              ${k.low_sample_warning ? `<span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">⚠ Mẫu nhỏ (&lt; 5 bài đánh giá)</span>` : ''}
            </div>
            <p class="text-xs text-slate-500 mt-1 truncate">${esc(p.address || 'Địa chỉ đồng bộ từ Google Maps')}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">
              Mã quán: <code>${esc(p.product_code)}</code>
              ${p.last_synced_at ? ` · Đồng bộ lần cuối: <strong>${esc(p.last_synced_at)}</strong>` : ''}
            </p>
          </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          ${p.source_url ? `
            <a href="${esc(p.source_url)}" target="_blank" rel="noopener noreferrer"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
              <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
              Mở trên Maps
            </a>` : ''}
        </div>`;
    }

    function renderKpis() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const k = pd.kpis;

      document.getElementById('kpi-cards-root').innerHTML = `
        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Tổng đánh giá của quán</span>
            <div class="w-9 h-9 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] flex items-center justify-center">
              <i data-lucide="message-square-text" class="w-4 h-4 text-slate-700"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-2">
            <span class="text-3xl font-extrabold text-[#181A20]">${k.total_reviews}</span>
            <span class="text-xs font-bold text-slate-500">bài đã cào</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">PhoBERT tìm thấy <strong class="text-[#181A20]">${k.total_mentions}</strong> lượt nhắc khía cạnh</p>
        </div>

        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">4–5 sao vs 1–2 sao</span>
            <span class="text-xs font-bold text-slate-500">${k.count_4_5} / ${k.count_1_2} bài</span>
          </div>
          <div class="mt-3 flex items-baseline justify-between">
            <div><span class="text-3xl font-extrabold" style="color:#16A34A">${k.pct_4_5}%</span> <span class="text-xs font-bold text-slate-400">4★–5★</span></div>
            <div><span class="text-xl font-extrabold" style="color:#EF4444">${k.pct_1_2}%</span> <span class="text-xs font-bold text-slate-400">1★–2★</span></div>
          </div>
          <div class="mt-3 w-full h-2.5 rounded-full bg-slate-100 overflow-hidden flex">
            <div style="width:${k.pct_4_5}%;background:#16A34A"></div>
            <div style="width:${k.pct_3}%;background:#EAB308"></div>
            <div style="width:${k.pct_1_2}%;background:#EF4444"></div>
          </div>
        </div>

        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Điểm sao trung bình</span>
            <div class="w-9 h-9 rounded-xl bg-[#A5E838]/30 flex items-center justify-center">
              <i data-lucide="star" class="w-4 h-4 text-[#365314]"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-1.5">
            <span class="text-3xl font-extrabold text-[#181A20]">${k.avg_rating.toFixed(1)}</span>
            <span class="text-base font-bold text-slate-400">/ 5.0 ★</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            ${k.external_rating != null ? `Điểm tổng Google Maps: <strong class="text-slate-800">${k.external_rating.toFixed(1)} ★</strong>` : `Tính từ ${k.total_reviews} bài đánh giá thực tế`}
          </p>
        </div>

        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Đánh giá cần chú ý (1★–2★)</span>
            <div class="w-9 h-9 rounded-xl ${k.low_star_count > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'} flex items-center justify-center">
              <i data-lucide="alert-triangle" class="w-4 h-4"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-2">
            <span class="text-3xl font-extrabold" style="color:${k.low_star_count > 0 ? '#EF4444' : '#16A34A'}">${k.low_star_count}</span>
            <span class="text-xs font-bold text-slate-500">bài 1–2 sao</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            ${k.low_sample_warning ? '<strong class="text-amber-700">Cảnh báo: Quán có dưới 5 bài đánh giá</strong>' : `Gồm ${k.star_only_count} bài chỉ chấm sao`}
          </p>
        </div>`;
    }

    function setBarChartMode(mode) {
      barChartMode = mode;
      const gBtn = document.getElementById('btn-mode-grouped');
      const sBtn = document.getElementById('btn-mode-stacked');
      gBtn.className = mode === 'grouped' ? 'px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]' : 'px-3 py-1.5 rounded-lg text-slate-600';
      sBtn.className = mode === 'stacked' ? 'px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]' : 'px-3 py-1.5 rounded-lg text-slate-600';
      renderAspectStarChart();
    }

    function renderAspectStarChart() {
      const pd = STATE.place_dashboard;
      const canvas = document.getElementById('aspect-star-chart');
      if (!pd || !canvas || typeof Chart === 'undefined') return;

      if (aspectChartInstance) {
        aspectChartInstance.destroy();
      }

      const matrix = pd.aspect_star_matrix || [];
      const labels = matrix.map(m => m.topic_name);
      const starOrder = [5, 4, 3, 2, 1];
      const isStacked = barChartMode === 'stacked';

      const datasets = starOrder.map(st => ({
        label: `${st} sao`,
        data: matrix.map(m => (m.stars && m.stars[st]) ? Number(m.stars[st]) : 0),
        backgroundColor: STAR_COLORS[st],
        borderRadius: isStacked ? 3 : 6,
        borderSkipped: false,
        maxBarThickness: isStacked ? 48 : 20,
      }));

      aspectChartInstance = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: { labels, datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'nearest', intersect: true },
          plugins: {
            legend: {
              position: 'top',
              labels: { boxWidth: 12, usePointStyle: true, pointStyle: 'rectRounded', font: { size: 12, weight: 'bold' } }
            },
            tooltip: {
              callbacks: {
                label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y} bài đánh giá (bấm để xem câu gốc)`
              }
            }
          },
          scales: {
            x: {
              stacked: isStacked,
              grid: { display: false },
              ticks: { font: { size: 11, weight: 'bold' } }
            },
            y: {
              stacked: isStacked,
              beginAtZero: true,
              ticks: { precision: 0, stepSize: 1 },
              grid: { color: '#F1F5F9' }
            }
          },
          onHover: (event, elements) => {
            if (event.native && event.native.target) {
              event.native.target.style.cursor = elements.length > 0 ? 'pointer' : 'default';
            }
          },
          onClick: (_event, elements) => {
            if (!elements || elements.length === 0) return;
            const el = elements[0];
            const aspectRow = matrix[el.index];
            const clickedStar = starOrder[el.datasetIndex];
            if (!aspectRow) return;
            applyDrilldownFilter(aspectRow.topic_id, clickedStar, true);
          }
        }
      });
    }

    function renderStarDistribution() {
      const pd = STATE.place_dashboard;
      const canvas = document.getElementById('star-dist-chart');
      const listRoot = document.getElementById('star-dist-list');
      if (!pd || !canvas) return;

      const dist = pd.star_distribution || [];
      if (starDistChartInstance) {
        starDistChartInstance.destroy();
      }

      if (typeof Chart !== 'undefined') {
        starDistChartInstance = new Chart(canvas.getContext('2d'), {
          type: 'bar',
          data: {
            labels: dist.map(d => d.label),
            datasets: [{
              label: 'Số bài',
              data: dist.map(d => d.count),
              backgroundColor: dist.map(d => STAR_COLORS[d.star]),
              borderRadius: 6,
              barThickness: 18,
            }]
          },
          options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: {
                callbacks: {
                  label: (ctx) => {
                    const item = dist[ctx.dataIndex];
                    return `${item.count} bài (${item.pct}%)`;
                  }
                }
              }
            },
            scales: {
              x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#F1F5F9' } },
              y: { grid: { display: false }, ticks: { font: { size: 11, weight: 'bold' } } }
            },
            onClick: (_ev, els) => {
              if (!els || els.length === 0) return;
              const item = dist[els[0].index];
              if (item) applyDrilldownFilter(0, item.star, true);
            }
          }
        });
      }

      listRoot.innerHTML = dist.map(d => `
        <button type="button" onclick="applyDrilldownFilter(0, ${d.star}, true)"
          class="w-full flex items-center justify-between text-xs px-2 py-1 rounded-lg hover:bg-[#F7F9FB] transition ${starFilter === d.star ? 'bg-[#F7F9FB] font-extrabold' : 'font-semibold text-slate-600'}">
          <span class="inline-flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full" style="background:${STAR_COLORS[d.star]}"></span>
            ${esc(d.label)}
          </span>
          <span><strong>${d.count}</strong> bài <span class="text-slate-400">(${d.pct}%)</span></span>
        </button>`).join('');
    }

    function renderAspectMatrixTable() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const matrix = pd.aspect_star_matrix || [];
      const root = document.getElementById('aspect-matrix-table');

      root.innerHTML = `
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="border-b border-[#EEF2F6] text-[11px] font-extrabold uppercase text-slate-400">
              <th class="py-3 pr-4">Khía cạnh (PhoBERT)</th>
              <th class="py-3 px-2 text-center" style="color:#16A34A">5 sao</th>
              <th class="py-3 px-2 text-center" style="color:#65A30D">4 sao</th>
              <th class="py-3 px-2 text-center" style="color:#CA8A04">3 sao</th>
              <th class="py-3 px-2 text-center" style="color:#EA580C">2 sao</th>
              <th class="py-3 px-2 text-center" style="color:#DC2626">1 sao</th>
              <th class="py-3 px-2 text-center">TB sao</th>
              <th class="py-3 pl-2 text-center">Tổng</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#EEF2F6]">
            ${matrix.map(m => `
              <tr class="hover:bg-[#FAFBFD]">
                <td class="py-3 pr-4 font-extrabold text-sm text-[#181A20]">${esc(m.topic_name)}</td>
                ${[5, 4, 3, 2, 1].map(st => {
                  const v = (m.stars && m.stars[st]) ? Number(m.stars[st]) : 0;
                  return `
                    <td class="py-2.5 px-2 text-center">
                      <button type="button" ${v === 0 ? 'disabled' : ''} onclick="jumpFromMatrix(${m.topic_id}, ${st})"
                        class="min-w-[46px] px-2.5 py-1.5 rounded-xl font-extrabold border transition ${v > 0 ? 'hover:scale-105 cursor-pointer' : 'bg-slate-50 text-slate-300 border-transparent'}"
                        style="${v > 0 ? STAR_BADGE_STYLES[st] : ''}">${v}</button>
                    </td>`;
                }).join('')}
                <td class="py-2.5 px-2 text-center font-extrabold text-slate-700">${m.total > 0 ? m.avg_star.toFixed(1) + '★' : '—'}</td>
                <td class="py-2.5 pl-2 text-center">
                  <button type="button" ${m.total === 0 ? 'disabled' : ''} onclick="jumpFromMatrix(${m.topic_id}, 0)"
                    class="min-w-[46px] px-2.5 py-1.5 rounded-xl font-extrabold ${m.total > 0 ? 'bg-[#A5E838]/40 text-[#181A20] hover:bg-[#A5E838]' : 'bg-slate-50 text-slate-300'}">${m.total}</button>
                </td>
              </tr>`).join('')}
          </tbody>
        </table>`;
    }

    function jumpFromMatrix(tid, st) {
      switchTab('overview');
      applyDrilldownFilter(tid, st, true);
    }

    function renderFilterBars() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const distByStar = {};
      (pd.star_distribution || []).forEach(d => { distByStar[d.star] = d.count; });

      const starBar = document.getElementById('star-filter-bar');
      starBar.innerHTML = [
        `<button type="button" onclick="setStarFilter(0)" class="px-3 py-1.5 rounded-xl text-xs font-extrabold border transition ${starFilter === 0 ? 'bg-[#181A20] text-[#A5E838] border-[#181A20]' : 'bg-white text-slate-600 border-[#EEF2F6] hover:bg-[#F7F9FB]'}">Tất cả (${pd.kpis.total_reviews})</button>`
      ].concat([5, 4, 3, 2, 1].map(st => {
        const active = starFilter === st;
        const cnt = distByStar[st] || 0;
        return `
          <button type="button" onclick="setStarFilter(${st})"
            class="px-3 py-1.5 rounded-xl text-xs font-extrabold border transition"
            style="${active ? `background:${STAR_COLORS[st]};color:#fff;border-color:${STAR_COLORS[st]};` : 'background:#fff;color:#475569;border-color:#EEF2F6;'}">
            ${st} sao (${cnt})
          </button>`;
      })).join('');

      const matrix = pd.aspect_star_matrix || [];
      const aspectBar = document.getElementById('aspect-filter-bar');
      aspectBar.innerHTML = [
        `<button type="button" onclick="setTopicFilter(0)" class="px-3 py-1 rounded-lg text-[11px] font-bold border transition ${topicFilter === 0 ? 'bg-[#A5E838] text-[#181A20] border-[#A5E838]' : 'bg-[#F7F9FB] text-slate-600 border-[#EEF2F6]'}">Tất cả 5 khía cạnh</button>`
      ].concat(matrix.map(m => {
        const active = topicFilter === m.topic_id;
        return `
          <button type="button" onclick="setTopicFilter(${m.topic_id})"
            class="px-3 py-1 rounded-lg text-[11px] font-bold border transition ${active ? 'bg-[#A5E838] text-[#181A20] border-[#A5E838]' : 'bg-[#F7F9FB] text-slate-600 border-[#EEF2F6] hover:border-slate-300'}">
            ${esc(m.topic_name)} (${m.total})
          </button>`;
      })).join('');

      // Banner drill-down
      const banner = document.getElementById('drilldown-banner');
      if (starFilter > 0 || topicFilter > 0) {
        const parts = [];
        if (topicFilter > 0) {
          const found = matrix.find(m => m.topic_id === topicFilter);
          if (found) parts.push(`Khía cạnh: ${found.topic_name}`);
        }
        if (starFilter > 0) parts.push(`Mức đánh giá: ${starFilter} sao`);
        document.getElementById('drilldown-banner-text').textContent = 'Đang lọc theo — ' + parts.join(' · ');
        banner.classList.remove('hidden');
      } else {
        banner.classList.add('hidden');
      }
    }

    function setStarFilter(st) {
      starFilter = starFilter === st ? 0 : st;
      renderFilterBars();
      renderStarDistribution();
      renderReviewsList();
    }

    function setTopicFilter(tid) {
      topicFilter = topicFilter === tid ? 0 : tid;
      renderFilterBars();
      renderReviewsList();
    }

    function applyDrilldownFilter(tid, st, shouldScroll = false) {
      topicFilter = tid;
      starFilter = st;
      renderFilterBars();
      renderStarDistribution();
      renderReviewsList();
      if (shouldScroll) {
        const el = document.getElementById('reviews-anchor');
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    function clearAllFilters() {
      starFilter = 0;
      topicFilter = 0;
      const inp = document.getElementById('review-search-input');
      if (inp) inp.value = '';
      renderFilterBars();
      renderStarDistribution();
      renderReviewsList();
    }

    function renderReviewsList() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const root = document.getElementById('reviews-list-root');
      const q = (document.getElementById('review-search-input').value || '').trim().toLowerCase();

      const filtered = (pd.reviews || []).filter(r => {
        if (starFilter > 0 && Number(r.rating) !== starFilter) return false;
        if (topicFilter > 0 && !(r.labels || []).some(l => Number(l.topic_id) === topicFilter)) return false;
        if (q) {
          const hit = (r.content || '').toLowerCase().includes(q)
            || (r.author_name || '').toLowerCase().includes(q)
            || (r.labels || []).some(l => (l.topic_name || '').toLowerCase().includes(q) || (l.evidence || '').toLowerCase().includes(q));
          if (!hit) return false;
        }
        return true;
      });

      if (filtered.length === 0) {
        root.innerHTML = `
          <div class="p-8 rounded-2xl border border-dashed border-slate-200 text-center space-y-2">
            <p class="text-sm font-bold text-slate-700">Không có bài đánh giá nào khớp bộ lọc sao / khía cạnh hiện tại</p>
            <button type="button" onclick="clearAllFilters()" class="px-4 py-2 rounded-xl bg-[#A5E838] text-[#181A20] text-xs font-extrabold">Xem tất cả bài đánh giá</button>
          </div>`;
        return;
      }

      root.innerHTML = filtered.map(r => {
        const st = Math.max(1, Math.min(5, Number(r.rating || 5)));
        const uniqueTopics = [];
        (r.labels || []).forEach(l => {
          if (!uniqueTopics.includes(l.topic_name)) uniqueTopics.push(l.topic_name);
        });
        const aspectChips = uniqueTopics.map(name =>
          `<span class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-[#F7F9FB] border border-[#EEF2F6] text-slate-700"># ${esc(name)}</span>`
        ).join('');

        const isStarOnly = r.content === '[Chỉ đánh giá sao]';
        const contentHtml = isStarOnly
          ? `<span class="italic text-slate-400">[Chỉ đánh giá sao — không có nội dung chữ]</span>`
          : r.highlighted_html;

        return `
          <button type="button" onclick="openDrawer(${r.id})"
            class="w-full text-left p-4 rounded-2xl border border-[#EEF2F6] hover:border-slate-300 hover:bg-[#FAFBFD] transition flex gap-3.5">
            <span class="w-1.5 rounded-full shrink-0" style="background:${STAR_COLORS[st]}"></span>
            <div class="flex-1 min-w-0 space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                  <span class="text-sm font-extrabold text-[#181A20] truncate">${esc(r.author_name)}</span>
                  <span class="text-[11px] font-extrabold px-2.5 py-0.5 rounded-full border shrink-0" style="${STAR_BADGE_STYLES[st]}">${st} sao</span>
                  <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 hidden sm:inline">${esc(r.variant_label)}</span>
                </div>
                <span class="text-[11px] text-slate-400 shrink-0">${esc(r.created_at)}</span>
              </div>
              <div class="text-xs sm:text-sm text-slate-800 leading-relaxed">${contentHtml}</div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <div class="flex flex-wrap gap-1.5">
                  ${aspectChips || (isStarOnly ? '' : '<span class="text-[11px] text-slate-400 italic">Chưa khớp 5 khía cạnh</span>')}
                </div>
                ${r.provider ? `<span class="text-[10px] font-bold text-slate-400">AI: ${esc(r.provider)}</span>` : ''}
              </div>
            </div>
          </button>`;
      }).join('');
    }

    function renderInsights() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const root = document.getElementById('insights-root');
      const insights = pd.insights || [];

      if (insights.length === 0) {
        root.innerHTML = `
          <div class="p-4 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs text-slate-600 leading-relaxed">
            Chưa ghi nhận khía cạnh nào bị chấm <strong>1 sao – 2 sao</strong> trên quán ăn này. Trải nghiệm khách hàng hiện đang rất ổn định!
          </div>`;
        return;
      }

      root.innerHTML = insights.map(ins => `
        <div class="p-4 rounded-2xl border border-[#EEF2F6] bg-[#F7F9FB] space-y-2">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-extrabold text-[#181A20]">${esc(ins.title)}</span>
            <span class="text-[10px] font-extrabold uppercase px-2 py-0.5 rounded-full bg-red-100 text-red-700 shrink-0">${esc(ins.priority)}</span>
          </div>
          <p class="text-[11px] font-semibold text-slate-600">${esc(ins.metric)}</p>
          <p class="text-xs text-slate-700">${esc(ins.action)}</p>
          <div class="flex gap-1.5 pt-1">
            <button type="button" onclick="applyDrilldownFilter(${ins.topic_id}, 1, true)"
              class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-white" style="background:#EF4444">Xem 1 sao</button>
            <button type="button" onclick="applyDrilldownFilter(${ins.topic_id}, 2, true)"
              class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-white" style="background:#F97316">Xem 2 sao</button>
          </div>
        </div>`).join('');
    }

    function renderAll() {
      renderDropdown();
      const hasPlace = !!STATE.place_dashboard;
      if (activeTab !== 'extension') {
        document.getElementById('empty-place-onboarding').classList.toggle('hidden', hasPlace);
        document.getElementById('active-place-wrapper').classList.toggle('hidden', !hasPlace);
      }

      if (hasPlace) {
        renderPlaceBanner();
        renderKpis();
        renderAspectStarChart();
        renderStarDistribution();
        renderAspectMatrixTable();
        renderFilterBars();
        renderReviewsList();
        renderInsights();
      }
      if (window.lucide) lucide.createIcons();
    }

    // =========================================================================
    // LUỒNG PHÂN TÍCH GOOGLE MAPS (EXTENSION / DÁN LINK / ĐỒNG BỘ LẠI)
    // =========================================================================
    function openProgressModal(msg) {
      document.getElementById('progress-modal').classList.remove('hidden');
      document.getElementById('progress-error-box').classList.add('hidden');
      updateProgressUI(8, msg || 'Đang gửi yêu cầu sang Python FastAPI...');
      if (window.lucide) lucide.createIcons();
    }

    function closeProgressModal() {
      if (activePollTimer) {
        clearTimeout(activePollTimer);
        activePollTimer = null;
      }
      document.getElementById('progress-modal').classList.add('hidden');
    }

    function updateProgressUI(pct, msg) {
      const clamped = Math.max(5, Math.min(100, Number(pct || 5)));
      document.getElementById('progress-bar-fill').style.width = clamped + '%';
      document.getElementById('progress-pct-text').textContent = clamped + '%';
      document.getElementById('progress-step-msg').textContent = msg || '';

      const activeCls = 'p-2.5 rounded-xl border border-[#A5E838] bg-[#A5E838]/25 text-[#181A20]';
      const doneCls = 'p-2.5 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-800';
      const waitCls = 'p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] text-slate-400';

      document.getElementById('stage-1').className = clamped >= 58 ? doneCls : activeCls;
      document.getElementById('stage-2').className = clamped >= 95 ? doneCls : (clamped >= 58 ? activeCls : waitCls);
      document.getElementById('stage-3').className = clamped >= 100 ? doneCls : (clamped >= 95 ? activeCls : waitCls);
    }

    function showProgressError(errMsg) {
      if (activePollTimer) {
        clearTimeout(activePollTimer);
        activePollTimer = null;
      }
      document.getElementById('progress-error-text').textContent = errMsg;
      document.getElementById('progress-error-box').classList.remove('hidden');
    }

    function handleUrlSubmit(e) {
      e.preventDefault();
      const url = (document.getElementById('gmaps-url-input').value || '').trim();
      if (!url) {
        toast('error', 'Vui lòng dán đường dẫn Google Maps hợp lệ.');
        return;
      }
      startGmapsAnalyze(url, false);
    }

    function handleForceRefresh() {
      const active = STATE.place_dashboard ? STATE.place_dashboard.place : null;
      if (!active || !active.source_url) {
        toast('warning', 'Không tìm thấy link Google Maps gốc của quán hiện tại.');
        return;
      }
      startGmapsAnalyze(active.source_url, true);
    }

    function retryLastAnalyze() {
      if (lastAnalyzeParams) {
        startGmapsAnalyze(lastAnalyzeParams.url, lastAnalyzeParams.forceRefresh);
      }
    }

    async function startGmapsAnalyze(gmapsUrl, forceRefresh = false) {
      lastAnalyzeParams = { url: gmapsUrl, forceRefresh };
      openProgressModal(forceRefresh ? 'Đang ép cào mới lại đánh giá từ Google Maps...' : 'Đang kiểm tra cache 24h & phân giải link Google Maps...');

      try {
        const res = await fetch('api.php?action=gmaps_analyze', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            gmaps_url: gmapsUrl,
            force_refresh: forceRefresh,
            max_reviews: 30,
          }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok || !data.result) {
          showProgressError(data.error || 'Không thể khởi chạy tiến trình phân tích Google Maps.');
          return;
        }

        const result = data.result;
        if (result.cached && result.product_code) {
          updateProgressUI(100, result.message || 'Đã tìm thấy dữ liệu cache (24h) — đang mở báo cáo...');
          setTimeout(() => {
            window.location.href = `admin.php?product_code=${encodeURIComponent(result.product_code)}`;
          }, 400);
          return;
        }

        if (result.job_id) {
          pollGmapsJob(result.job_id);
        } else {
          showProgressError('Phản hồi từ dịch vụ AI thiếu job_id.');
        }
      } catch (err) {
        showProgressError('Lỗi kết nối tới máy chủ PHP/Python. Hãy kiểm tra dịch vụ cổng 8000 và 8080.');
      }
    }

    async function pollGmapsJob(jobId) {
      try {
        const res = await fetch(`api.php?action=gmaps_job&job_id=${encodeURIComponent(jobId)}`);
        const data = await res.json();
        if (!res.ok || !data.ok || !data.job) {
          showProgressError(data.error || 'Không thể đọc trạng thái tiến trình.');
          return;
        }
        const job = data.job;
        updateProgressUI(job.progress, job.step_message);

        if (job.status === 'completed') {
          const targetCode = job.product_code || '';
          setTimeout(() => {
            window.location.href = targetCode
              ? `admin.php?product_code=${encodeURIComponent(targetCode)}`
              : 'admin.php';
          }, 500);
          return;
        }

        if (job.status === 'failed') {
          showProgressError(job.error || job.step_message || 'Cào Google Maps thất bại.');
          return;
        }

        activePollTimer = setTimeout(() => pollGmapsJob(jobId), 1000);
      } catch (err) {
        showProgressError('Mất kết nối khi đang theo dõi tiến trình phân tích.');
      }
    }

    // =========================================================================
    // DRAWER CHI TIẾT & QUẢN TRỊ NHÃN KHÍA CẠNH
    // =========================================================================
    async function openDrawer(reviewId) {
      openReviewId = reviewId;
      document.getElementById('feedback-drawer').classList.remove('hidden');
      document.getElementById('drawer-body').innerHTML = '<p class="text-xs text-slate-500">Đang tải chi tiết từ MySQL...</p>';
      const res = await fetch(`api.php?action=review_detail&review_id=${reviewId}`);
      const data = await res.json();
      if (!data.ok || !data.review) {
        document.getElementById('drawer-body').innerHTML = '<p class="text-xs text-red-600">Không tải được chi tiết đánh giá.</p>';
        return;
      }
      renderDrawerContent(data.review);
    }

    function closeDrawer() {
      openReviewId = null;
      document.getElementById('feedback-drawer').classList.add('hidden');
    }

    function renderDrawerContent(rev) {
      const st = Math.max(1, Math.min(5, Number(rev.rating || 5)));
      document.getElementById('drawer-title').textContent = `${rev.author_name} · ${st} sao (#${rev.id})`;
      document.getElementById('drawer-subtitle').textContent = `${rev.product_name} · ${rev.created_at}`;

      const topicsOptions = (rev.available_topics || []).map(t => `<option value="${t.id}">${esc(t.name)}</option>`).join('');
      const labelsHtml = (rev.labels || []).length === 0
        ? '<p class="text-xs text-slate-400 italic">Chưa gán khía cạnh nào. Có thể bấm Chạy lại PhoBERT hoặc thêm thủ công bên dưới.</p>'
        : rev.labels.map(lb => `
            <div class="p-3 rounded-xl border border-[#EEF2F6] bg-white flex items-center justify-between gap-2">
              <div class="min-w-0">
                <p class="text-xs font-extrabold text-[#181A20]">${esc(lb.topic_name)}</p>
                <p class="text-[11px] text-slate-500 truncate">Bằng chứng: "${esc(lb.evidence || '—')}"</p>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" onclick="toggleConfirmLabel(${lb.id}, ${lb.is_confirmed ? 'false' : 'true'})"
                  class="px-2.5 py-1 rounded-lg text-[11px] font-bold ${lb.is_confirmed ? 'bg-[#A5E838] text-[#181A20]' : 'bg-slate-100 text-slate-600'}">
                  ${lb.is_confirmed ? 'Đã duyệt ✓' : 'Duyệt'}
                </button>
                <button type="button" onclick="deleteLabel(${lb.id})" class="px-2 py-1 rounded-lg bg-red-50 text-red-600 text-[11px] font-bold">Xóa</button>
              </div>
            </div>`).join('');

      document.getElementById('drawer-body').innerHTML = `
        <div class="flex items-center gap-2">
          <span class="px-3 py-1 rounded-full text-xs font-extrabold border" style="${STAR_BADGE_STYLES[st]}">${st} sao</span>
          <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">${esc(rev.variant_label)}</span>
        </div>

        <div class="space-y-2">
          <p class="text-xs font-bold uppercase text-slate-400">Nội dung gốc &amp; Highlight bằng chứng PhoBERT</p>
          <div class="p-4 rounded-2xl bg-[#FAFBFD] border border-[#EEF2F6] text-sm text-slate-800 leading-relaxed">${rev.highlighted_html}</div>
        </div>

        <div class="space-y-2.5">
          <div class="flex items-center justify-between">
            <p class="text-xs font-bold uppercase text-slate-400">Khía cạnh quán ăn (PhoBERT)</p>
            <button type="button" onclick="retryAiFromDrawer(${rev.id})" class="text-xs font-bold px-3 py-1 rounded-lg bg-slate-100 hover:bg-[#A5E838] text-slate-800">Chạy lại PhoBERT</button>
          </div>
          <div class="space-y-2">${labelsHtml}</div>

          ${topicsOptions ? `
            <form onsubmit="handleAddManualLabel(event, ${rev.id}, ${st})" class="p-3.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-2">
              <p class="text-[11px] font-bold text-slate-600">Bổ sung khía cạnh thủ công</p>
              <select name="topic_id" class="w-full px-2.5 py-1.5 rounded-lg border border-[#EEF2F6] bg-white text-xs font-bold">${topicsOptions}</select>
              <input name="evidence" type="text" placeholder="Trích đoạn bằng chứng trong câu..." class="w-full px-3 py-1.5 rounded-lg border border-[#EEF2F6] bg-white text-xs" />
              <button type="submit" class="w-full py-2 rounded-lg bg-[#181A20] text-white text-xs font-bold hover:bg-slate-800">+ Lưu &amp; Xác nhận khía cạnh</button>
            </form>` : ''}
        </div>

        <div class="pt-3 border-t border-[#EEF2F6] flex justify-end">
          <button type="button" onclick="handleDeleteReview(${rev.id})" class="text-xs font-bold text-red-600 hover:underline">Xóa bài đánh giá này khỏi MySQL</button>
        </div>`;
    }

    async function reloadActivePlace() {
      if (!STATE.selected_code) return;
      const res = await fetch(`api.php?action=gmaps_place_dashboard&product_code=${encodeURIComponent(STATE.selected_code)}`);
      const data = await res.json();
      if (data.ok) {
        STATE.recent_places = data.recent_places || STATE.recent_places;
        STATE.place_dashboard = data.place_dashboard;
        renderAll();
      }
    }

    async function handleAddManualLabel(e, reviewId, starRating) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const mappedSentiment = starRating >= 4 ? 'Positive' : (starRating <= 2 ? 'Negative' : 'Neutral');
      const res = await fetch('api.php?action=save_label', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          review_id: reviewId,
          topic_id: Number(fd.get('topic_id')),
          sentiment: mappedSentiment,
          evidence: fd.get('evidence'),
          is_confirmed: true,
        }),
      });
      const data = await res.json();
      if (data.ok && data.review) {
        renderDrawerContent(data.review);
        await reloadActivePlace();
        toast('success', 'Đã lưu khía cạnh vào MySQL!');
      } else {
        toast('error', data.error || 'Lỗi lưu nhãn');
      }
    }

    async function toggleConfirmLabel(labelId, confirmed) {
      const res = await fetch('api.php?action=confirm_label', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ label_id: labelId, review_id: openReviewId, is_confirmed: confirmed }),
      });
      const data = await res.json();
      if (data.ok && data.review) {
        renderDrawerContent(data.review);
        await reloadActivePlace();
        toast('success', confirmed ? 'Đã xác nhận khía cạnh' : 'Đã bỏ xác nhận');
      }
    }

    async function deleteLabel(labelId) {
      const res = await fetch('api.php?action=delete_label', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ label_id: labelId, review_id: openReviewId }),
      });
      const data = await res.json();
      if (data.ok && data.review) {
        renderDrawerContent(data.review);
        await reloadActivePlace();
        toast('info', 'Đã xóa khía cạnh');
      }
    }

    async function retryAiFromDrawer(reviewId) {
      const res = await fetch('api.php?action=retry_ai', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ review_id: reviewId }),
      });
      const data = await res.json();
      if (data.ok && data.review) {
        renderDrawerContent(data.review);
        await reloadActivePlace();
        toast(data.ai_ok ? 'success' : 'warning', data.ai_message);
      }
    }

    async function handleDeleteReview(reviewId) {
      if (!confirm('Xác nhận xóa vĩnh viễn bài đánh giá này khỏi MySQL?')) return;
      const res = await fetch('api.php?action=delete_review', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ review_id: reviewId }),
      });
      const data = await res.json();
      if (data.ok) {
        closeDrawer();
        await reloadActivePlace();
        toast('info', 'Đã xóa bài đánh giá khỏi MySQL');
      }
    }

    renderAll();

    // Tự động kích hoạt luồng cào + PhoBERT khi được gọi từ Chrome Extension (?gmaps_url=...&auto_analyze=1)
    if (STATE.auto_analyze && STATE.incoming_gmaps_url) {
      startGmapsAnalyze(STATE.incoming_gmaps_url, false);
    }
  </script>
</body>
</html>
