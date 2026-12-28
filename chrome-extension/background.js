/**
 * Feedia ABSA — Background Service Worker (Manifest V3)
 * Chuyển tiếp toàn bộ API Backend (Cache-First /status, Streaming /chunk, /finalize)
 * để tránh Mixed Content (HTTPS Google Maps -> HTTP 127.0.0.1:8000).
 */

const FASTAPI_BASE = 'http://127.0.0.1:8000';
const FASTAPI_INGEST_URL = `${FASTAPI_BASE}/v1/gmaps/ingest-and-analyze`;
const FASTAPI_INGEST_CHUNK_URL = `${FASTAPI_BASE}/v1/gmaps/ingest-chunk`;
const FASTAPI_STREAM_CHUNK_URL = `${FASTAPI_BASE}/api/reviews/chunk`;

async function requestFastApi(url, method, payload, sendResponse) {
  try {
    const opts = {
      method,
      headers: { Accept: 'application/json' },
    };
    if (payload !== undefined && method !== 'GET') {
      opts.headers['Content-Type'] = 'application/json; charset=utf-8';
      opts.body = JSON.stringify(payload || {});
    }
    const resp = await fetch(url, opts);
    const data = await resp.json().catch(() => null);
    if (!resp.ok || !data) {
      const detailMsg =
        (data && data.detail && (data.detail.message || JSON.stringify(data.detail))) ||
        `HTTP ${resp.status}`;
      sendResponse({ ok: false, status: resp.status, error: detailMsg });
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
}

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (!msg || !msg.type) {
    return false;
  }

  if (msg.type === 'OPEN_DASHBOARD_TAB') {
    const targetUrl =
      typeof msg.url === 'string' && msg.url.startsWith('http://127.0.0.1:8080/')
        ? msg.url
        : 'http://127.0.0.1:8080/admin.php';
    chrome.tabs.create({ url: targetUrl }, () => {
      sendResponse({ ok: true });
    });
    return true;
  }

  if (msg.type === 'CHECK_PLACE_STATUS') {
    const pid = encodeURIComponent(String(msg.placeId || ''));
    requestFastApi(`${FASTAPI_BASE}/api/places/${pid}/status`, 'GET', undefined, sendResponse);
    return true;
  }

  if (msg.type === 'POST_REVIEWS_CHUNK') {
    requestFastApi(FASTAPI_STREAM_CHUNK_URL, 'POST', msg.payload, sendResponse);
    return true;
  }

  if (msg.type === 'FINALIZE_PLACE') {
    const pid = encodeURIComponent(String(msg.placeId || ''));
    requestFastApi(`${FASTAPI_BASE}/api/places/${pid}/finalize`, 'POST', msg.payload || {}, sendResponse);
    return true;
  }

  if (msg.type === 'INGEST_CHUNK') {
    requestFastApi(FASTAPI_INGEST_CHUNK_URL, 'POST', msg.payload, sendResponse);
    return true;
  }

  if (msg.type === 'INGEST_AND_ANALYZE') {
    requestFastApi(FASTAPI_INGEST_URL, 'POST', msg.payload, sendResponse);
    return true;
  }

  return false;
});
