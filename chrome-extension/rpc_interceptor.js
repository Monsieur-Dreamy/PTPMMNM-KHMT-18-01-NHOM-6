/**
 * Feedia MV3 — MAIN World Network Interceptor
 * Bắt động URL mẫu `/maps/rpc/listugcposts` từ fetch() và XMLHttpRequest của Google Maps
 * rồi gửi sang Content Script qua window.postMessage (không cần cuộn DOM).
 */
(() => {
  'use strict';

  const RPC_MARKER = '/maps/rpc/listugcposts';

  function notifyCaptured(url) {
    if (typeof url !== 'string' || !url.includes(RPC_MARKER)) return;
    try {
      const fullUrl = url.startsWith('http') ? url : new URL(url, window.location.origin).href;
      window.postMessage({ source: 'feedia-rpc-hook', url: fullUrl }, '*');
    } catch (_e) {}
  }

  // 1. Hook window.fetch
  const origFetch = window.fetch;
  if (typeof origFetch === 'function') {
    window.fetch = function (...args) {
      try {
        const input = args[0];
        const url = typeof input === 'string' ? input : (input && input.url) || '';
        notifyCaptured(url);
      } catch (_e) {}
      return origFetch.apply(this, args);
    };
  }

  // 2. Hook XMLHttpRequest.prototype.open
  const origOpen = XMLHttpRequest.prototype.open;
  if (typeof origOpen === 'function') {
    XMLHttpRequest.prototype.open = function (method, url, ...rest) {
      try {
        notifyCaptured(typeof url === 'string' ? url : String(url || ''));
      } catch (_e) {}
      return origOpen.call(this, method, url, ...rest);
    };
  }
})();
