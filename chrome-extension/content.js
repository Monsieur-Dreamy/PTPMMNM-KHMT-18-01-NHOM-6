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
  const STORAGE_KEY_HIDE = 'hideExtraButtons';
  const MAX_DOM_HARD_CAP = 300;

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

  const config = {
    limit: 50,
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
          <div class="feedia-section-label">1. Số lượng bài đánh giá</div>
          <div class="feedia-pill-row" data-group="limit">
            <button type="button" class="feedia-pill" data-val="30">30</button>
            <button type="button" class="feedia-pill feedia-active" data-val="50">50</button>
            <button type="button" class="feedia-pill" data-val="100">100</button>
            <button type="button" class="feedia-pill" data-val="300">300</button>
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
          ⚡ Bắt đầu thu thập &amp; Phân tích
        </button>

        <div class="feedia-progress-box" id="feedia-progress-box">
          <div class="feedia-progress-top">
            <span id="feedia-progress-text">Đang chuẩn bị...</span>
            <span id="feedia-progress-pct">0%</span>
          </div>
          <div class="feedia-progress-track">
            <div class="feedia-progress-fill" id="feedia-progress-fill"></div>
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
          if (group === 'limit') config.limit = parseInt(val, 10) || 50;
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

  async function collectReviewsFromDOM() {
    const pane = getPlacePane();
    const placeName = getPlaceName();
    const placeCategory = getPlaceCategory(pane);
    const address = getPlaceAddress(pane);
    const externalRating = getExternalRating(pane);
    const totalReviewsExternal = getTotalReviewsExternal(pane);
    const imageUrl = getPlaceImage(pane);
    const coords = getCoordsFromUrl(window.location.href);

    // 1. Chuyển sang tab "Bài đánh giá" nếu chưa mở
    setPopoverProgress(8, 'Đang mở tab Bài đánh giá...');
    const tabs = Array.from(pane.querySelectorAll('button[role="tab"]'));
    const reviewTab = tabs.find((t) => {
      const lbl = ((t.getAttribute('aria-label') || '') + ' ' + (t.textContent || '')).toLowerCase();
      return lbl.includes('đánh giá') || lbl.includes('review');
    });
    if (reviewTab && reviewTab.getAttribute('aria-selected') !== 'true') {
      reviewTab.click();
      await sleep(1600);
    }

    // 2. Chọn chế độ Sắp xếp tương ứng cấu hình
    setPopoverProgress(15, 'Đang thiết lập chế độ sắp xếp...');
    await selectGoogleMapsSort();

    // 3. Cuộn tải theo từng nhịp nhỏ kèm kiểm tra điều kiện dừng
    const targetLimit = Math.max(10, Math.min(MAX_DOM_HARD_CAP, config.limit));
    const maxDaysWindow = config.sortMode === '7d' ? 7 : config.sortMode === '30d' ? 30 : null;
    let prevDomCount = 0;
    let stagnantRounds = 0;

    for (let round = 0; round < 60; round++) {
      expandMoreButtons();
      const cards = Array.from(document.querySelectorAll('div.jftiEf'));
      const domCount = cards.length;

      let counted = 0;
      let textCountNow = 0;
      let hitTimeCutoff = false;

      for (const card of cards) {
        const parsed = parseCard(card);
        if (maxDaysWindow !== null && parsed.relative_time) {
          const ageDays = parseRelativeDays(parsed.relative_time);
          if (ageDays > maxDaysWindow) {
            hitTimeCutoff = true;
            break;
          }
        }
        const isText = hasMeaningfulText(parsed.content);
        if (isText) textCountNow++;
        if (config.textOnly) {
          if (isText) counted++;
        } else {
          counted++;
        }
      }

      const pct = Math.min(72, 18 + Math.round((Math.min(counted, targetLimit) / targetLimit) * 54));
      const progressLabel = config.textOnly
        ? `Đang cuộn tải: ${textCountNow}/${targetLimit} bài có chữ (${domCount} thẻ DOM)...`
        : `Đang cuộn tải: ${domCount}/${targetLimit} bài đánh giá...`;
      setPopoverProgress(pct, progressLabel);

      if (counted >= targetLimit || domCount >= MAX_DOM_HARD_CAP || hitTimeCutoff) {
        break;
      }

      if (domCount === prevDomCount) {
        stagnantRounds++;
        if (stagnantRounds >= 3) break;
      } else {
        stagnantRounds = 0;
        prevDomCount = domCount;
      }

      scrollReviewFeedOneStep();
      await sleep(900 + Math.floor(Math.random() * 400));
    }

    // 4. Mở toàn văn lần cuối và trích xuất dữ liệu
    expandMoreButtons();
    await sleep(500);

    const allCards = Array.from(document.querySelectorAll('div.jftiEf')).slice(0, MAX_DOM_HARD_CAP);
    const collected = [];
    let countedFinal = 0;
    let textCountFinal = 0;
    let starOnlyCountFinal = 0;

    for (const card of allCards) {
      const item = parseCard(card);

      // Cắt theo cửa sổ thời gian nếu chọn 7 ngày / 30 ngày
      if (maxDaysWindow !== null && item.relative_time) {
        if (parseRelativeDays(item.relative_time) > maxDaysWindow) {
          continue;
        }
      }
      // Lọc theo mức sao ưu tiên nếu người dùng chọn
      if (config.starFilter === 'positive' && item.rating < 4) continue;
      if (config.starFilter === 'negative' && item.rating > 2) continue;

      const isText = hasMeaningfulText(item.content);
      collected.push(item);
      if (isText) {
        textCountFinal++;
        if (config.textOnly) countedFinal++;
      } else {
        starOnlyCountFinal++;
      }
      if (!config.textOnly) {
        countedFinal++;
      }
      if (countedFinal >= targetLimit) {
        break;
      }
    }

    return {
      place: {
        name: placeName,
        category: placeCategory,
        address,
        source_url: window.location.href,
        external_rating: externalRating,
        total_reviews_external: totalReviewsExternal,
        latitude: coords.latitude,
        longitude: coords.longitude,
        image_url: imageUrl,
      },
      sample_scope: {
        limit: targetLimit,
        sort_mode: config.sortMode,
        star_filter: config.starFilter,
        text_only: config.textOnly,
        fetched_count: collected.length,
        text_count: textCountFinal,
        star_only_count: starOnlyCountFinal,
      },
      reviews: collected,
    };
  }

  async function runDirectAnalyzeFlow() {
    if (isAnalyzingNow) return;
    isAnalyzingNow = true;
    const startBtn = document.getElementById('feedia-start-btn');
    if (startBtn) startBtn.disabled = true;
    setPopoverError('');

    try {
      const payload = await collectReviewsFromDOM();
      if (!payload.reviews || payload.reviews.length === 0) {
        setPopoverError('Không đọc được bài đánh giá nào trên tab này (hoặc không có bài khớp bộ lọc sao/thời gian).');
        setPopoverProgress(0, 'Chưa có dữ liệu đánh giá');
        return;
      }

      setPopoverProgress(82, `Đang gửi ${payload.reviews.length} bài sang PhoBERT + Bi-Encoder...`);

      const resp = await new Promise((resolve) => {
        chrome.runtime.sendMessage({ type: 'INGEST_AND_ANALYZE', payload }, (res) => {
          if (chrome.runtime.lastError) {
            resolve({ ok: false, error: chrome.runtime.lastError.message });
          } else {
            resolve(res || { ok: false, error: 'Không nhận được phản hồi từ Background Worker.' });
          }
        });
      });

      if (!resp || !resp.ok || !resp.data) {
        setPopoverError(resp && resp.error ? resp.error : 'Phân tích AI thất bại.');
        return;
      }

      const d = resp.data;
      const stats = d.stats || {};
      setPopoverProgress(
        100,
        `Hoàn tất! ${stats.text_analyzed || 0} bài AI · ${stats.star_only || 0} bài chỉ sao · Đang mở Dashboard...`
      );

      await sleep(500);
      const redirectUrl =
        d.redirect_url ||
        `http://127.0.0.1:8080/admin.php?product_code=${encodeURIComponent(d.product_code || '')}`;

      chrome.runtime.sendMessage({ type: 'OPEN_DASHBOARD_TAB', url: redirectUrl });
      closePopover();
    } catch (err) {
      setPopoverError('Lỗi khi thu thập DOM: ' + String(err && err.message ? err.message : err));
    } finally {
      isAnalyzingNow = false;
      if (startBtn) startBtn.disabled = false;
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
