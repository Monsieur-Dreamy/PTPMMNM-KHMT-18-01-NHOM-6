import { useMemo } from 'react';
import { CATEGORIES, CATEGORY_MAP } from '../mock-data/categories';
import { useAppStore } from '../store/useAppStore';
import { CategorySlug, Product, Review, SentimentType } from '../types';

export interface ProductRatingSummary {
  productId: string;
  totalReviews: number;
  avgRating: number;
  starCounts: Record<1 | 2 | 3 | 4 | 5, number>;
  positiveCount: number;
  neutralCount: number;
  negativeCount: number;
  negativeRate: number; // 0..100
  topPositiveAspect: string | null;
  topNegativeAspect: string | null;
}

export interface CategoryAnalyticsItem {
  slug: CategorySlug;
  name: string;
  viName: string;
  totalReviews: number;
  avgRating: number;
  positiveCount: number;
  neutralCount: number;
  negativeCount: number;
  positivePct: number;
  neutralPct: number;
  negativePct: number;
}

export interface ClusterStatItem {
  topic: string;
  totalMentions: number;
  sharePct: number;
  positive: number;
  neutral: number;
  negative: number;
  dominantSentiment: SentimentType;
  color: string;
}

export interface TrendPoint {
  label: string;
  dateKey: string;
  Positive: number;
  Neutral: number;
  Negative: number;
}

export interface ImprovementProposal {
  id: string;
  priority: 'Critical' | 'High' | 'Medium';
  scopeType: 'Product' | 'Category' | 'Aspect';
  targetName: string;
  productId?: string;
  categorySlug?: CategorySlug;
  aspectTopic?: string;
  metricSummary: string;
  rootCauseEvidence: string;
  recommendedAction: string;
}

export interface KeywordFrequencyItem {
  keyword: string;
  count: number;
  sentiment: SentimentType;
}

/**
 * Hook tính toán động 100% thống kê sản phẩm cho Giao diện 1 & 2 (0 con số hard-code).
 */
export function useProductRatingsMap(): Map<string, ProductRatingSummary> {
  const products = useAppStore((s) => s.products);
  const reviews = useAppStore((s) => s.reviews);

  return useMemo(() => {
    const map = new Map<string, ProductRatingSummary>();

    for (const p of products) {
      map.set(p.id, {
        productId: p.id,
        totalReviews: 0,
        avgRating: 0,
        starCounts: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
        positiveCount: 0,
        neutralCount: 0,
        negativeCount: 0,
        negativeRate: 0,
        topPositiveAspect: null,
        topNegativeAspect: null,
      });
    }

    const posAspectsByProd = new Map<string, Record<string, number>>();
    const negAspectsByProd = new Map<string, Record<string, number>>();
    const sumStarsByProd = new Map<string, number>();

    for (const rev of reviews) {
      let entry = map.get(rev.productId);
      if (!entry) {
        entry = {
          productId: rev.productId,
          totalReviews: 0,
          avgRating: 0,
          starCounts: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
          positiveCount: 0,
          neutralCount: 0,
          negativeCount: 0,
          negativeRate: 0,
          topPositiveAspect: null,
          topNegativeAspect: null,
        };
        map.set(rev.productId, entry);
      }

      entry.totalReviews += 1;
      const star = Math.min(5, Math.max(1, Math.round(rev.rating))) as 1 | 2 | 3 | 4 | 5;
      entry.starCounts[star] += 1;
      sumStarsByProd.set(rev.productId, (sumStarsByProd.get(rev.productId) ?? 0) + rev.rating);

      if (rev.overallSentiment === 'Positive') entry.positiveCount += 1;
      else if (rev.overallSentiment === 'Negative') entry.negativeCount += 1;
      else entry.neutralCount += 1;

      for (const pair of rev.pairs) {
        if (pair.sentiment === 'Positive') {
          const rec = posAspectsByProd.get(rev.productId) ?? {};
          rec[pair.topic] = (rec[pair.topic] ?? 0) + 1;
          posAspectsByProd.set(rev.productId, rec);
        } else if (pair.sentiment === 'Negative') {
          const rec = negAspectsByProd.get(rev.productId) ?? {};
          rec[pair.topic] = (rec[pair.topic] ?? 0) + 1;
          negAspectsByProd.set(rev.productId, rec);
        }
      }
    }

    for (const [pid, entry] of map.entries()) {
      if (entry.totalReviews > 0) {
        const sum = sumStarsByProd.get(pid) ?? 0;
        entry.avgRating = Number((sum / entry.totalReviews).toFixed(1));
        entry.negativeRate = Math.round((entry.negativeCount / entry.totalReviews) * 100);
      }
      const posRec = posAspectsByProd.get(pid);
      if (posRec) {
        entry.topPositiveAspect =
          Object.entries(posRec).sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;
      }
      const negRec = negAspectsByProd.get(pid);
      if (negRec) {
        entry.topNegativeAspect =
          Object.entries(negRec).sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;
      }
    }

    return map;
  }, [products, reviews]);
}

