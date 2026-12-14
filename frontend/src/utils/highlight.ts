import { AspectPair, SentimentType } from '../types';

export interface TextSegment {
  text: string;
  highlighted: boolean;
  sentiment?: SentimentType;
  topics?: string[];
}

/**
 * Tách câu nhận xét thành các đoạn thường và đoạn bằng chứng (<mark>)
 * theo tọa độ Unicode code point [start, end) trả về từ Python FastAPI,
 * kèm dự phòng tìm chuỗi con không phân biệt hoa thường.
 */
export function buildHighlightSegments(content: string, pairs: AspectPair[]): TextSegment[] {
  if (!content || !pairs || pairs.length === 0) {
    return [{ text: content, highlighted: false }];
  }

  const codePoints = Array.from(content);
  const totalLen = codePoints.length;
  const lowerFull = content.toLowerCase();

  interface RawSpan {
    start: number;
    end: number;
    sentiment: SentimentType;
    label: string;
  }

  const spans: RawSpan[] = [];

  for (const pair of pairs) {
    let s = pair.start;
    let e = pair.end;
    const validOffset =
      typeof s === 'number' &&
      typeof e === 'number' &&
      s >= 0 &&
      e > s &&
      e <= totalLen;

    if (!validOffset && pair.evidence && pair.evidence.trim().length > 0) {
      const needle = pair.evidence.trim();
      const utf16Idx = lowerFull.indexOf(needle.toLowerCase());
      if (utf16Idx !== -1) {
        const prefixCpLen = Array.from(content.slice(0, utf16Idx)).length;
        const needleCpLen = Array.from(needle).length;
        s = prefixCpLen;
        e = Math.min(totalLen, prefixCpLen + needleCpLen);
      } else {
        s = null;
        e = null;
      }
    }

    if (typeof s === 'number' && typeof e === 'number' && s >= 0 && e > s && e <= totalLen) {
      spans.push({
        start: s,
        end: e,
        sentiment: pair.sentiment,
        label: `${pair.topic} (${pair.sentiment})`,
      });
    }
  }

  if (spans.length === 0) {
    return [{ text: content, highlighted: false }];
  }

  spans.sort((a, b) => (a.start !== b.start ? a.start - b.start : b.end - a.end));

  // Hợp nhất các span giao nhau để không vỡ DOM
  const merged: Array<{
    start: number;
    end: number;
    sentiment: SentimentType;
    topics: string[];
  }> = [];

  for (const sp of spans) {
    const last = merged[merged.length - 1];
    if (last && sp.start < last.end) {
      last.end = Math.max(last.end, sp.end);
      if (!last.topics.includes(sp.label)) {
        last.topics.push(sp.label);
      }
      if (sp.sentiment === 'Negative') {
        last.sentiment = 'Negative';
      }
    } else {
      merged.push({
        start: sp.start,
        end: sp.end,
        sentiment: sp.sentiment,
        topics: [sp.label],
      });
    }
  }

  const segments: TextSegment[] = [];
  let cursor = 0;

  for (const m of merged) {
    if (cursor < m.start) {
      segments.push({
        text: codePoints.slice(cursor, m.start).join(''),
        highlighted: false,
      });
    }
    segments.push({
      text: codePoints.slice(m.start, m.end).join(''),
      highlighted: true,
      sentiment: m.sentiment,
      topics: m.topics,
    });
    cursor = m.end;
  }

  if (cursor < totalLen) {
    segments.push({
      text: codePoints.slice(cursor).join(''),
      highlighted: false,
    });
  }

  return segments;
}
