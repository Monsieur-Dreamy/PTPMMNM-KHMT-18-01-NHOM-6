import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowRight,
  ArrowUpRight,
  CheckCircle2,
  Filter,
  MessageSquareText,
  Sparkles,
  TrendingUp,
  X,
} from 'lucide-react';
import {
  Area,
  AreaChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { useAdminOutlet } from '../../components/admin/AdminLayout';
import { HighlightedText } from '../../components/common/HighlightedText';
import { StarRating } from '../../components/common/StarRating';
import { useAnalytics } from '../../hooks/useAnalytics';
import { useAppStore } from '../../store/useAppStore';
import { SentimentType } from '../../types';

function formatRelativeTime(iso: string): string {
  const diffMs = Date.now() - new Date(iso).getTime();
  const mins = Math.floor(diffMs / 60_000);
  if (mins < 1) return 'Vừa xong';
  if (mins < 60) return `${mins} phút trước`;
  const hours = Math.floor(mins / 60);
  if (hours < 24) return `${hours} giờ trước`;
  const days = Math.floor(hours / 24);
  if (days < 30) return `${days} ngày trước`;
  return new Date(iso).toLocaleDateString('vi-VN');
}

export function AdminDashboardPage() {
  const reviews = useAppStore((s) => s.reviews);
  const { openReviewDrawer, adminSearch } = useAdminOutlet();
  const { productsMap, kpis, buildTrend, clusters, proposals } = useAnalytics();

  const [trendDays, setTrendDays] = useState<7 | 30 | 90>(30);
  const [visibleSeries, setVisibleSeries] = useState<Record<SentimentType, boolean>>({
    Positive: true,
    Neutral: true,
    Negative: true,
  });
  const [selectedCluster, setSelectedCluster] = useState<string | null>(null);
  const [feedFilter, setFeedFilter] = useState<'ALL' | SentimentType | 'PENDING'>('ALL');

  const trendData = useMemo(() => buildTrend(trendDays), [buildTrend, trendDays]);

  const pendingCount = useMemo(
    () => reviews.filter((r) => r.status === 'Pending').length,
    [reviews]
  );

  const filteredRecentReviews = useMemo(() => {
    const q = adminSearch.trim().toLowerCase();
    return [...reviews]
      .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime())
      .filter((r) => {
        if (selectedCluster && !r.pairs.some((p) => p.topic === selectedCluster)) {
          return false;
        }
        if (feedFilter === 'PENDING' && r.status !== 'Pending') return false;
        if (
          (feedFilter === 'Positive' || feedFilter === 'Neutral' || feedFilter === 'Negative') &&
          r.overallSentiment !== feedFilter
        ) {
          return false;
        }
        if (q) {
          const prod = productsMap.get(r.productId);
          const hit =
            r.content.toLowerCase().includes(q) ||
            r.authorName.toLowerCase().includes(q) ||
            (prod?.name.toLowerCase().includes(q) ?? false) ||
            r.pairs.some((p) => p.topic.toLowerCase().includes(q));
          if (!hit) return false;
        }
        return true;
      })
      .slice(0, 10);
  }, [reviews, selectedCluster, feedFilter, adminSearch, productsMap]);

  const toggleSeries = (key: SentimentType) => {
    setVisibleSeries((prev) => {
      const next = { ...prev, [key]: !prev[key] };
      if (!next.Positive && !next.Neutral && !next.Negative) {
        return prev;
      }
      return next;
    });
  };

  return (
    <div className="space-y-6">
      {/* HÀNG 1: 4 Thẻ KPI động 100% */}
      <section className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {/* KPI 1: Total Feedback */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wider text-slate-400">
              Total Feedback
            </span>
            <div className="w-9 h-9 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] flex items-center justify-center">
              <MessageSquareText className="w-4 h-4 text-slate-700" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2.5">
            <span className="text-3xl font-extrabold text-[#181A20]">
              {kpis.totalFeedback.toLocaleString()}
            </span>
            <span
              className={`inline-flex items-center gap-0.5 text-xs font-bold px-2 py-0.5 rounded-full ${
                kpis.feedbackGrowthPct >= 0
                  ? 'bg-emerald-50 text-emerald-700'
                  : 'bg-amber-50 text-amber-700'
              }`}
            >
              <ArrowUpRight className="w-3.5 h-3.5" />
              {kpis.feedbackGrowthPct >= 0 ? `+${kpis.feedbackGrowthPct}%` : `${kpis.feedbackGrowthPct}%`}
            </span>
          </div>
          <p className="mt-2 text-xs text-slate-500">
            Điểm sao TB toàn sàn:{' '}
            <strong className="text-slate-800">{kpis.systemAvgRating} ★</strong> / 5.0
          </p>
        </div>

        {/* KPI 2: Positive vs Negative */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wider text-slate-400">
              Positive vs Negative
            </span>
            <span className="text-xs font-bold text-slate-500">
              {kpis.positiveCount} khen · {kpis.negativeCount} chê
            </span>
          </div>
          <div className="mt-3 flex items-baseline justify-between">
            <div>
              <span className="text-3xl font-extrabold text-[#22C55E]">{kpis.positivePct}%</span>
              <span className="text-xs text-slate-400 font-semibold ml-1">Tích cực</span>
            </div>
            <div className="text-right">
              <span className="text-xl font-extrabold text-[#EF4444]">{kpis.negativePct}%</span>
              <span className="text-xs text-slate-400 font-semibold ml-1">Tiêu cực</span>
            </div>
          </div>
          <div className="mt-3 w-full h-2.5 rounded-full bg-slate-100 overflow-hidden flex">
            <div
              className="bg-[#22C55E] h-full transition-all duration-300"
              style={{ width: `${kpis.positivePct}%` }}
              title={`Positive: ${kpis.positivePct}%`}
            />
            <div
              className="bg-[#94A3B8] h-full transition-all duration-300"
              style={{ width: `${kpis.neutralPct}%` }}
              title={`Neutral: ${kpis.neutralPct}%`}
            />
            <div
              className="bg-[#EF4444] h-full transition-all duration-300"
              style={{ width: `${kpis.negativePct}%` }}
              title={`Negative: ${kpis.negativePct}%`}
            />
          </div>
        </div>

        {/* KPI 3: Avg. Sentiment Score */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wider text-slate-400">
              Avg. Sentiment Score
            </span>
            <div className="w-9 h-9 rounded-xl bg-[#A5E838]/25 flex items-center justify-center">
              <TrendingUp className="w-4 h-4 text-[#4D7C0F]" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2.5">
            <span className="text-3xl font-extrabold text-[#181A20]">
              {kpis.avgSentimentScore}
              <span className="text-base font-semibold text-slate-400">/100</span>
            </span>
            <span className="inline-flex items-center gap-0.5 text-xs font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700">
              {kpis.posGrowthPct >= 0 ? `+${kpis.posGrowthPct}%` : `${kpis.posGrowthPct}%`} vs kỳ trước
            </span>
          </div>
          <p className="mt-2 text-xs text-slate-500">
            Trạng thái sức khỏe thương hiệu:{' '}
            <strong className={kpis.avgSentimentScore >= 65 ? 'text-emerald-600' : 'text-amber-600'}>
              {kpis.avgSentimentScore >= 75
                ? 'Rất tích cực'
                : kpis.avgSentimentScore >= 55
                ? 'Ổn định'
                : 'Cần cải thiện'}
            </strong>
          </p>
        </div>

        {/* KPI 4: Alerts Flagged Today */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wider text-slate-400">
              Alerts Flagged Today
            </span>
            <div
              className={`w-9 h-9 rounded-xl flex items-center justify-center ${
                kpis.alertsFlaggedToday > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'
              }`}
            >
              {kpis.alertsFlaggedToday > 0 ? (
                <AlertTriangle className="w-4 h-4" />
              ) : (
                <CheckCircle2 className="w-4 h-4" />
              )}
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2.5">
            <span className="text-3xl font-extrabold text-[#181A20]">
              {kpis.alertsFlaggedToday}
            </span>
            <span className="text-xs font-semibold text-red-600 bg-red-50 px-2 py-0.5 rounded-full">
              {pendingCount} đang chờ xử lý
            </span>
          </div>
          <button
            type="button"
            onClick={() => setFeedFilter(feedFilter === 'PENDING' ? 'ALL' : 'PENDING')}
            className="mt-2 text-left text-xs font-bold text-slate-700 hover:text-[#181A20] underline decoration-[#A5E838] decoration-2 underline-offset-4"
          >
            {feedFilter === 'PENDING' ? 'Hiển thị tất cả phản hồi' : 'Lọc ngay các phản hồi cần xử lý →'}
          </button>
        </div>
      </section>

      {/* HÀNG 2: Sentiment Trend (2/3) + Feedback Clusters (1/3) */}
      <section className="grid grid-cols-1 xl:grid-cols-12 gap-6">
        {/* Biểu đồ xu hướng cảm xúc */}
        <div className="xl:col-span-8 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between">
          <div className="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div>
              <h2 className="text-base font-extrabold text-[#181A20]">Sentiment Trend</h2>
              <p className="text-xs text-slate-500">
                Biến động luồng cảm xúc khách hàng theo thời gian (Bấm vào chú giải để ẩn/hiện đường)
              </p>
            </div>

            <div className="inline-flex rounded-xl bg-[#F7F9FB] p-1 border border-[#EEF2F6]">
              {(
                [
                  { days: 7, label: '7 Days' },
                  { days: 30, label: '30 Days' },
                  { days: 90, label: '3 Months' },
                ] as const
              ).map((opt) => (
                <button
                  key={opt.days}
                  type="button"
                  onClick={() => setTrendDays(opt.days)}
                  className={`px-3 py-1.5 rounded-lg text-xs font-bold transition ${
                    trendDays === opt.days
                      ? 'bg-[#A5E838] text-[#181A20] shadow-sm'
                      : 'text-slate-500 hover:text-slate-800'
                  }`}
                >
                  {opt.label}
                </button>
              ))}
            </div>
          </div>

          {/* Clickable Interactive Legend */}
          <div className="flex flex-wrap items-center gap-2.5 mb-4">
            {(
              [
                { key: 'Positive', label: 'Positive (Tích cực)', color: '#22C55E' },
                { key: 'Neutral', label: 'Neutral (Trung tính)', color: '#94A3B8' },
                { key: 'Negative', label: 'Negative (Tiêu cực)', color: '#EF4444' },
              ] as const
            ).map((item) => {
              const active = visibleSeries[item.key];
              return (
                <button
                  key={item.key}
                  type="button"
                  onClick={() => toggleSeries(item.key)}
                  className={`inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-bold border transition ${
                    active
                      ? 'bg-white border-[#EEF2F6] text-slate-800 shadow-sm'
                      : 'bg-slate-50 border-transparent text-slate-400 opacity-60'
                  }`}
                >
                  <span
                    className="w-2.5 h-2.5 rounded-full"
                    style={{ backgroundColor: item.color }}
                  />
                  {item.label}
                </button>
              );
            })}
          </div>

          <div className="h-72 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={trendData} margin={{ top: 10, right: 12, left: -16, bottom: 0 }}>
                <defs>
                  <linearGradient id="gradPos" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="#22C55E" stopOpacity={0.22} />
                    <stop offset="95%" stopColor="#22C55E" stopOpacity={0} />
                  </linearGradient>
                  <linearGradient id="gradNeg" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="#EF4444" stopOpacity={0.18} />
                    <stop offset="95%" stopColor="#EF4444" stopOpacity={0} />
                  </linearGradient>
                </defs>
                <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F6" vertical={false} />
                <XAxis
                  dataKey="label"
                  tick={{ fontSize: 11, fill: '#64748B' }}
                  axisLine={{ stroke: '#EEF2F6' }}
                  tickLine={false}
                />
                <YAxis
                  allowDecimals={false}
                  tick={{ fontSize: 11, fill: '#64748B' }}
                  axisLine={false}
                  tickLine={false}
                />
                <Tooltip
                  contentStyle={{
                    backgroundColor: '#FFFFFF',
                    borderColor: '#EEF2F6',
                    borderRadius: '14px',
                    fontSize: '12px',
                    boxShadow: '0 10px 25px -5px rgba(15, 23, 42, 0.08)',
                  }}
                />
                {visibleSeries.Positive && (
                  <Area
                    type="monotone"
                    dataKey="Positive"
                    stroke="#22C55E"
                    strokeWidth={2.5}
                    fillOpacity={1}
                    fill="url(#gradPos)"
                    activeDot={{ r: 5 }}
                  />
                )}
                {visibleSeries.Neutral && (
                  <Area
                    type="monotone"
                    dataKey="Neutral"
                    stroke="#94A3B8"
                    strokeWidth={2}
                    fillOpacity={0}
                    activeDot={{ r: 4 }}
                  />
                )}
                {visibleSeries.Negative && (
                  <Area
                    type="monotone"
                    dataKey="Negative"
                    stroke="#EF4444"
                    strokeWidth={2.5}
                    fillOpacity={1}
                    fill="url(#gradNeg)"
                    activeDot={{ r: 5 }}
                  />
                )}
              </AreaChart>
            </ResponsiveContainer>
          </div>
        </div>

        {/* Feedback Clusters */}
        <div className="xl:col-span-4 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col">
          <div className="flex items-center justify-between gap-2 mb-4">
            <div>
              <h2 className="text-base font-extrabold text-[#181A20]">Feedback Clusters</h2>
              <p className="text-xs text-slate-500">
                Bấm vào cụm khía cạnh để lọc danh sách bên dưới
              </p>
            </div>
            <Link
              to="/admin/clusters"
              className="text-xs font-bold text-slate-600 hover:text-[#181A20] inline-flex items-center gap-1"
            >
              Ma trận
              <ArrowRight className="w-3.5 h-3.5" />
            </Link>
          </div>

          {selectedCluster && (
            <div className="mb-3 px-3 py-2 rounded-xl bg-[#A5E838]/25 border border-[#A5E838] flex items-center justify-between text-xs">
              <span className="font-bold text-[#181A20]">
                Đang lọc cụm: "{selectedCluster}"
              </span>
              <button
                type="button"
                onClick={() => setSelectedCluster(null)}
                className="inline-flex items-center gap-1 font-bold text-slate-700 hover:text-black"
              >
                <X className="w-3.5 h-3.5" />
                Bỏ lọc
              </button>
            </div>
          )}

          <div className="flex-1 space-y-2.5 overflow-y-auto max-h-[330px] pr-1">
            {clusters.slice(0, 8).map((cluster) => {
              const isSelected = selectedCluster === cluster.topic;
              return (
                <button
                  key={cluster.topic}
                  type="button"
                  onClick={() =>
                    setSelectedCluster((cur) => (cur === cluster.topic ? null : cluster.topic))
                  }
                  className={`w-full text-left p-3 rounded-xl border transition flex items-center gap-3 ${
                    isSelected
                      ? 'bg-[#F7F9FB] border-[#181A20] shadow-sm'
                      : 'bg-white border-[#EEF2F6] hover:bg-[#F7F9FB]'
                  }`}
                >
                  <span
                    className="w-1.5 h-10 rounded-full shrink-0"
                    style={{ backgroundColor: cluster.color }}
                  />
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-sm font-bold text-slate-900 truncate">
                        {cluster.topic}
                      </span>
                      <span className="text-xs font-extrabold text-slate-800">
                        {cluster.sharePct}%
                      </span>
                    </div>
                    <div className="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                      <span>{cluster.totalMentions} lượt nhắc</span>
                      <span className="flex items-center gap-2 font-semibold">
                        <span className="text-emerald-600">+{cluster.positive}</span>
                        {cluster.neutral > 0 && (
                          <span className="text-slate-400">~{cluster.neutral}</span>
                        )}
                        <span className="text-red-500">-{cluster.negative}</span>
                      </span>
                    </div>
                  </div>
                </button>
              );
            })}
          </div>
        </div>
      </section>

      {/* HÀNG 3: Recent Feedback (7/12) + AI Insights & Proposals (5/12) */}
      <section className="grid grid-cols-1 xl:grid-cols-12 gap-6">
        {/* Recent Feedback */}
        <div className="xl:col-span-7 bg-white rounded-2xl border border-[#EEF2F6] p-6">
          <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
              <h2 className="text-base font-extrabold text-[#181A20]">Recent Feedback</h2>
              <p className="text-xs text-slate-500">
                Bấm vào bất kỳ thẻ phản hồi nào để xem bằng chứng AI (&lt;mark&gt;) & trả lời khách hàng
              </p>
            </div>

            <div className="inline-flex items-center gap-1 bg-[#F7F9FB] p-1 rounded-xl border border-[#EEF2F6]">
              <Filter className="w-3.5 h-3.5 text-slate-400 ml-2 mr-1" />
              {(
                [
                  { id: 'ALL', label: 'Tất cả' },
                  { id: 'Positive', label: 'Khen' },
                  { id: 'Negative', label: 'Chê' },
                  { id: 'PENDING', label: 'Chờ xử lý' },
                ] as const
              ).map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setFeedFilter(tab.id)}
                  className={`px-2.5 py-1 rounded-lg text-xs font-bold transition ${
                    feedFilter === tab.id
                      ? 'bg-[#A5E838] text-[#181A20]'
                      : 'text-slate-500 hover:text-slate-800'
                  }`}
                >
                  {tab.label}
                </button>
              ))}
            </div>
          </div>

          <div className="space-y-3">
            {filteredRecentReviews.length === 0 ? (
              <div className="p-8 text-center rounded-2xl border border-dashed border-slate-200 text-sm text-slate-500">
                Không có phản hồi nào khớp bộ lọc hiện tại.
              </div>
            ) : (
              filteredRecentReviews.map((rev) => {
                const prod = productsMap.get(rev.productId);
                const barColor =
                  rev.overallSentiment === 'Positive'
                    ? '#22C55E'
                    : rev.overallSentiment === 'Negative'
                    ? '#EF4444'
                    : '#94A3B8';

                return (
                  <button
                    key={rev.id}
                    type="button"
                    onClick={() => openReviewDrawer(rev.id)}
                    className="w-full text-left p-4 rounded-2xl border border-[#EEF2F6] hover:border-slate-300 hover:bg-[#FAFBFD] transition flex gap-3.5 group"
                  >
                    <span
                      className="w-1.5 rounded-full shrink-0"
                      style={{ backgroundColor: barColor }}
                    />
                    <img
                      src={rev.authorAvatar}
                      alt={rev.authorName}
                      className="w-10 h-10 rounded-full object-cover border border-[#EEF2F6] shrink-0 mt-0.5"
                    />
                    <div className="flex-1 min-w-0">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 min-w-0">
                          <span className="text-sm font-bold text-slate-900 truncate">
                            {rev.authorName}
                          </span>
                          <StarRating rating={rev.rating} size="xs" />
                          <span className="text-[11px] text-slate-400">
                            · {formatRelativeTime(rev.createdAt)}
                          </span>
                        </div>

                        <div className="flex items-center gap-1.5">
                          <span
                            className={`text-[11px] font-bold px-2 py-0.5 rounded-full ${
                              rev.overallSentiment === 'Positive'
                                ? 'bg-emerald-50 text-emerald-700'
                                : rev.overallSentiment === 'Negative'
                                ? 'bg-red-50 text-red-700'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            {rev.overallSentiment}
                          </span>
                          {rev.status === 'Pending' && (
                            <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                              Pending
                            </span>
                          )}
                        </div>
                      </div>

                      {prod && (
                        <p className="text-xs font-semibold text-slate-500 mt-0.5 truncate">
                          Sản phẩm: <span className="text-slate-700">{prod.name}</span> ({rev.variantPurchased})
                        </p>
                      )}

                      <div className="mt-1.5 text-xs text-slate-700 line-clamp-2">
                        <HighlightedText content={rev.content} pairs={rev.pairs} />
                      </div>

                      {rev.pairs.length > 0 && (
                        <div className="mt-2 flex flex-wrap gap-1.5">
                          {rev.pairs.map((p, idx) => (
                            <span
                              key={`${p.topic}-${idx}`}
                              className={`text-[11px] font-semibold px-2 py-0.5 rounded-md border ${
                                p.sentiment === 'Positive'
                                  ? 'bg-emerald-50/70 text-emerald-800 border-emerald-200'
                                  : p.sentiment === 'Negative'
                                  ? 'bg-red-50/70 text-red-800 border-red-200'
                                  : 'bg-slate-50 text-slate-700 border-slate-200'
                              }`}
                            >
                              {p.topic}: {p.sentiment}
                            </span>
                          ))}
                        </div>
                      )}
                    </div>
                  </button>
                );
              })
            )}
          </div>
        </div>

        {/* AI Insights & Đề xuất cải thiện tự động */}
        <div className="xl:col-span-5 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between gap-2 mb-4">
              <div className="flex items-center gap-2">
                <div className="w-8 h-8 rounded-xl bg-[#A5E838] flex items-center justify-center">
                  <Sparkles className="w-4 h-4 text-[#181A20]" />
                </div>
                <div>
                  <h2 className="text-base font-extrabold text-[#181A20]">AI Insights</h2>
                  <p className="text-xs text-slate-500">
                    Cảnh báo sớm & đề xuất hành động tự động từ dữ liệu thật
                  </p>
                </div>
              </div>
            </div>

            <div className="space-y-3">
              {proposals.slice(0, 4).map((prop) => (
                <div
                  key={prop.id}
                  className="p-4 rounded-2xl border border-[#EEF2F6] bg-[#F7F9FB] space-y-1.5"
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-extrabold text-slate-900 truncate">
                      {prop.targetName}
                    </span>
                    <span
                      className={`text-[10px] font-extrabold uppercase px-2 py-0.5 rounded-full shrink-0 ${
                        prop.priority === 'Critical'
                          ? 'bg-red-100 text-red-700'
                          : prop.priority === 'High'
                          ? 'bg-amber-100 text-amber-800'
                          : 'bg-blue-100 text-blue-700'
                      }`}
                    >
                      {prop.priority}
                    </span>
                  </div>
                  <p className="text-[11px] font-semibold text-slate-600">{prop.metricSummary}</p>
                  <p className="text-xs text-slate-500 italic">{prop.rootCauseEvidence}</p>
                  <p className="text-xs text-slate-800 font-medium pt-1 border-t border-[#EEF2F6]">
                    <strong className="text-[#4D7C0F]">Đề xuất:</strong> {prop.recommendedAction}
                  </p>
                </div>
              ))}
            </div>
          </div>

          <div className="mt-5 pt-4 border-t border-[#EEF2F6]">
            <Link
              to="/admin/reports"
              className="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-[#A5E838] hover:bg-[#96d92b] text-[#181A20] font-extrabold text-sm transition shadow-sm"
            >
              Generate Full Report
              <ArrowRight className="w-4 h-4" />
            </Link>
          </div>
        </div>
      </section>
    </div>
  );
}
