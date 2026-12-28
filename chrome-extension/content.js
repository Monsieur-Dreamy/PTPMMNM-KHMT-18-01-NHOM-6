/**
 * Feedia ABSA — Content Script cho Google Maps (Manifest V3)
 * - MutationObserver phát hiện trang chi tiết địa điểm (/maps/place/) và chèn nút "⚡ Phân tích đánh giá (AI)" (#A5E838).
 * - Bấm nút mở Popover bo tròn với 3 mục cấu hình:
 *   1) Số lượng: 30 | 50 (mặc định) | 100 | 300 + checkbox "Chỉ đếm bài có nội dung chữ"
 *   2) Chế độ & Thời gian: Mới nhất (mặc định) | Nổi bật nhất | 7 ngày qua | 30 ngày qua
 *   3) Mức sao ưu tiên: Tất cả sao (mặc định) | Tích cực (4–5★) | Tiêu cực (1–2★)
 * - Đọc trực tiếp DOM tab Google Maps, tự mở tab Đánh giá, chọn đúng chế độ Sắp xếp, cuộn nhẹ & bấm "Thêm",
 *   gửi JSON qua background.js tới FastAPI (:8000/v1/gmaps/ingest-and-analyze) rồi mở Dashboard admin.php.
 */

(() => {
  'use strict';

  const BTN_WRAP_ID = 'feedia-ai-btn-wrap';
  const POPOVER_ID = 'feedia-ai-popover';
  const RAM_SAVER_STYLE_ID = 'feedia-ram-saver-css';
  const STORAGE_KEY_HIDE = 'hideExtraButtons';
  const CHUNK_SIZE = 100;
  const MAX_STAGNANT_ROUNDS = 5;

  const EXTRA_ACTION_KEYWORDS = [
    'đường đi',
    'directions',
    'lưu',
    'save',
    'gần đó',
    'nearby',
    'gửi tới điện thoại',
    'send to phone',
    'send to your phone',
    'chia sẻ',
    'share',
  ];

  let hideExtraButtons = false;
  let lastUrl = window.location.href;
  let scheduledTimer = null;
  let isAnalyzingNow = false;
  let stopRequested = false;

  const config = {
    limit: 0,              // 0 = mặc định Lấy toàn bộ (cuộn tới đáy danh sách)
    textOnly: false,
    sortMode: 'newest',    // 'newest' | 'relevant' | '7d' | '30d'
    starFilter: 'all',     // 'all' | 'positive' | 'negative'
  };

  const sleep = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

  function isPlacePage() {
    return window.location.href.includes('/maps/place/');
  }

  function getPlacePane() {
    const mains = Array.from(document.querySelectorAll('div[role="main"]'));
    for (let i = mains.length - 1; i >= 0; i--) {
      const m = mains[i];
      if (m.querySelector('h1.DUwDvf') || m.querySelector('h1')) return m;
    }
    for (let i = mains.length - 1; i >= 0; i--) {
      const aria = (mains[i].getAttribute('aria-label') || '').trim().toLowerCase();
      if (aria && aria !== 'kết quả' && aria !== 'results') return mains[i];
    }
    return document.body;
  }

  function getPlaceName() {
    const pane = getPlacePane();
    const h1 = pane.querySelector('h1.DUwDvf') || pane.querySelector('h1') || document.querySelector('h1.DUwDvf');
    if (h1) {
      const txt = h1.textContent.trim();
      if (txt && !['kết quả', 'results', 'google maps'].includes(txt.toLowerCase())) {
        return txt;
      }
    }
    const title = (document.title || '').replace(/\s*-\s*Google Maps.*$/i, '').trim();
    if (title && !['google maps', 'kết quả', 'results'].includes(title.toLowerCase())) {
      return title;
    }
    return '';
  }

  function getPlaceCategory(pane) {
    const btn =
      pane.querySelector('button.DkEaL') ||
      pane.querySelector('button[jsaction*="category"]') ||
      pane.querySelector('span.DkEaL');
    if (btn) {
      const txt = (btn.textContent || '').trim();
      if (txt) return txt;
    }
    return '';
  }

  function getPlaceAddress(pane) {
    const btn =
      pane.querySelector('button[data-item-id="address"]') ||
      pane.querySelector('button[aria-label^="Địa chỉ:"]') ||
      pane.querySelector('button[aria-label^="Address:"]');
    if (!btn) return '';
    const inner = btn.querySelector('.fontBodyMedium') || btn;
    let txt = (inner.textContent || btn.getAttribute('aria-label') || '').trim();
    txt = txt.replace(/^(?:Địa chỉ|Address)\s*:\s*/i, '').trim();
    return txt;
  }

  function getExternalRating(pane) {
    const el =
      pane.querySelector('div.F7nice span[aria-hidden="true"]') ||
      pane.querySelector('div.fontDisplayLarge');
    if (!el) return null;
    const m = (el.textContent || '').replace(',', '.').match(/(\d(?:\.\d)?)/);
    if (!m) return null;
    const val = parseFloat(m[1]);
    return val >= 0 && val <= 5 ? val : null;
  }

  function getTotalReviewsExternal(pane) {
    const candidates = [
      pane.querySelector('div.F7nice span[aria-label*="bài đánh giá"]'),
      pane.querySelector('div.F7nice span[aria-label*="review"]'),
      pane.querySelector('button[aria-label*="bài đánh giá"]'),
      pane.querySelector('button[aria-label*="review"]'),
    ];
    for (const el of candidates) {
      if (!el) continue;
      const raw = (el.getAttribute('aria-label') || el.textContent || '').trim();
      const digits = raw.replace(/[^\d]/g, '');
      if (digits) {
        const num = parseInt(digits, 10);
        if (!Number.isNaN(num) && num >= 0) return num;
      }
    }
    const f7 = pane.querySelector('div.F7nice');
    if (f7) {
      const m = (f7.textContent || '').match(/\(([\d.,\s]+)\)/);
      if (m) {
        const num = parseInt(m[1].replace(/[^\d]/g, ''), 10);
        if (!Number.isNaN(num)) return num;
      }
    }
    return null;
  }

  function getCoordsFromUrl(url) {
    const mExact = url.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/);
    if (mExact) {
      return { latitude: parseFloat(mExact[1]), longitude: parseFloat(mExact[2]) };
    }
    const mVp = url.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
    if (mVp) {
      return { latitude: parseFloat(mVp[1]), longitude: parseFloat(mVp[2]) };
    }
    return { latitude: null, longitude: null };
  }

  function getPlaceImage(pane) {
    const img =
      pane.querySelector('button.aoRNLd img') ||
      pane.querySelector('div.ZKCDEc img') ||
      pane.querySelector('div.RZ66Rb img');
    return img && img.src ? img.src : null;
  }

  function parseRelativeDays(rawTime) {
    if (!rawTime) return 0;
    const s = rawTime.trim().toLowerCase();
    const m = s.match(/(\d+)/);
    const qty = m ? parseInt(m[1], 10) : 1;
    if (s.includes('giây') || s.includes('second') || s.includes('phút') || s.includes('minute') || s.includes('giờ') || s.includes('tiếng') || s.includes('hour')) {
      return 0;
    }
    if (s.includes('ngày') || s.includes('day')) return qty;
    if (s.includes('tuần') || s.includes('week')) return qty * 7;
    if (s.includes('tháng') || s.includes('month')) return qty * 30;
    if (s.includes('năm') || s.includes('year')) return qty * 365;
    return 0;
  }

  function hasMeaningfulText(text) {
    if (!text) return false;
    const cleaned = text
      .replace(/^\s*\((?:Được Google dịch|Translated by Google)\)\s*/i, '')
      .replace(/\s*\((?:Bản gốc|Original)\)[\s\S]*$/i, '')
      .trim();
    const letters = cleaned.match(/[A-Za-z0-9\u00C0-\u1EF9]/g);
    return Boolean(letters && letters.length >= 2);
  }

  function detectVariant(cardText) {
    const low = (cardText || '').toLowerCase();
    if (low.includes('ăn tại chỗ') || low.includes('dine in')) return 'Ăn tại chỗ';
    if (low.includes('mang đi') || low.includes('takeout') || low.includes('take away')) return 'Mang đi';
    if (low.includes('giao hàng') || low.includes('delivery')) return 'Giao hàng';
    return 'Khách Google Maps';
  }

  function parseCard(card) {
    const authorEl = card.querySelector('div.d4r55') || card.querySelector('button.al6Kxe div.d4r55');
    const author = authorEl ? authorEl.textContent.trim() : 'Khách Google Maps';

    const starEl =
      card.querySelector('span.kvMYJc[aria-label]') ||
      card.querySelector('span[role="img"][aria-label*="sao"]') ||
      card.querySelector('span[role="img"][aria-label*="star"]');
    const starAria = starEl ? (starEl.getAttribute('aria-label') || '') : '';
    const starMatch = starAria.replace(',', '.').match(/(\d(?:\.\d)?)/);
    const rating = starMatch ? Math.max(1, Math.min(5, Math.round(parseFloat(starMatch[1])))) : 5;

    const timeEl = card.querySelector('span.rsqaWe');
    const relativeTime = timeEl ? timeEl.textContent.trim() : '';

    const textEl = card.querySelector('span.wiI7pd');
    const content = textEl ? textEl.textContent.trim() : '';

    const likeEl = card.querySelector('span.pkWtMe');
    const likes = likeEl ? parseInt((likeEl.textContent || '').replace(/[^\d]/g, ''), 10) || 0 : 0;

    return {
      author_name: author || 'Khách Google Maps',
      rating,
      relative_time: relativeTime,
      content,
      likes,
      variant_label: detectVariant(card.innerText || ''),
    };
  }

  // =========================================================================
  // POPOVER CẤU HÌNH BO TRÒN
  // =========================================================================
  function ensurePopover() {
    let pop = document.getElementById(POPOVER_ID);
    if (pop) return pop;

    pop = document.createElement('div');
    pop.id = POPOVER_ID;
    pop.innerHTML = `
      <div class="feedia-pop-header">
        <div class="feedia-pop-title">
          <span>⚡ Phân tích Đánh giá AI</span>
          <span class="feedia-pop-badge">PhoBERT + Bi-Encoder</span>
        </div>
        <button type="button" class="feedia-pop-close" id="feedia-pop-close" title="Đóng">×</button>
      </div>
      <div class="feedia-pop-body">
        <div class="feedia-pop-place">
          <div class="feedia-pop-place-name" id="feedia-pop-place-name">Đang nhận diện địa điểm...</div>
          <div class="feedia-pop-place-meta" id="feedia-pop-place-meta">Google Maps DOM Reader</div>
        </div>

        <div>
          <div class="feedia-section-label">1. Phạm vi thu thập</div>
          <div class="feedia-pill-row" data-group="limit">
            <button type="button" class="feedia-pill feedia-active" data-val="0">Tất cả (tới đáy)</button>
            <button type="button" class="feedia-pill" data-val="100">100</button>
            <button type="button" class="feedia-pill" data-val="300">300</button>
            <button type="button" class="feedia-pill" data-val="500">500</button>
          </div>
          <label class="feedia-checkbox-row">
            <input type="checkbox" id="feedia-opt-text-only" />
            <span>Chỉ đếm bài có nội dung chữ</span>
          </label>
        </div>

        <div>
          <div class="feedia-section-label">2. Chế độ &amp; Thời gian</div>
          <div class="feedia-pill-row" data-group="sortMode">
            <button type="button" class="feedia-pill feedia-active" data-val="newest">Mới nhất</button>
            <button type="button" class="feedia-pill" data-val="relevant">Nổi bật nhất</button>
            <button type="button" class="feedia-pill" data-val="7d">7 ngày qua</button>
            <button type="button" class="feedia-pill" data-val="30d">30 ngày qua</button>
          </div>
        </div>

        <div>
          <div class="feedia-section-label">3. Mức sao ưu tiên</div>
          <div class="feedia-pill-row" data-group="starFilter">
            <button type="button" class="feedia-pill feedia-active" data-val="all">Tất cả sao</button>
            <button type="button" class="feedia-pill" data-val="positive">Tích cực (4–5★)</button>
            <button type="button" class="feedia-pill" data-val="negative">Tiêu cực (1–2★)</button>
          </div>
        </div>

        <button type="button" class="feedia-start-btn" id="feedia-start-btn">
          ⚡ Bắt đầu quét toàn bộ &amp; Phân tích
        </button>

        <div class="feedia-progress-box" id="feedia-progress-box">
          <div class="feedia-progress-top">
            <span id="feedia-progress-text">Đang chuẩn bị...</span>
            <span id="feedia-progress-pct">0%</span>
          </div>
          <div class="feedia-progress-track">
            <div class="feedia-progress-fill" id="feedia-progress-fill"></div>
          </div>
          <div style="display:flex;gap:8px;margin-top:8px;">
            <button type="button" class="feedia-start-btn" id="feedia-stop-btn" style="display:none;flex:1;background:#E11D48;color:#FFFFFF;">
              Dừng
            </button>
            <button type="button" class="feedia-start-btn" id="feedia-open-dash-now" style="display:none;flex:1.4;background:#0F766E;color:#FFFFFF;">
              Mở Dashboard
            </button>
          </div>
        </div>

        <div class="feedia-error-msg" id="feedia-error-msg"></div>
      </div>
    `;

    document.body.appendChild(pop);

    pop.querySelector('#feedia-pop-close').addEventListener('click', () => {
      if (!isAnalyzingNow) closePopover();
    });

    pop.querySelectorAll('.feedia-pill-row').forEach((row) => {
      const group = row.getAttribute('data-group');
      row.querySelectorAll('.feedia-pill').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (isAnalyzingNow) return;
          row.querySelectorAll('.feedia-pill').forEach((b) => b.classList.remove('feedia-active'));
          btn.classList.add('feedia-active');
          const val = btn.getAttribute('data-val');
          if (group === 'limit') config.limit = val === '0' ? 0 : (parseInt(val, 10) || 0);
          if (group === 'sortMode') config.sortMode = val || 'newest';
          if (group === 'starFilter') config.starFilter = val || 'all';
        });
      });
    });

    pop.querySelector('#feedia-opt-text-only').addEventListener('change', (e) => {
      config.textOnly = Boolean(e.target.checked);
    });

    pop.querySelector('#feedia-start-btn').addEventListener('click', () => {
      runDirectAnalyzeFlow();
    });

    document.addEventListener('click', (ev) => {
      if (isAnalyzingNow) return;
      const wrap = document.getElementById(BTN_WRAP_ID);
      if (
        pop.classList.contains('feedia-open') &&
        !pop.contains(ev.target) &&
        (!wrap || !wrap.contains(ev.target))
      ) {
        closePopover();
      }
    });

    return pop;
  }

  function setPopoverProgress(pct, text) {
    const box = document.getElementById('feedia-progress-box');
    const txtEl = document.getElementById('feedia-progress-text');
    const pctEl = document.getElementById('feedia-progress-pct');
    const fillEl = document.getElementById('feedia-progress-fill');
    if (!box) return;
    box.classList.add('feedia-visible');
    const clamped = Math.max(0, Math.min(100, Math.round(pct)));
    txtEl.textContent = text;
    pctEl.textContent = `${clamped}%`;
    fillEl.style.width = `${clamped}%`;
  }

  function setPopoverError(msg) {
    const errEl = document.getElementById('feedia-error-msg');
    if (!errEl) return;
    if (!msg) {
      errEl.textContent = '';
      errEl.classList.remove('feedia-visible');
    } else {
      errEl.textContent = msg;
      errEl.classList.add('feedia-visible');
    }
  }

  function openPopover() {
    const pop = ensurePopover();
    const pane = getPlacePane();
    const name = getPlaceName() || 'Địa điểm Google Maps';
    const category = getPlaceCategory(pane);
    const rating = getExternalRating(pane);
    const totalExt = getTotalReviewsExternal(pane);

    const nameEl = pop.querySelector('#feedia-pop-place-name');
    const metaEl = pop.querySelector('#feedia-pop-place-meta');
    if (nameEl) nameEl.textContent = name;
    if (metaEl) {
      const parts = [];
      if (category) parts.push(category);
      if (rating !== null) parts.push(`${rating.toFixed(1)}★`);
      if (totalExt !== null) parts.push(`${totalExt.toLocaleString('vi-VN')} đánh giá`);
      metaEl.textContent = parts.length ? parts.join(' · ') : 'Sẵn sàng đọc DOM Google Maps';
    }

    setPopoverError('');
    pop.classList.add('feedia-open');

    // Định vị popover ngay cạnh nút kích hoạt
    const btn = document.querySelector(`#${BTN_WRAP_ID} .feedia-ai-btn`);
    if (btn) {
      const rect = btn.getBoundingClientRect();
      const popW = 348;
      let left = rect.left;
      if (left + popW > window.innerWidth - 12) {
        left = Math.max(12, window.innerWidth - popW - 12);
      }
      let top = rect.bottom + 8;
      if (top + 380 > window.innerHeight - 12) {
        top = Math.max(12, rect.top - 380);
      }
      pop.style.left = `${left}px`;
      pop.style.top = `${top}px`;
    } else {
      pop.style.left = '24px';
      pop.style.top = '80px';
    }
  }

  function closePopover() {
    const pop = document.getElementById(POPOVER_ID);
    if (pop) pop.classList.remove('feedia-open');
  }

  function togglePopover() {
    const pop = document.getElementById(POPOVER_ID);
    if (pop && pop.classList.contains('feedia-open')) {
      closePopover();
    } else {
      openPopover();
    }
  }

  // =========================================================================
  // THUẬT TOÁN ĐỌC DOM GOOGLE MAPS THÔNG MINH
  // =========================================================================
  async function selectGoogleMapsSort() {
    const pane = getPlacePane();
    const sortBtn =
      pane.querySelector('button[aria-label*="Sắp xếp"]') ||
      pane.querySelector('button[data-value="Sắp xếp"]') ||
      pane.querySelector('button[aria-label*="Sort"]') ||
      pane.querySelector('button[data-value="Sort"]');
    if (!sortBtn) return;

    let targetMatcher;
    if (config.starFilter === 'positive') {
      targetMatcher = (txt) => txt.includes('cao nhất') || txt.includes('highest');
    } else if (config.starFilter === 'negative') {
      targetMatcher = (txt) => txt.includes('thấp nhất') || txt.includes('lowest');
    } else if (config.sortMode === 'relevant') {
      targetMatcher = (txt) => txt.includes('liên quan') || txt.includes('relevant');
    } else {
      targetMatcher = (txt) => txt.includes('mới nhất') || txt.includes('newest');
    }

    try {
      sortBtn.click();
      await sleep(700);
      const menuItems = Array.from(document.querySelectorAll('div[role="menuitemradio"]'));
      const matched = menuItems.find((item) => targetMatcher((item.textContent || '').trim().toLowerCase()));
      if (matched) {
        matched.click();
        await sleep(1600);
      } else {
        document.body.click();
      }
    } catch (_e) {}
  }

  function scrollReviewFeedOneStep() {
    const cardsNow = document.querySelectorAll('div.jftiEf');
    const lastCard = cardsNow.length > 0 ? cardsNow[cardsNow.length - 1] : null;
    if (lastCard) {
      try {
        lastCard.scrollIntoView({ behavior: 'instant', block: 'end' });
      } catch (_e) {}
      let el = lastCard.parentElement;
      while (el && el !== document.body) {
        const st = window.getComputedStyle(el);
        if ((st.overflowY === 'auto' || st.overflowY === 'scroll') && el.scrollHeight > el.clientHeight + 10) {
          el.scrollTop = el.scrollHeight;
          el.dispatchEvent(new Event('scroll', { bubbles: true }));
        }
        el = el.parentElement;
      }
    }
    const activePane = getPlacePane();
    activePane.querySelectorAll('div.m6QErb.DxyBCb').forEach((box) => {
      if (box.scrollHeight > box.clientHeight + 10) {
        box.scrollTop = box.scrollHeight;
        box.dispatchEvent(new Event('scroll', { bubbles: true }));
      }
    });
  }

  function expandMoreButtons() {
    document
      .querySelectorAll('div.jftiEf button.w8nwRe, div.jftiEf button[aria-label*="Xem thêm"], div.jftiEf button[aria-label*="See more"]')
      .forEach((b) => {
        try {
          b.click();
        } catch (_e) {}
      });
  }

  function injectHideReviewImagesCss() {
    if (document.getElementById(RAM_SAVER_STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = RAM_SAVER_STYLE_ID;
    style.textContent = `
      div.jftiEf img,
      div.jftiEf button.Tya61d,
      div.jftiEf .KtCyie,
      div.jftiEf .NBa7we,
      div.jftiEf .WEBjve {
        display: none !important;
      }
    `;
    (document.head || document.documentElement).appendChild(style);
  }

  function removeHideReviewImagesCss() {
    const el = document.getElementById(RAM_SAVER_STYLE_ID);
    if (el) el.remove();
  }

  function extractPlaceIdFromUrl(url) {
    try {
      const u = new URL(url);
      const qPid = u.searchParams.get('query_place_id') || u.searchParams.get('place_id');
      if (qPid) return qPid.trim();
    } catch (_e) {}
    const mCid = String(url || '').match(/!1s(0x[0-9a-fA-F]+:0x[0-9a-fA-F]+)/);
    if (mCid) return mCid[1].toLowerCase();
    const mPlace = String(url || '').match(/\/maps\/place\/([^/@?]+)/);
    if (mPlace) return decodeURIComponent(mPlace[1]).slice(0, 80);
    return '';
  }

  function extractStarDistributionFromDOM(pane) {
    const dist = {};
    const rows = pane.querySelectorAll('tr.BHOKXe[aria-label], div.ExlQHd tr[aria-label]');
    rows.forEach((row) => {
      const aria = row.getAttribute('aria-label') || '';
      const m = aria.match(/([1-5])\s*(?:sao|star)[^0-9]*([\d.,]+)/i);
      if (m) {
        const star = m[1];
        const count = parseInt(m[2].replace(/[.,\s]/g, ''), 10);
        if (!Number.isNaN(count)) {
          dist[star] = count;
        }
      }
    });
    return Object.keys(dist).length > 0 ? dist : null;
  }

  function sendBgMessage(msg) {
    return new Promise((resolve) => {
      chrome.runtime.sendMessage(msg, (res) => {
        if (chrome.runtime.lastError) {
          resolve({ ok: false, error: chrome.runtime.lastError.message });
        } else {
          resolve(res || { ok: false, error: 'Không nhận được phản hồi từ Background Worker.' });
        }
      });
    });
  }

  function sendChunkToBackground(payload) {
    return sendBgMessage({ type: 'INGEST_CHUNK', payload });
  }

  function getReviewFeedScrollHeight() {
    let maxH = 0;
    const cardsNow = document.querySelectorAll('div.jftiEf');
    const lastCard = cardsNow.length > 0 ? cardsNow[cardsNow.length - 1] : null;
    if (lastCard) {
      let el = lastCard.parentElement;
      while (el && el !== document.body) {
        const st = window.getComputedStyle(el);
        if ((st.overflowY === 'auto' || st.overflowY === 'scroll') && el.scrollHeight > el.clientHeight + 10) {
          if (el.scrollHeight > maxH) maxH = el.scrollHeight;
        }
        el = el.parentElement;
      }
    }
    const activePane = getPlacePane();
    activePane.querySelectorAll('div.m6QErb.DxyBCb').forEach((box) => {
      if (box.scrollHeight > maxH) maxH = box.scrollHeight;
    });
    return maxH;
  }

  async function runDirectAnalyzeFlow() {
    if (isAnalyzingNow) return;
    isAnalyzingNow = true;
    stopRequested = false;

    const abortController = new AbortController();
    const startBtn = document.getElementById('feedia-start-btn');
    const stopBtn = document.getElementById('feedia-stop-btn');
    const openNowBtn = document.getElementById('feedia-open-dash-now');
    if (startBtn) startBtn.disabled = true;
    if (stopBtn) {
      stopBtn.style.display = 'block';
      stopBtn.disabled = false;
      stopBtn.textContent = 'Dừng';
      stopBtn.onclick = () => {
        stopRequested = true;
        abortController.abort();
        stopBtn.disabled = true;
        stopBtn.textContent = 'Đang dừng...';
      };
    }
    if (openNowBtn) openNowBtn.style.display = 'none';
    setPopoverError('');

    let latestRedirectUrl = '';

    try {
      const pane = getPlacePane();
      const placeId = extractPlaceIdFromUrl(window.location.href);
      const starDistribution = extractStarDistributionFromDOM(pane);
      const placeInfo = {
        name: getPlaceName(),
        category: getPlaceCategory(pane),
        address: getPlaceAddress(pane),
        source_url: window.location.href,
        external_rating: getExternalRating(pane),
        total_reviews_external: getTotalReviewsExternal(pane),
        latitude: getCoordsFromUrl(window.location.href).latitude,
        longitude: getCoordsFromUrl(window.location.href).longitude,
        image_url: getPlaceImage(pane),
      };

      // =====================================================================
      // BƯỚC 1: CACHE-ASIDE — Kiểm tra DB trước khi cào (GET /api/places/{place_id}/status)
      // =====================================================================
      let knownReviewIds = [];
      if (placeId) {
        setPopoverProgress(4, 'Đang kiểm tra bộ nhớ đệm trên hệ thống...');
        const statusResp = await sendBgMessage({ type: 'CHECK_PLACE_STATUS', placeId });
        if (statusResp && statusResp.ok && statusResp.data) {
          const st = statusResp.data;
          if (st.redirect_url) latestRedirectUrl = st.redirect_url;
          if (st.status === 'fresh' && st.cached && st.redirect_url) {
            setPopoverProgress(100, `Đã có sẵn ${st.total_reviews} đánh giá trong DB — Đang mở Dashboard...`);
            await sleep(300);
            chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: st.redirect_url });
            closePopover();
            return;
          }
          if (Array.isArray(st.known_review_ids)) {
            knownReviewIds = st.known_review_ids;
          }
        }
      }

      // =====================================================================
      // BƯỚC 2: DIRECT RPC DUAL-STREAM (bắt động listugcposts, không cuộn DOM)
      // =====================================================================
      const tabs = Array.from(pane.querySelectorAll('button[role="tab"]'));
      const reviewTab = tabs.find((t) => {
        const lbl = ((t.getAttribute('aria-label') || '') + ' ' + (t.textContent || '')).toLowerCase();
        return lbl.includes('đánh giá') || lbl.includes('review');
      });
      if (reviewTab && reviewTab.getAttribute('aria-selected') !== 'true') {
        setPopoverProgress(8, 'Đang mở tab Đánh giá để bắt luồng RPC...');
        reviewTab.click();
        await sleep(1200);
      }

      const rpcScraper = window.FeediaDualStreamScraper;
      let templateUrl = rpcScraper ? rpcScraper.getCapturedTemplateUrl() : '';
      if (!templateUrl && rpcScraper) {
        // Chờ thêm tối đa 1.5s để rpc_interceptor.js bắt được gói listugcposts đầu tiên
        for (let i = 0; i < 6 && !templateUrl && !stopRequested; i++) {
          await sleep(250);
          templateUrl = rpcScraper.getCapturedTemplateUrl();
        }
      }

      if (rpcScraper && templateUrl && placeId && !stopRequested) {
        setPopoverProgress(14, 'Đã bắt được luồng RPC — đang chạy song song 2 luồng Mới nhất + Thấp điểm nhất...');
        try {
          const rpcResult = await rpcScraper.runDualStream({
            templateUrl,
            placeId,
            placeInfo,
            starDistribution,
            knownReviewIds,
            abortController,
            onProgress: ({ textCount, rawCount, totalUploaded, targetText }) => {
              const pct = Math.min(92, 16 + Math.round((Math.min(textCount, targetText) / targetText) * 76));
              setPopoverProgress(
                pct,
                `Dual-Stream RPC: ${textCount}/${targetText} bài có chữ (${rawCount} tổng · đã đẩy ${totalUploaded} bài)...`
              );
            },
            sendChunk: async (chunkPayload) => {
              const r = await sendBgMessage({ type: 'POST_REVIEWS_CHUNK', payload: chunkPayload });
              if (r && r.ok && r.data && r.data.redirect_url) {
                latestRedirectUrl = r.data.redirect_url;
                if (openNowBtn && openNowBtn.style.display === 'none') {
                  openNowBtn.style.display = 'block';
                  openNowBtn.onclick = () => {
                    chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: latestRedirectUrl });
                  };
                }
              }
              return r;
            },
          });

          if (rpcResult.rawCount > 0) {
            setPopoverProgress(95, 'Đang hoàn tất gán nhãn lô cuối & cập nhật cache...');
            const finResp = await sendBgMessage({
              type: 'FINALIZE_PLACE',
              placeId,
              payload: {
                star_distribution: starDistribution,
                sample_scope: {
                  mode: 'dual_stream_rpc',
                  text_count: rpcResult.textCount,
                  raw_count: rpcResult.rawCount,
                  lowest_stream_text: rpcResult.lowestTextAdded,
                },
              },
            });
            if (finResp && finResp.ok && finResp.data && finResp.data.redirect_url) {
              latestRedirectUrl = finResp.data.redirect_url;
            }
            setPopoverProgress(
              100,
              `Hoàn tất Dual-Stream RPC: ${rpcResult.textCount} bài có chữ / ${rpcResult.rawCount} tổng!`
            );
            if (!stopRequested && latestRedirectUrl) {
              await sleep(400);
              chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: latestRedirectUrl });
              closePopover();
            }
            return;
          }
        } catch (rpcErr) {
          console.warn('[Feedia] Dual-Stream RPC fallback to DOM:', rpcErr);
        }
      }

      // =====================================================================
      // BƯỚC 3 (FALLBACK): Nếu không bắt được listugcposts -> Cuộn DOM cuốn chiếu
      // =====================================================================
      injectHideReviewImagesCss();
      if (!stopRequested) {
        setPopoverProgress(12, 'Chuyển sang chế độ dự phòng đọc DOM cuốn chiếu...');
        await selectGoogleMapsSort();
      }

      const unlimited = config.limit === 0;
      const targetLimit = unlimited ? Infinity : Math.max(10, config.limit);
      const maxDaysWindow = config.sortMode === '7d' ? 7 : config.sortMode === '30d' ? 30 : null;

      const processedCards = new WeakSet();
      const chunkBuffer = [];
      let totalSent = 0;
      let totalCounted = 0;
      let textCountTotal = 0;
      let starOnlyTotal = 0;
      let prevDomCount = 0;
      let prevScrollHeight = 0;
      let stagnantRounds = 0;

      const flushChunk = async () => {
        if (chunkBuffer.length === 0) return;
        const batch = chunkBuffer.splice(0, chunkBuffer.length);
        const resp = await sendChunkToBackground({
          place: placeInfo,
          sample_scope: {
            limit: unlimited ? 'all' : targetLimit,
            sort_mode: config.sortMode,
            star_filter: config.starFilter,
            text_only: config.textOnly,
            fetched_count: totalSent + batch.length,
            text_count: textCountTotal,
            star_only_count: starOnlyTotal,
          },
          reviews: batch,
        });
        if (!resp || !resp.ok || !resp.data) {
          throw new Error((resp && resp.error) || 'Gửi đợt bình luận thất bại.');
        }
        totalSent += batch.length;
        if (resp.data.redirect_url) {
          latestRedirectUrl = resp.data.redirect_url;
          if (openNowBtn && openNowBtn.style.display === 'none') {
            openNowBtn.style.display = 'block';
            openNowBtn.onclick = () => {
              chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: latestRedirectUrl });
            };
          }
        }
      };

      // 4. Cuộn liên tục tới đáy & gửi cuốn chiếu từng đợt 100 bình luận sang POST /v1/gmaps/ingest-chunk
      while (!stopRequested) {
        expandMoreButtons();
        await sleep(140);

        const cards = Array.from(document.querySelectorAll('div.jftiEf'));
        const domCount = cards.length;
        const currentScrollHeight = getReviewFeedScrollHeight();
        let hitTimeCutoff = false;

        for (const card of cards) {
          if (stopRequested) break;
          if (processedCards.has(card)) continue;
          processedCards.add(card);

          const item = parseCard(card);
          if (maxDaysWindow !== null && item.relative_time) {
            if (parseRelativeDays(item.relative_time) > maxDaysWindow) {
              hitTimeCutoff = true;
              break;
            }
          }
          if (config.starFilter === 'positive' && item.rating < 4) continue;
          if (config.starFilter === 'negative' && item.rating > 2) continue;

          const isText = hasMeaningfulText(item.content);
          chunkBuffer.push(item);
          if (isText) {
            textCountTotal++;
            if (config.textOnly) totalCounted++;
          } else {
            starOnlyTotal++;
          }
          if (!config.textOnly) {
            totalCounted++;
          }

          if (chunkBuffer.length >= CHUNK_SIZE) {
            await flushChunk();
          }

          if (totalCounted >= targetLimit) {
            break;
          }
        }

        const expectedTotal = unlimited
          ? Math.max(100, placeInfo.total_reviews_external || (totalSent + chunkBuffer.length + 100))
          : targetLimit;
        const pct = Math.min(94, 12 + Math.round(((totalSent + chunkBuffer.length) / expectedTotal) * 82));

        const labelText = totalSent > 0
          ? `Đang quét toàn bộ: đã gửi ${totalSent} bình luận (đang gom +${chunkBuffer.length})...`
          : `Đang quét toàn bộ: đã đọc ${chunkBuffer.length} bình luận...`;
        setPopoverProgress(pct, labelText);

        if (stopRequested || totalCounted >= targetLimit || hitTimeCutoff) {
          break;
        }

        // Điều kiện dừng an toàn: cả scrollHeight lẫn số lượng review đều không tăng sau 5 lần cuộn liên tiếp
        if (domCount <= prevDomCount && currentScrollHeight <= prevScrollHeight) {
          stagnantRounds++;
          if (stagnantRounds >= MAX_STAGNANT_ROUNDS) {
            break;
          }
        } else {
          stagnantRounds = 0;
          if (domCount > prevDomCount) prevDomCount = domCount;
          if (currentScrollHeight > prevScrollHeight) prevScrollHeight = currentScrollHeight;
        }

        scrollReviewFeedOneStep();
        // Độ trễ nghỉ 600ms – 900ms mỗi nhịp để Google Maps kịp tải thêm dữ liệu
        await sleep(600 + Math.floor(Math.random() * 301));
      }

      // Gửi nốt phần dư cuối cùng khi chạm đáy hoặc khi người dùng bấm Dừng
      await flushChunk();

      if (totalSent === 0) {
        setPopoverError('Không đọc được bình luận nào trên tab này (hoặc không có bài khớp bộ lọc).');
        setPopoverProgress(0, 'Chưa có dữ liệu bình luận');
        return;
      }

      const doneMsg = stopRequested
        ? `Đã dừng! Đã gửi ${totalSent} bình luận về hệ thống (AI đang chạy ngầm).`
        : `Hoàn tất quét toàn bộ: đã gửi ${totalSent} bình luận về hệ thống!`;
      setPopoverProgress(100, doneMsg);

      if (!stopRequested && latestRedirectUrl) {
        await sleep(450);
        chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: latestRedirectUrl });
        closePopover();
      }
    } catch (err) {
      setPopoverError('Lỗi khi thu thập DOM: ' + String(err && err.message ? err.message : err));
    } finally {
      // Luôn khôi phục lại hiển thị ảnh đại diện & ảnh đính kèm khi xong hoặc khi bấm Dừng
      removeHideReviewImagesCss();
      isAnalyzingNow = false;
      stopRequested = false;
      if (startBtn) startBtn.disabled = false;
      if (stopBtn) stopBtn.style.display = 'none';
    }
  }

  // =========================================================================
  // CHÈN NÚT & THEO DÕI DOM BẰNG MUTATIONOBSERVER
  // =========================================================================
  function createAnalyzeButtonWrap(isFloating = false) {
    const wrap = document.createElement('div');
    wrap.id = BTN_WRAP_ID;
    wrap.className = isFloating
      ? 'feedia-ai-action-wrap feedia-ai-floating'
      : 'feedia-ai-action-wrap';

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'feedia-ai-btn';
    btn.title = 'Mở cấu hình đọc DOM & phân tích đánh giá đa lĩnh vực (PhoBERT + Bi-Encoder)';
    btn.textContent = '⚡ Phân tích đánh giá (AI)';
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      togglePopover();
    });

    wrap.appendChild(btn);
    return wrap;
  }

  function isExtraActionElement(el) {
    if (!el || el.id === BTN_WRAP_ID || el.querySelector(`#${BTN_WRAP_ID}`)) {
      return false;
    }
    const btn = el.matches('button, a') ? el : el.querySelector('button, a');
    if (!btn) return false;
    const label = (
      (btn.getAttribute('aria-label') || '') +
      ' ' +
      (btn.getAttribute('data-value') || '') +
      ' ' +
      (btn.textContent || '')
    )
      .trim()
      .toLowerCase();
    return EXTRA_ACTION_KEYWORDS.some((kw) => label.includes(kw));
  }

  function findActionBarContainer() {
    const pane = getPlacePane();
    const candidates = pane.querySelectorAll('button[aria-label], button[data-value]');
    for (const btn of candidates) {
      if (!isExtraActionElement(btn)) continue;
      let parent = btn.parentElement;
      for (let depth = 0; depth < 4 && parent; depth++) {
        const directChildren = Array.from(parent.children);
        const actionMatches = directChildren.filter((child) => isExtraActionElement(child));
        if (actionMatches.length >= 2) {
          return parent;
        }
        parent = parent.parentElement;
      }
    }
    return null;
  }

  function applyExtraButtonsVisibility(actionBar) {
    document.querySelectorAll('.feedia-hidden-extra-btn').forEach((el) => {
      if (!hideExtraButtons || (actionBar && !actionBar.contains(el))) {
        el.classList.remove('feedia-hidden-extra-btn');
      }
    });
    if (!actionBar || !hideExtraButtons) return;
    Array.from(actionBar.children).forEach((child) => {
      if (child.id === BTN_WRAP_ID) return;
      if (isExtraActionElement(child)) {
        child.classList.add('feedia-hidden-extra-btn');
      }
    });
  }

  function removeButton() {
    const existing = document.getElementById(BTN_WRAP_ID);
    if (existing) existing.remove();
    closePopover();
    document.querySelectorAll('.feedia-hidden-extra-btn').forEach((el) => {
      el.classList.remove('feedia-hidden-extra-btn');
    });
  }

  function ensureButtonInjected() {
    if (!isPlacePage()) {
      removeButton();
      return;
    }
    const actionBar = findActionBarContainer();
    const existing = document.getElementById(BTN_WRAP_ID);

    if (actionBar) {
      if (!existing || existing.parentElement !== actionBar) {
        if (existing) existing.remove();
        const wrap = createAnalyzeButtonWrap(false);
        actionBar.insertBefore(wrap, actionBar.firstChild);
      }
      applyExtraButtonsVisibility(actionBar);
    } else if (!existing && getPlaceName()) {
      document.body.appendChild(createAnalyzeButtonWrap(true));
    }
  }

  function scheduleSync() {
    if (scheduledTimer !== null) return;
    scheduledTimer = window.setTimeout(() => {
      scheduledTimer = null;
      ensureButtonInjected();
    }, 180);
  }

  if (typeof chrome !== 'undefined' && chrome.storage && chrome.storage.local) {
    chrome.storage.local.get({ [STORAGE_KEY_HIDE]: false }, (res) => {
      hideExtraButtons = Boolean(res[STORAGE_KEY_HIDE]);
      ensureButtonInjected();
    });
    chrome.storage.onChanged.addListener((changes, area) => {
      if (area === 'local' && changes[STORAGE_KEY_HIDE]) {
        hideExtraButtons = Boolean(changes[STORAGE_KEY_HIDE].newValue);
        ensureButtonInjected();
      }
    });
  }

  if (typeof chrome !== 'undefined' && chrome.runtime && chrome.runtime.onMessage) {
    chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
      if (msg && msg.type === 'GET_PLACE_INFO') {
        const pane = getPlacePane();
        sendResponse({
          isPlace: isPlacePage(),
          url: window.location.href,
          placeName: getPlaceName(),
          category: getPlaceCategory(pane),
        });
        return true;
      }
      if (msg && msg.type === 'OPEN_POPOVER') {
        ensureButtonInjected();
        openPopover();
        sendResponse({ ok: true });
        return true;
      }
      return false;
    });
  }

  const observer = new MutationObserver(() => {
    if (window.location.href !== lastUrl) {
      lastUrl = window.location.href;
      closePopover();
    }
    scheduleSync();
  });
  observer.observe(document.documentElement, { childList: true, subtree: true });

  window.setInterval(() => {
    if (window.location.href !== lastUrl) {
      lastUrl = window.location.href;
      closePopover();
      scheduleSync();
    } else if (isPlacePage() && !document.getElementById(BTN_WRAP_ID)) {
      scheduleSync();
    }
  }, 900);

  ensureButtonInjected();
})();
