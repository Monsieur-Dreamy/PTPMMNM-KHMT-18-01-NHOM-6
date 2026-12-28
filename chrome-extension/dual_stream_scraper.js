/**
 * Feedia MV3 — Dual-Stream Direct RPC Scraper (listugcposts)
 * - Chạy song song 2 luồng qua Promise.allSettled: "Mới nhất" (sortCode=2) + "Thấp điểm nhất" (sortCode=4, maxTextContribution=350)
 * - Atomic Deduplication (Set theo review_id) + Đếm kép (textCount >= 1500 hoặc rawCount >= 3500)
 * - Incremental Sync dừng sớm khi gặp review_id đã có trong DB
 * - Exponential Backoff + Equal Jitter + Shared Cooldown giữa 2 luồng khi gặp HTTP 429/5xx
 * - Pipeline Overlapping: gom chunk 150 review đẩy song song sang POST /api/reviews/chunk
 */
(() => {
  'use strict';

  const TARGET_TEXT_COUNT = 1500;
  const TARGET_RAW_COUNT = 3500;
  const LOWEST_STREAM_MAX_TEXT = 350;
  const STREAM_CHUNK_SIZE = 150;
  const STREAM_TIMEOUT_MS = 120000;
  const MAX_RETRIES = 5;

  let capturedTemplateUrl = '';

  window.addEventListener('message', (event) => {
    if (event.source !== window || !event.data) return;
    if (event.data.source === 'feedia-rpc-hook' && typeof event.data.url === 'string') {
      capturedTemplateUrl = event.data.url;
    }
  });

  function sleep(ms, signal) {
    return new Promise((resolve) => {
      if (signal && signal.aborted) {
        resolve();
        return;
      }
      const timer = setTimeout(resolve, Math.max(0, ms));
      if (signal) {
        signal.addEventListener(
          'abort',
          () => {
            clearTimeout(timer);
            resolve();
          },
          { once: true }
        );
      }
    });
  }

  function hasMeaningfulText(text) {
    if (!text || typeof text !== 'string') return false;
    const cleaned = text
      .replace(/^\s*\((?:Được Google dịch|Translated by Google)\)\s*/i, '')
      .replace(/\s*\((?:Bản gốc|Original)\)[\s\S]*$/i, '')
      .trim();
    const letters = cleaned.match(/[A-Za-z0-9\u00C0-\u1EF9]/g);
    return Boolean(letters && letters.length >= 2);
  }

  /**
   * Thay động sortCode (2 = Mới nhất, 4 = Thấp điểm nhất) và next_page_token trong URL mẫu listugcposts.
   */
  function buildRpcUrl(templateUrl, sortCode, nextPageToken) {
    try {
      const u = new URL(templateUrl);
      let pb = u.searchParams.get('pb') || '';
      if (!pb) return templateUrl;

      // Cập nhật sortCode (!2i2 -> !2i<sortCode> nằm trong khối !2m2 hoặc !2m1)
      if (/(!2m\d+!1i\d+(?:!2s[^!]*)?!2i)\d+/.test(pb)) {
        pb = pb.replace(/(!2m\d+!1i\d+(?:!2s[^!]*)?!2i)\d+/, `$1${sortCode}`);
      } else if (/(!2i)\d+(!4m)/.test(pb)) {
        pb = pb.replace(/(!2i)\d+(!4m)/, `$1${sortCode}$2`);
      }

      // Cập nhật hoặc chèn next_page_token (!2s<token>)
      if (nextPageToken) {
        if (/!2m2!1i(\d+)!2s[^!]*/.test(pb)) {
          pb = pb.replace(/!2m2!1i(\d+)!2s[^!]*/, `!2m2!1i$1!2s${nextPageToken}`);
        } else if (/!2m1!1i(\d+)/.test(pb)) {
          pb = pb.replace(/!2m1!1i(\d+)/, `!2m2!1i$1!2s${nextPageToken}`);
        }
      } else {
        // Trang đầu: bỏ token cũ nếu templateUrl bắt được ở trang 2+
        pb = pb.replace(/!2m2!1i(\d+)!2s[^!]*/, '!2m1!1i$1');
      }

      u.searchParams.set('pb', pb);
      return u.toString();
    } catch (_e) {
      return templateUrl;
    }
  }

  /**
   * Parse phản hồi JSONP `)]}'\n[...]` từ Google Maps listugcposts.
   */
  function parseListUgcPostsResponse(rawText) {
    const cleaned = String(rawText || '').replace(/^\)\]\}'\s*/, '');
    const data = JSON.parse(cleaned);

    const nextToken = typeof data?.[1] === 'string' ? data[1] : null;
    const rawList = Array.isArray(data?.[2]) ? data[2] : [];
    const reviews = [];

    for (const entry of rawList) {
      const node = Array.isArray(entry?.[0]) ? entry[0] : entry;
      if (!Array.isArray(node)) continue;

      const reviewId = typeof node[0] === 'string' ? node[0] : '';
      const authorName =
        (typeof node?.[1]?.[4]?.[5]?.[0] === 'string' && node[1][4][5][0]) ||
        (typeof node?.[1]?.[4]?.[0]?.[4] === 'string' && node[1][4][0][4]) ||
        'Khách Google Maps';
      const relativeTime =
        (typeof node?.[1]?.[6] === 'string' && node[1][6]) ||
        (typeof node?.[1]?.[2] === 'string' && node[1][2]) ||
        '';
      const ratingRaw = node?.[2]?.[0]?.[0];
      const rating =
        typeof ratingRaw === 'number' && ratingRaw >= 1 && ratingRaw <= 5
          ? Math.round(ratingRaw)
          : 5;

      // Nội dung bình luận (ưu tiên bản tiếng Việt đã dịch hoặc bản gốc)
      const textBlock = node?.[2]?.[15]?.[0]?.[0] || node?.[2]?.[15]?.[1]?.[0] || '';
      const content = typeof textBlock === 'string' ? textBlock.trim() : '';

      const likesRaw = node?.[4]?.[1];
      const likes = typeof likesRaw === 'number' && likesRaw > 0 ? likesRaw : 0;

      reviews.push({
        review_id: reviewId || `${authorName}|${rating}|${relativeTime}|${content.slice(0, 32)}`,
        author_name: authorName,
        rating,
        relative_time: relativeTime,
        content,
        likes,
        variant_label: 'Khách Google Maps',
      });
    }

    return { reviews, nextToken };
  }

  /**
   * Chạy Dual-Stream Concurrency (Promise.allSettled) + Shared Cooldown + Pipeline Overlapping.
   */
  async function runDualStream({
    templateUrl,
    placeId,
    placeInfo,
    starDistribution,
    knownReviewIds = [],
    abortController,
    onProgress,
    sendChunk,
  }) {
    const startTs = Date.now();
    const signal = abortController.signal;
    const seenIds = new Set();
    const knownSet = new Set(knownReviewIds || []);

    let textCount = 0;
    let rawCount = 0;
    let lowestTextAdded = 0;
    let totalUploaded = 0;
    let chunkIndex = 0;

    // Shared Cooldown giữa 2 luồng khi gặp HTTP 429/5xx
    let sharedCooldownUntil = 0;
    const chunkBuffer = [];
    const inFlightUploads = [];

    const flushBufferAsync = (force = false) => {
      if (chunkBuffer.length === 0) return;
      if (!force && chunkBuffer.length < STREAM_CHUNK_SIZE) return;
      const batch = chunkBuffer.splice(0, chunkBuffer.length);
      const idx = chunkIndex++;
      const p = sendChunk({
        place_id: placeId,
        place: placeInfo,
        star_distribution: starDistribution,
        chunk_index: idx,
        reviews: batch,
      })
        .then(() => {
          totalUploaded += batch.length;
        })
        .catch((err) => {
          console.warn('[Feedia] Chunk upload error:', err);
        });
      inFlightUploads.push(p);
    };

    const fetchWithBackoff = async (url) => {
      for (let attempt = 0; attempt <= MAX_RETRIES; attempt++) {
        if (signal.aborted || Date.now() - startTs > STREAM_TIMEOUT_MS) {
          throw new Error('ABORTED');
        }
        const now = Date.now();
        if (sharedCooldownUntil > now) {
          await sleep(sharedCooldownUntil - now, signal);
        }

        const resp = await fetch(url, { credentials: 'include', signal });
        if (resp.ok) {
          return await resp.text();
        }

        if (resp.status === 429 || resp.status >= 500) {
          // Exponential Backoff + Equal Jitter + Shared Cooldown giữa 2 luồng
          const base = Math.min(16000, 800 * Math.pow(2, attempt));
          const waitMs = Math.round(base / 2 + Math.random() * (base / 2));
          sharedCooldownUntil = Math.max(sharedCooldownUntil, Date.now() + waitMs);
          await sleep(waitMs, signal);
          continue;
        }
        throw new Error(`HTTP_${resp.status}`);
      }
      throw new Error('MAX_RETRIES_EXCEEDED');
    };

    const runSingleStream = async ({ name, sortCode, maxTextLimit, enableIncrementalStop }) => {
      let token = null;
      let consecutiveKnownHits = 0;

      while (!signal.aborted && Date.now() - startTs < STREAM_TIMEOUT_MS) {
        if (textCount >= TARGET_TEXT_COUNT || rawCount >= TARGET_RAW_COUNT) {
          abortController.abort();
          break;
        }
        if (maxTextLimit !== null && lowestTextAdded >= maxTextLimit) {
          break;
        }

        const rpcUrl = buildRpcUrl(templateUrl, sortCode, token);
        const rawText = await fetchWithBackoff(rpcUrl);
        const { reviews, nextToken } = parseListUgcPostsResponse(rawText);

        if (!reviews.length) break;

        for (const rv of reviews) {
          if (signal.aborted) break;

          // Incremental Sync: dừng sớm luồng "Mới nhất" khi gặp chuỗi review_id đã có trong DB
          if (enableIncrementalStop && knownSet.has(rv.review_id)) {
            consecutiveKnownHits++;
            if (consecutiveKnownHits >= 3) {
              return { stream: name, reason: 'incremental_sync_caught_up' };
            }
            continue;
          } else {
            consecutiveKnownHits = 0;
          }

          // Atomic Deduplication bằng Set theo review_id
          if (seenIds.has(rv.review_id)) continue;
          seenIds.add(rv.review_id);

          const isText = hasMeaningfulText(rv.content);
          if (maxTextLimit !== null && isText && lowestTextAdded >= maxTextLimit) {
            continue;
          }

          rawCount++;
          if (isText) {
            textCount++;
            if (maxTextLimit !== null) lowestTextAdded++;
          }

          chunkBuffer.push(rv);
          if (chunkBuffer.length >= STREAM_CHUNK_SIZE) {
            flushBufferAsync(false);
          }

          if (textCount >= TARGET_TEXT_COUNT || rawCount >= TARGET_RAW_COUNT) {
            abortController.abort();
            break;
          }
        }

        if (typeof onProgress === 'function') {
          onProgress({
            textCount,
            rawCount,
            totalUploaded,
            targetText: TARGET_TEXT_COUNT,
            lowestTextAdded,
          });
        }

        if (!nextToken) break;
        token = nextToken;
        // Nhịp nghỉ ngắn tự nhiên để tránh rate-limit
        await sleep(180 + Math.floor(Math.random() * 140), signal);
      }

      return { stream: name, reason: 'completed' };
    };

    // Chạy song song 2 luồng bằng Promise.allSettled
    const streamResults = await Promise.allSettled([
      runSingleStream({
        name: 'newest',
        sortCode: 2,
        maxTextLimit: null,
        enableIncrementalStop: knownSet.size > 0,
      }),
      runSingleStream({
        name: 'lowest',
        sortCode: 4,
        maxTextLimit: LOWEST_STREAM_MAX_TEXT,
        enableIncrementalStop: false,
      }),
    ]);

    // Đẩy nốt phần dư cuối cùng & chờ toàn bộ chunk in-flight hoàn tất
    flushBufferAsync(true);
    await Promise.allSettled(inFlightUploads);

    return {
      textCount,
      rawCount,
      totalUploaded,
      lowestTextAdded,
      streamResults,
    };
  }

  window.FeediaDualStreamScraper = {
    getCapturedTemplateUrl: () => capturedTemplateUrl,
    clearCapturedTemplateUrl: () => {
      capturedTemplateUrl = '';
    },
    buildRpcUrl,
    parseListUgcPostsResponse,
    runDualStream,
    TARGET_TEXT_COUNT,
    TARGET_RAW_COUNT,
    LOWEST_STREAM_MAX_TEXT,
    STREAM_CHUNK_SIZE,
  };
})();
