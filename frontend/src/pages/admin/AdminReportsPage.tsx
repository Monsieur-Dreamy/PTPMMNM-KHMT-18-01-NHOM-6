import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertOctagon,
  Calendar,
  Download,
  ExternalLink,
  FileCheck2,
  Lightbulb,
  Printer,
  RotateCcw,
} from 'lucide-react';
import { useAdminOutlet } from '../../components/admin/AdminLayout';
import { HighlightedText } from '../../components/common/HighlightedText';
import { StarRating } from '../../components/common/StarRating';
import { useAnalytics } from '../../hooks/useAnalytics';
import { CATEGORIES } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';
import { SentimentType } from '../../types';
import { exportReviewsToCsv } from '../../utils/csvExport';

type TimeScope = 'ALL' | 'TODAY' | '7D' | '30D';

export function AdminReportsPage() {
  const allReviews = useAppStore((s) => s.reviews);
  const products = useAppStore((s) => s.products);
  const pushToast = useAppStore((s) => s.pushToast);
  const { openReviewDrawer } = useAdminOutlet();

  const [timeScope, setTimeScope] = useState<TimeScope>('ALL');
  const [categoryFilter, setCategoryFilter] = useState<string>('ALL');
  const [productFilter, setProductFilter] = useState<string>('ALL');
  const [sentimentFilter, setSentimentFilter] = useState<'ALL' | SentimentType>('ALL');

  const productsByCategory = useMemo(() => {
    if (categoryFilter === 'ALL') return products;
    return products.filter((p) => p.category === categoryFilter);
  }, [products, categoryFilter]);

  const filteredReviews = useMemo(() => {
    const prodMap = new Map(products.map((p) => [p.id, p]));
    const nowMs = Date.now();
    const todayStr = new Date().toISOString().slice(0, 10);

    return [...allReviews]
      .filter((r) => {
        if (timeScope === 'TODAY' && r.createdAt.slice(0, 10) !== todayStr) return false;
        if (timeScope === '7D' && (nowMs - new Date(r.createdAt).getTime()) / 86_400_000 > 7) {
          return false;
        }
        if (timeScope === '30D' && (nowMs - new Date(r.createdAt).getTime()) / 86_400_000 > 30) {
          return false;
        }
        if (categoryFilter !== 'ALL') {
          const prod = prodMap.get(r.productId);
          if (prod?.category !== categoryFilter) return false;
        }
        if (productFilter !== 'ALL' && r.productId !== productFilter) {
          return false;
        }
        if (sentimentFilter !== 'ALL' && r.overallSentiment !== sentimentFilter) {
          return false;
        }
        return true;
      })
      .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime());
  }, [allReviews, products, timeScope, categoryFilter, productFilter, sentimentFilter]);

  const { productsMap, kpis, proposals } = useAnalytics(filteredReviews);

  const handleExportCsv = () => {
    exportReviewsToCsv(filteredReviews, productsMap, 'feedia_absa_report');
    pushToast({
      type: 'success',
      title: 'Đã xuất tệp CSV (UTF-8 BOM)',
      description: `Bao gồm ${filteredReviews.length} bản ghi đánh giá & nhãn khía cạnh AI.`,
    });
  };

  const handleResetFilters = () => {
    setTimeScope('ALL');
    setCategoryFilter('ALL');
    setProductFilter('ALL');
    setSentimentFilter('ALL');
  };

  return (
    <div className="space-y-6">
      {/* Thanh Bộ lọc & Xuất báo cáo (Ẩn khi in) */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-5 space-y-4 no-print">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-base font-extrabold text-[#181A20]">
              Bộ lọc Báo cáo & Trích xuất Dữ liệu
            </h2>
            <p className="text-xs text-slate-500">
              Tự động tổng hợp KPI, bóc tách nguyên nhân gốc rễ và đề xuất giải pháp cải thiện theo phạm vi lọc
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            <button
              type="button"
              onClick={handleResetFilters}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] hover:bg-slate-200/60 text-xs font-bold text-slate-700 transition"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              Đặt lại bộ lọc
            </button>

            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#EEF2F6] bg-white hover:bg-[#F7F9FB] text-xs font-bold text-slate-800 transition"
            >
              <Printer className="w-4 h-4" />
              In báo cáo (PDF)
            </button>

            <button
              type="button"
              onClick={handleExportCsv}
              disabled={filteredReviews.length === 0}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#A5E838] hover:bg-[#95d82c] text-[#181A20] text-xs font-extrabold shadow-sm disabled:opacity-50 transition"
            >
              <Download className="w-4 h-4" />
              Xuất CSV (UTF-8 BOM)
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-2 border-t border-[#EEF2F6]">
          {/* Kỳ thời gian */}
          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
              Kỳ thời gian
            </label>
            <div className="relative">
              <Calendar className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <select
                value={timeScope}
                onChange={(e) => setTimeScope(e.target.value as TimeScope)}
                className="w-full pl-8 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
              >
                <option value="ALL">Toàn thời gian (All Time)</option>
                <option value="TODAY">Hôm nay (Today)</option>
                <option value="7D">7 ngày gần nhất</option>
                <option value="30D">30 ngày gần nhất</option>
              </select>
            </div>
          </div>

          {/* Danh mục */}
          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
              Danh mục ngành hàng
            </label>
            <select
              value={categoryFilter}
              onChange={(e) => {
                setCategoryFilter(e.target.value);
                setProductFilter('ALL');
              }}
              className="w-full px-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
            >
              <option value="ALL">Tất cả 10 danh mục</option>
              {CATEGORIES.map((c) => (
                <option key={c.slug} value={c.slug}>
                  {c.viName} ({c.name})
                </option>
              ))}
            </select>
          </div>

          {/* Sản phẩm */}
          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
              Sản phẩm cụ thể
            </label>
            <select
              value={productFilter}
              onChange={(e) => setProductFilter(e.target.value)}
              className="w-full px-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
            >
              <option value="ALL">Tất cả sản phẩm ({productsByCategory.length})</option>
              {productsByCategory.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} ({p.sku})
                </option>
              ))}
            </select>
          </div>

          {/* Sắc thái cảm xúc */}
          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
              Sắc thái cảm xúc
            </label>
            <select
              value={sentimentFilter}
              onChange={(e) => setSentimentFilter(e.target.value as 'ALL' | SentimentType)}
              className="w-full px-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
            >
              <option value="ALL">Tất cả cảm xúc</option>
              <option value="Positive">Positive (Tích cực)</option>
              <option value="Neutral">Neutral (Trung tính)</option>
              <option value="Negative">Negative (Tiêu cực)</option>
            </select>
          </div>
        </div>
      </section>

      {/* Khối Tóm tắt điều hành (Executive Summary — Hiển thị đẹp cả khi in) */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 print-card space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#EEF2F6] pb-4">
          <div className="flex items-center gap-2.5">
            <FileCheck2 className="w-5 h-5 text-[#65A30D]" />
            <div>
              <h2 className="text-lg font-extrabold text-[#181A20]">
                BÁO CÁO PHÂN TÍCH PHẢN HỒI KHÁCH HÀNG & ĐỀ XUẤT CẢI THIỆN (ABSA)
              </h2>
              <p className="text-xs text-slate-500">
                Thời điểm kết xuất: {new Date().toLocaleString('vi-VN')} · Phạm vi:{' '}
                {filteredReviews.length} phản hồi hợp lệ
              </p>
            </div>
          </div>
          <span className="text-xs font-mono font-bold px-3 py-1 rounded-full bg-[#F7F9FB] border border-[#EEF2F6] text-slate-700">
            feedia Intelligence Engine
          </span>
        </div>

        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="p-4 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6]">
            <span className="text-[11px] font-bold uppercase text-slate-400">
              Tổng phản hồi trong kỳ
            </span>
            <p className="text-2xl font-extrabold text-[#181A20] mt-1">{kpis.totalFeedback}</p>
          </div>
          <div className="p-4 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6]">
            <span className="text-[11px] font-bold uppercase text-slate-400">
              Điểm đánh giá trung bình
            </span>
            <p className="text-2xl font-extrabold text-[#EA580C] mt-1">
              {kpis.systemAvgRating} ★
            </p>
          </div>
          <div className="p-4 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6]">
            <span className="text-[11px] font-bold uppercase text-slate-400">
              Tỷ lệ Tích cực / Tiêu cực
            </span>
            <p className="text-2xl font-extrabold mt-1">
              <span className="text-emerald-600">{kpis.positivePct}%</span>
              <span className="text-slate-300 mx-1">/</span>
              <span className="text-red-500">{kpis.negativePct}%</span>
            </p>
          </div>
          <div className="p-4 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6]">
            <span className="text-[11px] font-bold uppercase text-slate-400">
              Hạng mục đề xuất cải thiện
            </span>
            <p className="text-2xl font-extrabold text-[#181A20] mt-1">{proposals.length}</p>
          </div>
        </div>
      </section>

      {/* Khối Đề xuất cải thiện tự động theo mức độ ưu tiên */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 print-card space-y-4">
        <div className="flex items-center gap-2">
          <Lightbulb className="w-5 h-5 text-[#65A30D]" />
          <div>
            <h3 className="text-base font-extrabold text-[#181A20]">
              Đề xuất Hành động & Cải thiện Chất lượng Tự động ({proposals.length})
            </h3>
            <p className="text-xs text-slate-500">
              Sắp xếp theo mức độ khẩn cấp dựa trên tỷ lệ chê và điểm sao thực tế của khách hàng
            </p>
          </div>
        </div>

        {proposals.length === 0 ? (
          <div className="p-6 rounded-2xl bg-emerald-50/60 border border-emerald-200 text-xs text-emerald-800 font-semibold">
            Không phát hiện điểm nghẽn tiêu cực đáng kể nào trong phạm vi bộ lọc hiện tại.
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {proposals.map((prop) => (
              <div
                key={prop.id}
                className="p-5 rounded-2xl border border-[#EEF2F6] bg-[#FAFBFD] flex flex-col justify-between gap-3 print-card"
              >
                <div className="space-y-2">
                  <div className="flex items-center justify-between gap-2">
                    <span
                      className={`inline-flex items-center gap-1 text-[11px] font-extrabold uppercase px-2.5 py-0.5 rounded-full ${
                        prop.priority === 'Critical'
                          ? 'bg-red-100 text-red-700'
                          : prop.priority === 'High'
                          ? 'bg-amber-100 text-amber-800'
                          : 'bg-blue-100 text-blue-700'
                      }`}
                    >
                      <AlertOctagon className="w-3 h-3" />
                      Ưu tiên: {prop.priority}
                    </span>
                    <span className="text-[11px] font-bold text-slate-400 uppercase">
                      Phạm vi: {prop.scopeType}
                    </span>
                  </div>

                  <h4 className="text-sm font-extrabold text-[#181A20]">{prop.targetName}</h4>
                  <p className="text-xs font-semibold text-slate-700">{prop.metricSummary}</p>
                  <p className="text-xs text-slate-600 bg-white p-2.5 rounded-xl border border-[#EEF2F6] italic">
                    {prop.rootCauseEvidence}
                  </p>
                </div>

                <div className="pt-2.5 border-t border-[#EEF2F6] space-y-2">
                  <p className="text-xs text-slate-800 leading-relaxed">
                    <strong className="text-[#4D7C0F]">Hành động khuyến nghị:</strong>{' '}
                    {prop.recommendedAction}
                  </p>
                  {prop.productId && (
                    <Link
                      to={`/product/${prop.productId}`}
                      className="no-print inline-flex items-center gap-1 text-xs font-bold text-slate-600 hover:text-[#181A20]"
                    >
                      Kiểm tra trang sản phẩm
                      <ExternalLink className="w-3 h-3" />
                    </Link>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </section>

      {/* Bảng Dữ liệu chi tiết */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 print-card">
        <div className="flex items-center justify-between mb-4">
          <h3 className="text-base font-extrabold text-[#181A20]">
            Bảng Dữ liệu Phản hồi Chi tiết ({filteredReviews.length} dòng)
          </h3>
          <span className="text-xs text-slate-400 no-print">
            Bấm vào dòng bất kỳ để mở ngăn phản hồi Admin
          </span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="border-b border-[#EEF2F6] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                <th className="py-3 pr-3">Ngày</th>
                <th className="py-3 px-3">Sản phẩm</th>
                <th className="py-3 px-3">Khách hàng</th>
                <th className="py-3 px-3">Sao</th>
                <th className="py-3 px-3">Nhãn Khía cạnh AI</th>
                <th className="py-3 pl-3">Nội dung & Bằng chứng (&lt;mark&gt;)</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#EEF2F6] text-xs">
              {filteredReviews.slice(0, 40).map((rev) => {
                const prod = productsMap.get(rev.productId);
                return (
                  <tr
                    key={rev.id}
                    onClick={() => openReviewDrawer(rev.id)}
                    className="hover:bg-[#FAFBFD] cursor-pointer transition align-top"
                  >
                    <td className="py-3 pr-3 whitespace-nowrap text-slate-500">
                      {new Date(rev.createdAt).toLocaleDateString('vi-VN')}
                    </td>
                    <td className="py-3 px-3 max-w-[180px]">
                      <p className="font-bold text-slate-900 truncate">
                        {prod?.name ?? rev.productId}
                      </p>
                      <p className="text-[11px] text-slate-400 font-mono">{prod?.sku}</p>
                    </td>
                    <td className="py-3 px-3 whitespace-nowrap">
                      <p className="font-semibold text-slate-800">{rev.authorName}</p>
                      <span
                        className={`text-[10px] font-bold px-1.5 py-0.5 rounded ${
                          rev.status === 'Resolved'
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-amber-100 text-amber-800'
                        }`}
                      >
                        {rev.status}
                      </span>
                    </td>
                    <td className="py-3 px-3 whitespace-nowrap">
                      <StarRating rating={rev.rating} size="xs" />
                    </td>
                    <td className="py-3 px-3 min-w-[160px]">
                      <div className="flex flex-wrap gap-1">
                        {rev.pairs.length > 0 ? (
                          rev.pairs.map((p, i) => (
                            <span
                              key={i}
                              className={`text-[10px] font-bold px-2 py-0.5 rounded border ${
                                p.sentiment === 'Positive'
                                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                  : p.sentiment === 'Negative'
                                  ? 'bg-red-50 text-red-700 border-red-200'
                                  : 'bg-slate-100 text-slate-700 border-slate-200'
                              }`}
                            >
                              {p.topic}: {p.sentiment}
                            </span>
                          ))
                        ) : (
                          <span className="text-slate-400 italic">unclassified</span>
                        )}
                      </div>
                    </td>
                    <td className="py-3 pl-3 min-w-[260px] text-slate-700">
                      <HighlightedText content={rev.content} pairs={rev.pairs} />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  );
}
