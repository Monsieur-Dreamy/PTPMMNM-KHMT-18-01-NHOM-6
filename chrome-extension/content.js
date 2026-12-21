/**
 * Feedia ABSA — Content Script cho Google Maps (Manifest V3)
 * - Dùng MutationObserver theo dõi SPA DOM của Google Maps.
 * - Khi URL chứa /maps/place/, chèn nút "⚡ Phân tích đánh giá (AI)" (#A5E838) đầu thanh hành động.
 * - Khi bấm nút: đọc trực tiếp bài đánh giá từ chính tab Google Maps ĐÃ ĐĂNG NHẬP (vượt chế độ hạn chế),
 *   mở tab Bài đánh giá, cuộn tải tối đa 30 bài, bấm nút "Thêm", gửi sang FastAPI PhoBERT (:8000/v1/gmaps/ingest-place)
 *   qua Background Service Worker, rồi mở thẳng Dashboard http://127.0.0.1:8080/admin.php?product_code=...
 */

(() => {
  'use strict';

  const DASHBOARD_BASE = 'http://127.0.0.1:8080/admin.php';
  const BTN_WRAP_ID = 'feedia-ai-btn-wrap';
  const STORAGE_KEY_HIDE = 'hideExtraButtons';
  const MAX_DOM_REVIEWS = 30;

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

  const sleep = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

  function isPlacePage() {
    return window.location.href.includes('/maps/place/');
  }

  /**
   * Trả về đúng panel chi tiết quán (bỏ qua panel "Kết quả" của thanh tìm kiếm bên trái).
   */
  function getPlacePane() {
    const mains = Array.from(document.querySelectorAll('div[role="main"]'));
    for (let i = mains.length - 1; i >= 0; i--) {
      const m = mains[i];
      if (m.querySelector('h1.DUwDvf')) return m;
    }
    for (let i = mains.length - 1; i >= 0; i--) {
      const aria = (mains[i].getAttribute('aria-label') || '').trim().toLowerCase();
      if (aria && aria !== 'kết quả' && aria !== 'results') return mains[i];
    }
    return document.body;
  }

  function getPlaceName() {
    const pane = getPlacePane();
    const h1 = pane.querySelector('h1.DUwDvf') || document.querySelector('h1.DUwDvf');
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

  function getPlaceImage(pane) {
    const img =
      pane.querySelector('button.aoRNLd img') ||
      pane.querySelector('div.ZKCDEc img') ||
      pane.querySelector('div.RZ66Rb img');
    return img && img.src ? img.src : null;
  }

  function setButtonLabel(text, disabled = false) {
    const btn = document.querySelector(`#${BTN_WRAP_ID} .feedia-ai-btn`);
    if (!btn) return;
    btn.textContent = text;
    btn.disabled = disabled;
    btn.style.opacity = disabled ? '0.85' : '1';
  }

  function openFallbackDashboard() {
    const params = new URLSearchParams();
    params.set('gmaps_url', window.location.href);
    params.set('auto_analyze', '1');
    const name = getPlaceName();
    if (name) params.set('place_name', name);
    window.open(`${DASHBOARD_BASE}?${params.toString()}`, '_blank', 'noopener');
  }

  function detectVariant(cardText) {
    const low = (cardText || '').toLowerCase();
    if (low.includes('ăn tại chỗ') || low.includes('dine in')) return 'Ăn tại chỗ';
    if (low.includes('mang đi') || low.includes('takeout') || low.includes('take away')) return 'Mang đi';
    if (low.includes('giao hàng') || low.includes('delivery')) return 'Giao hàng';
    return 'Khách Google Maps';
  }

  /**
   * Thu thập tối đa MAX_DOM_REVIEWS bài đánh giá trực tiếp từ DOM Google Maps đang mở.
   */
  async function collectReviewsFromCurrentTab() {
    const pane = getPlacePane();
    const placeName = getPlaceName();
    const address = getPlaceAddress(pane);
    const externalRating = getExternalRating(pane);
    const imageUrl = getPlaceImage(pane);

    // 1. Mở tab "Bài đánh giá" / "Reviews" nếu chưa mở
    setButtonLabel('⏳ Đang mở tab Đánh giá...', true);
    const tabs = Array.from(pane.querySelectorAll('button[role="tab"]'));
    const reviewTab = tabs.find((t) => {
      const lbl = ((t.getAttribute('aria-label') || '') + ' ' + (t.textContent || '')).toLowerCase();
      return lbl.includes('đánh giá') || lbl.includes('review');
    });
    if (reviewTab && reviewTab.getAttribute('aria-selected') !== 'true') {
      reviewTab.click();
      await sleep(1800);
    }

    // 1b. Chuyển sắp xếp sang "Mới nhất" (Newest) để lấy đủ các mức 1★ -> 5★ thực tế thay vì chỉ 5 bài nổi bật 5★
    setButtonLabel('⏳ Đang sắp xếp Mới nhất...', true);
    const activePaneForSort = getPlacePane();
    const sortBtn =
      activePaneForSort.querySelector('button[aria-label*="Sắp xếp"]') ||
      activePaneForSort.querySelector('button[data-value="Sắp xếp"]') ||
      activePaneForSort.querySelector('button[aria-label*="Sort"]') ||
      activePaneForSort.querySelector('button[data-value="Sort"]');
    if (sortBtn) {
      try {
        sortBtn.click();
        await sleep(750);
        const menuItems = Array.from(document.querySelectorAll('div[role="menuitemradio"]'));
        const newestItem = menuItems.find((item) => {
          const txt = (item.textContent || '').trim().toLowerCase();
          return txt.includes('mới nhất') || txt.includes('newest');
        }) || menuItems[1];
        if (newestItem) {
          newestItem.click();
          await sleep(1800);
        }
      } catch (_e) {}
    }

    // 2. Cuộn vùng danh sách bài đánh giá (dùng scrollIntoView trên thẻ cuối + scrollTop mọi container cha)
    const scrollReviewFeedToBottom = () => {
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
    };

    let prevCount = 0;
    let stagnant = 0;
    for (let round = 0; round < 20; round++) {
      const count = document.querySelectorAll('div.jftiEf').length;
      setButtonLabel(`⏳ Đang tải đánh giá (${count}/${MAX_DOM_REVIEWS})...`, true);
      if (count >= MAX_DOM_REVIEWS) break;
      if (count === prevCount) {
        stagnant++;
        if (stagnant >= 4) break;
      } else {
        stagnant = 0;
        prevCount = count;
      }
      scrollReviewFeedToBottom();
      await sleep(1300);
    }

    // 3. Bấm tất cả nút "Thêm" / "Xem thêm" (button.w8nwRe) trong các thẻ đánh giá
    document.querySelectorAll('div.jftiEf button.w8nwRe, div.jftiEf button[aria-label*="Xem thêm"], div.jftiEf button[aria-label*="See more"]').forEach((b) => {
      try { b.click(); } catch (_e) {}
    });
    await sleep(600);

    // 4. Bóc tách dữ liệu từng bài đánh giá
    const cards = Array.from(document.querySelectorAll('div.jftiEf')).slice(0, MAX_DOM_REVIEWS);
    const reviews = [];
    for (const card of cards) {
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

      const variant = detectVariant(card.innerText || '');

      reviews.push({
        author_name: author || 'Khách Google Maps',
        rating,
        relative_time: relativeTime,
        content,
        variant_label: variant,
      });
    }

    return {
      gmaps_url: window.location.href,
      place_name: placeName,
      address,
      external_rating: externalRating,
      image_url: imageUrl,
      reviews,
    };
  }

  async function runDirectAnalyzeForCurrentPlace() {
    if (isAnalyzingNow) return;
    isAnalyzingNow = true;
    try {
      const payload = await collectReviewsFromCurrentTab();
      if (!payload.reviews || payload.reviews.length === 0) {
        // Fallback mở admin.php để thử cào qua Playwright
        setButtonLabel('⚡ Phân tích đánh giá (AI)', false);
        openFallbackDashboard();
        return;
      }

      setButtonLabel(`🧠 PhoBERT đang phân tích ${payload.reviews.length} bài...`, true);

      const resp = await new Promise((resolve) => {
        chrome.runtime.sendMessage({ type: 'INGEST_GMAPS_PLACE', payload }, (res) => {
          if (chrome.runtime.lastError) {
            resolve({ ok: false, error: chrome.runtime.lastError.message });
          } else {
            resolve(res || { ok: false, error: 'Không nhận được phản hồi từ Background Worker.' });
          }
        });
      });

      if (resp && resp.ok && resp.data && resp.data.product_code) {
        const target = `${DASHBOARD_BASE}?product_code=${encodeURIComponent(resp.data.product_code)}`;
        window.open(target, '_blank', 'noopener');
      } else {
        // Nếu FastAPI tắt hoặc lỗi kết nối -> vẫn mở admin.php báo trạng thái rõ ràng
        openFallbackDashboard();
      }
    } catch (_err) {
      openFallbackDashboard();
    } finally {
      isAnalyzingNow = false;
      setButtonLabel('⚡ Phân tích đánh giá (AI)', false);
    }
  }

  function createAnalyzeButtonWrap(isFloating = false) {
    const wrap = document.createElement('div');
    wrap.id = BTN_WRAP_ID;
    wrap.className = isFloating
      ? 'feedia-ai-action-wrap feedia-ai-floating'
      : 'feedia-ai-action-wrap';

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'feedia-ai-btn';
    btn.title = 'Đọc bài đánh giá từ tab Google Maps này & phân tích 5 khía cạnh bằng PhoBERT AI';
    btn.textContent = '⚡ Phân tích đánh giá (AI)';
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      runDirectAnalyzeForCurrentPlace();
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

  // Giao tiếp với popup.js (lấy thông tin quán & kích hoạt đọc DOM trực tiếp từ Popup)
  if (typeof chrome !== 'undefined' && chrome.runtime && chrome.runtime.onMessage) {
    chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
      if (msg && msg.type === 'GET_PLACE_INFO') {
        sendResponse({
          isPlace: isPlacePage(),
          url: window.location.href,
          placeName: getPlaceName(),
        });
        return true;
      }
      if (msg && msg.type === 'RUN_DOM_ANALYZE') {
        runDirectAnalyzeForCurrentPlace();
        sendResponse({ ok: true });
        return true;
      }
      return false;
    });
  }

  const observer = new MutationObserver(() => {
    if (window.location.href !== lastUrl) {
      lastUrl = window.location.href;
    }
    scheduleSync();
  });
  observer.observe(document.documentElement, { childList: true, subtree: true });

  window.setInterval(() => {
    if (window.location.href !== lastUrl) {
      lastUrl = window.location.href;
      scheduleSync();
    } else if (isPlacePage() && !document.getElementById(BTN_WRAP_ID)) {
      scheduleSync();
    }
  }, 900);

  ensureButtonInjected();
})();
