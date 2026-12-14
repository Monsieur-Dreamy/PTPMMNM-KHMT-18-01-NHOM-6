import { AiSettings, AspectPair, SentimentType, TopicDefinition } from '../types';

export class AiServiceError extends Error {
  public readonly code: string;
  public readonly status?: number;

  constructor(message: string, code = 'AI_UNREACHABLE', status?: number) {
    super(message);
    this.name = 'AiServiceError';
    this.code = code;
    this.status = status;
  }
}

export interface AnalyzeOutput {
  status: 'analyzed' | 'unclassified';
  provider: string;
  model: string;
  elapsedMs: number;
  overallSentiment: SentimentType;
  pairs: AspectPair[];
  keywords: string[];
}

export interface HealthCheckOutput {
  online: boolean;
  ready: boolean;
  provider: string;
  model: string;
  message: string;
}

interface FastApiLabel {
  topic: string;
  sentiment: SentimentType;
  evidence: string;
  start: number | null;
  end: number | null;
  evidence_found: boolean;
}

interface FastApiAnalyzeResponse {
  provider: string;
  model: string;
  prompt_version: string;
  elapsed_ms: number;
  results: Array<{
    id: number;
    status: 'ok' | 'unclassified' | 'error';
    labels: FastApiLabel[];
    error: string | null;
  }>;
}

/**
 * Chuẩn hóa URL cấu hình sang đường dẫn Vite Proxy (/api/ai/...) khi trỏ tới 127.0.0.1:8000
 * để tránh hoàn toàn lỗi CORS trên trình duyệt mà không cần sửa backend Python.
 */
export function resolveProxiedAiUrl(rawUrl: string): string {
  const trimmed = rawUrl.trim();
  if (trimmed.startsWith('/')) {
    return trimmed;
  }
  try {
    const parsed = new URL(trimmed);
    if (
      (parsed.hostname === '127.0.0.1' || parsed.hostname === 'localhost') &&
      parsed.port === '8000'
    ) {
      return `/api/ai${parsed.pathname}${parsed.search}`;
    }
  } catch {
    // Giữ nguyên nếu không phải URL tuyệt đối
  }
  return trimmed;
}

function deriveOverallSentiment(pairs: AspectPair[], fallbackRating: number): SentimentType {
  if (pairs.length === 0) {
    if (fallbackRating >= 4) return 'Positive';
    if (fallbackRating <= 2) return 'Negative';
    return 'Neutral';
  }
  const pos = pairs.filter((p) => p.sentiment === 'Positive').length;
  const neg = pairs.filter((p) => p.sentiment === 'Negative').length;
  if (neg > pos) return 'Negative';
  if (pos > neg) return 'Positive';
  // Khi số khía cạnh khen == chê: ưu tiên cảnh báo Negative nếu sao thấp (<=3), ngược lại Neutral ở cấp tổng câu
  // (các cặp nhãn con trong `pairs` vẫn giữ nguyên Positive và Negative độc lập!)
  return fallbackRating <= 3 && neg > 0 ? 'Negative' : 'Neutral';
}

function extractKeywordsFromPairs(pairs: AspectPair[], content: string): string[] {
  const collected: string[] = [];
  for (const p of pairs) {
    const clean = p.evidence.trim();
    if (clean.length >= 3 && clean.length <= 38) {
      collected.push(clean.toLowerCase());
    } else if (clean.length > 38) {
      collected.push(p.topic.toLowerCase());
    }
  }
  if (collected.length === 0) {
    const words = content
      .toLowerCase()
      .replace(/[^\p{L}\p{N}\s]/gu, ' ')
      .split(/\s+/)
      .filter((w) => w.length >= 4);
    collected.push(...words.slice(0, 3));
  }
  return Array.from(new Set(collected)).slice(0, 6);
}

/**
 * Bộ phân tích dự phòng song ngữ (VI + EN) CHỈ chạy khi:
 * 1) Người dùng bật công tắc `fallbackEnabled` trong Settings và tiến trình Python tạm tắt; hoặc
 * 2) Tiến trình Python chạy `PROVIDER=mock` (chỉ có từ điển tiếng Việt) nhưng khách viết câu tiếng Anh.
 */
