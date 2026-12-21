<?php

declare(strict_types=1);

/**
 * Dashboard Phân tích Đánh giá Đa lĩnh vực Google Maps (feedia Style · Dual-Model AI: PhoBERT + Bi-Encoder)
 * - Nhận dữ liệu trực tiếp từ Chrome Extension (đọc DOM, không Playwright).
 * - Dropdown CHỈ hiển thị tối đa 10 địa điểm Google Maps vừa xem gần đây.
 * - Tách bạch 2 biểu đồ Chart.js: (1) Cảm xúc AI theo từng chủ đề & (2) Phân bố mức sao tổng quan (5★ -> 1★).
 * - Minh bạch phạm vi mẫu (Sample Scope Badge), Cảnh báo lệch pha sao & chữ, Bộ chuyển đổi Chủ đề động.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\PythonClient;
use App\StoreRepository;

$repo = new StoreRepository();
$pythonClient = new PythonClient();

$requestedCode = isset($_GET['product_code']) && is_string($_GET['product_code']) ? trim($_GET['product_code']) : '';

if ($requestedCode !== '') {
    $repo->touchProductViewed($requestedCode);
}

$recentPlaces = $repo->listRecentGmapsPlaces(10);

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
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>feedia — Dashboard ABSA Đa lĩnh vực Google Maps (PhoBERT + Bi-Encoder)</title>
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
      border-bottom: 2px solid #22C55E;
    }
    mark.ev-negative {
      background-color: #FEE2E2;
      color: #7F1D1D;
      border-bottom: 2px solid #EF4444;
    }
    mark.ev-neutral {
      background-color: #F1F5F9;
      color: #334155;
      border-bottom: 2px solid #94A3B8;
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
    /* Chatbot Trợ lý AI (CSS tường minh, không phụ thuộc class purged của tailwind.min.css) */
    #admin-chatbot-root {
      position: fixed;
      right: 22px;
      bottom: 22px;
      z-index: 9990;
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 12px;
    }
    #admin-chat-panel {
      width: 390px;
      max-width: calc(100vw - 28px);
      height: 540px;
      max-height: 82vh;
      background: #FFFFFF;
      border: 1.5px solid #E2E8F0;
      border-radius: 18px;
      box-shadow: 0 24px 55px rgba(15, 23, 42, 0.22);
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    #admin-chat-panel.chat-closed {
      display: none !important;
    }
    #admin-chat-launcher {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 10px 18px 10px 12px;
      border-radius: 9999px;
      background: #181A20;
      color: #FFFFFF;
      border: 2px solid #A5E838;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.28);
      cursor: pointer;
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    #admin-chat-launcher:hover {
      transform: translateY(-2px);
      box-shadow: 0 16px 34px rgba(15, 23, 42, 0.34);
    }
    .chat-bubble-user {
      background: #181A20;
      color: #FFFFFF;
      border-radius: 16px 16px 4px 16px;
      padding: 10px 14px;
      font-size: 12.5px;
      line-height: 1.5;
      max-width: 85%;
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
    }
    .chat-bubble-bot {
      background: #FFFFFF;
      color: #334155;
      border: 1px solid #E2E8F0;
      border-radius: 16px 16px 16px 4px;
      padding: 10px 14px;
      font-size: 12.5px;
      line-height: 1.55;
      max-width: 90%;
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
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
          <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Multi-Domain ABSA</span>
        </div>
      </div>

      <!-- Main Menu -->
      <div class="p-3 space-y-1">
        <p class="px-3 mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Phân tích Địa điểm</p>
        <button type="button" data-tab="overview" onclick="switchTab('overview')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-bold transition bg-[#A5E838] text-[#181A20] shadow-sm">
          <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
          Tổng quan Địa điểm
        </button>
        <button type="button" data-tab="matrix" onclick="switchTab('matrix')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 hover:bg-[#F7F9FB] transition">
          <i data-lucide="grid-3x3" class="w-4 h-4"></i>
          Ma trận Chủ đề × Cảm xúc
        </button>
        <button type="button" data-tab="extension" onclick="switchTab('extension')"
          class="nav-tab w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 hover:bg-[#F7F9FB] transition">
          <i data-lucide="puzzle" class="w-4 h-4"></i>
          Chrome Extension
        </button>
      </div>

      <!-- Chú thích màu Cảm xúc AI -->
      <div class="px-4 py-3 border-t border-[#EEF2F6] space-y-2">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Cảm xúc AI (PhoBERT)</p>
        <div class="space-y-1.5 text-xs font-semibold text-slate-600">
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#22C55E"></span><span>Tích cực (Positive)</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#94A3B8"></span><span>Trung lập (Neutral)</span></div>
          <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background:#EF4444"></span><span>Tiêu cực (Negative)</span></div>
        </div>
      </div>

      <!-- Live System Status -->
      <div class="px-4 py-3 border-t border-[#EEF2F6] space-y-2">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Trạng thái Dual-Model</p>
        <div class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center gap-2.5">
          <span class="w-2.5 h-2.5 rounded-full bg-[#22C55E] shrink-0"></span>
          <div class="min-w-0">
            <p class="text-xs font-bold text-slate-800 truncate">MySQL feedback_db</p>
            <p class="text-[11px] text-slate-500">PDO 8.4 Connected</p>
          </div>
        </div>
        <div class="p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center gap-2.5">
          <span id="ai-dot" class="w-2.5 h-2.5 rounded-full <?= !empty($aiHealth['ready']) ? 'bg-[#22C55E]' : 'bg-[#EF4444]' ?> shrink-0"></span>
          <div class="min-w-0">
            <p class="text-xs font-bold text-slate-800 truncate">Dual-Model AI (:8000)</p>
            <p id="ai-status-text" class="text-[11px] text-slate-500 truncate">
              <?= e(!empty($aiHealth['ready']) ? ('PhoBERT + Bi-Encoder · ' . strtoupper((string) ($aiHealth['device'] ?? 'cpu'))) : 'Offline / Chưa sẵn sàng') ?>
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom CTA -->
    <div class="p-3.5 border-t border-[#EEF2F6]">
      <a href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer"
        class="w-full flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition">
        <i data-lucide="map" class="w-4 h-4 text-[#A5E838]"></i>
        Mở Google Maps ↗
      </a>
    </div>
  </aside>

  <!-- MAIN AREA -->
  <div class="flex-1 flex flex-col min-w-0">
    <!-- TOP HEADER: Dropdown Lịch sử Địa điểm vừa xem + Xuất CSV -->
    <header class="bg-white/95 backdrop-blur border-b border-[#EEF2F6] px-4 sm:px-6 lg:px-8 py-3 sticky top-0 z-30">
      <div class="max-w-[1440px] mx-auto flex flex-wrap items-center justify-between gap-3">
        <!-- Dropdown CHỈ hiển thị tối đa 10 địa điểm Google Maps vừa xem -->
        <div class="relative flex items-center gap-2.5 min-w-0">
          <button id="place-dropdown-btn" type="button" onclick="togglePlaceDropdown()"
            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] hover:border-slate-300 text-xs sm:text-sm font-extrabold text-[#181A20] max-w-[340px] sm:max-w-[440px] transition">
            <span class="shrink-0">📍</span>
            <span id="place-dropdown-label" class="truncate">Chưa có địa điểm vừa xem</span>
            <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500 shrink-0"></i>
          </button>

          <div id="place-dropdown-menu"
            class="hidden place-dropdown-menu absolute left-0 top-full mt-2 w-80 sm:w-[420px] bg-white rounded-2xl border border-[#EEF2F6] p-2 z-50">
            <div class="px-3 py-2 border-b border-[#EEF2F6] flex items-center justify-between">
              <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Địa điểm Google Maps vừa xem (tối đa 10)</span>
              <span id="recent-places-count" class="text-[11px] font-bold text-slate-500">0 địa điểm</span>
            </div>
            <div id="place-dropdown-list" class="max-h-80 overflow-y-auto divide-y divide-[#F1F5F9] mt-1"></div>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button type="button" onclick="reloadActivePlace()"
            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#EEF2F6] bg-white hover:bg-[#F7F9FB] text-xs font-bold text-slate-700 transition">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
            Làm mới
          </button>
          <a id="btn-export-csv" href="export.php"
            class="hidden inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition">
            <i data-lucide="download" class="w-3.5 h-3.5 text-[#A5E838]"></i>
            Xuất CSV (UTF-8)
          </a>
        </div>
      </div>

      <!-- Mobile Tab Bar -->
      <div class="lg:hidden flex items-center gap-1.5 mt-2.5 pt-2.5 border-t border-[#EEF2F6]">
        <button type="button" onclick="switchTab('overview')" class="px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20] text-xs font-bold">Tổng quan</button>
        <button type="button" onclick="switchTab('matrix')" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">Ma trận Chủ đề</button>
        <button type="button" onclick="switchTab('extension')" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">Extension</button>
      </div>
    </header>

    <!-- TOAST -->
    <div id="admin-toast" class="fixed top-20 right-5 z-[100] flex flex-col gap-2 max-w-md w-full pointer-events-none px-4 sm:px-0"></div>

    <!-- CONTENT -->
    <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-[1440px] w-full mx-auto space-y-6">

      <!-- EMPTY STATE -->
      <section id="empty-place-onboarding" class="hidden bg-white rounded-2xl border border-[#EEF2F6] p-8 sm:p-12 text-center space-y-6">
        <div class="w-16 h-16 rounded-2xl bg-[#A5E838]/30 text-[#181A20] mx-auto flex items-center justify-center">
          <i data-lucide="map-pinned" class="w-8 h-8"></i>
        </div>
        <div class="max-w-2xl mx-auto space-y-2">
          <span class="inline-block px-3 py-1 rounded-full bg-[#A5E838]/30 text-[#365314] text-[11px] font-extrabold uppercase tracking-wider">
            Chrome Extension DOM Reader · PhoBERT + Vietnamese Bi-Encoder
          </span>
          <h1 class="text-2xl sm:text-3xl font-extrabold text-[#181A20]">
            Chưa có địa điểm Google Maps nào được phân tích
          </h1>
          <p class="text-sm text-slate-600 leading-relaxed">
            Mở bất kỳ địa điểm nào trên Google Maps (Nhà hàng, Khách sạn, Cửa hàng, Bệnh viện, Spa...) rồi bấm nút
            <strong>⚡ Phân tích đánh giá (AI)</strong> trên thanh hành động để chọn phạm vi mẫu và gửi trực tiếp về Dashboard.
          </p>
        </div>
        <div class="max-w-xl mx-auto text-left p-5 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-2 text-xs text-slate-600">
          <p class="font-extrabold text-sm text-[#181A20]">Hướng dẫn nhanh (0 Playwright):</p>
          <ol class="list-decimal pl-5 space-y-1.5">
            <li>Mở <code>chrome://extensions</code> → bật <strong>Developer mode</strong> → <strong>Load unpacked</strong> chọn thư mục <code>D:\BTL_GP6\chrome-extension</code>.</li>
            <li>Truy cập <a href="https://www.google.com/maps" target="_blank" class="text-emerald-700 font-bold underline">Google Maps</a>, chọn địa điểm bất kỳ (URL có <code>/maps/place/</code>).</li>
            <li>Bấm nút xanh chanh <strong>⚡ Phân tích đánh giá (AI)</strong> → chọn số lượng (30/50/100/300), thời gian &amp; mức sao → bấm <strong>Bắt đầu thu thập &amp; Phân tích</strong>.</li>
          </ol>
        </div>
      </section>

      <!-- ACTIVE PLACE DASHBOARD -->
      <div id="active-place-wrapper" class="hidden space-y-6">

        <!-- Header Thông tin địa điểm + Sample Scope Badge + Bộ chuyển đổi Chủ đề động -->
        <section id="place-banner" class="bg-white rounded-2xl border border-[#EEF2F6] p-5 space-y-4"></section>

        <!-- TAB 1: TỔNG QUAN -->
        <div id="tab-overview" class="space-y-6">
          <!-- 4 Thẻ KPI -->
          <section id="kpi-cards-root" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4"></section>

          <!-- 2 Biểu đồ Chart.js tách bạch đặt cạnh nhau -->
          <section class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <!-- Biểu đồ chính (8/12): Cảm xúc AI theo từng Chủ đề -->
            <div class="xl:col-span-8 bg-white rounded-2xl border border-[#EEF2F6] p-6">
              <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                  <h2 class="text-base font-extrabold text-[#181A20]">Cảm xúc AI theo từng Chủ đề (PhoBERT + Bi-Encoder)</h2>
                  <p class="text-xs text-slate-500">Bấm trực tiếp vào bất kỳ cột Tích cực / Trung lập / Tiêu cực nào để lọc danh sách bên dưới</p>
                </div>
                <div class="inline-flex bg-[#F7F9FB] p-1 rounded-xl border border-[#EEF2F6] text-xs font-bold">
                  <button id="btn-mode-grouped" type="button" onclick="setBarChartMode('grouped')"
                    class="px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]">Cột Nhóm</button>
                  <button id="btn-mode-stacked" type="button" onclick="setBarChartMode('stacked')"
                    class="px-3 py-1.5 rounded-lg text-slate-600">Cột Chồng</button>
                </div>
              </div>
              <div class="h-80 relative">
                <canvas id="aspect-sentiment-chart"></canvas>
              </div>
            </div>

            <!-- Biểu đồ phụ (4/12): Phân bố mức sao tổng quan (5★ -> 1★) -->
            <div class="xl:col-span-4 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between gap-4">
              <div>
                <h2 class="text-base font-extrabold text-[#181A20]">Phân bố Mức sao tổng quan (5★ → 1★)</h2>
                <p class="text-xs text-slate-500">Tính cả bài có nội dung chữ lẫn bài chỉ chấm sao · Bấm để lọc theo sao</p>
              </div>
              <div class="h-44 relative">
                <canvas id="star-dist-chart"></canvas>
              </div>
              <div id="star-dist-list" class="space-y-1.5 pt-2 border-t border-[#EEF2F6]"></div>
            </div>
          </section>

          <!-- Danh sách bài đánh giá chi tiết (8/12) + Điểm cần cải thiện & Xuất CSV (4/12) -->
          <section class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <div id="reviews-anchor" class="xl:col-span-8 bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2 class="text-base font-extrabold text-[#181A20]">Danh sách Bài đánh giá Chi tiết</h2>
                  <p class="text-xs text-slate-500">Tô đậm <code>&lt;mark&gt;</code> đúng tọa độ bằng chứng PhoBERT · Bấm thẻ để mở Drawer duyệt/sửa nhãn</p>
                </div>
                <div class="relative w-full sm:w-64">
                  <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                  <input id="review-search-input" type="search" oninput="renderReviewsList()"
                    placeholder="Tìm từ khóa, tác giả, evidence..."
                    class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#A5E838]" />
                </div>
              </div>

              <!-- Tab chuyển nhanh: Bài có phân tích AI / Bài chỉ chấm sao / Tất cả -->
              <div id="content-type-tabs" class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[#EEF2F6]"></div>

              <!-- Thanh lọc đa tiêu chí: Cảm xúc AI, Mức sao gốc, Chủ đề, Lệch pha -->
              <div class="space-y-2.5">
                <div class="flex flex-wrap items-center gap-2">
                  <div id="sentiment-filter-bar" class="flex flex-wrap items-center gap-1.5"></div>
                  <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-xs font-extrabold cursor-pointer select-none">
                    <input id="filter-mismatch-only" type="checkbox" onchange="toggleMismatchFilter(this.checked)" class="accent-amber-600" />
                    <span>⚠ Chỉ hiện bài lệch pha sao/chữ</span>
                  </label>
                </div>
                <div id="star-filter-bar" class="flex flex-wrap items-center gap-1.5"></div>
                <div id="aspect-filter-bar" class="flex flex-wrap items-center gap-1.5"></div>
              </div>

              <!-- Banner trạng thái lọc drill-down -->
              <div id="drilldown-banner" class="hidden px-4 py-2.5 rounded-xl bg-[#A5E838]/25 border border-[#A5E838] flex items-center justify-between gap-2 text-xs">
                <span id="drilldown-banner-text" class="font-bold text-[#181A20]"></span>
                <button type="button" onclick="clearAllFilters()" class="px-2.5 py-1 rounded-lg bg-[#181A20] text-white font-bold text-[11px]">Xóa lọc</button>
              </div>

              <div id="reviews-list-root" class="space-y-3"></div>
            </div>

            <!-- Cột phải: Điểm cần cải thiện (Tiêu cực) + Xuất CSV -->
            <div class="xl:col-span-4 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between gap-5">
              <div class="space-y-4">
                <div class="flex items-center gap-2.5">
                  <div class="w-9 h-9 rounded-xl bg-[#A5E838] flex items-center justify-center">
                    <i data-lucide="sparkles" class="w-4 h-4 text-[#181A20]"></i>
                  </div>
                  <div>
                    <h2 class="text-base font-extrabold text-[#181A20]">Trọng tâm cần cải thiện</h2>
                    <p class="text-xs text-slate-500">Tổng hợp từ các chủ đề bị PhoBERT gán nhãn Tiêu cực</p>
                  </div>
                </div>
                <div id="insights-root" class="space-y-3"></div>
              </div>

              <div class="pt-4 border-t border-[#EEF2F6] space-y-2">
                <a id="sidebar-export-csv" href="export.php"
                  class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-[#A5E838] hover:bg-[#95D82C] text-[#181A20] font-extrabold text-xs sm:text-sm shadow-sm transition">
                  <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                  Xuất CSV địa điểm này (UTF-8 BOM)
                </a>
                <p class="text-[11px] text-slate-400 text-center">
                  11 cột chuẩn: Tên địa điểm, Danh mục, Tác giả, Số sao, Trạng thái nội dung, Chủ đề, Cảm xúc AI, Lệch pha, Evidence, Nội dung gốc, Thời gian.
                </p>
              </div>
            </div>
          </section>
        </div>

        <!-- TAB 2: MA TRẬN CHỦ ĐỀ × CẢM XÚC -->
        <div id="tab-matrix" class="hidden space-y-6">
          <section class="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
            <div>
              <h2 class="text-base font-extrabold text-[#181A20]">Bảng Ma trận Chủ đề × Cảm xúc AI (PhoBERT + Bi-Encoder)</h2>
              <p class="text-xs text-slate-500">Bấm vào bất kỳ ô số đếm nào để truy nguồn ngay danh sách bài đánh giá kèm tô đậm <code>evidence</code>.</p>
            </div>
            <div id="aspect-matrix-table" class="overflow-x-auto"></div>
          </section>
        </div>
      </div>

      <!-- TAB 3: HƯỚNG DẪN CHROME EXTENSION -->
      <div id="tab-extension" class="hidden space-y-6">
        <section class="bg-white rounded-2xl border border-[#EEF2F6] p-6 sm:p-8 space-y-5">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-[#A5E838] flex items-center justify-center">
              <i data-lucide="puzzle" class="w-6 h-6 text-[#181A20]"></i>
            </div>
            <div>
              <h2 class="text-lg font-extrabold text-[#181A20]">Chrome Extension Đọc DOM Google Maps (Manifest V3)</h2>
              <p class="text-xs text-slate-500">Thư mục <code>D:\BTL_GP6\chrome-extension\</code> · Không dùng Playwright</p>
            </div>
          </div>
          <ol class="space-y-3 text-sm text-slate-700 list-decimal pl-5">
            <li>Mở <code>chrome://extensions</code> trên Chrome → bật <strong>Developer mode</strong> → bấm <strong>Load unpacked</strong> chọn <code>D:\BTL_GP6\chrome-extension</code>.</li>
            <li>Mở bất kỳ địa điểm nào trên <a href="https://www.google.com/maps" target="_blank" class="text-emerald-700 font-bold underline">Google Maps</a> (Nhà hàng, Khách sạn, Siêu thị, Bệnh viện, Spa...).</li>
            <li>Bấm nút xanh chanh <strong>⚡ Phân tích đánh giá (AI)</strong> → chọn phạm vi mẫu trên Popover (30/50/100/300 bài, thời gian, mức sao, lọc bài có chữ).</li>
            <li>Extension tự cuộn đọc DOM, mở nút <em>Thêm</em>, gửi JSON qua <code>background.js</code> tới FastAPI <code>:8000</code> và mở thẳng Dashboard này.</li>
          </ol>
        </section>
      </div>

    </main>
  </div>

  <!-- DRAWER CHI TIẾT BÀI ĐÁNH GIÁ & DUYỆT/SỬA NHÃN -->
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

  <!-- CHATBOT TRỢ LÝ AI TRÊN TRANG QUẢN TRỊ (admin.php) -->
  <div id="admin-chatbot-root">
    <!-- Khung chat mở rộng -->
    <section id="admin-chat-panel" class="chat-closed">
      <!-- Header khung chat -->
      <div class="px-4 py-3.5 bg-[#181A20] text-white flex items-center justify-between gap-2 shrink-0">
        <div class="flex items-center gap-2.5 min-w-0">
          <div class="w-9 h-9 rounded-xl bg-[#A5E838] text-[#181A20] flex items-center justify-center shrink-0 font-black">
            🤖
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-1.5">
              <h3 class="text-sm font-extrabold truncate">Trợ lý AI feedia</h3>
              <span class="w-2 h-2 rounded-full bg-[#A5E838] shrink-0"></span>
            </div>
            <p id="admin-chat-context" class="text-[11px] text-slate-300 truncate">Giải đáp thắc mắc &amp; phân tích dữ liệu</p>
          </div>
        </div>
        <div class="flex items-center gap-1 shrink-0">
          <button type="button" onclick="resetAdminChat()" title="Làm mới cuộc trò chuyện"
            class="p-1.5 rounded-lg text-slate-400 hover:text-white transition" style="background:transparent;border:none;cursor:pointer;">
            ↻
          </button>
          <button type="button" onclick="toggleAdminChat(false)" title="Thu gọn"
            class="p-1.5 rounded-lg text-slate-400 hover:text-white transition" style="background:transparent;border:none;cursor:pointer;font-size:16px;">
            ✕
          </button>
        </div>
      </div>

      <!-- Luồng tin nhắn -->
      <div id="admin-chat-messages" class="flex-1 overflow-y-auto p-4 space-y-3 bg-[#FAFBFD]"></div>

      <!-- Gợi ý câu hỏi nhanh -->
      <div id="admin-chat-suggestions" class="px-3.5 py-2 border-t border-[#EEF2F6] bg-white flex flex-wrap gap-1.5 shrink-0"></div>

      <!-- Ô nhập tin nhắn -->
      <form id="admin-chat-form" onsubmit="handleAdminChatSubmit(event)"
        class="p-3 border-t border-[#EEF2F6] bg-white flex items-center gap-2 shrink-0">
        <input id="admin-chat-input" type="text" autocomplete="off"
          placeholder="Nhập thắc mắc của bạn..."
          class="flex-1 px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#A5E838]" />
        <button id="admin-chat-send-btn" type="submit"
          style="width:40px;height:40px;border-radius:12px;background:#A5E838;color:#181A20;border:none;font-weight:900;cursor:pointer;flex-shrink:0;"
          title="Gửi câu hỏi">
          ➤
        </button>
      </form>
    </section>

    <!-- Nút nổi mở Chatbot -->
    <button id="admin-chat-launcher" type="button" onclick="toggleAdminChat()">
      <span style="width:32px;height:32px;border-radius:9999px;background:#A5E838;color:#181A20;display:inline-flex;align-items:center;justify-content:center;font-size:16px;">💬</span>
      <span style="font-size:13px;font-weight:800;">Trợ lý AI</span>
    </button>
  </div>

  <script>
    let STATE = <?= $initialPayload ?>;
    let activeTab = 'overview';
    let barChartMode = 'grouped';
    let contentTypeTab = 'ai';     // 'ai' | 'star_only' | 'all'
    let starFilter = 0;            // 0 = Tất cả, 1..5
    let topicFilter = 0;           // 0 = Tất cả, >0 = topic_id
    let sentimentFilter = '';      // '' | 'Positive' | 'Neutral' | 'Negative'
    let mismatchOnly = false;
    let openReviewId = null;
    let aspectChartInstance = null;
    let starDistChartInstance = null;

    const SENTIMENT_COLORS = {
      Positive: '#22C55E',
      Neutral: '#94A3B8',
      Negative: '#EF4444',
    };

    const SENTIMENT_LABELS_VI = {
      Positive: 'Tích cực',
      Neutral: 'Trung lập',
      Negative: 'Tiêu cực',
    };

    const SENTIMENT_CHIP_STYLES = {
      Positive: 'background:#DCFCE7;color:#166534;border-color:#86EFAC;',
      Neutral: 'background:#F1F5F9;color:#475569;border-color:#CBD5E1;',
      Negative: 'background:#FEE2E2;color:#991B1B;border-color:#FCA5A5;',
    };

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
          renderAspectSentimentChart();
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

      cnt.textContent = `${places.length} địa điểm`;

      if (active) {
        const starVal = active.external_rating != null ? active.external_rating.toFixed(1) : (STATE.place_dashboard.kpis.avg_rating || 0).toFixed(1);
        lbl.textContent = `${active.name} (${starVal}★)`;
      } else {
        lbl.textContent = 'Chưa có địa điểm vừa xem';
      }

      if (places.length === 0) {
        listEl.innerHTML = `<div class="p-4 text-center text-xs text-slate-500">Chưa có địa điểm Google Maps nào trong lịch sử vừa xem.</div>`;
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
              <p class="text-[11px] text-slate-500 truncate mt-0.5">
                ${p.place_category ? `<span class="font-bold text-slate-700">${esc(p.place_category)}</span> · ` : ''}${esc(p.topic_set_name || p.product_code)}
              </p>
            </div>
            <div class="shrink-0 text-right">
              <span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-extrabold bg-[#181A20] text-[#A5E838]">${esc(ratingTxt)}</span>
              <span class="block text-[10px] text-slate-400 mt-0.5">${p.total_reviews} bài</span>
            </div>
          </a>`;
      }).join('');
    }

    function formatSampleScopeBadge(place, kpis) {
      const sc = place.sample_scope || {};
      const sortLabels = {
        newest: 'mới nhất',
        relevant: 'nổi bật nhất',
        '7d': '7 ngày qua',
        '30d': '30 ngày qua',
      };
      const sortTxt = sortLabels[sc.sort_mode] || 'mới nhất';
      const fetched = sc.fetched_count ?? kpis.total_reviews;
      const extTotal = place.total_reviews_external
        ? ` / Tổng ${Number(place.total_reviews_external).toLocaleString('vi-VN')} đánh giá`
        : '';
      const scopeLine = `Phạm vi mẫu: ${fetched} bài ${sortTxt}${extTotal} · ${kpis.text_analyzed_count} bài có nội dung AI · ${kpis.star_only_count} bài chỉ chấm sao`;

      const warnings = [];
      if (sc.star_filter === 'negative') {
        warnings.push('Mẫu đang lọc ưu tiên Tiêu cực (1–2★) — tỷ lệ chê có thể cao hơn thực tế toàn quán');
      } else if (sc.star_filter === 'positive') {
        warnings.push('Mẫu đang lọc ưu tiên Tích cực (4–5★) — tỷ lệ khen có thể cao hơn thực tế toàn quán');
      }
      if (kpis.low_sample_warning) {
        warnings.push('Mẫu nhỏ (< 5 bài đánh giá), kết quả chỉ mang tính tham khảo');
      }

      return `
        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-[#EEF2F6]">
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-[11px] font-bold text-slate-700">
            <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-slate-500"></i>
            ${esc(scopeLine)}
          </span>
          ${warnings.map(w => `
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold">
              ⚠ ${esc(w)}
            </span>`).join('')}
        </div>`;
    }

    function renderPlaceBanner() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const p = pd.place;
      const k = pd.kpis;
      const exportUrl = `export.php?product_code=${encodeURIComponent(p.product_code)}`;

      const topExport = document.getElementById('btn-export-csv');
      topExport.href = exportUrl;
      topExport.classList.remove('hidden');
      document.getElementById('sidebar-export-csv').href = exportUrl;

      const tsOptions = (pd.available_topic_sets || []).map(ts => {
        const sel = Number(ts.id) === Number(p.topic_set_id) ? 'selected' : '';
        return `<option value="${ts.id}" ${sel}>${esc(ts.name)} (${ts.topic_count} chủ đề)</option>`;
      }).join('');

      document.getElementById('place-banner').innerHTML = `
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div class="flex items-center gap-4 min-w-0">
            ${p.image_url
              ? `<img src="${esc(p.image_url)}" alt="${esc(p.name)}" class="w-16 h-16 rounded-2xl object-cover border border-[#EEF2F6] shrink-0" />`
              : `<div class="w-16 h-16 rounded-2xl bg-[#A5E838]/25 text-[#181A20] flex items-center justify-center shrink-0"><i data-lucide="building-2" class="w-7 h-7"></i></div>`
            }
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-lg sm:text-xl font-extrabold text-[#181A20] truncate">${esc(p.name)}</h1>
                ${p.place_category ? `<span class="px-2.5 py-0.5 rounded-full bg-[#A5E838]/35 text-[#181A20] text-xs font-extrabold">${esc(p.place_category)}</span>` : ''}
                <span class="px-2.5 py-0.5 rounded-full bg-[#181A20] text-[#A5E838] text-xs font-extrabold">${k.avg_rating.toFixed(1)} / 5.0 ★</span>
              </div>
              <p class="text-xs text-slate-500 mt-1 truncate">${esc(p.address || 'Địa chỉ đồng bộ từ Google Maps')}</p>
              <p class="text-[11px] text-slate-400 mt-0.5">
                Mã địa điểm: <code>${esc(p.product_code)}</code>
                ${p.last_synced_at ? ` · Đồng bộ lần cuối: <strong>${esc(p.last_synced_at)}</strong>` : ''}
              </p>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <!-- Bộ chuyển đổi Chủ đề động -->
            <div class="flex items-center gap-1.5 bg-[#F7F9FB] p-1.5 rounded-xl border border-[#EEF2F6]">
              <select id="topic-set-select" class="px-2.5 py-1.5 rounded-lg bg-white border border-[#EEF2F6] text-xs font-extrabold text-[#181A20] focus:outline-none focus:ring-2 focus:ring-[#A5E838]">
                ${tsOptions}
              </select>
              <button id="btn-reanalyze-topic-set" type="button" onclick="handleReanalyzeTopicSet()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#A5E838] hover:bg-[#95D82C] text-[#181A20] text-xs font-extrabold transition">
                <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                Đổi chủ đề &amp; Phân tích lại
              </button>
            </div>

            ${p.source_url ? `
              <a href="${esc(p.source_url)}" target="_blank" rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                Mở trên Maps
              </a>` : ''}
          </div>
        </div>
        ${formatSampleScopeBadge(p, k)}`;
    }

    async function handleReanalyzeTopicSet() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const sel = document.getElementById('topic-set-select');
      const btn = document.getElementById('btn-reanalyze-topic-set');
      const topicSetId = Number(sel.value || 0);
      if (!topicSetId) return;

      btn.disabled = true;
      btn.textContent = 'Đang chạy Dual-Model AI...';
      try {
        const res = await fetch('api.php?action=gmaps_reanalyze', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            product_code: pd.place.product_code,
            topic_set_id: topicSetId,
          }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          toast('error', 'Đổi bộ chủ đề thất bại', data.error || 'Lỗi kết nối FastAPI');
          return;
        }
        STATE.recent_places = data.recent_places || STATE.recent_places;
        STATE.place_dashboard = data.place_dashboard;
        clearAllFilters();
            renderAll();
        updateChatContextLabel();
        updateChatContextLabel();
        toast(
          'success',
          `Đã chuyển sang bộ "${data.result.topic_set_name}"`,
          `Phân tích lại ${data.result.stats.text_reanalyzed} bài · tạo ${data.result.stats.labels_created} nhãn AI.`
        );
      } catch (err) {
        toast('error', 'Lỗi kết nối khi phân tích lại');
      } finally {
        btn.disabled = false;
      }
    }

    function renderKpis() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const k = pd.kpis;

      document.getElementById('kpi-cards-root').innerHTML = `
        <!-- KPI 1: Tổng mẫu thu thập -->
        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Tổng mẫu thu thập</span>
            <div class="w-9 h-9 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] flex items-center justify-center">
              <i data-lucide="database" class="w-4 h-4 text-slate-700"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-2">
            <span class="text-3xl font-extrabold text-[#181A20]">${k.total_reviews}</span>
            <span class="text-xs font-bold text-slate-500">bài đã lưu</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            <strong class="text-[#181A20]">${k.text_analyzed_count}</strong> bài phân tích AI ·
            <strong class="text-slate-700">${k.star_only_count}</strong> bài chỉ chấm sao
          </p>
        </div>

        <!-- KPI 2: Tỷ lệ Cảm xúc AI (Khen vs Chê) -->
        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Cảm xúc AI (Khen vs Chê)</span>
            <span class="text-xs font-bold text-slate-500">${k.total_labels} nhãn</span>
          </div>
          <div class="mt-3 flex items-baseline justify-between">
            <div><span class="text-3xl font-extrabold" style="color:#22C55E">${k.pct_positive}%</span> <span class="text-xs font-bold text-slate-400">Tích cực</span></div>
            <div><span class="text-xl font-extrabold" style="color:#EF4444">${k.pct_negative}%</span> <span class="text-xs font-bold text-slate-400">Tiêu cực</span></div>
          </div>
          <div class="mt-3 w-full h-2.5 rounded-full bg-slate-100 overflow-hidden flex">
            <div style="width:${k.pct_positive}%;background:#22C55E"></div>
            <div style="width:${k.pct_neutral}%;background:#94A3B8"></div>
            <div style="width:${k.pct_negative}%;background:#EF4444"></div>
          </div>
        </div>

        <!-- KPI 3: Điểm sao trung bình (Maps) -->
        <div class="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Điểm sao TB (Mẫu)</span>
            <div class="w-9 h-9 rounded-xl bg-[#A5E838]/30 flex items-center justify-center">
              <i data-lucide="star" class="w-4 h-4 text-[#365314]"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-1.5">
            <span class="text-3xl font-extrabold text-[#181A20]">${k.avg_rating.toFixed(1)}</span>
            <span class="text-base font-bold text-slate-400">/ 5.0 ★</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            ${k.external_rating != null ? `Điểm tổng Google Maps: <strong class="text-slate-800">${k.external_rating.toFixed(1)} ★</strong>` : `Tính từ ${k.total_reviews} bài trong mẫu`}
          </p>
        </div>

        <!-- KPI 4: Cảnh báo lệch pha sao & chữ -->
        <button type="button" onclick="focusMismatchReviews()"
          class="text-left bg-white rounded-2xl border border-[#EEF2F6] hover:border-amber-300 p-5 flex flex-col justify-between transition">
          <div class="flex items-center justify-between w-full">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Lệch pha sao &amp; chữ</span>
            <div class="w-9 h-9 rounded-xl ${k.mismatch_count > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-50 text-emerald-600'} flex items-center justify-center">
              <i data-lucide="alert-triangle" class="w-4 h-4"></i>
            </div>
          </div>
          <div class="mt-3 flex items-baseline gap-2">
            <span class="text-3xl font-extrabold" style="color:${k.mismatch_count > 0 ? '#D97706' : '#22C55E'}">${k.mismatch_count}</span>
            <span class="text-xs font-bold text-slate-500">bài mâu thuẫn</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            4–5★ nhưng có chê, hoặc 1–2★ nhưng có khen · Bấm để lọc
          </p>
        </button>`;
    }

    function setBarChartMode(mode) {
      barChartMode = mode;
      document.getElementById('btn-mode-grouped').className = mode === 'grouped'
        ? 'px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]'
        : 'px-3 py-1.5 rounded-lg text-slate-600';
      document.getElementById('btn-mode-stacked').className = mode === 'stacked'
        ? 'px-3 py-1.5 rounded-lg bg-[#A5E838] text-[#181A20]'
        : 'px-3 py-1.5 rounded-lg text-slate-600';
      renderAspectSentimentChart();
    }

    function renderAspectSentimentChart() {
      const pd = STATE.place_dashboard;
      const canvas = document.getElementById('aspect-sentiment-chart');
      if (!pd || !canvas || typeof Chart === 'undefined') return;

      const matrix = pd.aspect_sentiment_matrix || [];
      if (aspectChartInstance) aspectChartInstance.destroy();

      const sentimentOrder = ['Positive', 'Neutral', 'Negative'];
      const datasets = sentimentOrder.map(sent => ({
        label: SENTIMENT_LABELS_VI[sent],
        data: matrix.map(m => Number(m[sent.toLowerCase()] || 0)),
        backgroundColor: SENTIMENT_COLORS[sent],
        borderRadius: 6,
        maxBarThickness: 32,
      }));

      aspectChartInstance = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels: matrix.map(m => m.topic_name),
          datasets,
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'top',
              labels: { usePointStyle: true, boxWidth: 10, font: { size: 12, weight: 'bold' } },
            },
            tooltip: {
              callbacks: {
                label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y} bài`,
              },
            },
          },
          scales: {
            x: {
              stacked: barChartMode === 'stacked',
              grid: { display: false },
              ticks: { font: { size: 11, weight: 'bold' } },
            },
            y: {
              stacked: barChartMode === 'stacked',
              beginAtZero: true,
              ticks: { precision: 0 },
              grid: { color: '#F1F5F9' },
            },
          },
          onClick: (_event, elements) => {
            if (!elements || elements.length === 0) return;
            const el = elements[0];
            const aspectRow = matrix[el.index];
            const clickedSent = sentimentOrder[el.datasetIndex];
            if (!aspectRow) return;
            applyDrilldownFilter({ topicId: aspectRow.topic_id, sentiment: clickedSent, star: 0, scroll: true });
          },
        },
      });
    }

    function renderStarDistribution() {
      const pd = STATE.place_dashboard;
      const canvas = document.getElementById('star-dist-chart');
      const listRoot = document.getElementById('star-dist-list');
      if (!pd || !canvas) return;

      const dist = pd.star_distribution || [];
      if (starDistChartInstance) starDistChartInstance.destroy();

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
            }],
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
                  },
                },
              },
            },
            scales: {
              x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#F1F5F9' } },
              y: { grid: { display: false }, ticks: { font: { size: 11, weight: 'bold' } } },
            },
            onClick: (_ev, els) => {
              if (!els || els.length === 0) return;
              const item = dist[els[0].index];
              if (item) applyDrilldownFilter({ topicId: 0, sentiment: '', star: item.star, contentTab: 'all', scroll: true });
            },
          },
        });
      }

      listRoot.innerHTML = dist.map(d => `
        <button type="button" onclick="applyDrilldownFilter({ topicId: 0, sentiment: '', star: ${d.star}, contentTab: 'all', scroll: true })"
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
      const matrix = pd.aspect_sentiment_matrix || [];
      const root = document.getElementById('aspect-matrix-table');

      root.innerHTML = `
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="border-b border-[#EEF2F6] text-[11px] font-extrabold uppercase text-slate-400">
              <th class="py-3 pr-4">Chủ đề (${esc(pd.place.topic_set_name)})</th>
              <th class="py-3 px-2 text-center" style="color:#22C55E">Tích cực</th>
              <th class="py-3 px-2 text-center" style="color:#64748B">Trung lập</th>
              <th class="py-3 px-2 text-center" style="color:#EF4444">Tiêu cực</th>
              <th class="py-3 pl-2 text-center">Tổng lượt nhắc</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#EEF2F6]">
            ${matrix.map(m => `
              <tr class="hover:bg-[#FAFBFD]">
                <td class="py-3 pr-4 font-extrabold text-sm text-[#181A20]">${esc(m.topic_name)}</td>
                ${['Positive', 'Neutral', 'Negative'].map(sent => {
                  const v = Number(m[sent.toLowerCase()] || 0);
                  return `
                    <td class="py-2.5 px-2 text-center">
                      <button type="button" ${v === 0 ? 'disabled' : ''} onclick="jumpFromMatrix(${m.topic_id}, '${sent}')"
                        class="min-w-[52px] px-2.5 py-1.5 rounded-xl font-extrabold border transition ${v > 0 ? 'hover:scale-105 cursor-pointer' : 'bg-slate-50 text-slate-300 border-transparent'}"
                        style="${v > 0 ? SENTIMENT_CHIP_STYLES[sent] : ''}">${v}</button>
                    </td>`;
                }).join('')}
                <td class="py-2.5 pl-2 text-center">
                  <button type="button" ${m.total === 0 ? 'disabled' : ''} onclick="jumpFromMatrix(${m.topic_id}, '')"
                    class="min-w-[52px] px-2.5 py-1.5 rounded-xl font-extrabold ${m.total > 0 ? 'bg-[#A5E838]/40 text-[#181A20] hover:bg-[#A5E838]' : 'bg-slate-50 text-slate-300'}">${m.total}</button>
                </td>
              </tr>`).join('')}
          </tbody>
        </table>`;
    }

    function jumpFromMatrix(tid, sent) {
      switchTab('overview');
      applyDrilldownFilter({ topicId: tid, sentiment: sent, star: 0, contentTab: 'ai', scroll: true });
    }

    function renderFilterBars() {
      const pd = STATE.place_dashboard;
      if (!pd) return;
      const k = pd.kpis;

      // Tab nội dung AI vs Chỉ chấm sao
      document.getElementById('content-type-tabs').innerHTML = `
        <div class="inline-flex bg-[#F7F9FB] p-1 rounded-xl border border-[#EEF2F6] text-xs font-extrabold gap-1">
          <button type="button" onclick="setContentTypeTab('ai')"
            class="px-3 py-1.5 rounded-lg transition ${contentTypeTab === 'ai' ? 'bg-[#A5E838] text-[#181A20]' : 'text-slate-600 hover:bg-white'}">
            Bài có phân tích AI (${k.text_analyzed_count})
          </button>
          <button type="button" onclick="setContentTypeTab('star_only')"
            class="px-3 py-1.5 rounded-lg transition ${contentTypeTab === 'star_only' ? 'bg-[#181A20] text-[#A5E838]' : 'text-slate-600 hover:bg-white'}">
            Bài chỉ chấm sao (${k.star_only_count})
          </button>
          <button type="button" onclick="setContentTypeTab('all')"
            class="px-3 py-1.5 rounded-lg transition ${contentTypeTab === 'all' ? 'bg-slate-800 text-white' : 'text-slate-600 hover:bg-white'}">
            Tất cả (${k.total_reviews})
          </button>
        </div>`;

      // Lọc cảm xúc AI
      document.getElementById('sentiment-filter-bar').innerHTML = [
        { val: '', label: 'Mọi cảm xúc AI' },
        { val: 'Positive', label: `Tích cực (${k.positive_labels})` },
        { val: 'Neutral', label: `Trung lập (${k.neutral_labels})` },
        { val: 'Negative', label: `Tiêu cực (${k.negative_labels})` },
      ].map(item => {
        const active = sentimentFilter === item.val;
        const style = active && item.val
          ? `background:${SENTIMENT_COLORS[item.val]};color:#fff;border-color:${SENTIMENT_COLORS[item.val]};`
          : (active ? 'background:#181A20;color:#A5E838;border-color:#181A20;' : 'background:#fff;color:#475569;border-color:#EEF2F6;');
        return `<button type="button" onclick="setSentimentFilter('${item.val}')" class="px-3 py-1.5 rounded-xl text-xs font-extrabold border transition" style="${style}">${esc(item.label)}</button>`;
      }).join('');

      document.getElementById('filter-mismatch-only').checked = mismatchOnly;

      // Lọc mức sao gốc
      const distByStar = {};
      (pd.star_distribution || []).forEach(d => { distByStar[d.star] = d.count; });
      document.getElementById('star-filter-bar').innerHTML = [
        `<button type="button" onclick="setStarFilter(0)" class="px-3 py-1 rounded-lg text-[11px] font-extrabold border transition ${starFilter === 0 ? 'bg-[#181A20] text-white border-[#181A20]' : 'bg-white text-slate-600 border-[#EEF2F6]'}">Mọi mức sao</button>`
      ].concat([5, 4, 3, 2, 1].map(st => {
        const active = starFilter === st;
        const cnt = distByStar[st] || 0;
        return `
          <button type="button" onclick="setStarFilter(${st})"
            class="px-3 py-1 rounded-lg text-[11px] font-extrabold border transition"
            style="${active ? `background:${STAR_COLORS[st]};color:#fff;border-color:${STAR_COLORS[st]};` : 'background:#fff;color:#475569;border-color:#EEF2F6;'}">
            ${st}★ (${cnt})
          </button>`;
      })).join('');

      // Lọc theo Chủ đề
      const matrix = pd.aspect_sentiment_matrix || [];
      document.getElementById('aspect-filter-bar').innerHTML = [
        `<button type="button" onclick="setTopicFilter(0)" class="px-3 py-1 rounded-lg text-[11px] font-bold border transition ${topicFilter === 0 ? 'bg-[#A5E838] text-[#181A20] border-[#A5E838]' : 'bg-[#F7F9FB] text-slate-600 border-[#EEF2F6]'}">Tất cả chủ đề</button>`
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
      if (starFilter > 0 || topicFilter > 0 || sentimentFilter !== '' || mismatchOnly) {
        const parts = [];
        if (topicFilter > 0) {
          const found = matrix.find(m => m.topic_id === topicFilter);
          if (found) parts.push(`Chủ đề: ${found.topic_name}`);
        }
        if (sentimentFilter) parts.push(`Cảm xúc AI: ${SENTIMENT_LABELS_VI[sentimentFilter]}`);
        if (starFilter > 0) parts.push(`Mức sao: ${starFilter}★`);
        if (mismatchOnly) parts.push('Chỉ bài lệch pha sao/chữ');
        document.getElementById('drilldown-banner-text').textContent = 'Đang lọc theo — ' + parts.join(' · ');
        banner.classList.remove('hidden');
      } else {
        banner.classList.add('hidden');
      }
    }

    function setContentTypeTab(tab) {
      contentTypeTab = tab;
      renderFilterBars();
      renderReviewsList();
    }

    function setSentimentFilter(sent) {
      sentimentFilter = sentimentFilter === sent ? '' : sent;
      if (sentimentFilter) contentTypeTab = 'ai';
      renderFilterBars();
      renderReviewsList();
    }

    function setStarFilter(st) {
      starFilter = starFilter === st ? 0 : st;
      renderFilterBars();
      renderStarDistribution();
      renderReviewsList();
    }

    function setTopicFilter(tid) {
      topicFilter = topicFilter === tid ? 0 : tid;
      if (topicFilter > 0) contentTypeTab = 'ai';
      renderFilterBars();
      renderReviewsList();
    }

    function toggleMismatchFilter(checked) {
      mismatchOnly = Boolean(checked);
      if (mismatchOnly) contentTypeTab = 'ai';
      renderFilterBars();
      renderReviewsList();
    }

    function focusMismatchReviews() {
      mismatchOnly = true;
      contentTypeTab = 'ai';
      topicFilter = 0;
      sentimentFilter = '';
      starFilter = 0;
      renderFilterBars();
      renderReviewsList();
      const el = document.getElementById('reviews-anchor');
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function applyDrilldownFilter({ topicId = 0, sentiment = '', star = 0, contentTab = 'ai', scroll = false }) {
      topicFilter = topicId;
      sentimentFilter = sentiment;
      starFilter = star;
      contentTypeTab = contentTab;
      mismatchOnly = false;
      renderFilterBars();
      renderStarDistribution();
      renderReviewsList();
      if (scroll) {
        const el = document.getElementById('reviews-anchor');
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    function clearAllFilters() {
      starFilter = 0;
      topicFilter = 0;
      sentimentFilter = '';
      mismatchOnly = false;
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
        const isStarOnly = Boolean(r.is_star_only);
        if (contentTypeTab === 'ai' && isStarOnly) return false;
        if (contentTypeTab === 'star_only' && !isStarOnly) return false;
        if (starFilter > 0 && Number(r.rating) !== starFilter) return false;
        if (mismatchOnly && !r.is_mismatch) return false;
        if (topicFilter > 0 && sentimentFilter) {
          if (!(r.labels || []).some(l => Number(l.topic_id) === topicFilter && l.sentiment === sentimentFilter)) return false;
        } else if (topicFilter > 0) {
          if (!(r.labels || []).some(l => Number(l.topic_id) === topicFilter)) return false;
        } else if (sentimentFilter) {
          if (!(r.labels || []).some(l => l.sentiment === sentimentFilter)) return false;
        }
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
            <p class="text-sm font-bold text-slate-700">Không có bài đánh giá nào khớp bộ lọc hiện tại</p>
            <button type="button" onclick="clearAllFilters()" class="px-4 py-2 rounded-xl bg-[#A5E838] text-[#181A20] text-xs font-extrabold">Xóa bộ lọc</button>
          </div>`;
        return;
      }

      root.innerHTML = filtered.map(r => {
        const st = Math.max(1, Math.min(5, Number(r.rating || 5)));
        const isStarOnly = Boolean(r.is_star_only);
        const labelChips = (r.labels || []).map(l => {
          const sVi = SENTIMENT_LABELS_VI[l.sentiment] || l.sentiment;
          return `<span class="inline-flex items-center gap-1 text-[11px] font-extrabold px-2.5 py-0.5 rounded-full border" style="${SENTIMENT_CHIP_STYLES[l.sentiment] || ''}">${esc(l.topic_name)} · ${esc(sVi)}</span>`;
        }).join('');

        const contentHtml = isStarOnly
          ? `<span class="italic text-slate-400">[Chỉ đánh giá sao — bỏ qua AI để không nhiễu thống kê chủ đề]</span>`
          : r.highlighted_html;

        return `
          <button type="button" onclick="openDrawer(${r.id})"
            class="w-full text-left p-4 rounded-2xl border ${r.is_mismatch ? 'border-amber-300 bg-amber-50/25' : 'border-[#EEF2F6]'} hover:border-slate-300 hover:bg-[#FAFBFD] transition flex gap-3.5">
            <span class="w-1.5 rounded-full shrink-0" style="background:${STAR_COLORS[st]}"></span>
            <div class="flex-1 min-w-0 space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                  <span class="text-sm font-extrabold text-[#181A20] truncate">${esc(r.author_name)}</span>
                  <span class="text-[11px] font-extrabold px-2.5 py-0.5 rounded-full border shrink-0" style="${STAR_BADGE_STYLES[st]}">${st}★</span>
                  ${r.is_mismatch ? `<span class="text-[11px] font-extrabold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300">⚠ Lệch pha sao/chữ</span>` : ''}
                </div>
                <span class="text-[11px] text-slate-400 shrink-0">${esc(r.created_at)}</span>
              </div>
              <div class="text-xs sm:text-sm text-slate-800 leading-relaxed">${contentHtml}</div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <div class="flex flex-wrap gap-1.5">
                  ${labelChips || (isStarOnly ? '' : '<span class="text-[11px] text-slate-400 italic">Chưa có nhãn chủ đề</span>')}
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
            Chưa phát hiện chủ đề nào có nhận xét <strong>Tiêu cực</strong> trên địa điểm này.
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
          <div class="pt-1">
            <button type="button" onclick="applyDrilldownFilter({ topicId: ${ins.topic_id}, sentiment: 'Negative', star: 0, contentTab: 'ai', scroll: true })"
              class="px-3 py-1 rounded-lg text-[11px] font-extrabold text-white" style="background:#EF4444">Xem nhận xét Tiêu cực</button>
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
        renderAspectSentimentChart();
        renderStarDistribution();
        renderAspectMatrixTable();
        renderFilterBars();
        renderReviewsList();
        renderInsights();
      }
      if (window.lucide) lucide.createIcons();
    }

    // =========================================================================
    // DRAWER CHI TIẾT & DUYỆT / SỬA NHÃN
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
      document.getElementById('drawer-title').textContent = `${rev.author_name} · ${st}★ (#${rev.id})`;
      document.getElementById('drawer-subtitle').textContent = `${rev.product_name} · ${rev.created_at}`;

      const topicsOptions = (rev.available_topics || []).map(t => `<option value="${t.id}">${esc(t.name)}</option>`).join('');
      const labelsHtml = (rev.labels || []).length === 0
        ? '<p class="text-xs text-slate-400 italic">Chưa gán chủ đề nào. Bấm Chạy lại AI hoặc thêm thủ công bên dưới.</p>'
        : rev.labels.map(lb => {
            const sVi = SENTIMENT_LABELS_VI[lb.sentiment] || lb.sentiment;
            return `
              <div class="p-3 rounded-xl border border-[#EEF2F6] bg-white flex items-center justify-between gap-2">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5">
                    <p class="text-xs font-extrabold text-[#181A20]">${esc(lb.topic_name)}</p>
                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full border" style="${SENTIMENT_CHIP_STYLES[lb.sentiment] || ''}">${esc(sVi)}</span>
                  </div>
                  <p class="text-[11px] text-slate-500 truncate mt-0.5">Bằng chứng: "${esc(lb.evidence || '—')}"</p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                  <button type="button" onclick="toggleConfirmLabel(${lb.id}, ${lb.is_confirmed ? 'false' : 'true'})"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold ${lb.is_confirmed ? 'bg-[#A5E838] text-[#181A20]' : 'bg-slate-100 text-slate-600'}">
                    ${lb.is_confirmed ? 'Đã duyệt ✓' : 'Duyệt'}
                  </button>
                  <button type="button" onclick="deleteLabel(${lb.id})" class="px-2 py-1 rounded-lg bg-red-50 text-red-600 text-[11px] font-bold">Xóa</button>
                </div>
              </div>`;
          }).join('');

      document.getElementById('drawer-body').innerHTML = `
        <div class="flex flex-wrap items-center gap-2">
          <span class="px-3 py-1 rounded-full text-xs font-extrabold border" style="${STAR_BADGE_STYLES[st]}">${st} sao</span>
          ${rev.is_mismatch ? `<span class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-amber-100 text-amber-900 border border-amber-300">⚠ ${esc(rev.mismatch_reason)}</span>` : ''}
          <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">${esc(rev.variant_label)}</span>
        </div>

        <div class="space-y-2">
          <p class="text-xs font-bold uppercase text-slate-400">Nội dung gốc &amp; Highlight bằng chứng PhoBERT</p>
          <div class="p-4 rounded-2xl bg-[#FAFBFD] border border-[#EEF2F6] text-sm text-slate-800 leading-relaxed">${rev.highlighted_html}</div>
        </div>

        <div class="space-y-2.5">
          <div class="flex items-center justify-between">
            <p class="text-xs font-bold uppercase text-slate-400">Nhãn Chủ đề &amp; Cảm xúc AI</p>
            <button type="button" onclick="retryAiFromDrawer(${rev.id})" class="text-xs font-bold px-3 py-1 rounded-lg bg-slate-100 hover:bg-[#A5E838] text-slate-800">Chạy lại Dual-Model AI</button>
          </div>
          <div class="space-y-2">${labelsHtml}</div>

          ${topicsOptions ? `
            <form onsubmit="handleAddManualLabel(event, ${rev.id})" class="p-3.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-2">
              <p class="text-[11px] font-bold text-slate-600">Bổ sung / sửa nhãn thủ công (tự động khóa duyệt)</p>
              <div class="grid grid-cols-2 gap-2">
                <select name="topic_id" class="px-2.5 py-1.5 rounded-lg border border-[#EEF2F6] bg-white text-xs font-bold">${topicsOptions}</select>
                <select name="sentiment" class="px-2.5 py-1.5 rounded-lg border border-[#EEF2F6] bg-white text-xs font-bold">
                  <option value="Positive">Tích cực (Positive)</option>
                  <option value="Neutral">Trung lập (Neutral)</option>
                  <option value="Negative">Tiêu cực (Negative)</option>
                </select>
              </div>
              <input name="evidence" type="text" placeholder="Trích đoạn bằng chứng trong câu..." class="w-full px-3 py-1.5 rounded-lg border border-[#EEF2F6] bg-white text-xs" />
              <button type="submit" class="w-full py-2 rounded-lg bg-[#181A20] text-white text-xs font-bold hover:bg-slate-800">+ Lưu &amp; Xác nhận nhãn</button>
            </form>` : ''}
        </div>

        <div class="pt-3 border-t border-[#EEF2F6] flex justify-end">
          <button type="button" onclick="handleDeleteReview(${rev.id})" class="text-xs font-bold text-red-600 hover:underline">Xóa bài đánh giá này khỏi MySQL</button>
        </div>`;
    }

    async function reloadActivePlace() {
      const codeParam = STATE.selected_code ? `&product_code=${encodeURIComponent(STATE.selected_code)}` : '';
      const res = await fetch(`api.php?action=gmaps_place_dashboard${codeParam}`);
      const data = await res.json();
      if (data.ok) {
        STATE.selected_code = data.selected_code;
        STATE.recent_places = data.recent_places || STATE.recent_places;
        STATE.place_dashboard = data.place_dashboard;
            renderAll();
        updateChatContextLabel();
      }
    }

    async function handleAddManualLabel(e, reviewId) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const res = await fetch('api.php?action=save_label', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          review_id: reviewId,
          topic_id: Number(fd.get('topic_id')),
          sentiment: String(fd.get('sentiment') || 'Positive'),
          evidence: fd.get('evidence'),
          is_confirmed: true,
        }),
      });
      const data = await res.json();
      if (data.ok && data.review) {
        renderDrawerContent(data.review);
        await reloadActivePlace();
        toast('success', 'Đã lưu & khóa duyệt nhãn vào MySQL!');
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
        toast('success', confirmed ? 'Đã xác nhận nhãn' : 'Đã bỏ xác nhận');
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
        toast('info', 'Đã xóa nhãn');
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

    // =========================================================================
    // CHATBOT TRỢ LÝ AI TRÊN TRANG QUẢN TRỊ
    // =========================================================================
    let adminChatOpen = false;
    let adminChatBusy = false;
    let adminChatInitialized = false;
    let adminChatHistory = [];

    function formatChatMarkdown(text) {
      let html = esc(text);
      html = html.replace(/`([^`]+)`/g, '<code class="px-1.5 py-0.5 rounded bg-slate-200/70 text-[#181A20] text-[11px] font-bold">$1</code>');
      html = html.replace(/\*\*([^*]+)\*\*/g, '<strong class="font-extrabold text-[#181A20]">$1</strong>');
      html = html.replace(/\*([^*]+)\*/g, '<em class="italic">$1</em>');
      html = html.replace(/\n/g, '<br/>');
      return html;
    }

    function updateChatContextLabel() {
      const ctxEl = document.getElementById('admin-chat-context');
      if (!ctxEl) return;
      const p = STATE.place_dashboard ? STATE.place_dashboard.place : null;
      ctxEl.textContent = p ? `Đang xem: ${p.name}` : 'Giải đáp thắc mắc & hướng dẫn vận hành';
    }

    function appendChatMessage(role, text, timeStr = '', modelLabel = '') {
      const box = document.getElementById('admin-chat-messages');
      if (!box) return;
      const nowLabel = timeStr || new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
      const isUser = role === 'user';
      const senderLabel = isUser
        ? 'Bạn'
        : (modelLabel ? `Trợ lý AI · ${modelLabel}` : 'Trợ lý AI');
      const wrapper = document.createElement('div');
      wrapper.className = `flex flex-col ${isUser ? 'items-end' : 'items-start'}`;
      wrapper.innerHTML = `
        <div class="${isUser ? 'chat-bubble-user' : 'chat-bubble-bot'}">
          ${isUser ? esc(text).replace(/\n/g, '<br/>') : formatChatMarkdown(text)}
        </div>
        <span class="text-[10px] text-slate-400 mt-1 px-1">${esc(senderLabel)} · ${esc(nowLabel)}</span>`;
      box.appendChild(wrapper);
      box.scrollTop = box.scrollHeight;
    }

    function renderChatSuggestions(items) {
      const root = document.getElementById('admin-chat-suggestions');
      if (!root) return;
      const list = Array.isArray(items) && items.length > 0 ? items : [];
      root.innerHTML = list.map(q => `
        <button type="button" onclick="sendQuickChatPrompt(${JSON.stringify(q).replace(/"/g, '&quot;')})"
          class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-[#F7F9FB] hover:bg-[#A5E838]/40 text-slate-700 border border-[#EEF2F6] transition text-left">
          ${esc(q)}
        </button>`).join('');
    }

    function initAdminChatWelcome() {
      const box = document.getElementById('admin-chat-messages');
      if (!box) return;
      box.innerHTML = '';
      adminChatHistory = [];
      updateChatContextLabel();
      const p = STATE.place_dashboard ? STATE.place_dashboard.place : null;
      const welcomeText = p
        ? `Xin chào! Mình là **Trợ lý AI feedia**.\nHiện bạn đang xem địa điểm **${p.name}**. Bạn cần giải đáp thắc mắc gì về dữ liệu đánh giá, điểm mạnh/yếu, bài lệch pha hay cách sử dụng hệ thống?`
        : 'Xin chào! Mình là **Trợ lý AI feedia**.\nHãy đặt câu hỏi bất kỳ về hệ thống phân tích Google Maps, Chrome Extension hoặc trạng thái Dual-Model AI nhé!';
      appendChatMessage('bot', welcomeText);
      renderChatSuggestions(
        p
          ? [
              'Tóm tắt điểm mạnh & điểm yếu của địa điểm này',
              'Khía cạnh nào bị chê nhiều nhất?',
              'Có bao nhiêu bài lệch pha sao và chữ?',
              'Gợi ý giải pháp cải thiện ưu tiên',
            ]
          : [
              'Hướng dẫn cách dùng Chrome Extension',
              'Trạng thái hệ thống Dual-Model AI',
              'Hệ thống hỗ trợ những bộ chủ đề nào?',
            ]
      );
      adminChatInitialized = true;
    }

    function resetAdminChat() {
      initAdminChatWelcome();
    }

    function toggleAdminChat(forceState = null) {
      adminChatOpen = forceState === null ? !adminChatOpen : Boolean(forceState);
      const panel = document.getElementById('admin-chat-panel');
      if (!panel) return;
      panel.classList.toggle('chat-closed', !adminChatOpen);
      if (adminChatOpen) {
        if (!adminChatInitialized) initAdminChatWelcome();
        updateChatContextLabel();
        if (window.lucide) lucide.createIcons();
        const inp = document.getElementById('admin-chat-input');
        if (inp) setTimeout(() => inp.focus(), 60);
      }
    }

    function sendQuickChatPrompt(promptText) {
      if (adminChatBusy) return;
      const inp = document.getElementById('admin-chat-input');
      if (inp) inp.value = promptText;
      submitAdminChatMessage(promptText);
    }

    function handleAdminChatSubmit(e) {
      e.preventDefault();
      const inp = document.getElementById('admin-chat-input');
      const text = (inp.value || '').trim();
      if (!text || adminChatBusy) return;
      submitAdminChatMessage(text);
    }

    async function submitAdminChatMessage(message) {
      const inp = document.getElementById('admin-chat-input');
      const sendBtn = document.getElementById('admin-chat-send-btn');
      const box = document.getElementById('admin-chat-messages');

      adminChatBusy = true;
      if (inp) inp.value = '';
      if (sendBtn) sendBtn.disabled = true;

      appendChatMessage('user', message);

      // Hiển thị trạng thái đang trả lời
      const typingEl = document.createElement('div');
      typingEl.id = 'admin-chat-typing';
      typingEl.className = 'flex items-start';
      typingEl.innerHTML = `<div class="chat-bubble-bot" style="color:#64748b;font-style:italic;">Qwen2.5 AI đang tổng hợp &amp; trả lời...</div>`;
      box.appendChild(typingEl);
      box.scrollTop = box.scrollHeight;

      try {
        const res = await fetch('api.php?action=admin_chat', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            message,
            product_code: STATE.selected_code || '',
            history: adminChatHistory.slice(-6),
          }),
        });
        const data = await res.json();
        typingEl.remove();

        if (!res.ok || !data.ok) {
          appendChatMessage('bot', 'Xin lỗi, mình gặp sự cố khi xử lý câu hỏi: ' + (data.error || `HTTP ${res.status}`));
        } else {
          const modelLabel = data.provider === 'ollama'
            ? (String(data.model || 'Qwen2.5').includes('qwen') ? 'Qwen2.5' : String(data.model || 'LLM'))
            : (data.provider === 'fallback' ? 'Dự phòng' : '');
          appendChatMessage('bot', data.reply || 'Mình chưa có câu trả lời phù hợp.', data.timestamp || '', modelLabel);
          adminChatHistory.push({ role: 'user', content: message });
          adminChatHistory.push({ role: 'assistant', content: String(data.reply || '') });
          if (adminChatHistory.length > 12) {
            adminChatHistory = adminChatHistory.slice(-12);
          }
          if (Array.isArray(data.suggestions)) {
            renderChatSuggestions(data.suggestions);
          }
        }
      } catch (_err) {
        typingEl.remove();
        appendChatMessage('bot', 'Không kết nối được máy chủ PHP (`api.php?action=admin_chat`). Bạn hãy kiểm tra lại dịch vụ cổng 8080 nhé.');
      } finally {
        adminChatBusy = false;
        if (sendBtn) sendBtn.disabled = false;
        if (inp) inp.focus();
      }
    }

    renderAll();
    updateChatContextLabel();
  </script>
</body>
</html>
