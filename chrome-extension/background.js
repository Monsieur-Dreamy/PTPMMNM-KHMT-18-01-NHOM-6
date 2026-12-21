/**
 * Feedia ABSA — Background Service Worker (Manifest V3)
 * - Chuyển tiếp payload JSON từ tab Google Maps (HTTPS) sang FastAPI cục bộ (HTTP 127.0.0.1:8000)
 *   để tránh lỗi Mixed Content / CORS / CSP.
 * - Mở tab Dashboard http://127.0.0.1:8080/admin.php?product_code=... khi phân tích xong.
 */

const FASTAPI_INGEST_URL = 'http://127.0.0.1:8000/v1/gmaps/ingest-and-analyze';

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (!msg || !msg.type) {
    return false;
  }

  if (msg.type === 'OPEN_DASHBOARD_TAB') {
    const targetUrl = typeof msg.url === 'string' && msg.url.startsWith('http://127.0.0.1:8080/')
      ? msg.url
      : 'http://127.0.0.1:8080/admin.php';
    chrome.tabs.create({ url: targetUrl }, () => {
      sendResponse({ ok: true });
    });
    return true;
  }

  if (msg.type === 'INGEST_AND_ANALYZE') {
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
          const detailMsg =
            (data && data.detail && (data.detail.message || JSON.stringify(data.detail))) ||
            `HTTP ${resp.status}`;
          sendResponse({
            ok: false,
            status: resp.status,
            error: detailMsg,
          });
          return;
        }
        sendResponse({ ok: true, data });
      } catch (err) {
        sendResponse({
          ok: false,
          status: 0,
          error:
            'Không kết nối được FastAPI (http://127.0.0.1:8000). Hãy chắc chắn dịch vụ Python đang chạy. Chi tiết: ' +
            String(err && err.message ? err.message : err),
        });
      }
    })();
    return true;
  }

  return false;
});