function runBilingualFallbackAnalysis(
  text: string,
  topics: TopicDefinition[],
  rating: number
): AspectPair[] {
  const clauses = text
    .split(/\s*(?:[,.;!?]+|\bnhưng mà\b|\bnhưng\b|\btuy nhiên\b|\bmà\b|\bbut\b|\bhowever\b|\balthough\b|\bthough\b)\s*/i)
    .map((c) => c.trim())
    .filter(Boolean);

  const negWords = [
    'chậm', 'yếu', 'kém', 'tệ', 'lag', 'giật', 'nóng', 'hỏng', 'lỗi', 'đắt', 'rít', 'móp',
    'trôi', 'ồn', 'chật', 'rò', 'trầy', 'xước', 'nhăn', 'sơ sài', 'không tốt', 'không ổn',
    'slow', 'weak', 'bad', 'poor', 'hot', 'expensive', 'broken', 'damaged', 'noisy', 'tight', 'late',
  ];
  const posWords = [
    'nhanh', 'tốt', 'đẹp', 'ngon', 'mượt', 'êm', 'trâu', 'rẻ', 'xịn', 'tuyệt', 'bền', 'chuẩn',
    'sắc nét', 'thoáng', 'sang', 'mịn', 'thơm', 'chắc chắn', 'xuất sắc', 'đáng tiền',
    'fast', 'great', 'good', 'smooth', 'sharp', 'amazing', 'comfortable', 'excellent', 'durable', 'clean',
  ];
  const neuWords = ['bình thường', 'tạm ổn', 'tạm được', 'okay', 'average', 'decent'];

  const pairs: AspectPair[] = [];
  const lowerFull = text.toLowerCase();

  for (const clause of clauses) {
    const lc = clause.toLowerCase();
    let sentiment: SentimentType | null = null;

    if (neuWords.some((w) => lc.includes(w))) {
      sentiment = 'Neutral';
    } else if (negWords.some((w) => lc.includes(w))) {
      sentiment = 'Negative';
    } else if (posWords.some((w) => lc.includes(w))) {
      sentiment = 'Positive';
    }

    if (!sentiment) continue;

    for (const topic of topics) {
      const keywords = [
        topic.name.toLowerCase(),
        ...topic.description
          .toLowerCase()
          .split(/[,;/]/)
          .map((s) => s.trim())
          .filter(Boolean),
      ];

      if (keywords.some((kw) => kw.length >= 2 && lc.includes(kw))) {
        const alreadySame = pairs.some(
          (p) => p.topic === topic.name && p.sentiment === sentiment
        );
        if (!alreadySame) {
          const idx = lowerFull.indexOf(lc);
          const start = idx >= 0 ? Array.from(text.slice(0, idx)).length : null;
          const end = start !== null ? start + Array.from(clause).length : null;
          pairs.push({
            topic: topic.name,
            sentiment,
            evidence: clause,
            start,
            end,
            evidenceFound: start !== null,
          });
        }
      }
    }
  }

  // Nếu vẫn chưa khớp từ khóa cụ thể mà câu có ý khen/chê rõ theo sao, gán vào chủ đề đầu tiên khi fallback
  if (pairs.length === 0 && topics.length > 0 && clauses.length > 0) {
    const defaultSent: SentimentType =
      rating >= 4 ? 'Positive' : rating <= 2 ? 'Negative' : 'Neutral';
    const ev = clauses[0];
    const idx = lowerFull.indexOf(ev.toLowerCase());
    const start = idx >= 0 ? Array.from(text.slice(0, idx)).length : null;
    const end = start !== null ? start + Array.from(ev).length : null;
    pairs.push({
      topic: topics[0].name,
      sentiment: defaultSent,
      evidence: ev,
      start,
      end,
      evidenceFound: start !== null,
    });
  }

  return pairs;
}

/**
 * Kiểm tra trạng thái trực tiếp của tiến trình Python FastAPI (`GET /health`).
 */
export async function checkAiHealth(settings: AiSettings): Promise<HealthCheckOutput> {
  const url = resolveProxiedAiUrl(settings.healthEndpoint);
  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), 4500);

  try {
    const res = await fetch(url, {
      method: 'GET',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });

    if (!res.ok) {
      return {
        online: false,
        ready: false,
        provider: 'unknown',
        model: 'unknown',
        message: `HTTP ${res.status} từ dịch vụ AI`,
      };
    }

    const data = (await res.json()) as {
      status?: string;
      provider?: string;
      model?: string;
      ready?: boolean;
      error?: string | null;
    };

    const ready = Boolean(data.ready);
    const provider = data.provider ?? 'unknown';
    const model = data.model ?? 'unknown';

    return {
      online: true,
      ready,
      provider,
      model,
      message: ready
        ? `Sẵn sàng (${provider} · ${model})`
        : data.error || 'Mô hình AI đang nạp tài nguyên',
    };
  } catch {
    return {
      online: false,
      ready: false,
      provider: 'offline',
      model: 'none',
      message: 'Không kết nối được tiến trình Python AI (127.0.0.1:8000)',
    };
  } finally {
    window.clearTimeout(timer);
  }
}