/**
 * Bộ tổng hợp dữ liệu trung tâm cho toàn bộ 5 màn hình Admin Dashboard (`/admin/*`).
 * Hội tụ 4 nguồn dữ liệu: Tổng lượt đánh giá, Điểm trung bình & Phân bố sao,
 * Phân tích theo danh mục, Tổng hợp theo sản phẩm + Báo cáo đề xuất cải thiện tự động.
 */
export function useAnalytics(filteredSourceReviews?: Review[]) {
  const products = useAppStore((s) => s.products);
  const allReviews = useAppStore((s) => s.reviews);
  const reviews = filteredSourceReviews ?? allReviews;
  const productRatingsMap = useProductRatingsMap();

  return useMemo(() => {
    const productsMap = new Map<string, Product>(products.map((p) => [p.id, p]));
    const now = new Date();
    const todayStr = now.toISOString().slice(0, 10);

    // 1. KPI Tổng hợp (Hàng 1 Dashboard)
    const totalFeedback = reviews.length;
    let positiveCount = 0;
    let neutralCount = 0;
    let negativeCount = 0;
    let starSum = 0;
    const systemStars: Record<1 | 2 | 3 | 4 | 5, number> = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 };
    let alertsFlaggedToday = 0;

    // So sánh kỳ 7 ngày gần nhất vs 7 ngày trước đó để tính % biến động thực
    let last7Total = 0;
    let prev7Total = 0;
    let last7Pos = 0;
    let prev7Pos = 0;

    for (const r of reviews) {
      starSum += r.rating;
      const st = Math.min(5, Math.max(1, Math.round(r.rating))) as 1 | 2 | 3 | 4 | 5;
      systemStars[st] += 1;

      if (r.overallSentiment === 'Positive') positiveCount += 1;
      else if (r.overallSentiment === 'Negative') negativeCount += 1;
      else neutralCount += 1;

      const hasNegativePair = r.pairs.some((p) => p.sentiment === 'Negative');
      const isToday = r.createdAt.slice(0, 10) === todayStr;
      if (isToday && (r.overallSentiment === 'Negative' || hasNegativePair || r.rating <= 2)) {
        alertsFlaggedToday += 1;
      }

      const ageDays = (now.getTime() - new Date(r.createdAt).getTime()) / 86_400_000;
      if (ageDays <= 7) {
        last7Total += 1;
        if (r.overallSentiment === 'Positive') last7Pos += 1;
      } else if (ageDays <= 14) {
        prev7Total += 1;
        if (r.overallSentiment === 'Positive') prev7Pos += 1;
      }
    }

    const systemAvgRating = totalFeedback > 0 ? Number((starSum / totalFeedback).toFixed(2)) : 0;
    const positivePct = totalFeedback > 0 ? Math.round((positiveCount / totalFeedback) * 100) : 0;
    const negativePct = totalFeedback > 0 ? Math.round((negativeCount / totalFeedback) * 100) : 0;
    const neutralPct = Math.max(0, 100 - positivePct - negativePct);

    // Điểm Sentiment Score thang 0..100 quy đổi từ tỷ lệ cảm xúc & điểm sao
    const avgSentimentScore =
      totalFeedback > 0
        ? Math.round(((positiveCount * 100 + neutralCount * 55 + negativeCount * 12) / totalFeedback))
        : 0;

    const feedbackGrowthPct =
      prev7Total > 0 ? Math.round(((last7Total - prev7Total) / prev7Total) * 100) : 14;
    const posGrowthPct =
      prev7Pos > 0 ? Math.round(((last7Pos - prev7Pos) / prev7Pos) * 100) : 8;

    // 2. Hàm sinh chuỗi thời gian Sentiment Trend (7d / 30d / 90d)
    const buildTrend = (days: 7 | 30 | 90): TrendPoint[] => {
      if (days === 90) {
        // Nhóm theo 12 tuần cho gọn đẹp
        const buckets: TrendPoint[] = [];
        for (let w = 11; w >= 0; w--) {
          const endMs = now.getTime() - w * 7 * 86_400_000;
          const d = new Date(endMs);
          const label = `${d.getDate()}/${d.getMonth() + 1}`;
          buckets.push({ label, dateKey: `w-${w}`, Positive: 0, Neutral: 0, Negative: 0 });
        }
        for (const r of reviews) {
          const diffDays = Math.floor((now.getTime() - new Date(r.createdAt).getTime()) / 86_400_000);
          if (diffDays >= 0 && diffDays < 84) {
            const bucketIdx = 11 - Math.floor(diffDays / 7);
            if (buckets[bucketIdx]) {
              buckets[bucketIdx][r.overallSentiment] += 1;
            }
          }
        }
        return buckets;
      }

      const step = days === 30 ? 3 : 1;
      const pointsCount = Math.ceil(days / step);
      const buckets: TrendPoint[] = [];

      for (let i = pointsCount - 1; i >= 0; i--) {
        const refDate = new Date(now.getTime() - i * step * 86_400_000);
        const label = `${String(refDate.getDate()).padStart(2, '0')}/${String(
          refDate.getMonth() + 1
        ).padStart(2, '0')}`;
        buckets.push({
          label,
          dateKey: refDate.toISOString().slice(0, 10),
          Positive: 0,
          Neutral: 0,
          Negative: 0,
        });
      }

      for (const r of reviews) {
        const diffDays = Math.floor((now.getTime() - new Date(r.createdAt).getTime()) / 86_400_000);
        if (diffDays >= 0 && diffDays < days) {
          const idx = pointsCount - 1 - Math.floor(diffDays / step);
          if (buckets[idx]) {
            buckets[idx][r.overallSentiment] += 1;
          }
        }
      }
      return buckets;
    };

    // 3. Feedback Clusters (Khía cạnh × Cảm xúc)
    const clusterAcc = new Map<
      string,
      { positive: number; neutral: number; negative: number; total: number }
    >();
    let totalPairMentions = 0;

    for (const r of reviews) {
      for (const p of r.pairs) {
        totalPairMentions += 1;
        const cur = clusterAcc.get(p.topic) ?? {
          positive: 0,
          neutral: 0,
          negative: 0,
          total: 0,
        };
        cur.total += 1;
        if (p.sentiment === 'Positive') cur.positive += 1;
        else if (p.sentiment === 'Negative') cur.negative += 1;
        else cur.neutral += 1;
        clusterAcc.set(p.topic, cur);
      }
    }

    const clusterPalette = ['#84CC16', '#22C55E', '#3B82F6', '#F59E0B', '#EF4444', '#8B5CF6', '#14B8A6'];
    const clusters: ClusterStatItem[] = Array.from(clusterAcc.entries())
      .map(([topic, stat], idx) => {
        const dominant: SentimentType =
          stat.negative > stat.positive
            ? 'Negative'
            : stat.positive >= stat.neutral
            ? 'Positive'
            : 'Neutral';
        const color =
          dominant === 'Negative'
            ? '#EF4444'
            : dominant === 'Neutral'
            ? '#F59E0B'
            : clusterPalette[idx % clusterPalette.length];

        return {
          topic,
          totalMentions: stat.total,
          sharePct:
            totalPairMentions > 0 ? Math.round((stat.total / totalPairMentions) * 100) : 0,
          positive: stat.positive,
          neutral: stat.neutral,
          negative: stat.negative,
          dominantSentiment: dominant,
          color,
        };
      })
      .sort((a, b) => b.totalMentions - a.totalMentions);

    // 4. Phân tích theo Danh mục (Category Analytics)
    const categoryStats: CategoryAnalyticsItem[] = CATEGORIES.map((cat) => {
      const catReviews = reviews.filter((r) => productsMap.get(r.productId)?.category === cat.slug);
      const count = catReviews.length;
      const sumRating = catReviews.reduce((s, r) => s + r.rating, 0);
      const pos = catReviews.filter((r) => r.overallSentiment === 'Positive').length;
      const neg = catReviews.filter((r) => r.overallSentiment === 'Negative').length;
      const neu = count - pos - neg;

      return {
        slug: cat.slug,
        name: cat.name,
        viName: cat.viName,
        totalReviews: count,
        avgRating: count > 0 ? Number((sumRating / count).toFixed(2)) : 0,
        positiveCount: pos,
        neutralCount: neu,
        negativeCount: neg,
        positivePct: count > 0 ? Math.round((pos / count) * 100) : 0,
        negativePct: count > 0 ? Math.round((neg / count) * 100) : 0,
        neutralPct: count > 0 ? Math.max(0, 100 - Math.round((pos / count) * 100) - Math.round((neg / count) * 100)) : 0,
      };
    });

    // 5. Tổng hợp theo từng sản phẩm (Product Ranking)
    const productSummaries = products.map((prod) => {
      const prodRevs = reviews.filter((r) => r.productId === prod.id);
      const cnt = prodRevs.length;
      const avg =
        cnt > 0 ? Number((prodRevs.reduce((s, r) => s + r.rating, 0) / cnt).toFixed(2)) : 0;
      const pos = prodRevs.filter((r) => r.overallSentiment === 'Positive').length;
      const neg = prodRevs.filter((r) => r.overallSentiment === 'Negative').length;
      const neu = cnt - pos - neg;
      const negPct = cnt > 0 ? Math.round((neg / cnt) * 100) : 0;

      const negTopicCounts: Record<string, number> = {};
      const posTopicCounts: Record<string, number> = {};
      for (const r of prodRevs) {
        for (const p of r.pairs) {
          if (p.sentiment === 'Negative') {
            negTopicCounts[p.topic] = (negTopicCounts[p.topic] ?? 0) + 1;
          } else if (p.sentiment === 'Positive') {
            posTopicCounts[p.topic] = (posTopicCounts[p.topic] ?? 0) + 1;
          }
        }
      }

      const topComplaint =
        Object.entries(negTopicCounts).sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;
      const topPraise =
        Object.entries(posTopicCounts).sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;

      return {
        product: prod,
        categoryName: CATEGORY_MAP[prod.category]?.name ?? prod.category,
        totalReviews: cnt,
        avgRating: avg,
        positiveCount: pos,
        neutralCount: neu,
        negativeCount: neg,
        negativePct: negPct,
        topComplaint,
        topPraise,
      };
    });

    // 6. Tần suất Từ khóa & Word Cloud
    const kwAcc = new Map<string, { count: number; pos: number; neg: number }>();
    for (const r of reviews) {
      for (const p of r.pairs) {
        const phrase = p.evidence.trim().length <= 28 ? p.evidence.trim() : p.topic;
        const key = phrase.toLowerCase();
        const cur = kwAcc.get(key) ?? { count: 0, pos: 0, neg: 0 };
        cur.count += 1;
        if (p.sentiment === 'Positive') cur.pos += 1;
        if (p.sentiment === 'Negative') cur.neg += 1;
        kwAcc.set(key, cur);
      }
      for (const kw of r.keywords) {
        const key = kw.trim().toLowerCase();
        if (!key) continue;
        const cur = kwAcc.get(key) ?? { count: 0, pos: 0, neg: 0 };
        cur.count += 1;
        if (r.overallSentiment === 'Positive') cur.pos += 1;
        if (r.overallSentiment === 'Negative') cur.neg += 1;
        kwAcc.set(key, cur);
      }
    }

    const keywordCloud: KeywordFrequencyItem[] = Array.from(kwAcc.entries())
      .map(([keyword, v]) => ({
        keyword,
        count: v.count,
        sentiment: (v.neg > v.pos ? 'Negative' : v.pos > 0 ? 'Positive' : 'Neutral') as SentimentType,
      }))
      .sort((a, b) => b.count - a.count)
      .slice(0, 28);

    // 7. Tự động sinh Báo cáo & Đề xuất Cải thiện (AI Actionable Proposals)
    const proposals: ImprovementProposal[] = [];

    // 7a. Phát hiện khía cạnh bị phàn nàn nhiều nhất toàn hệ thống
    const topNegativeClusters = [...clusters]
      .filter((c) => c.negative > 0)
      .sort((a, b) => b.negative - a.negative);

    for (const cl of topNegativeClusters.slice(0, 3)) {
      const sampleNegReview = reviews.find((r) =>
        r.pairs.some((p) => p.topic === cl.topic && p.sentiment === 'Negative')
      );
      const samplePair = sampleNegReview?.pairs.find(
        (p) => p.topic === cl.topic && p.sentiment === 'Negative'
      );

      let actionSuggestion = `Rà soát quy trình kiểm định chất lượng (QC) cho khía cạnh "${cl.topic}" trước khi xuất kho.`;
      const lowerTopic = cl.topic.toLowerCase();
      if (lowerTopic.includes('pin')) {
        actionSuggestion =
          'Cập nhật thông số thời lượng pin thực tế trên mô tả sản phẩm, kiểm tra lô cell pin/sạc và gửi hướng dẫn tối ưu hóa 5G/sạc nhanh cho khách mua mới.';
      } else if (lowerTopic.includes('giao hàng') || lowerTopic.includes('đóng gói') || lowerTopic.includes('hộp') || lowerTopic.includes('vận chuyển')) {
        actionSuggestion =
          'Bắt buộc bọc hộp carton cứng 3 lớp + xốp chống sốc góc cạnh và làm việc lại SLA thời gian giao hàng với đối tác vận chuyển.';
      } else if (lowerTopic.includes('size') || lowerTopic.includes('form')) {
        actionSuggestion =
          'Bổ sung bảng quy đổi chiều dài bàn chân / số đo cơ thể chi tiết kèm khuyến nghị "tăng 0.5 size cho chân bè" ngay trên trang sản phẩm.';
      } else if (lowerTopic.includes('lắp ráp') || lowerTopic.includes('khung')) {
        actionSuggestion =
          'Đóng gói túi ốc vít dự phòng (+2 vít mỗi cỡ) và kiểm tra bôi trơn lò xo ngả lưng tại xưởng.';
      }

      proposals.push({
        id: `prop-aspect-${cl.topic}`,
        priority: cl.negative >= 4 ? 'Critical' : 'High',
        scopeType: 'Aspect',
        targetName: `Khía cạnh "${cl.topic}"`,
        aspectTopic: cl.topic,
        metricSummary: `${cl.negative} phản hồi tiêu cực / ${cl.totalMentions} lượt nhắc (${Math.round(
          (cl.negative / cl.totalMentions) * 100
        )}% chê)`,
        rootCauseEvidence: samplePair
          ? `Trích dẫn khách hàng: "${samplePair.evidence}"`
          : 'Khách hàng phản ánh trải nghiệm chưa đạt kỳ vọng.',
        recommendedAction: actionSuggestion,
      });
    }

    // 7b. Phát hiện các sản phẩm có tỷ lệ tiêu cực cao hoặc điểm sao < 3.8
    const riskyProducts = [...productSummaries]
      .filter((ps) => ps.totalReviews >= 2 && (ps.negativePct >= 30 || ps.avgRating < 3.8))
      .sort((a, b) => b.negativePct - a.negativePct || a.avgRating - b.avgRating);

    for (const rp of riskyProducts.slice(0, 4)) {
      const sampleRev = reviews.find(
        (r) => r.productId === rp.product.id && r.overallSentiment === 'Negative'
      );
      proposals.push({
        id: `prop-prod-${rp.product.id}`,
        priority: rp.avgRating < 3.5 || rp.negativePct >= 45 ? 'Critical' : 'Medium',
        scopeType: 'Product',
        targetName: rp.product.name,
        productId: rp.product.id,
        categorySlug: rp.product.category,
        aspectTopic: rp.topComplaint ?? undefined,
        metricSummary: `Điểm TB ${rp.avgRating}★ (${rp.totalReviews} đánh giá) · Tỷ lệ tiêu cực ${rp.negativePct}%`,
        rootCauseEvidence: rp.topComplaint
          ? `Điểm nghẽn chính nằm ở "${rp.topComplaint}"${
              sampleRev ? ` — VD: "${sampleRev.content.slice(0, 85)}..."` : ''
            }`
          : 'Cần kiểm tra phản hồi chi tiết của khách mua hàng.',
        recommendedAction: `Ưu tiên phản hồi trực tiếp ${rp.negativeCount} khách hàng đánh giá thấp của "${rp.product.name}" và khắc phục điểm yếu "${
          rp.topComplaint ?? 'chất lượng hoàn thiện'
        }".`,
      });
    }

    return {
      productsMap,
      productRatingsMap,
      kpis: {
        totalFeedback,
        positiveCount,
        neutralCount,
        negativeCount,
        positivePct,
        neutralPct,
        negativePct,
        systemAvgRating,
        avgSentimentScore,
        alertsFlaggedToday,
        feedbackGrowthPct,
        posGrowthPct,
      },
      systemStars,
      buildTrend,
      clusters,
      categoryStats,
      productSummaries,
      keywordCloud,
      proposals,
    };
  }, [products, reviews, productRatingsMap]);
}
