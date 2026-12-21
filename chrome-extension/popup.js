/**
 * Feedia ABSA — Popup Script (Manifest V3)
 */

(() => {
  'use strict';

  const DASHBOARD_BASE = 'http://127.0.0.1:8080/admin.php';
  const STORAGE_KEY_HIDE = 'hideExtraButtons';

  const elPlaceName = document.getElementById('place-name');
  const elPlaceHint = document.getElementById('place-hint');
  const btnAnalyze = document.getElementById('btn-analyze');
  const btnDashboard = document.getElementById('btn-dashboard');
  const toggleHide = document.getElementById('toggle-hide-extra');

  let activeTabId = null;

  chrome.storage.local.get({ [STORAGE_KEY_HIDE]: false }, (res) => {
    toggleHide.checked = Boolean(res[STORAGE_KEY_HIDE]);
  });

  toggleHide.addEventListener('change', () => {
    chrome.storage.local.set({ [STORAGE_KEY_HIDE]: toggleHide.checked });
  });

  btnDashboard.addEventListener('click', () => {
    chrome.tabs.create({ url: DASHBOARD_BASE });
  });

  btnAnalyze.addEventListener('click', () => {
    if (activeTabId === null) return;
    chrome.tabs.sendMessage(activeTabId, { type: 'OPEN_POPOVER' }, (resp) => {
      if (!chrome.runtime.lastError && resp && resp.ok) {
        window.close();
      } else {
        elPlaceHint.textContent = 'Hãy tải lại trang Google Maps (F5) rồi bấm lại.';
      }
    });
  });

  chrome.tabs.query({ active: true, currentWindow: true }, (tabs) => {
    const tab = tabs && tabs[0];
    if (!tab || !tab.url) {
      elPlaceName.textContent = 'Không đọc được tab hiện tại';
      return;
    }
    activeTabId = tab.id ?? null;

    const isGoogleMaps =
      tab.url.startsWith('https://www.google.com/maps/') ||
      tab.url.startsWith('https://www.google.com.vn/maps/');
    const isPlace = isGoogleMaps && tab.url.includes('/maps/place/');

    if (!isPlace) {
      elPlaceName.textContent = 'Chưa chọn địa điểm trên Google Maps';
      elPlaceHint.textContent =
        'Hãy mở bất kỳ địa điểm nào trên Google Maps (nhà hàng, khách sạn, cửa hàng, bệnh viện... có /maps/place/).';
      btnAnalyze.disabled = true;
      return;
    }

    btnAnalyze.disabled = false;
    chrome.tabs.sendMessage(tab.id, { type: 'GET_PLACE_INFO' }, (resp) => {
      if (chrome.runtime.lastError || !resp) {
        const cleanTitle = (tab.title || '').replace(/\s*-\s*Google Maps.*$/i, '').trim();
        elPlaceName.textContent = cleanTitle || 'Địa điểm Google Maps';
        elPlaceHint.textContent = 'Bấm nút phía dưới để mở Popover chọn phạm vi mẫu & phân tích AI.';
        return;
      }
      elPlaceName.textContent =
        resp.placeName || (tab.title || '').replace(/\s*-\s*Google Maps.*$/i, '').trim() || 'Địa điểm Google Maps';
      elPlaceHint.textContent = resp.category
        ? `Danh mục Maps: ${resp.category} · Tự động định tuyến bộ chủ đề phù hợp.`
        : 'Sẵn sàng mở Popover cấu hình và phân tích bằng Dual-Model AI.';
    });
  });
})();
