import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ExternalLink,
  GitFork,
  Info,
  Layers,
  MessageSquareReply,
  Search,
  X,
} from 'lucide-react';
import { useAdminOutlet } from '../../components/admin/AdminLayout';
import { HighlightedText } from '../../components/common/HighlightedText';
import { StarRating } from '../../components/common/StarRating';
import { useAnalytics } from '../../hooks/useAnalytics';
import { useAppStore } from '../../store/useAppStore';
import { SentimentType } from '../../types';

interface SelectedCell {
  topic: string; // '__UNCLASSIFIED__' cho câu chưa phân loại khía cạnh
  sentiment: SentimentType | 'ALL';
}

export function AdminClustersPage() {
  const reviews = useAppStore((s) => s.reviews);
  const { openReviewDrawer } = useAdminOutlet();
  const { productsMap, clusters } = useAnalytics();

  const [topicQuery, setTopicQuery] = useState('');
  const [selectedCell, setSelectedCell] = useState<SelectedCell | null>(() => {
    const firstNeg = clusters.find((c) => c.negative > 0);
    if (firstNeg) return { topic: firstNeg.topic, sentiment: 'Negative' };
    if (clusters[0]) return { topic: clusters[0].topic, sentiment: 'ALL' };
    return null;
  });

  const unclassifiedReviews = useMemo(
    () => reviews.filter((r) => r.pairs.length === 0),
    [reviews]
  );

  const multiAspectCount = useMemo(
    () =>
      reviews.filter((r) => {
        const hasPos = r.pairs.some((p) => p.sentiment === 'Positive');
        const hasNeg = r.pairs.some((p) => p.sentiment === 'Negative');
        return hasPos && hasNeg;
      }).length,
    [reviews]
  );

  const visibleClusters = useMemo(() => {
    const q = topicQuery.trim().toLowerCase();
    if (!q) return clusters;
    return clusters.filter((c) => c.topic.toLowerCase().includes(q));
  }, [clusters, topicQuery]);

  const tracedReviews = useMemo(() => {
    if (!selectedCell) return [];
    if (selectedCell.topic === '__UNCLASSIFIED__') {
      return unclassifiedReviews;
    }
    return reviews.filter((r) =>
      r.pairs.some(
        (p) =>
          p.topic === selectedCell.topic &&
          (selectedCell.sentiment === 'ALL' || p.sentiment === selectedCell.sentiment)
      )
    );
  }, [selectedCell, reviews, unclassifiedReviews]);

  const totalMentionsAll = useMemo(
    () => clusters.reduce((s, c) => s + c.totalMentions, 0),
    [clusters]
  );

  return (
    <div className="space-y-6">
      {/* Banner giải thích quy tắc nghiệp vụ ABSA */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-start gap-3.5 max-w-3xl">
          <div className="w-10 h-10 rounded-xl bg-[#A5E838] flex items-center justify-center shrink-0 mt-0.5">
            <GitFork className="w-5 h-5 text-[#181A20]" />
          </div>
          <div>
            <h2 className="text-sm sm:text-base font-extrabold text-[#181A20]">
              Ma trận Cụm Khía cạnh × Cảm xúc & Truy nguồn Câu gốc (ABSA Traceability)
            </h2>
            <p className="text-xs text-slate-600 mt-0.5 leading-relaxed">
              Các câu nhận xét đa sắc thái (ví dụ:{' '}
              <span className="font-semibold text-slate-800">
                "Máy chạy nhanh nhưng pin yếu"
              </span>
              ) được tiến trình AI tách độc lập thành từng cặp{' '}
              <code className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-800">
                (Khía cạnh, Cảm xúc, Bằng chứng)
              </code>{' '}
              thay vì gộp chung thành Trung tính. <strong>Bấm vào bất kỳ ô số đếm nào</strong> để
              mở danh sách câu nhận xét gốc tạo nên con số đó.
            </p>
          </div>
        </div>

        <div className="flex items-center gap-3 text-xs">
          <div className="px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-center">
            <span className="block text-lg font-extrabold text-[#181A20]">{clusters.length}</span>
            <span className="text-slate-500 font-semibold">Khía cạnh</span>
          </div>
          <div className="px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-center">
            <span className="block text-lg font-extrabold text-emerald-600">
              {totalMentionsAll}
            </span>
            <span className="text-slate-500 font-semibold">Cặp nhãn AI</span>
          </div>
          <div className="px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-center">
            <span className="block text-lg font-extrabold text-amber-600">
              {multiAspectCount}
            </span>
            <span className="text-slate-500 font-semibold">Câu vừa khen vừa chê</span>
          </div>
        </div>
      </section>

      {/* Bảng Ma trận Khía cạnh x Cảm xúc */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6">
        <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
          <div className="flex items-center gap-2">
            <Layers className="w-4 h-4 text-slate-700" />
            <h3 className="text-base font-extrabold text-[#181A20]">
              Bảng Tổng hợp Số đếm theo Khía cạnh (Bấm vào ô số đếm để truy nguồn)
            </h3>
          </div>

          <div className="flex items-center gap-2.5">
            <div className="relative">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={topicQuery}
                onChange={(e) => setTopicQuery(e.target.value)}
                placeholder="Lọc tên khía cạnh..."
                className="pl-8 pr-3 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs focus:outline-none focus:bg-white focus:ring-2 focus:ring-[#A5E838]"
              />
            </div>

            {unclassifiedReviews.length > 0 && (
              <button
                type="button"
                onClick={() =>
                  setSelectedCell({ topic: '__UNCLASSIFIED__', sentiment: 'ALL' })
                }
                className={`px-3 py-2 rounded-xl text-xs font-bold border transition ${
                  selectedCell?.topic === '__UNCLASSIFIED__'
                    ? 'bg-[#181A20] text-white border-[#181A20]'
                    : 'bg-[#F7F9FB] text-slate-600 border-[#EEF2F6] hover:text-slate-900'
                }`}
              >
                Chưa gán khía cạnh ({unclassifiedReviews.length})
              </button>
            )}
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="border-b border-[#EEF2F6] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                <th className="py-3 pr-4">Cụm Khía cạnh (Topic)</th>
                <th className="py-3 px-3">Tỷ trọng lượt nhắc</th>
                <th className="py-3 px-3 text-center">Khen (Positive)</th>
                <th className="py-3 px-3 text-center">Trung tính (Neutral)</th>
                <th className="py-3 px-3 text-center">Chê (Negative)</th>
                <th className="py-3 pl-3 text-center">Tổng lượt nhắc</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#EEF2F6] text-xs">
              {visibleClusters.map((row) => {
                const isActive = (sent: SentimentType | 'ALL') =>
                  selectedCell?.topic === row.topic && selectedCell?.sentiment === sent;

                return (
                  <tr key={row.topic} className="hover:bg-[#FAFBFD] transition">
                    <td className="py-3 pr-4">
                      <div className="flex items-center gap-2.5">
                        <span
                          className="w-2 h-6 rounded-full shrink-0"
                          style={{ backgroundColor: row.color }}
                        />
                        <span className="font-extrabold text-slate-900 text-sm">
                          {row.topic}
                        </span>
                      </div>
                    </td>

                    <td className="py-3 px-3 min-w-[170px]">
                      <div className="flex items-center gap-2.5">
                        <div className="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden flex">
                          <div
                            className="bg-[#22C55E]"
                            style={{
                              width: `${Math.round((row.positive / row.totalMentions) * 100)}%`,
                            }}
                          />
                          <div
                            className="bg-[#94A3B8]"
                            style={{
                              width: `${Math.round((row.neutral / row.totalMentions) * 100)}%`,
                            }}
                          />
                          <div
                            className="bg-[#EF4444]"
                            style={{
                              width: `${Math.round((row.negative / row.totalMentions) * 100)}%`,
                            }}
                          />
                        </div>
                        <span className="w-10 text-right font-bold text-slate-600">
                          {row.sharePct}%
                        </span>
                      </div>
                    </td>

                    {/* Ô số đếm Positive */}
                    <td className="py-2.5 px-3 text-center">
                      <button
                        type="button"
                        disabled={row.positive === 0}
                        onClick={() =>
                          setSelectedCell({ topic: row.topic, sentiment: 'Positive' })
                        }
                        className={`min-w-[64px] px-3 py-1.5 rounded-xl font-extrabold transition ${
                          isActive('Positive')
                            ? 'bg-[#22C55E] text-white shadow-sm ring-2 ring-emerald-300'
                            : row.positive > 0
                            ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 cursor-pointer'
                            : 'bg-slate-50 text-slate-300 cursor-not-allowed'
                        }`}
                      >
                        {row.positive}
                      </button>
                    </td>

                    {/* Ô số đếm Neutral */}
                    <td className="py-2.5 px-3 text-center">
                      <button
                        type="button"
                        disabled={row.neutral === 0}
                        onClick={() =>
                          setSelectedCell({ topic: row.topic, sentiment: 'Neutral' })
                        }
                        className={`min-w-[64px] px-3 py-1.5 rounded-xl font-extrabold transition ${
                          isActive('Neutral')
                            ? 'bg-slate-700 text-white shadow-sm ring-2 ring-slate-300'
                            : row.neutral > 0
                            ? 'bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer'
                            : 'bg-slate-50 text-slate-300 cursor-not-allowed'
                        }`}
                      >
                        {row.neutral}
                      </button>
                    </td>

                    {/* Ô số đếm Negative */}
                    <td className="py-2.5 px-3 text-center">
                      <button
                        type="button"
                        disabled={row.negative === 0}
                        onClick={() =>
                          setSelectedCell({ topic: row.topic, sentiment: 'Negative' })
                        }
                        className={`min-w-[64px] px-3 py-1.5 rounded-xl font-extrabold transition ${
                          isActive('Negative')
                            ? 'bg-[#EF4444] text-white shadow-sm ring-2 ring-red-300'
                            : row.negative > 0
                            ? 'bg-red-50 text-red-700 hover:bg-red-100 cursor-pointer'
                            : 'bg-slate-50 text-slate-300 cursor-not-allowed'
                        }`}
                      >
                        {row.negative}
                      </button>
                    </td>

                    {/* Ô số đếm Total */}
                    <td className="py-2.5 pl-3 text-center">
                      <button
                        type="button"
                        onClick={() => setSelectedCell({ topic: row.topic, sentiment: 'ALL' })}
                        className={`min-w-[64px] px-3 py-1.5 rounded-xl font-extrabold transition ${
                          isActive('ALL')
                            ? 'bg-[#A5E838] text-[#181A20] shadow-sm ring-2 ring-[#181A20]'
                            : 'bg-[#F7F9FB] text-slate-800 hover:bg-[#A5E838]/40 border border-[#EEF2F6]'
                        }`}
                      >
                        {row.totalMentions}
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>

      {/* Khu vực hiển thị danh sách Câu nhận xét gốc truy nguồn từ ô số đếm */}
      {selectedCell && (
        <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-[#EEF2F6]">
            <div className="flex items-center gap-2.5">
              <Info className="w-5 h-5 text-[#65A30D]" />
              <div>
                <h3 className="text-base font-extrabold text-[#181A20]">
                  Truy nguồn Câu nhận xét gốc:{' '}
                  {selectedCell.topic === '__UNCLASSIFIED__' ? (
                    <span>Chưa phân loại khía cạnh ({tracedReviews.length} câu)</span>
                  ) : (
                    <span>
                      {selectedCell.sentiment === 'Positive'
                        ? 'Khen '
                        : selectedCell.sentiment === 'Negative'
                        ? 'Chê '
                        : selectedCell.sentiment === 'Neutral'
                        ? 'Trung tính về '
                        : 'Tất cả nhận xét về '}
                      <span className="underline decoration-[#A5E838] decoration-4">
                        "{selectedCell.topic}"
                      </span>{' '}
                      ({tracedReviews.length} câu)
                    </span>
                  )}
                </h3>
                <p className="text-xs text-slate-500">
                  Cụm từ bằng chứng (`evidence`) được tô đậm trực tiếp bằng thẻ &lt;mark&gt; bên dưới
                </p>
              </div>
            </div>

            <button
              type="button"
              onClick={() => setSelectedCell(null)}
              className="inline-flex items-center gap-1 text-xs font-bold px-3 py-1.5 rounded-xl bg-[#F7F9FB] hover:bg-slate-200/70 text-slate-700"
            >
              <X className="w-3.5 h-3.5" />
              Đóng truy nguồn
            </button>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            {tracedReviews.map((rev) => {
              const prod = productsMap.get(rev.productId);
              const matchingPairs =
                selectedCell.topic === '__UNCLASSIFIED__'
                  ? []
                  : rev.pairs.filter(
                      (p) =>
                        p.topic === selectedCell.topic &&
                        (selectedCell.sentiment === 'ALL' ||
                          p.sentiment === selectedCell.sentiment)
                    );

              return (
                <div
                  key={rev.id}
                  className="p-4 rounded-2xl border border-[#EEF2F6] bg-[#FAFBFD] flex flex-col justify-between gap-3"
                >
                  <div className="space-y-2.5">
                    <div className="flex items-center justify-between gap-2">
                      <div className="flex items-center gap-2.5 min-w-0">
                        <img
                          src={rev.authorAvatar}
                          alt={rev.authorName}
                          className="w-8 h-8 rounded-full object-cover border border-[#EEF2F6]"
                        />
                        <div className="min-w-0">
                          <p className="text-xs font-bold text-slate-900 truncate">
                            {rev.authorName}
                          </p>
                          <p className="text-[11px] text-slate-400">
                            {new Date(rev.createdAt).toLocaleDateString('vi-VN')}
                          </p>
                        </div>
                      </div>
                      <StarRating rating={rev.rating} size="xs" />
                    </div>

                    {prod && (
                      <div className="flex items-center justify-between text-xs bg-white px-3 py-1.5 rounded-xl border border-[#EEF2F6]">
                        <span className="font-semibold text-slate-700 truncate">
                          {prod.name}
                        </span>
                        <Link
                          to={`/product/${prod.id}`}
                          className="shrink-0 ml-2 inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 hover:text-[#181A20]"
                        >
                          SP
                          <ExternalLink className="w-3 h-3" />
                        </Link>
                      </div>
                    )}

                    <div className="text-sm text-slate-800 bg-white p-3.5 rounded-xl border border-[#EEF2F6]">
                      <HighlightedText content={rev.content} pairs={rev.pairs} />
                    </div>

                    {matchingPairs.length > 0 && (
                      <div className="flex flex-wrap gap-1.5">
                        {matchingPairs.map((mp, idx) => (
                          <span
                            key={idx}
                            className={`text-[11px] font-bold px-2.5 py-1 rounded-lg border ${
                              mp.sentiment === 'Positive'
                                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                : mp.sentiment === 'Negative'
                                ? 'bg-red-50 text-red-800 border-red-200'
                                : 'bg-amber-50 text-amber-800 border-amber-200'
                            }`}
                          >
                            {mp.topic} ({mp.sentiment}): "{mp.evidence}"
                          </span>
                        ))}
                      </div>
                    )}
                  </div>

                  <div className="flex items-center justify-between pt-2 border-t border-[#EEF2F6]">
                    <span
                      className={`text-[11px] font-bold px-2 py-0.5 rounded-full ${
                        rev.status === 'Resolved'
                          ? 'bg-emerald-50 text-emerald-700'
                          : 'bg-amber-100 text-amber-800'
                      }`}
                    >
                      {rev.status}
                    </span>

                    <button
                      type="button"
                      onClick={() => openReviewDrawer(rev.id)}
                      className="inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1.5 rounded-xl bg-[#A5E838] hover:bg-[#95d82c] text-[#181A20] transition"
                    >
                      <MessageSquareReply className="w-3.5 h-3.5" />
                      Chi tiết & Phản hồi
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
        </section>
      )}
    </div>
  );
}