/**
 * Gọi trực tiếp tiến trình AI sẵn có (`POST /v1/analyze`) theo đúng schema trong `python-service/schemas.py`.
 */
export async function analyzeReviewWithAi(params: {
  text: string;
  domain: string;
  topics: TopicDefinition[];
  rating: number;
  settings: AiSettings;
}): Promise<AnalyzeOutput> {
  const { text, domain, topics, rating, settings } = params;
  const endpoint = resolveProxiedAiUrl(settings.analyzeEndpoint);
  const started = performance.now();

  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), 25_000);

  try {
    const response = await fetch(endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Request-Id': `fe-${Date.now().toString(36)}`,
      },
      body: JSON.stringify({
        domain,
        topics: topics.slice(0, 30).map((t) => ({
          name: t.name,
          description: t.description,
        })),
        reviews: [{ id: 1, text }],
      }),
      signal: controller.signal,
    });

    if (!response.ok) {
      let detailMsg = `HTTP ${response.status}`;
      try {
        const errJson = (await response.json()) as {
          detail?: { message?: string } | string;
        };
        if (typeof errJson.detail === 'string') {
          detailMsg = errJson.detail;
        } else if (errJson.detail?.message) {
          detailMsg = errJson.detail.message;
        }
      } catch {
        // ignore parse error
      }
      throw new AiServiceError(
        `Tiến trình AI trả lỗi (${response.status}): ${detailMsg}`,
        'AI_HTTP_ERROR',
        response.status
      );
    }

    const data = (await response.json()) as FastApiAnalyzeResponse;
    const item = data.results?.[0];

    if (!item || item.status === 'error') {
      throw new AiServiceError(
        item?.error || 'Tiến trình AI không phân tích được câu nhận xét này.',
        'AI_ITEM_ERROR'
      );
    }

    let pairs: AspectPair[] = (item.labels || []).map((lb) => ({
      topic: lb.topic,
      sentiment: lb.sentiment,
      evidence: lb.evidence,
      start: lb.start,
      end: lb.end,
      evidenceFound: lb.evidence_found,
    }));

    // Nếu backend đang chạy PROVIDER=mock (từ điển tiếng Việt) mà khách gửi câu tiếng Anh thì bổ trợ tách câu tiếng Anh
    if (pairs.length === 0 && data.provider === 'mock' && /[a-zA-Z]{4,}/.test(text)) {
      const enPairs = runBilingualFallbackAnalysis(text, topics, rating);
      if (enPairs.length > 0) {
        pairs = enPairs;
      }
    }

    const overallSentiment = deriveOverallSentiment(pairs, rating);
    const keywords = extractKeywordsFromPairs(pairs, text);

    return {
      status: pairs.length > 0 ? 'analyzed' : 'unclassified',
      provider: data.provider || 'python-ai',
      model: data.model || 'absa-v1',
      elapsedMs: data.elapsed_ms ?? Math.round(performance.now() - started),
      overallSentiment,
      pairs,
      keywords,
    };
  } catch (err) {
    if (settings.fallbackEnabled) {
      const fallbackPairs = runBilingualFallbackAnalysis(text, topics, rating);
      return {
        status: fallbackPairs.length > 0 ? 'analyzed' : 'unclassified',
        provider: 'fallback-demo',
        model: 'client-rule-v1',
        elapsedMs: Math.round(performance.now() - started),
        overallSentiment: deriveOverallSentiment(fallbackPairs, rating),
        pairs: fallbackPairs,
        keywords: extractKeywordsFromPairs(fallbackPairs, text),
      };
    }

    if (err instanceof AiServiceError) {
      throw err;
    }
    throw new AiServiceError(
      'Không kết nối được tiến trình AI Python (http://127.0.0.1:8000). Đánh giá đã được lưu an toàn — bạn có thể bấm Thử lại AI.',
      'AI_NETWORK_ERROR'
    );
  } finally {
    window.clearTimeout(timer);
  }
}
