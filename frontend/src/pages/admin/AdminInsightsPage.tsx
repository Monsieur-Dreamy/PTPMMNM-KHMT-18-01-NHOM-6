import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowUpDown,
  ExternalLink,
  Hash,
  Search,
  Star,
  X,
} from 'lucide-react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { useAdminOutlet } from '../../components/admin/AdminLayout';
import { HighlightedText } from '../../components/common/HighlightedText';
import { StarRating } from '../../components/common/StarRating';
import { useAnalytics } from '../../hooks/useAnalytics';
import { CATEGORIES } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';

type ProductSortKey = 'reviews_desc' | 'rating_asc' | 'rating_desc' | 'negative_desc';

export function AdminInsightsPage() {
  const reviews = useAppStore((s) => s.reviews);
  const { openReviewDrawer } = useAdminOutlet();
  const {
    productsMap,
    kpis,
    systemStars,
    categoryStats,
    productSummaries,
    keywordCloud,
  } = useAnalytics();

  const [catMetricMode, setCatMetricMode] = useState<'sentiment' | 'rating'>('sentiment');
  const [selectedCategory, setSelectedCategory] = useState<string>('ALL');
  const [onlyRiskyProducts, setOnlyRiskyProducts] = useState(false);
  const [productQuery, setProductQuery] = useState('');
  const [sortKey, setSortKey] = useState<ProductSortKey>('reviews_desc');
  const [selectedKeyword, setSelectedKeyword] = useState<string | null>(null);

  const starChartData = useMemo(() => {
    const total = kpis.totalFeedback || 1;
    return ([5, 4, 3, 2, 1] as const).map((star) => ({
      starLabel: `${star} ★`,
      count: systemStars[star],
      pct: Math.round((systemStars[star] / total) * 100),
    }));
  }, [systemStars, kpis.totalFeedback]);

  const categoryChartData = useMemo(
    () =>
      categoryStats.map((c) => ({
        name: c.viName,
        Positive: c.positiveCount,
        Neutral: c.neutralCount,
        Negative: c.negativeCount,
        AvgRating: c.avgRating,
        Total: c.totalReviews,
      })),
    [categoryStats]
  );

  const filteredProducts = useMemo(() => {
    const q = productQuery.trim().toLowerCase();
    return [...productSummaries]
      .filter((item) => {
        if (selectedCategory !== 'ALL' && item.product.category !== selectedCategory) {
          return false;
        }
        if (onlyRiskyProducts && !(item.avgRating < 3.8 || item.negativePct >= 30)) {
          return false;
        }
        if (q) {
          const hit =
            item.product.name.toLowerCase().includes(q) ||
            item.product.sku.toLowerCase().includes(q) ||
            item.product.brand.toLowerCase().includes(q);
          if (!hit) return false;
        }
        return true;
      })
      .sort((a, b) => {
        if (sortKey === 'rating_asc') {
          return (a.avgRating || 99) - (b.avgRating || 99);
        }
        if (sortKey === 'rating_desc') {
          return b.avgRating - a.avgRating;
        }
        if (sortKey === 'negative_desc') {
          return b.negativePct - a.negativePct || b.negativeCount - a.negativeCount;
        }
        return b.totalReviews - a.totalReviews;
      });
  }, [productSummaries, selectedCategory, onlyRiskyProducts, productQuery, sortKey]);

  const keywordMatchingReviews = useMemo(() => {
    if (!selectedKeyword) return [];
    const kw = selectedKeyword.toLowerCase();
    return reviews.filter(
      (r) =>
        r.content.toLowerCase().includes(kw) ||
        r.keywords.some((k) => k.toLowerCase() === kw) ||
        r.pairs.some(
          (p) => p.topic.toLowerCase().includes(kw) || p.evidence.toLowerCase().includes(kw)
        )
    );
  }, [selectedKeyword, reviews]);

  const maxKeywordCount = keywordCloud[0]?.count ?? 1;

  return (
    <div className="space-y-6">
      {/* HÀNG 1: Điểm trung bình & Phân bố sao + Phân tích theo Danh mục */}
      <section className="grid grid-cols-1 xl:grid-cols-12 gap-6">
        {/* Điểm TB & Phân bố sao 5★ -> 1★ */}
        <div className="xl:col-span-5 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between">
          <div>
            <h2 className="text-base font-extrabold text-[#181A20]">
              Điểm trung bình & Phân bố sao (5★ → 1★)
            </h2>
            <p className="text-xs text-slate-500">
              Tính toán thời gian thực trên toàn bộ {kpis.totalFeedback} đánh giá
            </p>
          </div>

          <div className="my-5 p-4 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] flex items-center justify-between">
            <div>
              <div className="flex items-baseline gap-2">
                <span className="text-4xl font-extrabold text-[#181A20]">
                  {kpis.systemAvgRating}
                </span>
                <span className="text-sm font-bold text-slate-400">/ 5.0</span>
              </div>
              <div className="mt-1">
                <StarRating rating={kpis.systemAvgRating} size="md" />
              </div>
            </div>
            <div className="text-right text-xs text-slate-500 space-y-1">
              <p>
                Tổng lượt đánh giá:{' '}
                <strong className="text-slate-900">{kpis.totalFeedback}</strong>
              </p>
              <p>
                Tỷ lệ hài lòng (4★–5★):{' '}
                <strong className="text-emerald-600">
                  {kpis.totalFeedback > 0
                    ? Math.round(
                        ((systemStars[5] + systemStars[4]) / kpis.totalFeedback) * 100
                      )
                    : 0}
                  %
                </strong>
              </p>
            </div>
          </div>

          <div className="space-y-2.5">
            {starChartData.map((row) => (
              <div key={row.starLabel} className="flex items-center gap-3 text-xs">
                <span className="w-10 font-bold text-slate-700 shrink-0">{row.starLabel}</span>
                <div className="flex-1 h-3 rounded-full bg-slate-100 overflow-hidden">
                  <div
                    className="h-full rounded-full bg-[#A5E838] transition-all duration-300"
                    style={{ width: `${row.pct}%` }}
                  />
                </div>
                <span className="w-20 text-right font-semibold text-slate-600 shrink-0">
                  {row.count} ({row.pct}%)
                </span>
              </div>
            ))}
          </div>
        </div>

        {/* Phân tích theo Danh mục sản phẩm */}
        <div className="xl:col-span-7 bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-col justify-between">
          <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
              <h2 className="text-base font-extrabold text-[#181A20]">
                Phân tích theo Danh mục sản phẩm
              </h2>
              <p className="text-xs text-slate-500">
                So sánh số lượng đánh giá, tỷ lệ cảm xúc và điểm sao trung bình giữa 10 ngành hàng
              </p>
            </div>

            <div className="inline-flex rounded-xl bg-[#F7F9FB] p-1 border border-[#EEF2F6]">
              <button
                type="button"
                onClick={() => setCatMetricMode('sentiment')}
                className={`px-3 py-1.5 rounded-lg text-xs font-bold transition ${
                  catMetricMode === 'sentiment'
                    ? 'bg-[#A5E838] text-[#181A20]'
                    : 'text-slate-500 hover:text-slate-800'
                }`}
              >
                Phân bố Cảm xúc
              </button>
              <button
                type="button"
                onClick={() => setCatMetricMode('rating')}
                className={`px-3 py-1.5 rounded-lg text-xs font-bold transition ${
                  catMetricMode === 'rating'
                    ? 'bg-[#A5E838] text-[#181A20]'
                    : 'text-slate-500 hover:text-slate-800'
                }`}
              >
                Điểm sao TB (★)
              </button>
            </div>
          </div>

          <div className="h-72 w-full">
            <ResponsiveContainer width="100%" height="100%">
              {catMetricMode === 'sentiment' ? (
                <BarChart
                  data={categoryChartData}
                  margin={{ top: 10, right: 12, left: -16, bottom: 24 }}
                >
                  <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F6" vertical={false} />
                  <XAxis
                    dataKey="name"
                    tick={{ fontSize: 11, fill: '#475569' }}
                    angle={-20}
                    textAnchor="end"
                    interval={0}
                    height={50}
                  />
                  <YAxis
                    allowDecimals={false}
                    tick={{ fontSize: 11, fill: '#64748B' }}
                    axisLine={false}
                    tickLine={false}
                  />
                  <Tooltip
                    contentStyle={{
                      borderRadius: '14px',
                      borderColor: '#EEF2F6',
                      fontSize: '12px',
                    }}
                  />
                  <Legend wrapperStyle={{ fontSize: '12px' }} />
                  <Bar dataKey="Positive" stackId="a" fill="#22C55E" radius={[0, 0, 0, 0]} />
                  <Bar dataKey="Neutral" stackId="a" fill="#94A3B8" />
                  <Bar dataKey="Negative" stackId="a" fill="#EF4444" radius={[6, 6, 0, 0]} />
                </BarChart>
              ) : (
                <BarChart
                  data={categoryChartData}
                  margin={{ top: 10, right: 12, left: -16, bottom: 24 }}
                >
                  <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F6" vertical={false} />
                  <XAxis
                    dataKey="name"
                    tick={{ fontSize: 11, fill: '#475569' }}
                    angle={-20}
                    textAnchor="end"
                    interval={0}
                    height={50}
                  />
                  <YAxis
                    domain={[0, 5]}
                    tick={{ fontSize: 11, fill: '#64748B' }}
                    axisLine={false}
                    tickLine={false}
                  />
                  <Tooltip
                    contentStyle={{
                      borderRadius: '14px',
                      borderColor: '#EEF2F6',
                      fontSize: '12px',
                    }}
                  />
                  <Bar
                    dataKey="AvgRating"
                    name="Điểm sao TB"
                    fill="#A5E838"
                    radius={[8, 8, 0, 0]}
                  />
                </BarChart>
              )}
            </ResponsiveContainer>
          </div>
        </div>
      </section>

      {/* HÀNG 2: Bảng Tổng hợp theo từng sản phẩm */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6">
        <div className="flex flex-wrap items-center justify-between gap-3 mb-5">
          <div>
            <h2 className="text-base font-extrabold text-[#181A20]">
              Tổng hợp & Xếp hạng theo từng Sản phẩm ({filteredProducts.length})
            </h2>
            <p className="text-xs text-slate-500">
              Theo dõi điểm sao, tỷ lệ khen/chê và khía cạnh nổi bật của từng mặt hàng trên sàn
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            {/* Search */}
            <div className="relative">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={productQuery}
                onChange={(e) => setProductQuery(e.target.value)}
                placeholder="Tìm tên SP, SKU..."
                className="pl-8 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs focus:outline-none focus:bg-white focus:ring-2 focus:ring-[#A5E838]"
              />
            </div>

            {/* Category select */}
            <select
              value={selectedCategory}
              onChange={(e) => setSelectedCategory(e.target.value)}
              className="px-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
            >
              <option value="ALL">Tất cả danh mục</option>
              {CATEGORIES.map((c) => (
                <option key={c.slug} value={c.slug}>
                  {c.viName} ({c.name})
                </option>
              ))}
            </select>

            {/* Risky filter */}
            <button
              type="button"
              onClick={() => setOnlyRiskyProducts((v) => !v)}
              className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border transition ${
                onlyRiskyProducts
                  ? 'bg-red-50 border-red-200 text-red-700'
                  : 'bg-[#F7F9FB] border-[#EEF2F6] text-slate-600 hover:text-slate-900'
              }`}
            >
              <AlertTriangle className="w-3.5 h-3.5" />
              SP cần cải thiện (&lt;3.8★)
            </button>

            {/* Sort */}
            <div className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6]">
              <ArrowUpDown className="w-3.5 h-3.5 text-slate-400" />
              <select
                value={sortKey}
                onChange={(e) => setSortKey(e.target.value as ProductSortKey)}
                className="bg-transparent text-xs font-bold text-slate-700 focus:outline-none"
              >
                <option value="reviews_desc">Nhiều đánh giá nhất</option>
                <option value="negative_desc">Tỷ lệ tiêu cực cao nhất</option>
                <option value="rating_asc">Điểm sao: Thấp → Cao</option>
                <option value="rating_desc">Điểm sao: Cao → Thấp</option>
              </select>
            </div>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="border-b border-[#EEF2F6] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                <th className="py-3 pr-4">Sản phẩm</th>
                <th className="py-3 px-3">Danh mục</th>
                <th className="py-3 px-3 text-center">Lượt ĐG</th>
                <th className="py-3 px-3">Điểm TB</th>
                <th className="py-3 px-3">Tỷ lệ Cảm xúc</th>
                <th className="py-3 px-3">Điểm mạnh nhất</th>
                <th className="py-3 px-3">Điểm bị phàn nàn</th>
                <th className="py-3 pl-3 text-right">Cửa hàng</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#EEF2F6] text-xs">
              {filteredProducts.map((row) => {
                const posW =
                  row.totalReviews > 0
                    ? Math.round((row.positiveCount / row.totalReviews) * 100)
                    : 0;
                const negW = row.negativePct;
                const neuW = Math.max(0, 100 - posW - negW);

                return (
                  <tr key={row.product.id} className="hover:bg-[#FAFBFD] transition">
                    <td className="py-3 pr-4">
                      <div className="flex items-center gap-3">
                        <img
                          src={row.product.images[0]}
                          alt={row.product.name}
                          className="w-10 h-10 rounded-xl object-cover border border-[#EEF2F6] shrink-0"
                        />
                        <div className="min-w-0">
                          <p className="font-bold text-slate-900 truncate max-w-[220px]">
                            {row.product.name}
                          </p>
                          <p className="text-[11px] text-slate-400 font-mono">
                            {row.product.sku}
                          </p>
                        </div>
                      </div>
                    </td>
                    <td className="py-3 px-3 font-medium text-slate-600">{row.categoryName}</td>
                    <td className="py-3 px-3 text-center font-extrabold text-slate-800">
                      {row.totalReviews}
                    </td>
                    <td className="py-3 px-3">
                      <div className="flex items-center gap-1.5">
                        <Star className="w-3.5 h-3.5 fill-[#EA580C] text-[#EA580C]" />
                        <span
                          className={`font-extrabold ${
                            row.avgRating > 0 && row.avgRating < 3.8
                              ? 'text-red-600'
                              : 'text-slate-900'
                          }`}
                        >
                          {row.avgRating > 0 ? row.avgRating.toFixed(1) : '—'}
                        </span>
                      </div>
                    </td>
                    <td className="py-3 px-3 min-w-[140px]">
                      {row.totalReviews > 0 ? (
                        <div>
                          <div className="w-full h-2 rounded-full bg-slate-100 overflow-hidden flex">
                            <div className="bg-[#22C55E]" style={{ width: `${posW}%` }} />
                            <div className="bg-[#94A3B8]" style={{ width: `${neuW}%` }} />
                            <div className="bg-[#EF4444]" style={{ width: `${negW}%` }} />
                          </div>
                          <p className="text-[10px] text-slate-500 mt-1">
                            <span className="text-emerald-600 font-bold">{posW}% khen</span> ·{' '}
                            <span className="text-red-500 font-bold">{negW}% chê</span>
                          </p>
                        </div>
                      ) : (
                        <span className="text-slate-400">Chưa có ĐG</span>
                      )}
                    </td>
                    <td className="py-3 px-3">
                      {row.topPraise ? (
                        <span className="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-semibold border border-emerald-200">
                          {row.topPraise}
                        </span>
                      ) : (
                        <span className="text-slate-400">—</span>
                      )}
                    </td>
                    <td className="py-3 px-3">
                      {row.topComplaint ? (
                        <span className="px-2 py-0.5 rounded-md bg-red-50 text-red-700 font-semibold border border-red-200">
                          {row.topComplaint}
                        </span>
                      ) : (
                        <span className="text-slate-400">—</span>
                      )}
                    </td>
                    <td className="py-3 pl-3 text-right">
                      <Link
                        to={`/product/${row.product.id}`}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#F7F9FB] hover:bg-[#A5E838] text-slate-700 hover:text-[#181A20] font-bold transition"
                      >
                        Xem
                        <ExternalLink className="w-3 h-3" />
                      </Link>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>

      {/* HÀNG 3: Word Cloud & Tần suất từ khóa / bằng chứng AI */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="text-base font-extrabold text-[#181A20]">
              Word Cloud & Tần suất Từ khóa / Cụm bằng chứng AI
            </h2>
            <p className="text-xs text-slate-500">
              Bấm vào bất kỳ từ khóa nào để truy xuất các phản hồi khách hàng chứa cụm từ đó
            </p>
          </div>
          {selectedKeyword && (
            <button
              type="button"
              onClick={() => setSelectedKeyword(null)}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#A5E838] text-[#181A20] text-xs font-bold"
            >
              Đang lọc: "{selectedKeyword}" ({keywordMatchingReviews.length})
              <X className="w-3.5 h-3.5" />
            </button>
          )}
        </div>

        <div className="p-5 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] flex flex-wrap items-center gap-2.5">
          {keywordCloud.map((item) => {
            const ratio = item.count / maxKeywordCount;
            const fontSize = Math.round(12 + ratio * 10);
            const active = selectedKeyword === item.keyword;
            const colorCls =
              item.sentiment === 'Positive'
                ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                : item.sentiment === 'Negative'
                ? 'bg-red-50 text-red-800 border-red-200 hover:bg-red-100'
                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100';

            return (
              <button
                key={item.keyword}
                type="button"
                onClick={() =>
                  setSelectedKeyword((cur) => (cur === item.keyword ? null : item.keyword))
                }
                style={{ fontSize: `${fontSize}px` }}
                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border font-bold transition ${
                  active ? 'ring-2 ring-[#181A20] shadow-sm' : ''
                } ${colorCls}`}
              >
                <Hash className="w-3 h-3 opacity-60" />
                <span>{item.keyword}</span>
                <span className="text-[11px] opacity-70 font-mono">({item.count})</span>
              </button>
            );
          })}
        </div>

        {selectedKeyword && (
          <div className="pt-2 space-y-2.5">
            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
              Các đánh giá gốc chứa "{selectedKeyword}" ({keywordMatchingReviews.length})
            </h3>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              {keywordMatchingReviews.map((rev) => {
                const prod = productsMap.get(rev.productId);
                return (
                  <button
                    key={rev.id}
                    type="button"
                    onClick={() => openReviewDrawer(rev.id)}
                    className="text-left p-4 rounded-2xl border border-[#EEF2F6] hover:border-slate-300 bg-white transition space-y-1.5"
                  >
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-slate-900">{rev.authorName}</span>
                      <StarRating rating={rev.rating} size="xs" />
                    </div>
                    {prod && <p className="text-[11px] text-slate-400 truncate">{prod.name}</p>}
                    <div className="text-xs text-slate-700">
                      <HighlightedText content={rev.content} pairs={rev.pairs} />
                    </div>
                  </button>
                );
              })}
            </div>
          </div>
        )}
      </section>
    </div>
  );
}
