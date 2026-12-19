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

  let activePlaceUrl = '';
  let activePlaceName = '';

  // Khởi tạo trạng thái công tắc ẩn nút thừa
  chrome.storage.local.get({ [STORAGE_KEY_HIDE]: false }, (res) => {
    toggleHide.checked = Boolean(res[STORAGE_KEY_HIDE]);
  });

  toggleHide.addEventListener('change', () => {
    chrome.storage.local.set({ [STORAGE_KEY_HIDE]: toggleHide.checked });
  });

  btnDashboard.addEventListener('click', () => {
    chrome.tabs.create({ url: DASHBOARD_BASE });
  });

  let activeTabId = null;

  btnAnalyze.addEventListener('click', () => {
    if (!activePlaceUrl) return;
    if (activeTabId !== null) {
      chrome.tabs.sendMessage(activeTabId, { type: 'RUN_DOM_ANALYZE' }, (resp) => {
        if (!chrome.runtime.lastError && resp && resp.ok) {
          window.close();
          return;
        }
        const params = new URLSearchParams();
        params.set('gmaps_url', activePlaceUrl);
        params.set('auto_analyze', '1');
        if (activePlaceName) params.set('place_name', activePlaceName);
        chrome.tabs.create({ url: `${DASHBOARD_BASE}?${params.toString()}` });
      });
      return;
    }
    const params = new URLSearchParams();
    params.set('gmaps_url', activePlaceUrl);
    params.set('auto_analyze', '1');
    if (activePlaceName) {
      params.set('place_name', activePlaceName);
    }
    chrome.tabs.create({ url: `${DASHBOARD_BASE}?${params.toString()}` });
  });

  // Kiểm tra tab hiện tại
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
      elPlaceName.textContent = 'Chưa chọn quán trên Google Maps';
      elPlaceHint.textContent =
        'Hãy mở một địa điểm quán ăn trên Google Maps (URL chứa /maps/place/) rồi bấm lại.';
      btnAnalyze.disabled = true;
      return;
    }

    activePlaceUrl = tab.url;
    btnAnalyze.disabled = false;

    // Hỏi content.js để lấy chính xác tên quán (h1)
    chrome.tabs.sendMessage(tab.id, { type: 'GET_PLACE_INFO' }, (resp) => {
      if (chrome.runtime.lastError || !resp) {
        const cleanTitle = (tab.title || '').replace(/\s*-\s*Google Maps.*$/i, '').trim();
        activePlaceName = cleanTitle || 'Quán ăn trên Google Maps';
        elPlaceName.textContent = activePlaceName;
        elPlaceHint.textContent = 'Sẵn sàng gửi sang PhoBERT AI để cào và phân tích 5 khía cạnh.';
        return;
      }
      activePlaceName = resp.placeName || (tab.title || '').replace(/\s*-\s*Google Maps.*$/i, '').trim() || 'Quán ăn trên Google Maps';
      activePlaceUrl = resp.url || tab.url;
      elPlaceName.textContent = activePlaceName;
      elPlaceHint.textContent = 'Sẵn sàng gửi sang PhoBERT AI để cào và phân tích 5 khía cạnh.';
    });
  });
})();
