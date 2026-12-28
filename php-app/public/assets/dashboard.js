/**
 * Dashboard Front-end Controller (Vanilla JS · Pure 2D SVG Donut · Leaflet.js)
 * - Tương thích 100% với admin.php?product_code=... và api.php.
 */
(function () {
  'use strict';

  const BOOT = window.__DASHBOARD_BOOT__ || {};
  const STORAGE_LOC_KEY = 'user_geo_location_v1';
  const STORAGE_SIDEBAR_KEY = 'sidebar_collapsed_v1';

  const SENTIMENT_META = {
    Positive: { label: 'Khen', filterLabel: 'Tích cực', color: '#10B981' },
    Negative: { label: 'Chê', filterLabel: 'Tiêu cực', color: '#F43F5E' },
    Neutral:  { label: 'Trung lập', filterLabel: 'Trung lập', color: '#94A3B8' },
  };

  const state = {
    selectedCode: BOOT.productCode || '',
    currentUser: BOOT.currentUser || null,
    places: [],
    topicSets: [],
    place: null,
    peerBenchmark: null,
    featuredDefault: [],
    focusSentiment: '', // '' | 'Positive' | 'Negative' | 'Neutral'
    viewMode: 'dashboard', // 'dashboard' | 'compare' | 'admin'
    userLocation: loadStoredLocation(),
    watchId: null,
    filter: {
      star: 0,
      sentiment: '',
      sort: 'newest',
      q: '',
      page: 1,
      limit: 20,
    },
    explorerMap: null,
    explorerRoadLayer: null,
    explorerSatLayer: null,
    explorerCluster: null,
    explorerSingleLayer: null,
    explorerFocusCode: '',
    explorerExpanded: false,
    explorerSearch: '',
    aiPollTimer: null,
    adminMod: {
      productCode: '',
      filter: 'all',
      page: 1,
    },
    locMap: null,
    locMarker: null,
    locDraft: null,
    locPinMode: 'user', // 'user' | 'place'
    cmpMap: null,
    cmpMarkersLayer: null,
    cmpStep: 1,
    cmpPlace1: null,
    cmpTopicFilter: '',
    cmpAllPlaces: [],
    lastCompareData: null,
    chatOpen: false,
    chatBusy: false,
    chatHistory: [],
  };

  // =========================================================================
  // UTILITIES & SAFE LOCALSTORAGE
  // =========================================================================
  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function safeGetStorage(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (_e) {
      return null;
    }
  }

  function safeSetStorage(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch (_e) {}
  }

  function loadStoredLocation() {
    const raw = safeGetStorage(STORAGE_LOC_KEY);
    if (!raw) return null;
    try {
      const obj = JSON.parse(raw);
      if (obj && typeof obj.lat === 'number' && typeof obj.lng === 'number') {
        return obj;
      }
    } catch (_e) {}
    return null;
  }

  function saveStoredLocation(loc) {
    state.userLocation = loc;
    if (loc) {
      safeSetStorage(STORAGE_LOC_KEY, JSON.stringify(loc));
    }
    updateLocationHeaderButton();
    renderDistanceCard();
    if (state.viewMode === 'compare' && state.lastCompareData) {
      renderTwoColumnComparison(
        state.lastCompareData.place1,
        state.lastCompareData.place2,
        state.lastCompareData.criteria_comparison || []
      );
    }
  }

  function showToast(msg, isError = false) {
    const box = document.getElementById('toast-container');
    if (!box) return;
    const el = document.createElement('div');
    el.className = 'toast-item' + (isError ? ' is-error' : '');
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(() => el.remove(), 3600);
  }

  async function apiGet(params) {
    const qs = new URLSearchParams(params).toString();
    const res = await fetch('api.php?' + qs, { headers: { Accept: 'application/json' } });
    const data = await res.json();
    if (!res.ok || !data.ok) {
      throw new Error(data.error || 'Yêu cầu thất bại');
    }
    return data;
  }

  async function apiPost(action, body) {
    const res = await fetch('api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(body || {}),
    });
    const data = await res.json();
    if (!res.ok || !data.ok) {
      throw new Error(data.error || 'Thao tác thất bại');
    }
    return data;
  }

  /**
   * Công thức Haversine tính khoảng cách đường chim bay (km) giữa 2 tọa độ GPS.
   */
  function haversineKm(lat1, lng1, lat2, lng2) {
    const toRad = (deg) => (deg * Math.PI) / 180;
    const R = 6371;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a =
      Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
  }

  function formatDistanceAndEta(km) {
    const distStr = km < 1 ? `${Math.round(km * 1000)} m` : `${km.toFixed(1)} km`;
    // Ước lượng tốc độ di chuyển đô thị trung bình ~26 km/h (hệ số đường thực tế 1.25)
    const mins = Math.max(2, Math.round(((km * 1.25) / 26) * 60));
    const etaStr = mins < 60 ? `~${mins} phút di chuyển` : `~${Math.floor(mins / 60)}h ${mins % 60}p di chuyển`;
    return { distStr, etaStr };
  }

  // =========================================================================
  // PURE 2D SVG DONUT GENERATOR
  // =========================================================================
  function polarToCartesian(cx, cy, radius, angleRad) {
    return {
      x: cx + radius * Math.cos(angleRad),
      y: cy + radius * Math.sin(angleRad),
    };
  }

  function buildAnnularArcPath(cx, cy, rOuter, rInner, startAngle, endAngle) {
    const span = endAngle - startAngle;
    if (span >= Math.PI * 2 - 0.001) {
      // Vòng tròn 100% đầy: chia thành 2 nửa cung 180 độ để SVG vẽ chuẩn
      const mid = startAngle + Math.PI;
      const p1 = polarToCartesian(cx, cy, rOuter, startAngle);
      const p2 = polarToCartesian(cx, cy, rOuter, mid);
      const p3 = polarToCartesian(cx, cy, rInner, mid);
      const p4 = polarToCartesian(cx, cy, rInner, startAngle);
      return [
        `M ${p1.x.toFixed(2)} ${p1.y.toFixed(2)}`,
        `A ${rOuter} ${rOuter} 0 1 1 ${p2.x.toFixed(2)} ${p2.y.toFixed(2)}`,
        `A ${rOuter} ${rOuter} 0 1 1 ${p1.x.toFixed(2)} ${p1.y.toFixed(2)}`,
        `M ${p4.x.toFixed(2)} ${p4.y.toFixed(2)}`,
        `A ${rInner} ${rInner} 0 1 0 ${p3.x.toFixed(2)} ${p3.y.toFixed(2)}`,
        `A ${rInner} ${rInner} 0 1 0 ${p4.x.toFixed(2)} ${p4.y.toFixed(2)}`,
        'Z',
      ].join(' ');
    }

    const largeArc = span > Math.PI ? 1 : 0;
    const outerStart = polarToCartesian(cx, cy, rOuter, startAngle);
    const outerEnd = polarToCartesian(cx, cy, rOuter, endAngle);
    const innerEnd = polarToCartesian(cx, cy, rInner, endAngle);
    const innerStart = polarToCartesian(cx, cy, rInner, startAngle);

    return [
      `M ${outerStart.x.toFixed(2)} ${outerStart.y.toFixed(2)}`,
      `A ${rOuter} ${rOuter} 0 ${largeArc} 1 ${outerEnd.x.toFixed(2)} ${outerEnd.y.toFixed(2)}`,
      `L ${innerEnd.x.toFixed(2)} ${innerEnd.y.toFixed(2)}`,
      `A ${rInner} ${rInner} 0 ${largeArc} 0 ${innerStart.x.toFixed(2)} ${innerStart.y.toFixed(2)}`,
      'Z',
    ].join(' ');
  }

  function addGoogleMapsTileLayer(mapInstance) {
    L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&hl=vi&x={x}&y={y}&z={z}', {
      maxZoom: 20,
      subdomains: ['0', '1', '2', '3'],
      attribution: 'Google Maps',
    }).addTo(mapInstance);
    L.control.attribution({ prefix: false, position: 'bottomright' }).addTo(mapInstance);
  }

  function createGoogleMapPinIcon() {
    return L.divIcon({
      className: 'gmap-pin-wrap',
      html: `<svg width="28" height="36" viewBox="0 0 28 36" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M14 1C6.82 1 1 6.82 1 14C1 23.25 14 35 14 35C14 35 27 23.25 27 14C27 6.82 21.18 1 14 1Z" fill="#EA4335" stroke="#B91C1C" stroke-width="1.5"/>
        <circle cx="14" cy="13.5" r="5" fill="#FFFFFF"/>
      </svg>`,
      iconSize: [28, 36],
      iconAnchor: [14, 35],
      popupAnchor: [0, -32],
      tooltipAnchor: [12, -22],
    });
  }

  function renderDonutSvgMarkup(sentiments, activeSentiment = '', interactive = true, centerMode = 'count') {
    const pos = Number(sentiments?.positive || 0);
    const neg = Number(sentiments?.negative || 0);
    const neu = Number(sentiments?.neutral || 0);
    const total = pos + neg + neu;

    const cx = 120;
    const cy = 120;
    const rOuter = 96;
    const rInner = 62;

    if (total <= 0) {
      return `
        <svg class="donut-svg" viewBox="0 0 240 240" aria-label="Biểu đồ đánh giá">
          <circle cx="120" cy="120" r="79" fill="none" stroke="#E2E8F0" stroke-width="34"></circle>
          <text class="donut-center-top" x="120" y="116" text-anchor="middle" font-size="26" font-weight="800" fill="#0F172A">0</text>
          <text class="donut-center-sub" x="120" y="137" text-anchor="middle" font-size="12" font-weight="600" fill="#64748B">đánh giá</text>
        </svg>`;
    }

    const slices = [
      { key: 'Positive', count: pos, pct: sentiments.pct_positive, color: SENTIMENT_META.Positive.color, label: 'Khen' },
      { key: 'Negative', count: neg, pct: sentiments.pct_negative, color: SENTIMENT_META.Negative.color, label: 'Chê' },
      { key: 'Neutral',  count: neu, pct: sentiments.pct_neutral,  color: SENTIMENT_META.Neutral.color,  label: 'Trung lập' },
    ].filter((s) => s.count > 0);

    const gapRad = slices.length > 1 ? 0.026 : 0;
    let cursor = -Math.PI / 2;
    const paths = [];

    for (const s of slices) {
      const rawAngle = (s.count / total) * Math.PI * 2;
      const startA = cursor + gapRad / 2;
      const endA = cursor + rawAngle - gapRad / 2;
      const midA = cursor + rawAngle / 2;
      cursor += rawAngle;

      const offsetDist = slices.length > 1 ? 14 : 0;
      const dx = (Math.cos(midA) * offsetDist).toFixed(2);
      const dy = (Math.sin(midA) * offsetDist).toFixed(2);
      const d = buildAnnularArcPath(cx, cy, rOuter, rInner, startA, Math.max(startA + 0.01, endA));
      const isSelected = activeSentiment === s.key;
      const cls = interactive
        ? `donut-arc${isSelected ? ' is-selected' : ''}`
        : '';
      const attrs = interactive
        ? `data-donut-sentiment="${s.key}" role="button" tabindex="0" aria-label="${s.label}: ${s.count} đánh giá"`
        : '';

      paths.push(
        `<path class="${cls}" d="${d}" fill="${s.color}" fill-rule="evenodd" style="--dx:${dx}px;--dy:${dy}px;" ${attrs}></path>`
      );
    }

    let centerTop = centerMode === 'pct_pos' ? `${Math.round(Number(sentiments?.pct_positive || 0))}%` : String(total);
    let centerSub = centerMode === 'pct_pos' ? 'Khen' : 'đánh giá';
    if (activeSentiment && SENTIMENT_META[activeSentiment]) {
      const found = slices.find((x) => x.key === activeSentiment);
      const cVal = found ? found.count : 0;
      const pVal = found ? found.pct : 0;
      centerTop = String(cVal);
      centerSub = `${SENTIMENT_META[activeSentiment].label} · ${pVal}%`;
    }

    return `
      <svg class="donut-svg${activeSentiment ? ' has-focus' : ''}" viewBox="0 0 240 240">
        ${paths.join('')}
        <text class="donut-center-top" x="120" y="116" text-anchor="middle" font-size="27" font-weight="800" fill="#0F172A">${esc(centerTop)}</text>
        <text class="donut-center-sub" x="120" y="138" text-anchor="middle" font-size="12" font-weight="600" fill="#64748B">${esc(centerSub)}</text>
      </svg>`;
  }

  // =========================================================================
  // SIDEBAR, SCROLL SPY & AUTHENTICATION
  // =========================================================================
  function initSidebar() {
    const sidebar = document.getElementById('app-sidebar');
    const toggleBtn = document.getElementById('btn-sidebar-toggle');
    if (safeGetStorage(STORAGE_SIDEBAR_KEY) === '1') {
      sidebar.classList.add('is-collapsed');
    }

    toggleBtn.addEventListener('click', () => {
      const collapsed = sidebar.classList.toggle('is-collapsed');
      safeSetStorage(STORAGE_SIDEBAR_KEY, collapsed ? '1' : '0');
    });

    document.querySelectorAll('.sidebar-nav-link').forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-nav-target');
        if (target === 'admin_moderation') {
          openAdminModerationView();
          return;
        }
        if (state.viewMode === 'compare') {
          closeComparisonView();
        } else if (state.viewMode === 'admin') {
          closeAdminModerationView();
        }
        if (target === 'reviews') {
          const sec = document.getElementById('section-reviews');
          if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
          window.scrollTo({ top: 0, behavior: 'smooth' });
        }
      });
    });

    window.addEventListener(
      'scroll',
      () => {
        if (state.viewMode !== 'dashboard') return;
        const revSec = document.getElementById('section-reviews');
        if (!revSec) return;
        const rect = revSec.getBoundingClientRect();
        const inReviews = rect.top <= 220;
        document.querySelectorAll('.sidebar-nav-link').forEach((btn) => {
          const t = btn.getAttribute('data-nav-target');
          btn.classList.toggle('is-active', inReviews ? t === 'reviews' : t === 'home');
        });
      },
      { passive: true }
    );
  }

  function renderAccountSidebar() {
    const avatarEl = document.getElementById('account-avatar');
    const detailsEl = document.getElementById('account-details');
    const adminNavBtn = document.getElementById('nav-admin-moderation');
    if (!avatarEl || !detailsEl) return;

    const isAdmin = Boolean(state.currentUser && state.currentUser.role === 'admin');
    if (adminNavBtn) {
      adminNavBtn.classList.toggle('hidden', !isAdmin);
    }
    if (!isAdmin && state.viewMode === 'admin') {
      closeAdminModerationView();
    }

    if (state.currentUser) {
      const parts = String(state.currentUser.full_name || 'U').trim().split(/\s+/);
      const initials = (parts[0]?.[0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '');
      avatarEl.textContent = initials.toUpperCase() || 'U';
      avatarEl.title = state.currentUser.full_name;
      avatarEl.onclick = null;
      const roleTag = isAdmin ? '<span class="role-admin-badge">Admin</span>' : '';
      detailsEl.innerHTML = `
        <div class="account-name" title="${esc(state.currentUser.email)}">${esc(state.currentUser.full_name)}${roleTag}</div>
        <button type="button" class="account-sub-btn" id="btn-logout-action">Đăng xuất</button>`;
      document.getElementById('btn-logout-action').addEventListener('click', handleLogout);
    } else {
      avatarEl.innerHTML = `
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
          <circle cx="12" cy="7" r="4"></circle>
        </svg>`;
      avatarEl.title = 'Đăng nhập / Đăng ký';
      avatarEl.onclick = () => openAuthModal('login');
      detailsEl.innerHTML = `
        <div class="account-name">Khách truy cập</div>
        <button type="button" class="account-sub-btn" id="btn-open-auth">Đăng nhập / Đăng ký</button>`;
      document.getElementById('btn-open-auth').addEventListener('click', () => openAuthModal('login'));
    }
  }

  function openAuthModal(tab = 'login') {
    const modal = document.getElementById('auth-modal');
    modal.classList.remove('hidden');
    switchAuthTab(tab);
  }

  function closeAuthModal() {
    document.getElementById('auth-modal').classList.add('hidden');
    document.getElementById('auth-error-msg').textContent = '';
  }

  function switchAuthTab(tab) {
    const isReg = tab === 'register';
    document.getElementById('tab-auth-login').classList.toggle('is-active', !isReg);
    document.getElementById('tab-auth-register').classList.toggle('is-active', isReg);
    document.getElementById('field-register-name').classList.toggle('hidden', !isReg);
    document.getElementById('auth-submit-btn').textContent = isReg ? 'Tạo tài khoản' : 'Đăng nhập';
    document.getElementById('auth-form').setAttribute('data-mode', isReg ? 'register' : 'login');
    document.getElementById('auth-error-msg').textContent = '';
  }

  async function handleAuthSubmit(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const mode = form.getAttribute('data-mode') || 'login';
    const fullName = document.getElementById('auth-input-name').value.trim();
    const email = document.getElementById('auth-input-email').value.trim();
    const password = document.getElementById('auth-input-password').value;
    const errEl = document.getElementById('auth-error-msg');
    const btn = document.getElementById('auth-submit-btn');

    errEl.textContent = '';
    btn.disabled = true;
    try {
      const data = await apiPost(mode, { full_name: fullName, email, password });
      state.currentUser = data.user;
      renderAccountSidebar();
      closeAuthModal();
      form.reset();
      showToast(mode === 'register' ? 'Đăng ký thành công!' : 'Đã đăng nhập.');
    } catch (err) {
      errEl.textContent = err.message;
    } finally {
      btn.disabled = false;
    }
  }

  async function handleLogout() {
    try {
      await apiPost('logout');
      state.currentUser = null;
      renderAccountSidebar();
      showToast('Đã đăng xuất.');
    } catch (err) {
      showToast(err.message, true);
    }
  }

  // =========================================================================
  // HEADER MENUS, FULL MAP EXPLORER & OVERVIEW LOADING
  // =========================================================================
  function initHeaderMenus() {
    const topicBtn = document.getElementById('btn-topic-current');
    const topicMenu = document.getElementById('menu-topic-current');

    topicBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      topicMenu.classList.toggle('hidden');
    });

    document.addEventListener('click', (e) => {
      if (!topicMenu.contains(e.target) && !topicBtn.contains(e.target)) {
        topicMenu.classList.add('hidden');
      }
    });

    document.getElementById('btn-open-compare').addEventListener('click', openCompareModal);
    document.getElementById('btn-my-location').addEventListener('click', () => openLocationModal('user'));
  }

  function initExplorerMap() {
    const mapBox = document.getElementById('explorer-leaflet-map');
    const mapPane = document.getElementById('explorer-map-pane');
    const btnRoad = document.getElementById('btn-map-layer-road');
    const btnSat = document.getElementById('btn-map-layer-sat');
    const btnShowAll = document.getElementById('btn-map-show-all');
    const btnExpand = document.getElementById('btn-map-expand');
    const searchInput = document.getElementById('explorer-search-input');

    if (mapBox && window.L && !state.explorerMap) {
      state.explorerMap = L.map('explorer-leaflet-map', { attributionControl: false }).setView([21.0285, 105.8542], 12);
      state.explorerRoadLayer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&hl=vi&x={x}&y={y}&z={z}', {
        maxZoom: 20,
        subdomains: ['0', '1', '2', '3'],
        attribution: 'Google Maps',
      });
      state.explorerSatLayer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&hl=vi&x={x}&y={y}&z={z}', {
        maxZoom: 20,
        subdomains: ['0', '1', '2', '3'],
        attribution: 'Google Maps Satellite',
      });
      state.explorerRoadLayer.addTo(state.explorerMap);
      L.control.attribution({ prefix: false, position: 'bottomright' }).addTo(state.explorerMap);

      state.explorerCluster = typeof L.markerClusterGroup === 'function'
        ? L.markerClusterGroup({ maxClusterRadius: 48 })
        : L.layerGroup();
      state.explorerSingleLayer = L.layerGroup();
      state.explorerCluster.addTo(state.explorerMap);
    }

    if (btnRoad && btnSat) {
      btnRoad.addEventListener('click', () => {
        if (!state.explorerMap) return;
        if (state.explorerMap.hasLayer(state.explorerSatLayer)) state.explorerMap.removeLayer(state.explorerSatLayer);
        if (!state.explorerMap.hasLayer(state.explorerRoadLayer)) state.explorerRoadLayer.addTo(state.explorerMap);
        btnRoad.classList.add('is-active');
        btnSat.classList.remove('is-active');
      });
      btnSat.addEventListener('click', () => {
        if (!state.explorerMap) return;
        if (state.explorerMap.hasLayer(state.explorerRoadLayer)) state.explorerMap.removeLayer(state.explorerRoadLayer);
        if (!state.explorerMap.hasLayer(state.explorerSatLayer)) state.explorerSatLayer.addTo(state.explorerMap);
        btnSat.classList.add('is-active');
        btnRoad.classList.remove('is-active');
      });
    }

    if (btnShowAll) {
      btnShowAll.addEventListener('click', () => {
        state.explorerFocusCode = '';
        renderExplorerMarkers(true);
      });
    }

    if (btnExpand && mapPane) {
      btnExpand.addEventListener('click', () => {
        state.explorerExpanded = !state.explorerExpanded;
        mapPane.classList.toggle('is-expanded', state.explorerExpanded);
        btnExpand.textContent = state.explorerExpanded ? 'Thu nhỏ' : 'Phóng to';
        setTimeout(() => {
          if (state.explorerMap) state.explorerMap.invalidateSize();
        }, 120);
      });
    }

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        state.explorerSearch = searchInput.value.trim().toLowerCase();
        renderExplorerPlacesList();
      });
    }
  }

  function renderExplorerPlacesList() {
    const listEl = document.getElementById('explorer-places-list');
    const countEl = document.getElementById('explorer-places-count');
    if (!listEl) return;

    const q = state.explorerSearch || '';
    const filtered = state.places.filter((p) => {
      if (!q) return true;
      return (
        String(p.name || '').toLowerCase().includes(q) ||
        String(p.address || '').toLowerCase().includes(q) ||
        String(p.topic_label || '').toLowerCase().includes(q)
      );
    });

    if (countEl) countEl.textContent = String(filtered.length);

    if (filtered.length === 0) {
      listEl.innerHTML = `<div style="padding:20px 10px;text-align:center;font-size:12.5px;color:#64748B;">Không tìm thấy địa điểm phù hợp.</div>`;
      return;
    }

    listEl.innerHTML = filtered
      .map((p) => {
        const active = state.place && p.product_code === state.place.product_code;
        return `
          <button type="button" class="explorer-place-item${active ? ' is-selected' : ''}" data-explorer-code="${esc(p.product_code)}">
            <span class="explorer-place-name">${esc(p.name)}</span>
            <span class="explorer-place-sub">
              <span>${esc(p.topic_label)} · ${p.total_reviews} đánh giá</span>
              <span class="explorer-place-rating">${Number(p.avg_rating || 0).toFixed(1)} ★</span>
            </span>
          </button>`;
      })
      .join('');

    listEl.querySelectorAll('[data-explorer-code]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const code = btn.getAttribute('data-explorer-code');
        if (!code) return;
        selectPlaceFromExplorer(code, true);
      });
    });
  }

  function renderExplorerMarkers(fitAll = false) {
    if (!state.explorerMap || !state.explorerCluster || !state.explorerSingleLayer || !window.L) return;

    const pinIcon = createGoogleMapPinIcon();
    const withCoords = state.places.filter((p) => p.lat != null && p.lng != null);

    // Chế độ zoom riêng 1 quán: ẩn toàn bộ ghim khác cho tới khi bấm "Hiện tất cả"
    if (state.explorerFocusCode) {
      const target = withCoords.find((p) => p.product_code === state.explorerFocusCode);
      if (target) {
        if (state.explorerMap.hasLayer(state.explorerCluster)) {
          state.explorerMap.removeLayer(state.explorerCluster);
        }
        state.explorerSingleLayer.clearLayers();
        const mk = L.marker([target.lat, target.lng], { icon: pinIcon });
        mk.bindPopup(
          `<div style="min-width:170px;">
            <div style="font-weight:700;font-size:13px;color:#0F172A;">${esc(target.name)}</div>
            <div style="font-size:11.5px;color:#64748B;margin-top:3px;">${esc(target.topic_label)} · ${Number(target.avg_rating).toFixed(1)} ★ (${target.total_reviews} đánh giá)</div>
          </div>`
        );
        state.explorerSingleLayer.addLayer(mk);
        if (!state.explorerMap.hasLayer(state.explorerSingleLayer)) {
          state.explorerSingleLayer.addTo(state.explorerMap);
        }
        state.explorerMap.flyTo([target.lat, target.lng], 16, { duration: 0.7 });
        mk.openPopup();
        return;
      }
    }

    // Chế độ mặc định / "Hiện tất cả": hiển thị toàn bộ các quán bằng Leaflet.markercluster
    if (state.explorerMap.hasLayer(state.explorerSingleLayer)) {
      state.explorerMap.removeLayer(state.explorerSingleLayer);
    }
    state.explorerCluster.clearLayers();
    const bounds = [];

    withCoords.forEach((p) => {
      const mk = L.marker([p.lat, p.lng], { icon: pinIcon });
      mk.bindTooltip(`${p.name} (${Number(p.avg_rating).toFixed(1)}★)`, { direction: 'top' });
      const pop = document.createElement('div');
      pop.style.minWidth = '185px';
      pop.innerHTML = `
        <div style="font-weight:700;font-size:13px;color:#0F172A;margin-bottom:3px;">${esc(p.name)}</div>
        <div style="font-size:11.5px;color:#64748B;margin-bottom:8px;">${esc(p.topic_label)} · ${Number(p.avg_rating).toFixed(1)} ★ (${p.total_reviews} đánh giá)</div>
        <button type="button" class="primary-teal-btn" style="width:100%;height:30px;font-size:12px;">Xem phân tích quán này</button>
      `;
      pop.querySelector('button').addEventListener('click', () => {
        selectPlaceFromExplorer(p.product_code, true);
      });
      mk.bindPopup(pop);
      state.explorerCluster.addLayer(mk);
      bounds.push([p.lat, p.lng]);
    });

    if (!state.explorerMap.hasLayer(state.explorerCluster)) {
      state.explorerCluster.addTo(state.explorerMap);
    }
    if (fitAll && bounds.length > 0) {
      state.explorerMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 14 });
    }
  }

  function selectPlaceFromExplorer(code, zoomToSingle = true) {
    if (state.viewMode === 'compare') closeComparisonView();
    if (state.viewMode === 'admin') closeAdminModerationView();
    if (state.focusSentiment) exitSpotlightFocus();

    state.filter = { star: 0, sentiment: '', sort: 'newest', q: '', page: 1, limit: 20 };
    const qInput = document.getElementById('reviews-search-input');
    if (qInput) qInput.value = '';

    if (zoomToSingle) {
      state.explorerFocusCode = code;
      renderExplorerMarkers(false);
    }
    loadPlaceDashboard(code, true);
  }

  async function checkAiBackgroundStatus(productCode) {
    const banner = document.getElementById('ai-bg-progress-banner');
    const txtEl = document.getElementById('ai-bg-progress-text');
    const pctEl = document.getElementById('ai-bg-progress-pct');
    const fillEl = document.getElementById('ai-bg-progress-fill');
    if (!banner || !productCode) return;

    if (state.aiPollTimer) {
      clearTimeout(state.aiPollTimer);
      state.aiPollTimer = null;
    }

    try {
      const st = await apiGet({ action: 'ai_status', product_code: productCode });
      if (st.pending > 0 && st.total > 0) {
        const pct = Math.round((st.done / st.total) * 100);
        banner.classList.remove('hidden');
        txtEl.textContent = `Đang phân tích ngầm đánh giá mới: ${st.done}/${st.total} bài đã xong (còn ${st.pending} bài)...`;
        pctEl.textContent = `${pct}%`;
        fillEl.style.width = `${pct}%`;
        state.aiPollTimer = setTimeout(async () => {
          await checkAiBackgroundStatus(productCode);
          if (state.selectedCode === productCode) {
            loadPlaceDashboard(productCode, false);
          }
        }, 4000);
      } else {
        banner.classList.add('hidden');
      }
    } catch (_e) {
      banner.classList.add('hidden');
    }
  }

  function updateLocationHeaderButton() {
    const btn = document.getElementById('btn-my-location');
    const lbl = document.getElementById('my-location-label');
    if (!btn || !lbl) return;
    if (state.userLocation) {
      btn.classList.add('has-active-dot');
      lbl.textContent = state.userLocation.label || 'Vị trí của tôi';
    } else {
      btn.classList.remove('has-active-dot');
      lbl.textContent = 'Vị trí của tôi';
    }
  }

  async function loadPlaceDashboard(productCode, touchViewed = false) {
    try {
      const data = await apiGet({
        action: 'overview',
        product_code: productCode || '',
        touch: touchViewed ? '1' : '',
      });

      state.selectedCode = data.selected_code || '';
      state.places = data.places || [];
      state.topicSets = data.topic_sets || [];
      state.place = data.place || null;
      state.peerBenchmark = data.peer_benchmark || null;

      if (state.selectedCode) {
        const url = new URL(window.location.href);
        url.searchParams.set('product_code', state.selectedCode);
        window.history.replaceState({}, '', url.toString());
      }

      renderHeaderControls();
      renderExplorerPlacesList();
      if (!state.explorerFocusCode) {
        renderExplorerMarkers(true);
      }

      const emptyBox = document.getElementById('empty-state-card');
      const mainDash = document.getElementById('dashboard-main-view');

      if (!state.place) {
        emptyBox.classList.remove('hidden');
        mainDash.classList.add('hidden');
        return;
      }

      emptyBox.classList.add('hidden');
      if (state.viewMode === 'dashboard') {
        mainDash.classList.remove('hidden');
      }

      renderHeroDonutSection();
      renderOverviewTrio();
      checkAiBackgroundStatus(state.place.product_code);

      // Tải song song Đánh giá tiêu biểu & Danh sách phân trang trang 1
      state.filter.page = 1;
      await Promise.all([loadFeaturedReviews(''), loadPaginatedReviews(false)]);
    } catch (err) {
      showToast(err.message, true);
    }
  }

  function renderHeaderControls() {
    const topicLbl = document.getElementById('current-topic-label');
    const topicMenu = document.getElementById('menu-topic-current');

    if (state.place) {
      topicLbl.textContent = state.place.topic_label || 'Chủ đề';
    } else {
      topicLbl.textContent = 'Chủ đề';
    }

    topicMenu.innerHTML = state.topicSets
      .map((ts) => {
        const active = state.place && Number(ts.id) === Number(state.place.topic_set_id);
        return `
          <button type="button" class="menu-item-btn${active ? ' is-selected' : ''}" data-switch-topic="${ts.id}">
            <span class="menu-item-title">${esc(ts.label)}</span>
            <span class="menu-item-meta">${ts.topic_count} tiêu chí</span>
          </button>`;
      })
      .join('');

    topicMenu.querySelectorAll('[data-switch-topic]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        topicMenu.classList.add('hidden');
        if (!state.place) return;
        const newId = Number(btn.getAttribute('data-switch-topic'));
        if (!newId || newId === Number(state.place.topic_set_id)) return;
        const prevText = topicLbl.textContent;
        topicLbl.textContent = 'Đang cập nhật...';
        try {
          await apiPost('gmaps_reanalyze', {
            product_code: state.place.product_code,
            topic_set_id: newId,
          });
          await loadPlaceDashboard(state.place.product_code, false);
          showToast('Đã cập nhật chủ đề phân tích.');
        } catch (err) {
          topicLbl.textContent = prevText;
          showToast(err.message, true);
        }
      });
    });
  }

  // =========================================================================
  // HERO DONUT 2D SVG & SPOTLIGHT FOCUS MODE
  // =========================================================================
  function renderHeroDonutSection() {
    const p = state.place;
    if (!p) return;

    document.getElementById('hero-place-title').textContent = `Biểu đồ đánh giá của ${p.name}`;
    document.getElementById('hero-place-address').textContent = p.address || '';
    document.getElementById('hero-avg-rating').textContent = `${Number(p.avg_rating || 0).toFixed(1)} ★`;

    const svgHost = document.getElementById('hero-donut-svg-host');
    svgHost.innerHTML = renderDonutSvgMarkup(p.sentiments, state.focusSentiment, true);

    svgHost.querySelectorAll('[data-donut-sentiment]').forEach((arc) => {
      arc.addEventListener('click', (e) => {
        e.stopPropagation();
        const sent = arc.getAttribute('data-donut-sentiment');
        handleSentimentTrigger(sent);
      });
    });

    const s = p.sentiments;
    const barsHost = document.getElementById('hero-sentiment-bars');
    barsHost.innerHTML = [
      { key: 'Positive', label: 'Khen', count: s.positive, pct: s.pct_positive, color: SENTIMENT_META.Positive.color },
      { key: 'Negative', label: 'Chê', count: s.negative, pct: s.pct_negative, color: SENTIMENT_META.Negative.color },
      { key: 'Neutral',  label: 'Trung lập', count: s.neutral, pct: s.pct_neutral, color: SENTIMENT_META.Neutral.color },
    ]
      .map(
        (b) => `
        <button type="button" class="sent-bar-btn" data-bar-sentiment="${b.key}">
          <div class="sent-bar-top">
            <span class="sent-bar-name"><span class="sent-dot" style="background:${b.color}"></span>${b.label}</span>
            <span class="sent-bar-stats">${b.count} đánh giá (${b.pct}%)</span>
          </div>
          <div class="sent-track">
            <div class="sent-fill" style="width:${b.pct}%;background:${b.color}"></div>
          </div>
        </button>`
      )
      .join('');

    barsHost.querySelectorAll('[data-bar-sentiment]').forEach((btn) => {
      btn.addEventListener('click', () => {
        handleSentimentTrigger(btn.getAttribute('data-bar-sentiment'));
      });
    });
  }

  /**
   * Cập nhật trạng thái chọn trực tiếp trên DOM SVG hiện có để hiệu ứng trượt tách nổi
   * (CSS transition) chạy mượt mà mỗi khi bấm Khen / Chê / Trung lập hoặc thoát Focus Mode.
   */
  function syncHeroDonutFocusState() {
    const svgHost = document.getElementById('hero-donut-svg-host');
    const svg = svgHost ? svgHost.querySelector('svg.donut-svg') : null;
    if (!svg || !state.place) return;

    const active = state.focusSentiment || '';
    svg.classList.toggle('has-focus', Boolean(active));
    svg.querySelectorAll('[data-donut-sentiment]').forEach((arc) => {
      arc.classList.toggle('is-selected', arc.getAttribute('data-donut-sentiment') === active);
    });

    const s = state.place.sentiments || {};
    const topEl = svg.querySelector('.donut-center-top');
    const subEl = svg.querySelector('.donut-center-sub');
    if (topEl && subEl) {
      if (active && SENTIMENT_META[active]) {
        const keyMap = {
          Positive: { c: s.positive || 0, p: s.pct_positive || 0 },
          Negative: { c: s.negative || 0, p: s.pct_negative || 0 },
          Neutral:  { c: s.neutral || 0,  p: s.pct_neutral || 0 },
        };
        const info = keyMap[active] || { c: 0, p: 0 };
        topEl.textContent = String(info.c);
        subEl.textContent = `${SENTIMENT_META[active].label} · ${info.p}%`;
      } else {
        const tot = Number(s.positive || 0) + Number(s.negative || 0) + Number(s.neutral || 0);
        topEl.textContent = String(tot);
        subEl.textContent = 'đánh giá';
      }
    }
  }

  async function handleSentimentTrigger(sentiment) {
    if (!sentiment || !state.place) return;
    const heroCard = document.getElementById('hero-card');
    const placeholder = document.getElementById('hero-placeholder');
    const wasActive = document.body.classList.contains('is-spotlight-active');

    if (!wasActive) {
      placeholder.style.height = `${heroCard.offsetHeight}px`;
      placeholder.style.display = 'block';
      document.documentElement.classList.add('focus-locked');
      document.body.classList.add('is-spotlight-active');
    }

    state.focusSentiment = sentiment;
    // Kích hoạt animation trên frame kế tiếp để trình duyệt chuyển động trượt tách nổi mượt mà
    requestAnimationFrame(() => {
      syncHeroDonutFocusState();
    });
    await loadFeaturedReviews(sentiment);
  }

  function exitSpotlightFocus() {
    if (!document.body.classList.contains('is-spotlight-active')) return;
    state.focusSentiment = '';
    syncHeroDonutFocusState();
    document.body.classList.remove('is-spotlight-active');
    document.documentElement.classList.remove('focus-locked');
    const placeholder = document.getElementById('hero-placeholder');
    placeholder.style.display = 'none';

    renderFeaturedList(state.featuredDefault, '');
  }

  async function loadFeaturedReviews(sentiment = '') {
    if (!state.place) return;
    const listEl = document.getElementById('featured-reviews-list');
    listEl.innerHTML = `<div style="padding:18px;font-size:12.5px;color:#64748B;">Đang tải đánh giá...</div>`;

    try {
      const data = await apiGet({
        action: 'featured_reviews',
        product_code: state.place.product_code,
        sentiment: sentiment || '',
        limit: sentiment ? 30 : 12,
      });
      if (!sentiment) {
        state.featuredDefault = data.items || [];
      }
      renderFeaturedList(data.items || [], sentiment);
    } catch (err) {
      listEl.innerHTML = `<div style="padding:18px;font-size:12.5px;color:#F43F5E;">${esc(err.message)}</div>`;
    }
  }

  function renderFeaturedList(items, sentiment) {
    const titleEl = document.getElementById('featured-col-title');
    const listEl = document.getElementById('featured-reviews-list');

    const pillLabel = sentiment && SENTIMENT_META[sentiment] ? SENTIMENT_META[sentiment].label : 'Tất cả';
    titleEl.innerHTML = `<span class="featured-title-group"><span>Đánh giá tiêu biểu</span><span class="featured-filter-pill">${esc(pillLabel)}</span></span>`;

    if (!items || items.length === 0) {
      listEl.innerHTML = `<div style="padding:24px 12px;text-align:center;font-size:13px;color:#64748B;">Chưa có đánh giá nào thuộc nhóm này.</div>`;
      listEl.scrollTop = 0;
      return;
    }

    listEl.innerHTML = items
      .map((r) => {
        const sCls = r.sentiment === 'Positive' ? 'is-pos' : r.sentiment === 'Negative' ? 'is-neg' : 'is-neu';
        const sTxt = SENTIMENT_META[r.sentiment]?.label || 'Trung lập';
        const shortDate = r.created_at ? String(r.created_at).slice(0, 10) : '';
        return `
        <article class="featured-item">
          <div class="featured-item-head">
            <div class="featured-author-meta">
              <span class="featured-author">${esc(r.author_name)}</span>
              <span class="featured-stars">${r.rating}★</span>
              ${shortDate ? `<span class="featured-date">· ${esc(shortDate)}</span>` : ''}
            </div>
            <span class="featured-sent-badge ${sCls}">${esc(sTxt)}</span>
          </div>
          <div class="featured-body">${r.highlighted_html}</div>
        </article>`;
      })
      .join('');
    listEl.scrollTop = 0;
  }

  function initSpotlightControls() {
    document.getElementById('btn-exit-focus').addEventListener('click', exitSpotlightFocus);
    document.getElementById('spotlight-backdrop').addEventListener('click', exitSpotlightFocus);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && document.body.classList.contains('is-spotlight-active')) {
        exitSpotlightFocus();
      }
    });

    document.getElementById('btn-see-all-reviews').addEventListener('click', () => {
      const activeSent = state.focusSentiment || '';
      exitSpotlightFocus();
      state.filter.sentiment = activeSent;
      state.filter.page = 1;
      loadPaginatedReviews(true);
    });
  }

  // =========================================================================
  // 3 HORIZONTAL OVERVIEW CARDS
  // =========================================================================
  function renderOverviewTrio() {
    renderHighlightsCard();
    renderDistanceCard();
    renderPeerBenchmarkCard();
  }

  function renderHighlightsCard() {
    const host = document.getElementById('card-highlights-body');
    const p = state.place;
    if (!p || !host) return;

    const bullets = p.highlights?.bullets || [];
    if (bullets.length === 0) {
      host.innerHTML = `<p class="distance-sub" style="font-size:14px;">Chưa đủ nhận xét chi tiết để tổng hợp điểm nổi bật của địa điểm này.</p>`;
      return;
    }

    const starSvg = `<svg class="narrative-star-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path></svg>`;
    host.innerHTML = `
      <ul class="narrative-bullet-list">
        ${bullets
          .map(
            (line) => `
          <li class="narrative-bullet-item">
            ${starSvg}
            <span>${esc(line)}</span>
          </li>`
          )
          .join('')}
      </ul>`;
  }

  function renderDistanceCard() {
    const host = document.getElementById('card-distance-body');
    const p = state.place;
    if (!host || !p) return;

    if (p.lat == null || p.lng == null) {
      host.innerHTML = `
        <p class="distance-sub" style="font-size:13.5px;">Địa điểm này chưa có tọa độ bản đồ trong dữ liệu lưu trữ.</p>
        <div class="distance-actions-row">
          <button type="button" class="minimal-btn" id="btn-pin-place-coords">Cập nhật tọa độ quán</button>
          <button type="button" class="minimal-btn" id="btn-change-user-loc-card">Thay đổi vị trí của tôi</button>
        </div>`;
      document.getElementById('btn-pin-place-coords').addEventListener('click', () => openLocationModal('place'));
      document.getElementById('btn-change-user-loc-card').addEventListener('click', () => openLocationModal('user'));
      return;
    }

    if (!state.userLocation) {
      host.innerHTML = `
        <p class="distance-sub" style="font-size:13.5px;">Thiết lập vị trí của bạn để tính khoảng cách và thời gian di chuyển thực tế.</p>
        <div class="distance-actions-row">
          <button type="button" class="primary-teal-btn" id="btn-set-user-loc-card" style="height:36px;">Chọn vị trí của tôi</button>
        </div>`;
      document.getElementById('btn-set-user-loc-card').addEventListener('click', () => openLocationModal('user'));
      return;
    }

    const km = haversineKm(state.userLocation.lat, state.userLocation.lng, p.lat, p.lng);
    const { distStr, etaStr } = formatDistanceAndEta(km);
    host.innerHTML = `
      <div class="distance-big">${esc(distStr)}</div>
      <div class="distance-sub" style="font-size:13.5px;margin-top:4px;">${esc(etaStr)} từ <strong>${esc(state.userLocation.label || 'Vị trí của tôi')}</strong></div>
      <div class="distance-actions-row">
        <button type="button" class="minimal-btn" id="btn-change-user-loc-card">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 20h9"></path>
            <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
          </svg>
          <span>Thay đổi vị trí</span>
        </button>
      </div>`;
    document.getElementById('btn-change-user-loc-card').addEventListener('click', () => openLocationModal('user'));
  }

  function renderPeerBenchmarkCard() {
    const host = document.getElementById('card-benchmark-body');
    const bm = state.peerBenchmark;
    if (!host) return;

    if (!bm || !bm.has_peers) {
      host.innerHTML = `<p class="distance-sub" style="font-size:13.5px;">Chưa có địa điểm khác cùng chủ đề trong bán kính 4 km để đối chiếu.</p>`;
      return;
    }

    const delta = Number(bm.rating_delta || 0);
    const sign = delta > 0 ? '+' : '';
    const cls = delta >= 0 ? 'is-higher' : 'is-lower';
    const word = delta > 0 ? 'Cao hơn' : delta < 0 ? 'Thấp hơn' : 'Ngang bằng';
    const scopeText = bm.within_radius
      ? `So với khu vực 4 km xung quanh (${Number(bm.peer_avg_rating).toFixed(1)} ★)`
      : `Khu vực cùng chủ đề (${Number(bm.peer_avg_rating).toFixed(1)} ★)`;

    const barsHtml = (bm.criteria_deltas || [])
      .map((c) => {
        const myPct = Math.max(0, Math.min(100, Number(c.place_positive_rate || 0)));
        const hasPeer = c.peer_positive_rate !== null && c.peer_positive_rate !== undefined;
        const peerPct = hasPeer ? Math.max(0, Math.min(100, Number(c.peer_positive_rate))) : 0;
        const diff = c.rate_delta;
        let pillHtml = '';
        if (diff !== null && diff !== undefined) {
          const dSign = diff > 0 ? '+' : '';
          const dCls = diff > 0 ? 'is-up' : diff < 0 ? 'is-down' : 'is-flat';
          pillHtml = `<span class="bench-delta-pill ${dCls}">${dSign}${diff}%</span>`;
        }
        return `
          <div class="bench-bar-group">
            <div class="bench-bar-head">
              <span class="bench-bar-label">${esc(c.topic_name)}</span>
              ${pillHtml}
            </div>
            <div class="bench-dual-tracks">
              <div class="bench-track-row" title="Quán này: ${myPct}%">
                <div class="bench-track-bg"><div class="bench-fill-place" style="width:${myPct}%"></div></div>
                <span class="bench-track-pct" style="color:#0F766E;">${myPct}%</span>
              </div>
              ${
                hasPeer
                  ? `<div class="bench-track-row" title="TB xung quanh 4 km: ${peerPct}%">
                      <div class="bench-track-bg"><div class="bench-fill-peer" style="width:${peerPct}%"></div></div>
                      <span class="bench-track-pct" style="color:#B45309;">${peerPct}%</span>
                    </div>`
                  : ''
              }
            </div>
          </div>`;
      })
      .join('');

    host.innerHTML = `
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px;">
        <div class="delta-hero">
          <span class="delta-badge ${cls}">${sign}${delta.toFixed(1)} ★</span>
          <span class="distance-sub">${word} TB</span>
        </div>
        <span class="bench-radius-tag">${bm.within_radius ? 'Bán kính 4 km' : 'Toàn khu vực'}</span>
      </div>
      <div class="distance-sub" style="font-size:12.5px;">${esc(scopeText)}</div>
      <div class="bench-legend">
        <span class="bench-legend-item"><span class="bench-swatch-place"></span>Quán này</span>
        <span class="bench-legend-item"><span class="bench-swatch-peer"></span>Xung quanh 4 km</span>
      </div>
      ${barsHtml ? `<div class="bench-bars-list">${barsHtml}</div>` : ''}`;
  }

  // =========================================================================
  // DETAILED REVIEWS & 20/PAGE BACKEND PAGINATION
  // =========================================================================
  function initReviewsSectionControls() {
    const sortSel = document.getElementById('reviews-sort-select');
    const searchInput = document.getElementById('reviews-search-input');

    sortSel.addEventListener('change', () => {
      state.filter.sort = sortSel.value;
      state.filter.page = 1;
      loadPaginatedReviews(false);
    });

    let debounceTimer = null;
    searchInput.addEventListener('input', () => {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => {
        state.filter.q = searchInput.value.trim();
        state.filter.page = 1;
        loadPaginatedReviews(false);
      }, 280);
    });
  }

  async function loadPaginatedReviews(scrollToSection = false) {
    if (!state.place) return;
    if (scrollToSection) {
      const sec = document.getElementById('section-reviews');
      if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    try {
      const data = await apiGet({
        action: 'reviews',
        product_code: state.place.product_code,
        star: state.filter.star,
        sentiment: state.filter.sentiment,
        sort: state.filter.sort,
        q: state.filter.q,
        page: state.filter.page,
        limit: state.filter.limit,
      });

      renderReviewFilterChips(data.counts);
      renderReviewsListItems(data.items || []);
      renderPaginationControls(data.pagination);
    } catch (err) {
      showToast(err.message, true);
    }
  }

  function renderReviewFilterChips(counts) {
    const starHost = document.getElementById('filter-stars-row');
    const sentHost = document.getElementById('filter-sentiments-row');

    const starOpts = [
      { val: 0, label: `Tất cả (${counts?.all || 0})` },
      { val: 5, label: `5 sao (${counts?.stars?.[5] || 0})` },
      { val: 4, label: `4 sao (${counts?.stars?.[4] || 0})` },
      { val: 3, label: `3 sao (${counts?.stars?.[3] || 0})` },
      { val: 2, label: `2 sao (${counts?.stars?.[2] || 0})` },
      { val: 1, label: `1 sao (${counts?.stars?.[1] || 0})` },
    ];

    starHost.innerHTML = starOpts
      .map(
        (s) => `
        <button type="button" class="filter-chip${state.filter.star === s.val ? ' is-active' : ''}" data-star-val="${s.val}">
          ${esc(s.label)}
        </button>`
      )
      .join('');

    starHost.querySelectorAll('[data-star-val]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.filter.star = Number(btn.getAttribute('data-star-val'));
        state.filter.page = 1;
        loadPaginatedReviews(false);
      });
    });

    // Dãy nút lọc sắc thái không đặt nhãn tiền tố đứng trước
    const sentOpts = [
      { val: '', label: `Tất cả (${counts?.sentiments?.all || 0})`, activeCls: 'is-active' },
      { val: 'Positive', label: `Tích cực (${counts?.sentiments?.Positive || 0})`, activeCls: 'is-active-pos' },
      { val: 'Neutral',  label: `Trung lập (${counts?.sentiments?.Neutral || 0})`, activeCls: 'is-active-neu' },
      { val: 'Negative', label: `Tiêu cực (${counts?.sentiments?.Negative || 0})`, activeCls: 'is-active-neg' },
    ];

    sentHost.innerHTML = sentOpts
      .map(
        (s) => `
        <button type="button" class="filter-chip${state.filter.sentiment === s.val ? ' ' + s.activeCls : ''}" data-sent-val="${s.val}">
          ${esc(s.label)}
        </button>`
      )
      .join('');

    sentHost.querySelectorAll('[data-sent-val]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.filter.sentiment = btn.getAttribute('data-sent-val') || '';
        state.filter.page = 1;
        loadPaginatedReviews(false);
      });
    });
  }

  function renderReviewsListItems(items) {
    const host = document.getElementById('detailed-reviews-list');
    if (items.length === 0) {
      host.innerHTML = `
        <div style="padding:36px 16px;text-align:center;color:#64748B;font-size:13.5px;border:1px dashed #CBD5E1;border-radius:12px;">
          Không tìm thấy đánh giá nào khớp điều kiện lọc hiện tại.
        </div>`;
      return;
    }

    host.innerHTML = items
      .map((r) => {
        const pills = (r.labels || [])
          .map((lb) => {
            const pCls = lb.sentiment === 'Positive' ? 'pos' : lb.sentiment === 'Negative' ? 'neg' : 'neu';
            const sTxt = SENTIMENT_META[lb.sentiment]?.filterLabel || lb.sentiment;
            return `<span class="topic-mini-pill ${pCls}">${esc(lb.topic_name)} · ${esc(sTxt)}</span>`;
          })
          .join('');

        return `
          <article class="review-card">
            <div class="review-card-head">
              <div class="review-author-group">
                <span class="review-author">${esc(r.author_name)}</span>
                <span class="star-tag">${r.rating} sao</span>
              </div>
              <span class="review-date">${esc(r.created_at)}</span>
            </div>
            <div class="review-text">${r.highlighted_html}</div>
            ${pills ? `<div class="review-topics-row">${pills}</div>` : ''}
          </article>`;
      })
      .join('');
  }

  function renderPaginationControls(pg) {
    const infoEl = document.getElementById('pagination-info');
    const btnsEl = document.getElementById('pagination-btns');
    if (!pg) return;

    infoEl.textContent = `Trang ${pg.page} / ${pg.total_pages} · Hiển thị ${pg.from}–${pg.to} / ${pg.total_items} đánh giá`;

    const pages = [];
    const total = pg.total_pages;
    const cur = pg.page;

    for (let i = 1; i <= total; i++) {
      if (i === 1 || i === total || (i >= cur - 2 && i <= cur + 2)) {
        pages.push(i);
      } else if (pages[pages.length - 1] !== '...') {
        pages.push('...');
      }
    }

    const html = [];
    html.push(
      `<button type="button" class="page-btn" data-goto-page="${cur - 1}" ${cur <= 1 ? 'disabled' : ''}>Trang trước</button>`
    );

    pages.forEach((p) => {
      if (p === '...') {
        html.push(`<span style="padding:0 4px;color:#94A3B8;">…</span>`);
      } else {
        html.push(
          `<button type="button" class="page-btn${p === cur ? ' is-current' : ''}" data-goto-page="${p}">${p}</button>`
        );
      }
    });

    html.push(
      `<button type="button" class="page-btn" data-goto-page="${cur + 1}" ${cur >= total ? 'disabled' : ''}>Trang sau</button>`
    );

    btnsEl.innerHTML = html.join('');
    btnsEl.querySelectorAll('[data-goto-page]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetPage = Number(btn.getAttribute('data-goto-page'));
        if (targetPage >= 1 && targetPage <= total && targetPage !== cur) {
          state.filter.page = targetPage;
          loadPaginatedReviews(true);
        }
      });
    });
  }

  // =========================================================================
  // "VỊ TRÍ CỦA TÔI" MODAL (GPS + LEAFLET PIN + ADDRESS SEARCH)
  // =========================================================================
  function openLocationModal(mode = 'user') {
    state.locPinMode = mode;
    const modal = document.getElementById('location-modal');
    const titleEl = document.getElementById('location-modal-title');
    const gpsBtn = document.getElementById('btn-use-browser-gps');

    if (mode === 'place' && state.place) {
      titleEl.textContent = `Cập nhật tọa độ: ${state.place.name}`;
      gpsBtn.classList.add('hidden');
    } else {
      titleEl.textContent = 'Vị trí của tôi';
      gpsBtn.classList.remove('hidden');
    }

    modal.classList.remove('hidden');

    const defaultCenter =
      mode === 'user' && state.userLocation
        ? [state.userLocation.lat, state.userLocation.lng]
        : state.place && state.place.lat != null
        ? [state.place.lat, state.place.lng]
        : [21.0285, 105.8542]; // Trung tâm Hà Nội

    state.locDraft = {
      lat: defaultCenter[0],
      lng: defaultCenter[1],
      label: mode === 'user' && state.userLocation ? state.userLocation.label : 'Vị trí đã ghim',
    };

    setTimeout(() => {
      if (!state.locMap && window.L) {
        state.locMap = L.map('location-leaflet-map', { attributionControl: false }).setView(defaultCenter, 14);
        addGoogleMapsTileLayer(state.locMap);

        state.locMap.on('click', (ev) => {
          setLocationDraftPin(ev.latlng.lat, ev.latlng.lng, 'Vị trí đã ghim trên bản đồ');
        });
      } else if (state.locMap) {
        state.locMap.invalidateSize();
        state.locMap.setView(defaultCenter, 14);
      }
      setLocationDraftPin(state.locDraft.lat, state.locDraft.lng, state.locDraft.label);
    }, 60);
  }

  function setLocationDraftPin(lat, lng, label) {
    state.locDraft = { lat: Number(lat), lng: Number(lng), label: label || 'Vị trí đã chọn' };
    document.getElementById('location-coords-preview').textContent =
      `${state.locDraft.label} (${state.locDraft.lat.toFixed(5)}, ${state.locDraft.lng.toFixed(5)})`;

    if (!state.locMap || !window.L) return;
    const icon = L.divIcon({
      className: '',
      html: '<div class="user-map-pin"></div>',
      iconSize: [18, 18],
      iconAnchor: [9, 9],
    });
    if (state.locMarker) {
      state.locMarker.setLatLng([lat, lng]);
    } else {
      state.locMarker = L.marker([lat, lng], { icon }).addTo(state.locMap);
    }
  }

  function closeLocationModal() {
    document.getElementById('location-modal').classList.add('hidden');
  }

  function initLocationModalEvents() {
    document.getElementById('btn-close-location-modal').addEventListener('click', closeLocationModal);

    document.getElementById('btn-use-browser-gps').addEventListener('click', () => {
      if (!navigator.geolocation) {
        showToast('Trình duyệt không hỗ trợ định vị GPS.', true);
        return;
      }
      const preview = document.getElementById('location-coords-preview');
      preview.textContent = 'Đang lấy tọa độ GPS từ trình duyệt...';
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const { latitude, longitude } = pos.coords;
          if (state.locMap) state.locMap.setView([latitude, longitude], 15);
          setLocationDraftPin(latitude, longitude, 'Vị trí GPS hiện tại');

          if (state.watchId === null) {
            state.watchId = navigator.geolocation.watchPosition(
              (wPos) => {
                if (state.userLocation && state.userLocation.isGps) {
                  saveStoredLocation({
                    lat: wPos.coords.latitude,
                    lng: wPos.coords.longitude,
                    label: 'Vị trí GPS hiện tại',
                    isGps: true,
                  });
                }
              },
              () => {},
              { enableHighAccuracy: false, maximumAge: 30000 }
            );
          }
        },
        () => {
          preview.textContent = 'Không lấy được GPS. Bạn có thể chạm trực tiếp lên bản đồ để ghim.';
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    });

    document.getElementById('location-search-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const q = document.getElementById('location-search-input').value.trim();
      if (!q) return;
      const preview = document.getElementById('location-coords-preview');
      preview.textContent = 'Đang tìm địa chỉ...';
      try {
        const res = await fetch(
          `https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=vn&q=${encodeURIComponent(q)}`
        );
        const arr = await res.json();
        if (Array.isArray(arr) && arr.length > 0) {
          const lat = parseFloat(arr[0].lat);
          const lng = parseFloat(arr[0].lon);
          const shortLbl = String(arr[0].display_name || q).split(',')[0];
          if (state.locMap) state.locMap.setView([lat, lng], 15);
          setLocationDraftPin(lat, lng, shortLbl);
          return;
        }
        // Fallback tìm trong các địa điểm đã có trong DB
        const localHit = state.places.find(
          (p) => p.lat != null && p.name.toLowerCase().includes(q.toLowerCase())
        );
        if (localHit) {
          if (state.locMap) state.locMap.setView([localHit.lat, localHit.lng], 15);
          setLocationDraftPin(localHit.lat, localHit.lng, localHit.name);
        } else {
          preview.textContent = 'Không tìm thấy địa chỉ. Hãy thử từ khóa khác hoặc bấm trực tiếp lên bản đồ.';
        }
      } catch (_err) {
        preview.textContent = 'Không kết nối được tìm kiếm bản đồ. Hãy ghim trực tiếp lên bản đồ.';
      }
    });

    document.getElementById('btn-save-location').addEventListener('click', async () => {
      if (!state.locDraft) return;
      if (state.locPinMode === 'place' && state.place) {
        try {
          await apiPost('update_place_coords', {
            product_code: state.place.product_code,
            lat: state.locDraft.lat,
            lng: state.locDraft.lng,
          });
          state.place.lat = state.locDraft.lat;
          state.place.lng = state.locDraft.lng;
          closeLocationModal();
          renderDistanceCard();
          showToast('Đã cập nhật tọa độ địa điểm.');
        } catch (err) {
          showToast(err.message, true);
        }
      } else {
        saveStoredLocation({
          lat: state.locDraft.lat,
          lng: state.locDraft.lng,
          label: state.locDraft.label,
          isGps: state.locDraft.label === 'Vị trí GPS hiện tại',
        });
        closeLocationModal();
        showToast('Đã lưu vị trí của bạn.');
      }
    });
  }

  // =========================================================================
  // 2-STEP COMPARISON ON LEAFLET MAP & 2-COLUMN COMPARISON VIEW
  // =========================================================================
  async function openCompareModal() {
    state.cmpStep = 1;
    state.cmpPlace1 = null;
    state.cmpTopicFilter = '';
    document.getElementById('compare-search-input').value = '';
    document.getElementById('compare-modal').classList.remove('hidden');

    setTimeout(async () => {
      if (!state.cmpMap && window.L) {
        state.cmpMap = L.map('compare-leaflet-map', { attributionControl: false }).setView([21.012, 105.82], 12);
        addGoogleMapsTileLayer(state.cmpMap);
        state.cmpMarkersLayer = L.layerGroup().addTo(state.cmpMap);
      } else if (state.cmpMap) {
        state.cmpMap.invalidateSize();
      }
      await refreshCompareMapMarkers();
    }, 60);
  }

  function closeCompareModal() {
    document.getElementById('compare-modal').classList.add('hidden');
  }

  async function refreshCompareMapMarkers() {
    const q = document.getElementById('compare-search-input').value.trim();
    const stepBanner = document.getElementById('compare-step-banner');
    const topicBtn = document.getElementById('btn-compare-topic-filter');
    const topicMenu = document.getElementById('menu-compare-topic-filter');

    // Ở Bước 2: bắt buộc lọc cùng chủ đề với Địa điểm 1 và ẩn hoàn toàn Địa điểm 1 khỏi bản đồ
    const activeTopic = state.cmpStep === 2 && state.cmpPlace1 ? state.cmpPlace1.topic_label : state.cmpTopicFilter;
    const excludeCode = state.cmpStep === 2 && state.cmpPlace1 ? state.cmpPlace1.product_code : '';

    try {
      const data = await apiGet({
        action: 'places_for_compare',
        topic_label: activeTopic,
        exclude_product_code: excludeCode,
        q,
      });

      state.cmpAllPlaces = data.places || [];
      document.getElementById('compare-topic-btn-label').textContent = activeTopic || 'Chủ đề';
      topicBtn.disabled = state.cmpStep === 2;

      if (state.cmpStep === 1) {
        const useCurrentHtml =
          state.place && state.place.lat != null
            ? `<button type="button" class="minimal-btn" id="btn-cmp-use-current" style="height:30px;font-size:12px;padding:0 10px;">Dùng quán đang xem: ${esc(state.place.name)}</button>`
            : '';
        stepBanner.innerHTML = `
          <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;">
            <span><strong>Bước 1 / 2:</strong> Chọn Địa điểm 1 trên bản đồ</span>
            ${useCurrentHtml}
          </div>`;
        const curBtn = document.getElementById('btn-cmp-use-current');
        if (curBtn) {
          curBtn.addEventListener('click', () => lockComparePlace1(state.place));
        }
      } else {
        stepBanner.innerHTML = `
          <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;">
            <span><strong>Bước 2 / 2:</strong> Đã chọn <strong>${esc(state.cmpPlace1.name)}</strong> — chọn Địa điểm 2 cùng chủ đề (${esc(state.cmpPlace1.topic_label)})</span>
            <button type="button" class="minimal-btn" id="btn-cmp-reset-step1" style="height:30px;font-size:12px;padding:0 10px;">Chọn lại Địa điểm 1</button>
          </div>`;
        document.getElementById('btn-cmp-reset-step1').addEventListener('click', () => {
          state.cmpStep = 1;
          state.cmpPlace1 = null;
          refreshCompareMapMarkers();
        });
      }

      // Render menu lọc Chủ đề (Bước 1)
      const filters = data.topic_filters || [];
      topicMenu.innerHTML =
        `<button type="button" class="menu-item-btn${!state.cmpTopicFilter ? ' is-selected' : ''}" data-cmp-topic="">
          <span class="menu-item-title">Tất cả chủ đề</span>
        </button>` +
        filters
          .map(
            (f) => `
          <button type="button" class="menu-item-btn${state.cmpTopicFilter === f.label ? ' is-selected' : ''}" data-cmp-topic="${esc(f.label)}">
            <span class="menu-item-title">${esc(f.label)}</span>
            <span class="menu-item-meta">${f.count}</span>
          </button>`
          )
          .join('');

      topicMenu.querySelectorAll('[data-cmp-topic]').forEach((b) => {
        b.addEventListener('click', () => {
          state.cmpTopicFilter = b.getAttribute('data-cmp-topic') || '';
          topicMenu.classList.add('hidden');
          refreshCompareMapMarkers();
        });
      });

      // Vẽ ghim đỏ chuẩn Google Maps (không dùng chấm xanh)
      if (!state.cmpMap || !state.cmpMarkersLayer || !window.L) return;
      state.cmpMarkersLayer.clearLayers();

      const pinIcon = createGoogleMapPinIcon();

      const bounds = [];
      state.cmpAllPlaces.forEach((pl) => {
        const marker = L.marker([pl.lat, pl.lng], { icon: pinIcon });
        marker.bindTooltip(`${pl.name} (${Number(pl.avg_rating).toFixed(1)}★)`, { direction: 'top' });
        const actionTxt = state.cmpStep === 1 ? 'Chọn làm Địa điểm 1' : 'So sánh với địa điểm này';
        const popupEl = document.createElement('div');
        popupEl.style.minWidth = '195px';
        popupEl.innerHTML = `
          <div style="font-weight:700;font-size:13px;color:#0F172A;margin-bottom:3px;">${esc(pl.name)}</div>
          <div style="font-size:11.5px;color:#64748B;margin-bottom:8px;">${esc(pl.topic_label)} · ${Number(pl.avg_rating).toFixed(1)} ★ (${pl.total_reviews} đánh giá)</div>
          <button type="button" class="primary-teal-btn" style="width:100%;height:32px;font-size:12px;">${actionTxt}</button>
        `;
        popupEl.querySelector('button').addEventListener('click', () => {
          if (state.cmpStep === 1) {
            lockComparePlace1(pl);
          } else {
            launchTwoColumnComparison(state.cmpPlace1.product_code, pl.product_code);
          }
        });
        marker.bindPopup(popupEl);
        state.cmpMarkersLayer.addLayer(marker);
        bounds.push([pl.lat, pl.lng]);
      });

      if (bounds.length > 0) {
        state.cmpMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
      }
    } catch (err) {
      showToast(err.message, true);
    }
  }

  function lockComparePlace1(placeObj) {
    state.cmpPlace1 = {
      product_code: placeObj.product_code,
      name: placeObj.name,
      topic_label: placeObj.topic_label,
    };
    state.cmpStep = 2;
    refreshCompareMapMarkers();
  }

  async function launchTwoColumnComparison(code1, code2) {
    try {
      const data = await apiGet({ action: 'compare', code1, code2 });
      closeCompareModal();
      state.lastCompareData = data;
      state.viewMode = 'compare';
      document.getElementById('dashboard-main-view').classList.add('hidden');
      const cmpView = document.getElementById('compare-main-view');
      cmpView.classList.remove('hidden');
      renderTwoColumnComparison(data.place1, data.place2, data.criteria_comparison || []);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (err) {
      showToast(err.message, true);
    }
  }

  function closeComparisonView() {
    state.viewMode = 'dashboard';
    document.getElementById('compare-main-view').classList.add('hidden');
    if (state.place) {
      document.getElementById('dashboard-main-view').classList.remove('hidden');
    }
  }

  function renderCompareColumnCard(p, otherPlace, criteriaRows, sideKey, otherKey) {
    let distHtml = `<button type="button" class="cmp-loc-link" data-cmp-open-loc="1">Định vị để xem khoảng cách</button>`;
    if (state.userLocation && p.lat != null && p.lng != null) {
      const km = haversineKm(state.userLocation.lat, state.userLocation.lng, p.lat, p.lng);
      const { distStr, etaStr } = formatDistanceAndEta(km);
      distHtml = `<strong style="color:#0F766E;">${esc(distStr)}</strong> <span>(${esc(etaStr)})</span>`;
    } else if (p.lat == null || p.lng == null) {
      distHtml = `<span>Chưa có tọa độ bản đồ</span>`;
    }

    const s = p.sentiments || {};
    const myRating = Number(p.avg_rating || 0);
    const otherRating = Number(otherPlace.avg_rating || 0);
    const isRatingWinner = myRating > otherRating;

    const bars = [
      { label: 'Khen', pct: Math.round(Number(s.pct_positive || 0)), color: SENTIMENT_META.Positive.color },
      { label: 'Chê', pct: Math.round(Number(s.pct_negative || 0)), color: SENTIMENT_META.Negative.color },
      { label: 'Trung lập', pct: Math.round(Number(s.pct_neutral || 0)), color: SENTIMENT_META.Neutral.color },
    ]
      .map(
        (b) => `
        <div>
          <div class="sent-bar-top" style="margin-bottom:4px;">
            <span class="sent-bar-name" style="font-size:12px;">${b.label}</span>
            <span class="sent-bar-stats" style="font-size:12px;color:#0F172A;font-weight:700;">${b.pct}%</span>
          </div>
          <div class="sent-track"><div class="sent-fill" style="width:${b.pct}%;background:${b.color}"></div></div>
        </div>`
      )
      .join('');

    const aspectRowsHtml = criteriaRows
      .filter((row) => row[sideKey].total > 0 || row[otherKey].total > 0)
      .map((row) => {
        const myScore = row[sideKey].aspect_score;
        const otScore = row[otherKey].aspect_score;
        const wins = myScore !== null && (otScore === null || Number(myScore) > Number(otScore));
        const scoreText = myScore !== null ? `${Number(myScore).toFixed(1)} / 5.0` : 'Chưa có dữ liệu';
        return `
          <div class="cmp-aspect-row">
            <span class="cmp-aspect-name">${esc(row.topic_name)}</span>
            <span class="cmp-aspect-val">
              <span>${esc(scoreText)}</span>
              ${wins ? `<span class="gold-win-pill">★ Vượt trội</span>` : ''}
            </span>
          </div>`;
      })
      .join('');

    const strengths = p.highlights?.strengths || p.highlights?.bullets || [];
    const weaknesses = p.highlights?.weaknesses || [];

    const strengthsHtml =
      strengths.length > 0
        ? `<ul class="narrative-bullet-list">${strengths
            .map((t) => `<li class="narrative-bullet-item"><span class="narrative-dot"></span><span>${esc(t)}</span></li>`)
            .join('')}</ul>`
        : `<p class="distance-sub" style="margin:0;">Chưa đủ nhận xét văn bản để tổng hợp điểm mạnh.</p>`;

    const weaknessesHtml =
      weaknesses.length > 0
        ? `<ul class="narrative-bullet-list">${weaknesses
            .map((t) => `<li class="narrative-bullet-item"><span class="narrative-dot is-weak"></span><span>${esc(t)}</span></li>`)
            .join('')}</ul>`
        : `<p class="distance-sub" style="margin:0;">Chưa ghi nhận phản hồi tiêu cực nổi bật.</p>`;

    return `
      <div class="compare-col">
        <div>
          <h2 class="cmp-place-name">${esc(p.name)}</h2>
          <div class="cmp-place-meta">
            <span>${esc(p.address || '')}</span>
            ${p.address ? '<span>·</span>' : ''}
            ${distHtml}
          </div>
        </div>

        <div class="cmp-summary-box">
          <div class="cmp-donut-host">
            ${renderDonutSvgMarkup(s, '', false, 'pct_pos')}
          </div>

          <div class="cmp-star-center">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="#F59E0B" aria-hidden="true">
              <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path>
            </svg>
            <div class="cmp-star-big">${myRating.toFixed(1)}<small>/5</small></div>
            <div class="cmp-star-count">${p.total_reviews} đánh giá</div>
            ${isRatingWinner ? `<span class="gold-win-pill">★ Vượt trội</span>` : ''}
          </div>

          <div class="cmp-bars-stack">
            ${bars}
          </div>
        </div>

        <div class="cmp-sub-card">
          <h3 class="cmp-sub-heading">Chỉ số từng khía cạnh</h3>
          <div class="cmp-aspect-rows">
            ${aspectRowsHtml || '<span class="distance-sub">Chưa đủ dữ liệu phân loại theo khía cạnh.</span>'}
          </div>
        </div>

        <div class="cmp-sub-card">
          <h3 class="cmp-sub-heading">Điểm mạnh</h3>
          ${strengthsHtml}
          <h3 class="cmp-sub-heading is-weak">Điểm yếu</h3>
          ${weaknessesHtml}
        </div>
      </div>`;
  }

  function renderTwoColumnComparison(p1, p2, criteriaRows) {
    const host = document.getElementById('compare-main-view');

    // Không hiển thị dòng tiêu đề phụ hay khối đánh giá tiêu biểu trong chế độ so sánh
    host.innerHTML = `
      <div class="compare-wrapper">
        <div class="compare-top-actions">
          <button type="button" class="minimal-btn" id="btn-back-to-dashboard">← Quay lại Dashboard</button>
          <button type="button" class="minimal-btn compare-repick-btn" id="btn-repick-compare">Đổi cặp so sánh</button>
        </div>

        <div class="card compare-sheet">
          ${renderCompareColumnCard(p1, p2, criteriaRows, 'place1', 'place2')}
          ${renderCompareColumnCard(p2, p1, criteriaRows, 'place2', 'place1')}
        </div>
      </div>`;

    document.getElementById('btn-back-to-dashboard').addEventListener('click', closeComparisonView);
    document.getElementById('btn-repick-compare').addEventListener('click', openCompareModal);
    host.querySelectorAll('[data-cmp-open-loc]').forEach((btn) => {
      btn.addEventListener('click', () => openLocationModal('user'));
    });
  }

  function initCompareModalEvents() {
    document.getElementById('btn-close-compare-modal').addEventListener('click', closeCompareModal);
    const topicBtn = document.getElementById('btn-compare-topic-filter');
    const topicMenu = document.getElementById('menu-compare-topic-filter');

    topicBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      topicMenu.classList.toggle('hidden');
    });

    document.addEventListener('click', (e) => {
      if (!topicMenu.contains(e.target) && !topicBtn.contains(e.target)) {
        topicMenu.classList.add('hidden');
      }
    });

    let tmr = null;
    document.getElementById('compare-search-input').addEventListener('input', () => {
      clearTimeout(tmr);
      tmr = setTimeout(refreshCompareMapMarkers, 240);
    });
  }

  // =========================================================================
  // MINI CHATBOT BOTTOM-LEFT ("Trợ lí")
  // =========================================================================
  function formatSimpleMarkdown(text) {
    let h = esc(text);
    h = h.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    h = h.replace(/\n/g, '<br/>');
    return h;
  }

  function appendMiniChatMsg(role, text) {
    const box = document.getElementById('mini-chat-messages');
    const div = document.createElement('div');
    div.className = role === 'user' ? 'mini-msg-user' : 'mini-msg-bot';
    div.innerHTML = role === 'user' ? esc(text) : formatSimpleMarkdown(text);
    box.appendChild(div);
    box.scrollTop = box.scrollHeight;
    return div;
  }

  function initMiniChatbot() {
    const panel = document.getElementById('mini-chat-panel');
    const launcher = document.getElementById('btn-mini-chat-toggle');
    const closeBtn = document.getElementById('btn-mini-chat-close');
    const form = document.getElementById('mini-chat-form');
    const input = document.getElementById('mini-chat-input');

    const toggleChat = (force) => {
      state.chatOpen = typeof force === 'boolean' ? force : !state.chatOpen;
      panel.classList.toggle('hidden', !state.chatOpen);
      if (state.chatOpen) {
        const box = document.getElementById('mini-chat-messages');
        if (box.children.length === 0) {
          appendMiniChatMsg('bot', 'Xin chào! Bạn cần hỏi thông tin gì về đánh giá của địa điểm này?');
        }
        setTimeout(() => input.focus(), 50);
      }
    };

    launcher.addEventListener('click', () => toggleChat());
    closeBtn.addEventListener('click', () => toggleChat(false));

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const msg = input.value.trim();
      if (!msg || state.chatBusy) return;

      state.chatBusy = true;
      input.value = '';
      appendMiniChatMsg('user', msg);
      const waitingEl = appendMiniChatMsg('bot', 'Đang trả lời...');

      try {
        const data = await apiPost('admin_chat', {
          message: msg,
          product_code: state.selectedCode || '',
          history: state.chatHistory.slice(-6),
        });
        waitingEl.innerHTML = formatSimpleMarkdown(data.reply || 'Chưa có câu trả lời phù hợp.');
        state.chatHistory.push({ role: 'user', content: msg });
        state.chatHistory.push({ role: 'assistant', content: String(data.reply || '') });
      } catch (err) {
        waitingEl.textContent = 'Tạm thời không thể kết nối trợ lí.';
      } finally {
        state.chatBusy = false;
        const box = document.getElementById('mini-chat-messages');
        box.scrollTop = box.scrollHeight;
      }
    });
  }

  // =========================================================================
  // QUẢN TRỊ & DUYỆT NHÃN (ADMIN ONLY)
  // =========================================================================
  function openAdminModerationView() {
    if (!state.currentUser || state.currentUser.role !== 'admin') {
      showToast('Chỉ quản trị viên mới được phép truy cập mục này.', true);
      return;
    }
    if (state.focusSentiment) exitSpotlightFocus();
    state.viewMode = 'admin';
    document.getElementById('dashboard-main-view').classList.add('hidden');
    document.getElementById('compare-main-view').classList.add('hidden');
    document.getElementById('admin-moderation-view').classList.remove('hidden');

    document.querySelectorAll('.sidebar-nav-link').forEach((btn) => {
      btn.classList.toggle('is-active', btn.getAttribute('data-nav-target') === 'admin_moderation');
    });

    const sel = document.getElementById('admin-mod-place-select');
    if (sel) {
      sel.innerHTML = state.places
        .map((p) => `<option value="${esc(p.product_code)}">${esc(p.name)} (${p.total_reviews})</option>`)
        .join('');
      state.adminMod.productCode = state.adminMod.productCode || state.selectedCode || (state.places[0]?.product_code || '');
      sel.value = state.adminMod.productCode;
    }

    state.adminMod.page = 1;
    loadAdminModerationData();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function closeAdminModerationView() {
    state.viewMode = 'dashboard';
    document.getElementById('admin-moderation-view').classList.add('hidden');
    if (state.place) {
      document.getElementById('dashboard-main-view').classList.remove('hidden');
      setTimeout(() => {
        if (state.explorerMap) state.explorerMap.invalidateSize();
      }, 80);
    }
    document.querySelectorAll('.sidebar-nav-link').forEach((btn) => {
      btn.classList.toggle('is-active', btn.getAttribute('data-nav-target') === 'home');
    });
  }

  async function loadAdminModerationData() {
    const code = state.adminMod.productCode;
    if (!code) return;
    const listEl = document.getElementById('admin-mod-list');
    listEl.innerHTML = `<div style="padding:24px;text-align:center;color:#64748B;font-size:13px;">Đang tải danh sách đánh giá cần rà soát...</div>`;

    try {
      const data = await apiGet({
        action: 'admin_moderation_reviews',
        product_code: code,
        filter: state.adminMod.filter,
        page: state.adminMod.page,
        limit: 20,
      });

      const c = data.counts || {};
      const fltRow = document.getElementById('admin-mod-filter-row');
      const fltOpts = [
        { k: 'all', lbl: `Tất cả (${c.all || 0})` },
        { k: 'mismatch', lbl: `Lệch pha sao & chữ (${c.mismatch || 0})` },
        { k: 'unverified', lbl: `Chưa duyệt (${c.unverified || 0})` },
        { k: 'verified', lbl: `Đã duyệt (${c.verified || 0})` },
      ];
      fltRow.innerHTML = fltOpts
        .map(
          (f) =>
            `<button type="button" class="filter-chip${state.adminMod.filter === f.k ? ' is-active' : ''}" data-mod-filter="${f.k}">${esc(f.lbl)}</button>`
        )
        .join('');
      fltRow.querySelectorAll('[data-mod-filter]').forEach((b) => {
        b.addEventListener('click', () => {
          state.adminMod.filter = b.getAttribute('data-mod-filter') || 'all';
          state.adminMod.page = 1;
          loadAdminModerationData();
        });
      });

      const topics = data.available_topics || [];
      const items = data.items || [];
      if (items.length === 0) {
        listEl.innerHTML = `<div style="padding:32px;text-align:center;color:#64748B;border:1px dashed #CBD5E1;border-radius:12px;">Không có bình luận nào thuộc bộ lọc này.</div>`;
      } else {
        listEl.innerHTML = items
          .map((r) => {
            const firstLbl = (r.labels && r.labels[0]) || null;
            const curTopicId = firstLbl ? Number(firstLbl.topic_id) : (topics[0]?.id || 0);
            const curSent = firstLbl ? firstLbl.sentiment : (r.sentiment || 'Neutral');
            const curLabelId = firstLbl ? Number(firstLbl.id) : 0;

            const topicOptions = topics
              .map((t) => `<option value="${t.id}"${Number(t.id) === curTopicId ? ' selected' : ''}>${esc(t.name)}</option>`)
              .join('');

            return `
              <article class="admin-mod-card${r.is_mismatch ? ' is-mismatch' : ''}" data-mod-review-id="${r.id}" data-mod-label-id="${curLabelId}">
                <div class="review-card-head">
                  <div class="review-author-group">
                    <span class="review-author">${esc(r.author_name)}</span>
                    <span class="star-tag">${r.rating} sao</span>
                    <div class="admin-mod-badges">
                      ${r.is_mismatch ? '<span class="badge-mismatch">Lệch pha sao &amp; chữ</span>' : ''}
                      ${r.has_verified ? '<span class="badge-verified">Đã duyệt</span>' : ''}
                    </div>
                  </div>
                  <span class="review-date">${esc(r.created_at)}</span>
                </div>
                <div class="review-text">${r.highlighted_html}</div>
                <div class="admin-mod-editor">
                  <select class="sort-select mod-topic-select" aria-label="Chủ đề">${topicOptions}</select>
                  <select class="sort-select mod-sent-select" aria-label="Cảm xúc">
                    <option value="Positive"${curSent === 'Positive' ? ' selected' : ''}>Khen (Tích cực)</option>
                    <option value="Neutral"${curSent === 'Neutral' ? ' selected' : ''}>Trung lập</option>
                    <option value="Negative"${curSent === 'Negative' ? ' selected' : ''}>Chê (Tiêu cực)</option>
                  </select>
                  <button type="button" class="primary-teal-btn mod-save-btn" style="height:36px;">Lưu nhãn</button>
                </div>
              </article>`;
          })
          .join('');

        listEl.querySelectorAll('.mod-save-btn').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const card = btn.closest('.admin-mod-card');
            const revId = Number(card.getAttribute('data-mod-review-id'));
            const lblId = Number(card.getAttribute('data-mod-label-id') || 0);
            const topicId = Number(card.querySelector('.mod-topic-select').value);
            const sentiment = card.querySelector('.mod-sent-select').value;
            btn.disabled = true;
            btn.textContent = 'Đang lưu...';
            try {
              const saved = await apiPost('admin_save_label', {
                review_id: revId,
                label_id: lblId > 0 ? lblId : null,
                topic_id: topicId,
                sentiment,
              });
              showToast('Đã lưu nhãn duyệt và đồng bộ cache hiển thị!');
              if (saved.place && state.place && saved.product_code === state.place.product_code) {
                state.place = saved.place;
                renderHeroDonutSection();
                renderOverviewTrio();
              }
              await loadAdminModerationData();
            } catch (err) {
              showToast(err.message, true);
              btn.disabled = false;
              btn.textContent = 'Lưu nhãn';
            }
          });
        });
      }

      const pg = data.pagination || { page: 1, total_pages: 1, total_items: 0 };
      document.getElementById('admin-mod-pg-info').textContent = `Trang ${pg.page} / ${pg.total_pages} · Tổng ${pg.total_items} bình luận`;
      const pgBtns = document.getElementById('admin-mod-pg-btns');
      pgBtns.innerHTML = `
        <button type="button" class="page-btn" id="btn-mod-prev" ${pg.page <= 1 ? 'disabled' : ''}>Trang trước</button>
        <button type="button" class="page-btn" id="btn-mod-next" ${pg.page >= pg.total_pages ? 'disabled' : ''}>Trang sau</button>`;
      document.getElementById('btn-mod-prev').addEventListener('click', () => {
        if (state.adminMod.page > 1) {
          state.adminMod.page--;
          loadAdminModerationData();
        }
      });
      document.getElementById('btn-mod-next').addEventListener('click', () => {
        if (state.adminMod.page < pg.total_pages) {
          state.adminMod.page++;
          loadAdminModerationData();
        }
      });
    } catch (err) {
      listEl.innerHTML = `<div style="padding:20px;color:#E11D48;">${esc(err.message)}</div>`;
    }
  }

  function initAdminModerationEvents() {
    const sel = document.getElementById('admin-mod-place-select');
    const backBtn = document.getElementById('btn-admin-back-home');
    if (sel) {
      sel.addEventListener('change', () => {
        state.adminMod.productCode = sel.value;
        state.adminMod.page = 1;
        loadAdminModerationData();
      });
    }
    if (backBtn) {
      backBtn.addEventListener('click', () => {
        closeAdminModerationView();
        if (state.selectedCode) {
          loadPlaceDashboard(state.selectedCode, false);
        }
      });
    }
  }

  // =========================================================================
  // BOOTSTRAP INITIALIZATION
  // =========================================================================
  document.addEventListener('DOMContentLoaded', () => {
    initSidebar();
    renderAccountSidebar();
    initHeaderMenus();
    initExplorerMap();
    initAdminModerationEvents();
    updateLocationHeaderButton();
    initSpotlightControls();
    initReviewsSectionControls();
    initLocationModalEvents();
    initCompareModalEvents();
    initMiniChatbot();

    // Auth Modal events
    document.getElementById('btn-close-auth-modal').addEventListener('click', closeAuthModal);
    document.getElementById('tab-auth-login').addEventListener('click', () => switchAuthTab('login'));
    document.getElementById('tab-auth-register').addEventListener('click', () => switchAuthTab('register'));
    document.getElementById('auth-form').addEventListener('submit', handleAuthSubmit);

    // Load initial place dashboard via fetch API
    loadPlaceDashboard(state.selectedCode, Boolean(state.selectedCode));
  });
})();
