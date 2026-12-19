/**
 * Feedia ABSA — Background Service Worker (Manifest V3)
 * Chuyển tiếp dữ liệu đánh giá từ tab Google Maps (đã đăng nhập) sang FastAPI cục bộ (:8000)
 * để tránh bị chặn bởi CSP/CORS của trang Google Maps.
 */

const FASTAPI_INGEST_URL = 'http://127.0.0.1:8000/v1/gmaps/ingest-place';

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (!msg || msg.type !== 'INGEST_GMAPS_PLACE') {
    return false;
  }

  (async () => {
    try {
      const resp = await fetch(FASTAPI_INGEST_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json; charset=utf-8',
          Accept: 'application/json',
        },
        body: JSON.stringify(msg.payload || {}),
      });
      const data = await resp.json().catch(() => null);
      if (!resp.ok || !data) {
        sendResponse({
          ok: false,
          status: resp.status,
          error: (data && data.detail && (data.detail.message || data.detail)) || `HTTP ${resp.status}`,
        });
        return;
      }
      sendResponse({ ok: true, data });
    } catch (err) {
      sendResponse({
        ok: false,
        status: 0,
        error: String(err && err.message ? err.message : err),
      });
    }
  })();

  return true;
});
