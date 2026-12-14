import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertCircle,
  BadgeCheck,
  CheckCircle2,
  Clock,
  ExternalLink,
  MessageSquareReply,
  RefreshCw,
  Send,
  Sparkles,
  Tag,
  X,
} from 'lucide-react';
import { useAppStore } from '../../store/useAppStore';
import { SentimentType } from '../../types';
import { HighlightedText } from '../common/HighlightedText';
import { ImageLightbox } from '../common/ImageLightbox';
import { StarRating } from '../common/StarRating';

interface FeedbackDrawerProps {
  reviewId: string | null;
  onClose: () => void;
}

function sentimentBadgeStyle(sentiment: SentimentType): string {
  if (sentiment === 'Positive') {
    return 'bg-emerald-50 text-emerald-700 border-emerald-200';
  }
  if (sentiment === 'Negative') {
    return 'bg-red-50 text-red-700 border-red-200';
  }
  return 'bg-slate-100 text-slate-700 border-slate-200';
}

export function FeedbackDrawer({ reviewId, onClose }: FeedbackDrawerProps) {
  const reviews = useAppStore((s) => s.reviews);
  const products = useAppStore((s) => s.products);
  const setReviewWorkflowStatus = useAppStore((s) => s.setReviewWorkflowStatus);
  const submitAdminReply = useAppStore((s) => s.submitAdminReply);
  const retryAiForReview = useAppStore((s) => s.retryAiForReview);

  const review = reviewId ? reviews.find((r) => r.id === reviewId) ?? null : null;
  const product = review ? products.find((p) => p.id === review.productId) ?? null : null;

  const [replyDraft, setReplyDraft] = useState('');
  const [lightboxSrc, setLightboxSrc] = useState<string | null>(null);

  useEffect(() => {
    if (review) {
      setReplyDraft(review.adminReply?.text ?? '');
    } else {
      setReplyDraft('');
    }
  }, [review?.id, review?.adminReply?.text]);

  useEffect(() => {
    if (!reviewId) return;
    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !lightboxSrc) {
        onClose();
      }
    };
    window.addEventListener('keydown', handleKey);
    return () => window.removeEventListener('keydown', handleKey);
  }, [reviewId, lightboxSrc, onClose]);

  if (!review) return null;

  const isAnalyzing = review.aiStatus === 'analyzing';

  const handleReplySubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!replyDraft.trim()) return;
    submitAdminReply(review.id, replyDraft);
  };

  return (
    <>
      <div
        className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex justify-end no-print"
        onClick={onClose}
      >
        <aside
          className="w-full max-w-xl bg-white h-full shadow-2xl border-l border-[#EEF2F6] flex flex-col overflow-hidden"
          onClick={(e) => e.stopPropagation()}
          aria-label="Chi tiết phản hồi khách hàng"
        >
          {/* Header */}
          <div className="px-6 py-4 border-b border-[#EEF2F6] flex items-center justify-between bg-[#F7F9FB]">
            <div className="flex items-center gap-3">
              <img
                src={review.authorAvatar}
                alt={review.authorName}
                className="w-10 h-10 rounded-full object-cover border border-[#EEF2F6]"
              />
              <div>
                <div className="flex items-center gap-2">
                  <h3 className="font-bold text-slate-900 text-sm">{review.authorName}</h3>
                  {review.verifiedPurchase && (
                    <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                      <BadgeCheck className="w-3.5 h-3.5" />
                      Đã mua hàng
                    </span>
                  )}
                </div>
                <p className="text-xs text-slate-500">
                  Mã: <span className="font-mono">{review.id}</span> ·{' '}
                  {new Date(review.createdAt).toLocaleString('vi-VN')}
                </p>
              </div>
            </div>

            <button
              type="button"
              onClick={onClose}
              className="p-2 rounded-xl text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 transition"
              aria-label="Đóng ngăn chi tiết"
            >
              <X className="w-5 h-5" />
            </button>
          </div>

          {/* Body */}
          <div className="flex-1 overflow-y-auto p-6 space-y-6">
            {/* Trạng thái xử lý & Cảm xúc tổng quát */}
            <div className="flex flex-wrap items-center justify-between gap-3 bg-[#F7F9FB] p-3.5 rounded-2xl border border-[#EEF2F6]">
              <div className="flex items-center gap-2">
                <span
                  className={`inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full border ${sentimentBadgeStyle(
                    review.overallSentiment
                  )}`}
                >
                  <span
                    className={`w-2 h-2 rounded-full ${
                      review.overallSentiment === 'Positive'
                        ? 'bg-[#22C55E]'
                        : review.overallSentiment === 'Negative'
                        ? 'bg-[#EF4444]'
                        : 'bg-[#94A3B8]'
                    }`}
                  />
                  {review.overallSentiment}
                </span>
                <StarRating rating={review.rating} size="sm" />
                <span className="text-xs font-semibold text-slate-700">({review.rating}/5)</span>
              </div>

              <div className="inline-flex rounded-xl bg-white p-1 border border-[#EEF2F6]">
                <button
                  type="button"
                  onClick={() => setReviewWorkflowStatus(review.id, 'Pending')}
                  className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold transition ${
                    review.status === 'Pending'
                      ? 'bg-amber-100 text-amber-900'
                      : 'text-slate-500 hover:text-slate-800'
                  }`}
                >
                  <Clock className="w-3.5 h-3.5" />
                  Pending
                </button>
                <button
                  type="button"
                  onClick={() => setReviewWorkflowStatus(review.id, 'Resolved')}
                  className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold transition ${
                    review.status === 'Resolved'
                      ? 'bg-[#A5E838] text-[#181A20]'
                      : 'text-slate-500 hover:text-slate-800'
                  }`}
                >
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  Resolved
                </button>
              </div>
            </div>

            {/* Sản phẩm liên kết */}
            {product && (
              <div className="flex items-center justify-between gap-3 p-3.5 rounded-2xl border border-[#EEF2F6] bg-white">
                <div className="flex items-center gap-3 min-w-0">
                  <img
                    src={product.images[0]}
                    alt={product.name}
                    className="w-14 h-14 rounded-xl object-cover border border-[#EEF2F6] shrink-0"
                  />
                  <div className="min-w-0">
                    <p className="text-xs text-slate-400 font-medium">
                      {product.brand} · SKU: {product.sku}
                    </p>
                    <h4 className="text-sm font-bold text-slate-900 truncate">{product.name}</h4>
                    <p className="text-xs text-slate-500 truncate">
                      Phân loại mua: <span className="font-medium text-slate-700">{review.variantPurchased}</span>
                    </p>
                  </div>
                </div>
                <Link
                  to={`/product/${product.id}`}
                  className="shrink-0 inline-flex items-center gap-1 text-xs font-semibold text-slate-700 hover:text-[#181A20] bg-[#F7F9FB] hover:bg-[#A5E838] px-3 py-2 rounded-xl border border-[#EEF2F6] transition"
                >
                  Mở SP
                  <ExternalLink className="w-3.5 h-3.5" />
                </Link>
              </div>
            )}

            {/* Nội dung gốc kèm <mark> tô đậm bằng chứng AI */}
            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Nội dung phản hồi & Bằng chứng AI (&lt;mark&gt;)
                </h4>
                <span className="text-[11px] text-slate-400">
                  Xanh: Khen · Đỏ: Chê · Vàng: Trung tính
                </span>
              </div>
              <div className="p-4 rounded-2xl border border-[#EEF2F6] bg-[#FAFBFD] text-sm text-slate-800">
                <HighlightedText content={review.content} pairs={review.pairs} />
              </div>
            </div>

            {/* Ảnh đính kèm từ khách hàng */}
            {review.images.length > 0 && (
              <div className="space-y-2">
                <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Ảnh thực tế khách hàng đính kèm ({review.images.length})
                </h4>
                <div className="grid grid-cols-3 sm:grid-cols-4 gap-2.5">
                  {review.images.map((img, i) => (
                    <button
                      key={i}
                      type="button"
                      onClick={() => setLightboxSrc(img)}
                      className="group relative aspect-square rounded-xl overflow-hidden border border-[#EEF2F6] bg-slate-100"
                    >
                      <img
                        src={img}
                        alt={`Ảnh đánh giá ${i + 1}`}
                        className="w-full h-full object-cover group-hover:scale-105 transition duration-200"
                      />
                    </button>
                  ))}
                </div>
              </div>
            )}

            {/* Kết quả bóc tách khía cạnh ABSA từ tiến trình Python AI */}
            <div className="space-y-3">
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                  <Sparkles className="w-4 h-4 text-[#65A30D]" />
                  <h4 className="text-xs font-bold uppercase tracking-wider text-slate-600">
                    Bóc tách Khía cạnh & Cảm xúc (ABSA Engine)
                  </h4>
                </div>
                <button
                  type="button"
                  disabled={isAnalyzing}
                  onClick={() => retryAiForReview(review.id)}
                  className="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-xl border border-[#EEF2F6] bg-white hover:bg-[#F7F9FB] text-slate-700 disabled:opacity-50 transition"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${isAnalyzing ? 'animate-spin' : ''}`} />
                  {isAnalyzing ? 'Đang phân tích...' : 'Phân tích lại AI'}
                </button>
              </div>

              {review.aiError && (
                <div className="p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700 flex items-start gap-2">
                  <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                  <div>
                    <p className="font-semibold">Tiến trình AI báo lỗi:</p>
                    <p>{review.aiError}</p>
                  </div>
                </div>
              )}

              {review.pairs.length > 0 ? (
                <div className="space-y-2">
                  {review.pairs.map((pair, idx) => (
                    <div
                      key={`${pair.topic}-${pair.sentiment}-${idx}`}
                      className="p-3 rounded-xl border border-[#EEF2F6] bg-white flex flex-col gap-1.5"
                    >
                      <div className="flex items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1.5 text-xs font-bold text-slate-800">
                          <Tag className="w-3.5 h-3.5 text-slate-400" />
                          {pair.topic}
                        </span>
                        <span
                          className={`text-[11px] font-bold px-2.5 py-0.5 rounded-full border ${sentimentBadgeStyle(
                            pair.sentiment
                          )}`}
                        >
                          {pair.sentiment}
                        </span>
                      </div>
                      <p className="text-xs text-slate-600">
                        Bằng chứng gốc:{' '}
                        <span className="font-medium text-slate-900">"{pair.evidence}"</span>
                        {pair.start !== null && pair.end !== null && (
                          <span className="ml-1.5 font-mono text-[11px] text-slate-400">
                            [{pair.start}:{pair.end}]
                          </span>
                        )}
                      </p>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="p-4 rounded-xl border border-dashed border-slate-200 text-xs text-slate-500 text-center">
                  Chưa tách được cặp khía cạnh cụ thể (`unclassified`). Bạn có thể bấm{' '}
                  <span className="font-semibold">Phân tích lại AI</span> để gọi `/v1/analyze`.
                </div>
              )}

              {review.aiProvider && (
                <p className="text-[11px] text-slate-400">
                  Engine: <span className="font-mono text-slate-600">{review.aiProvider}</span> · Model:{' '}
                  <span className="font-mono text-slate-600">{review.aiModel ?? 'default'}</span>
                </p>
              )}
            </div>

            {/* Phản hồi của Admin đồng bộ ngược ra Giao diện 2 */}
            <form onSubmit={handleReplySubmit} className="space-y-3 pt-2 border-t border-[#EEF2F6]">
              <div className="flex items-center justify-between">
                <label
                  htmlFor="admin-reply-input"
                  className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-600"
                >
                  <MessageSquareReply className="w-4 h-4 text-slate-500" />
                  Phản hồi chính thức từ Cửa hàng (Hiển thị trên trang Sản phẩm)
                </label>
                {review.adminReply && (
                  <span className="text-[11px] text-emerald-600 font-medium">
                    Đã trả lời {new Date(review.adminReply.repliedAt).toLocaleDateString('vi-VN')}
                  </span>
                )}
              </div>

              <textarea
                id="admin-reply-input"
                rows={3}
                value={replyDraft}
                onChange={(e) => setReplyDraft(e.target.value)}
                placeholder="Nhập lời cảm ơn hoặc hướng giải quyết bảo hành/đổi trả cho khách hàng..."
                className="w-full rounded-2xl border border-[#EEF2F6] bg-[#F7F9FB] focus:bg-white px-4 py-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838] transition"
              />

              <div className="flex items-center justify-end gap-2">
                <button
                  type="submit"
                  disabled={!replyDraft.trim()}
                  className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#A5E838] hover:bg-[#96d92b] text-[#181A20] font-bold text-xs shadow-sm disabled:opacity-50 transition"
                >
                  <Send className="w-3.5 h-3.5" />
                  {review.adminReply ? 'Cập nhật phản hồi & Resolved' : 'Gửi phản hồi & Đánh dấu Resolved'}
                </button>
              </div>
            </form>
          </div>
        </aside>
      </div>

      <ImageLightbox src={lightboxSrc} onClose={() => setLightboxSrc(null)} />
    </>
  );
}
