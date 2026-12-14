import {
  AlertCircle,
  CheckCircle2,
  ImagePlus,
  Loader2,
  Sparkles,
  Trash2,
  X,
} from 'lucide-react';
import { useState } from 'react';
import { useAppStore } from '../../store/useAppStore';
import { Product } from '../../types';
import {
  ReviewValidationResult,
  validateReviewSubmission,
} from '../../utils/validation';
import { StarRating } from '../common/StarRating';

interface WriteReviewModalProps {
  product: Product;
  defaultVariant: string;
  open: boolean;
  onClose: () => void;
}

const SAMPLE_PROMPTS = [
  'Máy chạy nhanh nhưng pin yếu, quay video 4K lâu khung máy hơi nóng.',
  'Chất lượng hoàn thiện xuất sắc, thiết kế đẹp sang trọng nhưng giao hàng hơi chậm.',
  'Sản phẩm dùng bình thường tạm ổn trong tầm giá, đóng gói cẩn thận.',
];

function readFileAsDataUrl(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result));
    reader.onerror = () => reject(new Error('Không đọc được tệp ảnh'));
    reader.readAsDataURL(file);
  });
}

export function WriteReviewModal({
  product,
  defaultVariant,
  open,
  onClose,
}: WriteReviewModalProps) {
  const reviews = useAppStore((s) => s.reviews);
  const orders = useAppStore((s) => s.orders);
  const getVerifiedPurchaseInfo = useAppStore((s) => s.getVerifiedPurchaseInfo);
  const submitReviewAndAnalyze = useAppStore((s) => s.submitReviewAndAnalyze);
  const pushToast = useAppStore((s) => s.pushToast);

  const purchaseInfo = getVerifiedPurchaseInfo(product.id);
  const latestCustomerName = orders[0]?.customerName ?? 'Nguyễn Minh Anh';

  const allVariantChoices = Array.from(
    new Set([
      ...purchaseInfo.purchasedVariants,
      defaultVariant,
      ...product.colors.flatMap((c) =>
        product.variantOptions.map((vo) => `${c.name} · ${vo}`)
      ),
    ])
  );

  const [authorName, setAuthorName] = useState(latestCustomerName);
  const [rating, setRating] = useState<number>(0);
  const [selectedVariant, setSelectedVariant] = useState(
    purchaseInfo.purchasedVariants[0] ?? defaultVariant
  );
  const [content, setContent] = useState('');
  const [files, setFiles] = useState<File[]>([]);
  const [previews, setPreviews] = useState<string[]>([]);
  const [fieldErrors, setFieldErrors] = useState<ReviewValidationResult['errors']>({});
  const [pipelineStep, setPipelineStep] = useState<'idle' | 'saving' | 'analyzing' | 'done'>('idle');

  if (!open) return null;

  const handleFilesSelected = async (incomingList: FileList | null) => {
    if (!incomingList || incomingList.length === 0) return;
    const incoming = Array.from(incomingList);
    const combinedFiles = [...files, ...incoming];

    // Kiểm tra ngay định dạng & kích thước ảnh <= 5MB
    const check = validateReviewSubmission(
      {
        productId: product.id,
        authorName: authorName || 'Guest',
        rating: rating || 5,
        content: content.length >= 10 ? content : 'Nội dung kiểm tra ảnh hợp lệ tạm thời',
        files: combinedFiles,
      },
      []
    );

    if (check.errors.images) {
      setFieldErrors((prev) => ({ ...prev, images: check.errors.images }));
      pushToast({
        type: 'error',
        title: 'Hình ảnh tải lên không hợp lệ',
        description: check.errors.images,
      });
      return;
    }

    const dataUrls = await Promise.all(incoming.map(readFileAsDataUrl));
    setFiles(combinedFiles);
    setPreviews((prev) => [...prev, ...dataUrls]);
    setFieldErrors((prev) => ({ ...prev, images: undefined }));
  };

  const removeImageAt = (idx: number) => {
    setFiles((prev) => prev.filter((_, i) => i !== idx));
    setPreviews((prev) => prev.filter((_, i) => i !== idx));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    // BƯỚC 3: Kiểm tra tính hợp lệ chặt chẽ trước khi lưu vào Database
    const validation = validateReviewSubmission(
      {
        productId: product.id,
        authorName,
        rating,
        content,
        files,
      },
      reviews
    );

    if (!validation.valid) {
      setFieldErrors(validation.errors);
      pushToast({
        type: 'error',
        title: 'Đánh giá chưa hợp lệ — Đã chặn lưu vào Database',
        description: validation.firstErrorMessage,
      });
      return;
    }

    setFieldErrors({});
    await submitReviewAndAnalyze({
      productId: product.id,
      authorName,
      rating,
      variantPurchased: selectedVariant,
      content,
      images: previews,
      onStepChange: (step) => setPipelineStep(step),
    });

    setPipelineStep('idle');
    onClose();
  };

  const isBusy = pipelineStep === 'saving' || pipelineStep === 'analyzing';

  return (
    <div className="fixed inset-0 z-[90] bg-black/65 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div className="bg-white rounded-2xl max-w-2xl w-full shadow-2xl border border-gray-200 overflow-hidden my-6">
        <div className="px-6 py-4 bg-[#181A20] text-white flex items-center justify-between">
          <div>
            <h2 className="font-bold text-base">Viết đánh giá sản phẩm (Write a Review)</h2>
            <p className="text-xs text-gray-300 mt-0.5 truncate">{product.name}</p>
          </div>
          <button
            type="button"
            disabled={isBusy}
            onClick={onClose}
            className="text-gray-400 hover:text-white p-1"
            aria-label="Đóng"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} noValidate className="p-6 space-y-4">
          {/* Trạng thái Đã mua hàng (Verified Purchase) từ Bước 1 */}
          <div
            className={`px-4 py-2.5 rounded-xl border text-xs flex items-center justify-between gap-2 ${
              purchaseInfo.verified
                ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'bg-amber-50 border-amber-200 text-amber-800'
            }`}
          >
            <span className="font-medium">
              {purchaseInfo.verified
                ? '✓ Tài khoản của bạn đã mua sản phẩm này — Đánh giá sẽ gắn huy hiệu "Đã mua hàng (Verified Purchase)".'
                : 'Lưu ý: Bạn chưa đặt mua sản phẩm này trong phiên hiện tại (bấm Checkout Now để nhận huy hiệu Đã mua hàng).'}
            </span>
          </div>

          {/* Chọn số sao 1 - 5 */}
          <div>
            <label className="block text-sm font-bold text-[#181A20] mb-1.5">
              1. Mức độ hài lòng của bạn (1 – 5 sao) <span className="text-red-600">*</span>
            </label>
            <div className="flex items-center gap-3">
              <StarRating
                rating={rating}
                size="lg"
                interactive
                onChange={(val) => {
                  setRating(val);
                  setFieldErrors((prev) => ({ ...prev, rating: undefined }));
                }}
              />
              <span className="text-sm font-semibold text-[#EA580C]">
                {rating > 0 ? `${rating} / 5 sao` : 'Chưa chọn sao'}
              </span>
            </div>
            {fieldErrors.rating && (
              <p className="mt-1.5 text-xs font-semibold text-red-600 flex items-center gap-1">
                <AlertCircle className="w-3.5 h-3.5" />
                {fieldErrors.rating}
              </p>
            )}
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <label className="block text-xs font-semibold text-gray-700 mb-1">
                Tên hiển thị <span className="text-red-600">*</span>
              </label>
              <input
                type="text"
                value={authorName}
                onChange={(e) => {
                  setAuthorName(e.target.value);
                  setFieldErrors((prev) => ({ ...prev, authorName: undefined }));
                }}
                placeholder="Nhập họ tên của bạn"
                className={`w-full px-3.5 py-2 text-sm border rounded-xl focus:outline-none focus:ring-2 ${
                  fieldErrors.authorName
                    ? 'border-red-500 focus:ring-red-500'
                    : 'border-gray-300 focus:ring-[#EA580C]'
                }`}
              />
              {fieldErrors.authorName && (
                <p className="mt-1 text-xs font-semibold text-red-600">{fieldErrors.authorName}</p>
              )}
            </div>

            <div>
              <label className="block text-xs font-semibold text-gray-700 mb-1">
                Phân loại sản phẩm đã trải nghiệm
              </label>
              <select
                value={selectedVariant}
                onChange={(e) => setSelectedVariant(e.target.value)}
                className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#EA580C]"
              >
                {allVariantChoices.map((v) => (
                  <option key={v} value={v}>
                    {v}
                  </option>
                ))}
              </select>
            </div>
          </div>

          {/* Nội dung nhận xét */}
          <div>
            <div className="flex items-center justify-between mb-1">
              <label className="text-sm font-bold text-[#181A20]">
                2. Nội dung nhận xét chi tiết <span className="text-red-600">*</span>
              </label>
              <span className="text-xs text-gray-400">{content.trim().length}/2000 ký tự (tối thiểu 10)</span>
            </div>
            <textarea
              rows={4}
              value={content}
              onChange={(e) => {
                setContent(e.target.value);
                setFieldErrors((prev) => ({
                  ...prev,
                  content: undefined,
                  duplicate: undefined,
                }));
              }}
              placeholder="Chia sẻ cảm nhận thực tế về chất lượng, hiệu năng, pin, đóng gói, giao hàng..."
              className={`w-full px-3.5 py-2.5 text-sm border rounded-xl focus:outline-none focus:ring-2 ${
                fieldErrors.content || fieldErrors.duplicate
                  ? 'border-red-500 focus:ring-red-500 bg-red-50/30'
                  : 'border-gray-300 focus:ring-[#EA580C]'
              }`}
            />
            {(fieldErrors.content || fieldErrors.duplicate) && (
              <p className="mt-1.5 text-xs font-semibold text-red-600 flex items-center gap-1">
                <AlertCircle className="w-3.5 h-3.5 shrink-0" />
                {fieldErrors.content || fieldErrors.duplicate}
              </p>
            )}

            {/* Gợi ý điền nhanh câu mẫu đa sắc thái để test AI */}
            <div className="mt-2 flex flex-wrap items-center gap-1.5">
              <span className="text-[11px] text-gray-400 font-medium">Mẫu thử nhanh AI:</span>
              {SAMPLE_PROMPTS.map((sample, i) => (
                <button
                  key={i}
                  type="button"
                  onClick={() => {
                    setContent(sample);
                    if (rating === 0) setRating(3);
                    setFieldErrors({});
                  }}
                  className="text-[11px] px-2 py-0.5 rounded-full bg-[#F5EFE6] hover:bg-orange-100 text-[#181A20] border border-orange-200 transition"
                >
                  Mẫu #{i + 1}
                </button>
              ))}
            </div>
          </div>

          {/* Tải lên hình ảnh thực tế */}
          <div>
            <label className="block text-sm font-bold text-[#181A20] mb-1.5">
              3. Hình ảnh thực tế (JPG, PNG, WEBP &le; 5MB, tối đa 5 ảnh)
            </label>
            <div className="flex flex-wrap items-center gap-3">
              <label className="cursor-pointer inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 border-dashed border-gray-300 hover:border-[#EA580C] bg-[#FAF9F6] text-xs font-semibold text-gray-700 transition">
                <ImagePlus className="w-4 h-4 text-[#EA580C]" />
                <span>Chọn hoặc kéo thả ảnh</span>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  multiple
                  onChange={(e) => handleFilesSelected(e.target.files)}
                  className="hidden"
                />
              </label>

              {previews.map((src, idx) => (
                <div key={idx} className="relative w-16 h-16 rounded-xl overflow-hidden border border-gray-200 group">
                  <img src={src} alt={`Preview ${idx + 1}`} className="w-full h-full object-cover" />
                  <button
                    type="button"
                    onClick={() => removeImageAt(idx)}
                    className="absolute inset-0 bg-black/55 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white transition"
                    aria-label="Xóa ảnh"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>
              ))}
            </div>
            {fieldErrors.images && (
              <p className="mt-1.5 text-xs font-semibold text-red-600 flex items-center gap-1">
                <AlertCircle className="w-3.5 h-3.5" />
                {fieldErrors.images}
              </p>
            )}
          </div>

          {/* Thanh hiển thị tiến trình 2 bước trực quan khi bấm gửi */}
          {isBusy && (
            <div className="p-3.5 rounded-xl bg-orange-50 border border-orange-200 space-y-2">
              <div className="flex items-center gap-2 text-xs font-semibold text-[#181A20]">
                {pipelineStep === 'saving' ? (
                  <Loader2 className="w-4 h-4 animate-spin text-[#EA580C]" />
                ) : (
                  <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                )}
                <span>Bước 1/2: Kiểm tra hợp lệ &amp; Lưu đánh giá vào Database (Cập nhật sao real-time)</span>
              </div>
              <div className="flex items-center gap-2 text-xs font-semibold text-[#181A20]">
                {pipelineStep === 'analyzing' ? (
                  <Loader2 className="w-4 h-4 animate-spin text-[#EA580C]" />
                ) : (
                  <Sparkles className="w-4 h-4 text-gray-400" />
                )}
                <span>Bước 2/2: Tiến trình AI Python đang phân tích cảm xúc &amp; bóc tách khía cạnh (/v1/analyze)</span>
              </div>
            </div>
          )}

          <div className="flex items-center justify-end gap-2.5 pt-2 border-t border-gray-100">
            <button
              type="button"
              disabled={isBusy}
              onClick={onClose}
              className="px-4 py-2.5 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50"
            >
              Đóng
            </button>
            <button
              type="submit"
              disabled={isBusy}
              className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white text-sm font-bold shadow-md disabled:opacity-60 transition"
            >
              {isBusy ? (
                <>
                  <Loader2 className="w-4 h-4 animate-spin" />
                  Đang xử lý...
                </>
              ) : (
                <>
                  <Sparkles className="w-4 h-4" />
                  Gửi đánh giá &amp; Phân tích AI
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
