import {
  ArrowUpRight,
  CheckCircle2,
  ChevronDown,
  Heart,
  Image as ImageIcon,
  MessageSquareReply,
  Minus,
  PenLine,
  Plus,
  RefreshCw,
  Search,
  ShieldCheck,
  ShoppingBag,
  Sparkles,
  ThumbsUp,
  ZoomIn,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { HighlightedText } from '../../components/common/HighlightedText';
import { ImageLightbox } from '../../components/common/ImageLightbox';
import { StarRating } from '../../components/common/StarRating';
import { ProductCard } from '../../components/store/ProductCard';
import { WriteReviewModal } from '../../components/store/WriteReviewModal';
import { useProductRatingsMap } from '../../hooks/useAnalytics';
import { CATEGORY_MAP } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';
import { discountPercent, formatCurrency } from '../../utils/currency';

const STORE_FAQS = [
  {
    q: 'How does the Verified Purchase & AI Aspect Review system work?',
    a: 'When you complete an order via Add To Cart or Checkout Now, our store records your order and unlocks the Verified Purchase badge. Every review you submit is analyzed in real time by our Python FastAPI ABSA engine (/v1/analyze) to highlight exact aspect evidence without merging mixed praise and criticism.',
  },
  {
    q: 'What is your return and warranty policy?',
    a: 'All products include a 30-day hassle-free return window and official manufacturer warranty (up to 5 years on PeakGear backpacks and 12 months on Apple/Sony electronics).',
  },
  {
    q: 'Can I upload real product photos with my review?',
    a: 'Yes! You can attach up to 5 real photos (JPG, PNG or WEBP up to 5MB each) directly inside the Write a Review form.',
  },
];

export function ProductDetailPage() {
  const { id } = useParams<{ id: string }>();
  const products = useAppStore((s) => s.products);
  const allReviews = useAppStore((s) => s.reviews);
  const currency = useAppStore((s) => s.currency);
  const wishlist = useAppStore((s) => s.wishlist);
  const toggleWishlist = useAppStore((s) => s.toggleWishlist);
  const addToCart = useAppStore((s) => s.addToCart);
  const openDirectCheckout = useAppStore((s) => s.openDirectCheckout);
  const getVerifiedPurchaseInfo = useAppStore((s) => s.getVerifiedPurchaseInfo);
  const toggleHelpfulReview = useAppStore((s) => s.toggleHelpfulReview);
  const retryAiForReview = useAppStore((s) => s.retryAiForReview);
  const pushToast = useAppStore((s) => s.pushToast);
  const ratingsMap = useProductRatingsMap();

  const product = products.find((p) => p.id === id) ?? products[0];
  const categoryInfo = CATEGORY_MAP[product.category];
  const ratingStats = ratingsMap.get(product.id);

  const [activeImageIdx, setActiveImageIdx] = useState(0);
  const [selectedColor, setSelectedColor] = useState(product.colors[0]?.name ?? 'Default');
  const [selectedVariant, setSelectedVariant] = useState(product.variantOptions[0] ?? 'Standard');
  const [quantity, setQuantity] = useState(1);
  const [openAccordion, setOpenAccordion] = useState<'desc' | 'spec' | 'feat'>('desc');
  const [lightboxSrc, setLightboxSrc] = useState<string | null>(null);
  const [writeModalOpen, setWriteModalOpen] = useState(false);

  // Bộ lọc khối RATING & REVIEWS
  const [starFilter, setStarFilter] = useState<number>(0);
  const [onlyWithPhotos, setOnlyWithPhotos] = useState(false);
  const [reviewQuery, setReviewQuery] = useState('');
  const [visibleCount, setVisibleCount] = useState(6);
  const [openFaqIdx, setOpenFaqIdx] = useState<number | null>(0);
  const [subscriberEmail, setSubscriberEmail] = useState('');

  useEffect(() => {
    setActiveImageIdx(0);
    setSelectedColor(product.colors[0]?.name ?? 'Default');
    setSelectedVariant(product.variantOptions[0] ?? 'Standard');
    setQuantity(1);
    setStarFilter(0);
    setOnlyWithPhotos(false);
    setReviewQuery('');
    setVisibleCount(6);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }, [product.id, product.colors, product.variantOptions]);

  const productReviews = useMemo(
    () => allReviews.filter((r) => r.productId === product.id),
    [allReviews, product.id]
  );

  const filteredReviews = useMemo(() => {
    const kw = reviewQuery.trim().toLowerCase();
    return productReviews.filter((r) => {
      if (starFilter > 0 && Math.round(r.rating) !== starFilter) return false;
      if (onlyWithPhotos && r.images.length === 0) return false;
      if (kw) {
        const hay = `${r.content} ${r.authorName} ${r.pairs
          .map((p) => `${p.topic} ${p.evidence}`)
          .join(' ')}`.toLowerCase();
        if (!hay.includes(kw)) return false;
      }
      return true;
    });
  }, [productReviews, starFilter, onlyWithPhotos, reviewQuery]);

  const recommendedProducts = useMemo(() => {
    const sameCat = products.filter(
      (p) => p.category === product.category && p.id !== product.id
    );
    const others = products.filter(
      (p) => p.category !== product.category && p.id !== product.id
    );
    return [...sameCat, ...others].slice(0, 4);
  }, [products, product.category, product.id]);

  const avgRating = ratingStats?.avgRating ?? 0;
  const totalReviews = ratingStats?.totalReviews ?? 0;
  const starCounts = ratingStats?.starCounts ?? { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 };
  const discount = discountPercent(product.price, product.originalPrice);
  const isWished = wishlist.includes(product.id);
  const purchaseInfo = getVerifiedPurchaseInfo(product.id);

  const handleAddToCart = () => {
    addToCart({
      productId: product.id,
      quantity,
      selectedColor,
      selectedVariant,
    });
  };

  const handleCheckoutNow = () => {
    openDirectCheckout({
      productId: product.id,
      quantity,
      selectedColor,
      selectedVariant,
    });
  };

  const handleSubscribe = (e: React.FormEvent) => {
    e.preventDefault();
    if (!subscriberEmail.trim()) return;
    pushToast({
      type: 'success',
      title: 'Đăng ký nhận bản tin thành công!',
      description: `Ưu đãi mới nhất sẽ được gửi tới ${subscriberEmail.trim()}.`,
    });
    setSubscriberEmail('');
  };

  return (
    <div className="bg-[#FAF9F6] pb-12">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 pt-6 space-y-14">
        {/* ================================================================= */}
        {/* PHẦN TRÊN: CHI TIẾT SẢN PHẨM 2 CỘT CHUẨN MẪU PICCOLLO × LARAVEL   */}
        {/* ================================================================= */}
        <section>
          {/* Breadcrumb */}
          <nav className="text-xs text-gray-500 mb-5 flex flex-wrap items-center gap-1.5">
            <Link to="/" className="hover:text-[#EA580C]">
              Home
            </Link>
            <span>/</span>
            <Link to={`/shop?category=${product.category}`} className="hover:text-[#EA580C]">
              {categoryInfo?.name ?? product.category}
            </Link>
            <span>/</span>
            <span className="text-[#181A20] font-semibold">{product.name}</span>
          </nav>

          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">
            {/* Cột trái: Ảnh chính lớn nền trắng bo góc + hàng thumbnail + Lightbox */}
            <div className="lg:col-span-6 space-y-3.5">
              <div
                onClick={() => setLightboxSrc(product.images[activeImageIdx] ?? product.images[0])}
                className="relative aspect-square bg-white rounded-3xl border border-[#E5E7EB] overflow-hidden cursor-zoom-in group shadow-sm"
              >
                <img
                  src={product.images[activeImageIdx] ?? product.images[0]}
                  alt={product.name}
                  className="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-300"
                />
                <button
                  type="button"
                  className="absolute bottom-4 right-4 bg-white/90 hover:bg-white text-[#181A20] px-3 py-1.5 rounded-full text-xs font-semibold shadow flex items-center gap-1.5"
                >
                  <ZoomIn className="w-3.5 h-3.5 text-[#EA580C]" />
                  Click to Zoom
                </button>
              </div>

              {product.images.length > 1 && (
                <div className="flex items-center gap-3 overflow-x-auto pb-1">
                  {product.images.map((imgUrl, idx) => (
                    <button
                      key={idx}
                      type="button"
                      onClick={() => setActiveImageIdx(idx)}
                      className={`w-20 h-20 rounded-2xl overflow-hidden bg-white border-2 shrink-0 transition ${
                        activeImageIdx === idx
                          ? 'border-[#EA580C] shadow-sm'
                          : 'border-gray-200 opacity-75 hover:opacity-100'
                      }`}
                    >
                      <img src={imgUrl} alt="" className="w-full h-full object-cover" />
                    </button>
                  ))}
                </div>
              )}
            </div>

            {/* Cột phải: Thông tin sản phẩm, biến thể động, Accordions, Add To Cart & Checkout Now */}
            <div className="lg:col-span-6 bg-white rounded-3xl border border-[#E5E7EB] p-6 sm:p-8 shadow-sm space-y-5">
              <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-extrabold uppercase tracking-widest text-[#EA580C]">
                  {product.brand} · SKU {product.sku}
                </span>
                <button
                  type="button"
                  onClick={() => toggleWishlist(product.id)}
                  className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border text-xs font-semibold transition ${
                    isWished
                      ? 'border-red-200 bg-red-50 text-red-600'
                      : 'border-gray-200 hover:border-gray-300 text-gray-600'
                  }`}
                >
                  <Heart className={`w-3.5 h-3.5 ${isWished ? 'fill-red-600' : ''}`} />
                  {isWished ? 'Saved' : 'Wishlist'}
                </button>
              </div>

              {/* Tên sản phẩm IN HOA ĐẬM LỚN chuẩn PICCOLLO */}
              <h1 className="text-2xl sm:text-3xl font-black uppercase tracking-tight text-[#181A20] leading-tight">
                {product.name}
              </h1>

              <p className="text-sm text-gray-600 leading-relaxed">{product.shortDescription}</p>

              {/* Hàng sao + điểm trung bình + tổng lượt đánh giá + lượt bán */}
              <div className="flex flex-wrap items-center gap-3 text-sm pt-1">
                <StarRating rating={avgRating} size="sm" />
                <span className="font-extrabold text-[#181A20]">
                  {avgRating > 0 ? avgRating.toFixed(1) : '0.0'}
                </span>
                <a
                  href="#ratings-reviews-section"
                  className="text-gray-500 hover:text-[#EA580C] underline underline-offset-4 text-xs font-semibold"
                >
                  {totalReviews} Verified &amp; AI-Analyzed Reviews
                </a>
                <span className="text-gray-300">|</span>
                <span className="text-xs font-semibold text-gray-500">
                  {product.soldCount.toLocaleString()} Sold
                </span>
                {purchaseInfo.verified && (
                  <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">
                    <CheckCircle2 className="w-3.5 h-3.5" /> Đã mua hàng
                  </span>
                )}
              </div>

              {/* Giá gốc gạch ngang + giá bán đậm + badge % giảm */}
              <div className="flex items-baseline gap-3 py-2 border-y border-gray-100">
                <span className="text-3xl font-black text-[#EA580C]">
                  {formatCurrency(product.price, currency)}
                </span>
                {product.originalPrice && product.originalPrice > product.price && (
                  <>
                    <span className="text-base text-gray-400 line-through font-medium">
                      {formatCurrency(product.originalPrice, currency)}
                    </span>
                    <span className="px-2.5 py-0.5 rounded-full bg-red-600 text-white text-xs font-bold">
                      SAVE {discount}%
                    </span>
                  </>
                )}
              </div>

              {/* Bộ chọn biến thể màu sắc (Available Color dạng chấm tròn) */}
              <div>
                <div className="flex items-center justify-between text-xs mb-2">
                  <span className="font-bold uppercase tracking-wider text-gray-500">
                    Available Color
                  </span>
                  <span className="font-bold text-[#181A20]">{selectedColor}</span>
                </div>
                <div className="flex flex-wrap items-center gap-2.5">
                  {product.colors.map((c) => {
                    const active = selectedColor === c.name;
                    return (
                      <button
                        key={c.name}
                        type="button"
                        onClick={() => setSelectedColor(c.name)}
                        title={c.name}
                        className={`w-8 h-8 rounded-full p-0.5 transition ${
                          active
                            ? 'ring-2 ring-[#EA580C] ring-offset-2 scale-105'
                            : 'ring-1 ring-gray-300 hover:scale-105'
                        }`}
                      >
                        <span
                          className="block w-full h-full rounded-full border border-black/10"
                          style={{ backgroundColor: c.hex }}
                        />
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Bộ chọn biến thể động theo ngành hàng (Size / Storage / Capacity / Material / Edition) */}
              <div>
                <div className="flex items-center justify-between text-xs mb-2">
                  <span className="font-bold uppercase tracking-wider text-gray-500">
                    Select {product.variantType}
                  </span>
                  <span className="font-semibold text-gray-500">{selectedVariant}</span>
                </div>
                <div className="flex flex-wrap gap-2">
                  {product.variantOptions.map((opt) => {
                    const active = selectedVariant === opt;
                    return (
                      <button
                        key={opt}
                        type="button"
                        onClick={() => setSelectedVariant(opt)}
                        className={`px-3.5 py-2 rounded-xl text-xs font-bold border transition ${
                          active
                            ? 'border-[#EA580C] bg-orange-50 text-[#EA580C]'
                            : 'border-gray-200 bg-white text-gray-700 hover:border-gray-400'
                        }`}
                      >
                        {opt}
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Số lượng + 2 nút Add To Cart & Checkout Now */}
              <div className="pt-2 space-y-3">
                <div className="flex flex-wrap items-center gap-3">
                  <div className="inline-flex items-center border border-gray-300 rounded-xl bg-[#FAF9F6]">
                    <button
                      type="button"
                      onClick={() => setQuantity((q) => Math.max(1, q - 1))}
                      className="p-3 hover:bg-gray-200/60 rounded-l-xl"
                      aria-label="Giảm số lượng"
                    >
                      <Minus className="w-4 h-4" />
                    </button>
                    <span className="px-4 font-bold text-sm">{quantity}</span>
                    <button
                      type="button"
                      onClick={() => setQuantity((q) => q + 1)}
                      className="p-3 hover:bg-gray-200/60 rounded-r-xl"
                      aria-label="Tăng số lượng"
                    >
                      <Plus className="w-4 h-4" />
                    </button>
                  </div>

                  <button
                    type="button"
                    onClick={handleAddToCart}
                    className="flex-1 min-w-[160px] py-3.5 px-5 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white font-bold text-sm shadow-md inline-flex items-center justify-center gap-2 transition"
                  >
                    <ShoppingBag className="w-4 h-4" />
                    Add To Cart
                  </button>

                  <button
                    type="button"
                    onClick={handleCheckoutNow}
                    className="flex-1 min-w-[160px] py-3.5 px-5 rounded-xl bg-white hover:bg-[#181A20] text-[#181A20] hover:text-white border-2 border-[#181A20] font-bold text-sm inline-flex items-center justify-center gap-2 transition"
                  >
                    Checkout Now
                  </button>
                </div>
              </div>

              {/* Accordions đóng mở: Descriptions, Specification, Feature */}
              <div className="pt-3 divide-y divide-gray-200 border-t border-gray-200">
                {[
                  { key: 'desc' as const, title: 'Descriptions' },
                  { key: 'spec' as const, title: 'Specification' },
                  { key: 'feat' as const, title: 'Feature' },
                ].map((acc) => {
                  const isOpen = openAccordion === acc.key;
                  return (
                    <div key={acc.key} className="py-3">
                      <button
                        type="button"
                        onClick={() => setOpenAccordion(acc.key)}
                        className="w-full flex items-center justify-between text-left font-bold text-sm text-[#181A20]"
                      >
                        <span>{acc.title}</span>
                        <ChevronDown
                          className={`w-4 h-4 text-gray-500 transition-transform ${
                            isOpen ? 'rotate-180 text-[#EA580C]' : ''
                          }`}
                        />
                      </button>

                      {isOpen && (
                        <div className="mt-2.5 text-xs sm:text-sm text-gray-600 leading-relaxed">
                          {acc.key === 'desc' && <p>{product.description}</p>}
                          {acc.key === 'spec' && (
                            <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2">
                              {Object.entries(product.specifications).map(([k, v]) => (
                                <div key={k} className="bg-[#FAF9F6] p-2.5 rounded-lg">
                                  <dt className="text-[11px] uppercase font-bold text-gray-400">
                                    {k}
                                  </dt>
                                  <dd className="text-xs font-semibold text-[#181A20] mt-0.5">
                                    {v}
                                  </dd>
                                </div>
                              ))}
                            </dl>
                          )}
                          {acc.key === 'feat' && (
                            <ul className="list-disc pl-5 space-y-1.5">
                              {product.features.map((f, i) => (
                                <li key={i}>{f}</li>
                              ))}
                            </ul>
                          )}
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        </section>

        {/* ================================================================= */}
        {/* PHẦN GIỮA: RATING & REVIEWS (LƯỚI 2 CỘT CHUẨN MẪU PICCOLLO)       */}
        {/* ================================================================= */}
        <section
          id="ratings-reviews-section"
          className="bg-white rounded-3xl border border-[#E5E7EB] p-6 sm:p-10 shadow-sm"
        >
          <div className="flex flex-wrap items-center justify-between gap-4 pb-6 border-b border-gray-200">
            <div>
              <span className="text-xs font-extrabold uppercase tracking-widest text-[#EA580C]">
                AI Aspect-Based Sentiment Analysis
              </span>
              <h2 className="text-2xl sm:text-3xl font-black uppercase tracking-tight text-[#181A20] mt-0.5">
                RATING &amp; REVIEWS
              </h2>
            </div>

            <button
              type="button"
              onClick={() => setWriteModalOpen(true)}
              className="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white font-bold text-sm shadow-md transition"
            >
              <PenLine className="w-4 h-4" />
              Write a Review
            </button>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 pt-8">
            {/* Cột trái: Điểm trung bình khổ cực lớn, 5 thanh tiến trình cam #EA580C & Bộ lọc */}
            <div className="lg:col-span-4 space-y-6">
              <div className="bg-[#FAF9F6] rounded-2xl p-6 border border-gray-100">
                <div className="flex items-baseline gap-2">
                  <span className="text-6xl font-black text-[#181A20] tracking-tight">
                    {avgRating > 0 ? avgRating.toFixed(1).replace('.', ',') : '0,0'}
                  </span>
                  <span className="text-xl font-bold text-gray-400">/ 5</span>
                </div>
                <div className="mt-2">
                  <StarRating rating={avgRating} size="md" />
                </div>
                <p className="text-xs font-semibold text-gray-500 mt-2">
                  Based on <strong>{totalReviews}</strong> verified &amp; community reviews
                </p>

                {/* 5 thanh phân bố sao từ 5★ -> 1★ màu cam #EA580C */}
                <div className="mt-5 space-y-2.5">
                  {([5, 4, 3, 2, 1] as const).map((star) => {
                    const count = starCounts[star];
                    const pct = totalReviews > 0 ? Math.round((count / totalReviews) * 100) : 0;
                    const active = starFilter === star;
                    return (
                      <button
                        key={star}
                        type="button"
                        onClick={() => setStarFilter((prev) => (prev === star ? 0 : star))}
                        className={`w-full flex items-center gap-2.5 text-xs group ${
                          active ? 'font-extrabold text-[#EA580C]' : 'text-gray-600'
                        }`}
                      >
                        <span className="w-7 text-left font-bold">{star}★</span>
                        <div className="flex-1 h-2.5 rounded-full bg-gray-200 overflow-hidden">
                          <div
                            className="h-full rounded-full bg-[#EA580C] transition-all duration-500"
                            style={{ width: `${pct}%` }}
                          />
                        </div>
                        <span className="w-8 text-right font-semibold">{count}</span>
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Bộ lọc nhanh theo sao, Chỉ xem có ảnh, tìm kiếm từ khóa */}
              <div className="space-y-3">
                <div className="relative">
                  <Search className="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="search"
                    value={reviewQuery}
                    onChange={(e) => setReviewQuery(e.target.value)}
                    placeholder="Tìm từ khóa trong đánh giá (VD: pin, êm...)"
                    className="w-full pl-9 pr-3.5 py-2.5 text-xs border border-gray-300 rounded-xl focus:outline-none focus:border-[#EA580C]"
                  />
                </div>

                <div className="flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    onClick={() => setStarFilter(0)}
                    className={`px-3 py-1.5 rounded-lg text-xs font-bold border transition ${
                      starFilter === 0
                        ? 'bg-[#181A20] text-white border-[#181A20]'
                        : 'bg-white text-gray-600 border-gray-200 hover:border-gray-400'
                    }`}
                  >
                    Tất cả ({totalReviews})
                  </button>
                  {[5, 4, 3, 2, 1].map((st) => (
                    <button
                      key={st}
                      type="button"
                      onClick={() => setStarFilter((prev) => (prev === st ? 0 : st))}
                      className={`px-2.5 py-1.5 rounded-lg text-xs font-bold border transition ${
                        starFilter === st
                          ? 'bg-[#EA580C] text-white border-[#EA580C]'
                          : 'bg-white text-gray-600 border-gray-200 hover:border-gray-400'
                      }`}
                    >
                      {st}★
                    </button>
                  ))}
                </div>

                <label className="inline-flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={onlyWithPhotos}
                    onChange={(e) => setOnlyWithPhotos(e.target.checked)}
                    className="accent-[#EA580C] rounded"
                  />
                  <ImageIcon className="w-3.5 h-3.5 text-[#EA580C]" />
                  <span>Chỉ xem đánh giá có hình ảnh thực tế</span>
                </label>
              </div>
            </div>

            {/* Cột phải: Lưới 2 cột các thẻ đánh giá + Highlight evidence + Ảnh + AI Chips */}
            <div className="lg:col-span-8">
              {filteredReviews.length === 0 ? (
                <div className="bg-[#FAF9F6] rounded-2xl border border-dashed border-gray-300 p-12 text-center">
                  <p className="font-bold text-[#181A20]">
                    Chưa có đánh giá nào khớp bộ lọc hiện tại
                  </p>
                  <p className="text-xs text-gray-500 mt-1 mb-4">
                    Hãy là người đầu tiên gửi đánh giá thực tế hoặc xóa bộ lọc để xem toàn bộ.
                  </p>
                  <button
                    type="button"
                    onClick={() => setWriteModalOpen(true)}
                    className="px-5 py-2.5 rounded-xl bg-[#EA580C] text-white text-xs font-bold"
                  >
                    Write a Review
                  </button>
                </div>
              ) : (
                <>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {filteredReviews.slice(0, visibleCount).map((rev) => (
                      <article
                        key={rev.id}
                        className="bg-[#FAF9F6] border border-[#E5E7EB] rounded-2xl p-5 flex flex-col justify-between gap-3.5 hover:border-orange-200 transition"
                      >
                        <div className="space-y-3">
                          {/* Header thẻ: Avatar, Tên, Ngày, Sao */}
                          <div className="flex items-start justify-between gap-2">
                            <div className="flex items-center gap-2.5 min-w-0">
                              <img
                                src={rev.authorAvatar}
                                alt={rev.authorName}
                                onError={(e) => {
                                  (e.currentTarget as HTMLImageElement).src =
                                    `https://ui-avatars.com/api/?name=${encodeURIComponent(
                                      rev.authorName
                                    )}&background=F5EFE6&color=EA580C`;
                                }}
                                className="w-9 h-9 rounded-full object-cover border border-white shadow-sm shrink-0"
                              />
                              <div className="min-w-0">
                                <p className="text-sm font-bold text-[#181A20] truncate">
                                  {rev.authorName}
                                </p>
                                <p className="text-[11px] text-gray-400">
                                  {new Date(rev.createdAt).toLocaleDateString('vi-VN')}
                                </p>
                              </div>
                            </div>
                            <StarRating rating={rev.rating} size="xs" />
                          </div>

                          {/* Badge phân loại đã mua + Đã mua hàng */}
                          <div className="flex flex-wrap items-center gap-1.5">
                            <span className="text-[11px] px-2 py-0.5 rounded-md bg-white border border-gray-200 text-gray-600 font-medium">
                              {rev.variantPurchased}
                            </span>
                            {rev.verifiedPurchase && (
                              <span className="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">
                                <ShieldCheck className="w-3 h-3" /> Đã mua hàng
                              </span>
                            )}
                          </div>

                          {/* Nội dung nhận xét tô đậm <mark> phần evidence từ AI */}
                          <HighlightedText
                            content={rev.content}
                            pairs={rev.pairs}
                            className="text-sm text-gray-800"
                          />

                          {/* Ảnh thực tế đính kèm (bấm xem lớn Lightbox) */}
                          {rev.images.length > 0 && (
                            <div className="flex flex-wrap gap-2 pt-1">
                              {rev.images.map((imgSrc, idx) => (
                                <button
                                  key={idx}
                                  type="button"
                                  onClick={() => setLightboxSrc(imgSrc)}
                                  className="w-16 h-16 rounded-xl overflow-hidden border border-gray-200 bg-white hover:ring-2 hover:ring-[#EA580C] transition"
                                >
                                  <img
                                    src={imgSrc}
                                    alt="Ảnh thực tế khách chụp"
                                    className="w-full h-full object-cover"
                                  />
                                </button>
                              ))}
                            </div>
                          )}

                          {/* Chip cảm xúc & khía cạnh AI trả về (hoặc nút Thử lại khi AI tắt) */}
                          {rev.aiStatus === 'analyzing' && (
                            <div className="inline-flex items-center gap-1.5 text-xs text-[#EA580C] font-semibold">
                              <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                              AI đang phân tích khía cạnh...
                            </div>
                          )}

                          {rev.aiStatus === 'error' && (
                            <div className="p-2.5 rounded-xl bg-red-50 border border-red-200 flex items-center justify-between gap-2">
                              <span className="text-[11px] text-red-700 font-medium">
                                {rev.aiError || 'Tiến trình AI tạm ngắt kết nối.'}
                              </span>
                              <button
                                type="button"
                                onClick={() => retryAiForReview(rev.id)}
                                className="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-600 text-white text-[11px] font-bold hover:bg-red-700"
                              >
                                <RefreshCw className="w-3 h-3" /> Thử lại AI
                              </button>
                            </div>
                          )}

                          {rev.aiStatus === 'unclassified' && rev.pairs.length === 0 && (
                            <div className="p-2.5 rounded-xl bg-slate-100/80 border border-slate-200 flex items-center justify-between gap-2">
                              <span className="text-[11px] text-slate-600 font-medium">
                                AI ({rev.aiProvider ?? 'mock'}) chưa tách được khía cạnh (<code>unclassified</code>). Bật LLM thật (<code>local</code>/<code>gemini</code>) rồi bấm phân tích lại.
                              </span>
                              <button
                                type="button"
                                onClick={() => retryAiForReview(rev.id)}
                                className="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#181A20] text-white text-[11px] font-bold hover:bg-[#EA580C] transition"
                              >
                                <RefreshCw className="w-3 h-3" /> Phân tích lại
                              </button>
                            </div>
                          )}

                          {rev.pairs.length > 0 && (
                            <div className="flex flex-wrap gap-1.5 pt-1">
                              {rev.pairs.map((pair, pIdx) => {
                                const chipCls =
                                  pair.sentiment === 'Positive'
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : pair.sentiment === 'Negative'
                                    ? 'bg-red-50 text-red-800 border-red-200'
                                    : 'bg-amber-50 text-amber-800 border-amber-200';
                                return (
                                  <span
                                    key={`${pair.topic}-${pair.sentiment}-${pIdx}`}
                                    className={`inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full border ${chipCls}`}
                                  >
                                    <Sparkles className="w-2.5 h-2.5" />
                                    {pair.topic}: {pair.sentiment}
                                  </span>
                                );
                              })}
                            </div>
                          )}

                          {/* Phản hồi từ Admin (đồng bộ trực tiếp từ Giao diện 3) */}
                          {rev.adminReply && (
                            <div className="mt-2 p-3 rounded-xl bg-white border-l-4 border-[#EA580C] shadow-sm">
                              <div className="flex items-center gap-1.5 text-[11px] font-extrabold text-[#EA580C] uppercase">
                                <MessageSquareReply className="w-3.5 h-3.5" />
                                Phản hồi từ VeloMart Care
                              </div>
                              <p className="text-xs text-gray-700 mt-1 leading-relaxed">
                                {rev.adminReply.text}
                              </p>
                            </div>
                          )}
                        </div>

                        {/* Nút Hữu ích */}
                        <div className="pt-2.5 border-t border-gray-200/70 flex items-center justify-between text-xs text-gray-500">
                          <button
                            type="button"
                            onClick={() => toggleHelpfulReview(rev.id)}
                            className={`inline-flex items-center gap-1.5 font-semibold transition ${
                              rev.helpfulVoted
                                ? 'text-[#EA580C]'
                                : 'text-gray-500 hover:text-[#181A20]'
                            }`}
                          >
                            <ThumbsUp className="w-3.5 h-3.5" />
                            Hữu ích ({rev.helpfulCount})
                          </button>
                          <span className="text-[11px] text-gray-400">
                            {rev.aiProvider ? `AI: ${rev.aiProvider}` : ''}
                          </span>
                        </div>
                      </article>
                    ))}
                  </div>

                  {visibleCount < filteredReviews.length && (
                    <div className="text-center mt-6">
                      <button
                        type="button"
                        onClick={() => setVisibleCount((c) => c + 6)}
                        className="px-7 py-2.5 rounded-xl border-2 border-[#181A20] text-[#181A20] hover:bg-[#181A20] hover:text-white font-bold text-xs uppercase tracking-wider transition"
                      >
                        Load More Reviews ({filteredReviews.length - visibleCount} more)
                      </button>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>
        </section>

        {/* ================================================================= */}
        {/* PHẦN DƯỚI: RECOMMENDED FOR YOU + DARK BANNER + SUBSCRIBE + FAQ     */}
        {/* ================================================================= */}
        <section>
          <div className="flex items-center justify-between mb-5">
            <h2 className="text-xl sm:text-2xl font-black uppercase tracking-tight text-[#181A20]">
              RECOMMENDED FOR YOU
            </h2>
            <Link to="/shop" className="text-xs font-bold text-[#EA580C] hover:underline">
              Explore All &rarr;
            </Link>
          </div>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            {recommendedProducts.map((item) => (
              <ProductCard key={item.id} product={item} />
            ))}
          </div>
        </section>

        {/* Banner khuyến mãi nền tối #181A20 kèm ảnh bên phải */}
        <section className="rounded-3xl bg-[#181A20] text-white overflow-hidden grid grid-cols-1 lg:grid-cols-12 items-center">
          <div className="lg:col-span-7 p-8 sm:p-12 space-y-4">
            <span className="px-3 py-1 rounded-full bg-[#EA580C] text-white text-xs font-extrabold uppercase tracking-wider">
              Member Exclusive Bundle
            </span>
            <h3 className="text-2xl sm:text-4xl font-black tracking-tight leading-tight">
              Upgrade Your Setup &amp; Save Extra 20% Today
            </h3>
            <p className="text-sm text-gray-300 max-w-lg leading-relaxed">
              Every verified review helps thousands of shoppers choose better products through real-time AI aspect insights.
            </p>
            <div className="pt-2">
              <Link
                to="/shop?deals=1"
                className="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white font-bold text-sm transition"
              >
                Claim Member Deals <ArrowUpRight className="w-4 h-4" />
              </Link>
            </div>
          </div>
          <div className="lg:col-span-5 h-64 lg:h-full">
            <img
              src="https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=900&q=80"
              alt="Promo Showcase"
              className="w-full h-full object-cover"
            />
          </div>
        </section>

        {/* Khối SUBSCRIBE US ↗ & Danh sách FAQ bấm mở câu trả lời */}
        <section className="grid grid-cols-1 lg:grid-cols-12 gap-8">
          <div className="lg:col-span-5 bg-[#F5EFE6] border border-[#E5E7EB] rounded-3xl p-7 flex flex-col justify-between">
            <div>
              <span className="text-xs font-extrabold uppercase tracking-widest text-[#EA580C]">
                Newsletter
              </span>
              <h3 className="text-2xl font-black uppercase text-[#181A20] mt-1 flex items-center gap-1.5">
                SUBSCRIBE US <ArrowUpRight className="w-6 h-6 text-[#EA580C]" />
              </h3>
              <p className="text-xs sm:text-sm text-gray-600 mt-2 leading-relaxed">
                Get weekly curated product drops, flash voucher codes and transparent AI quality digests directly in your inbox.
              </p>
            </div>

            <form onSubmit={handleSubscribe} className="mt-6 flex gap-2">
              <input
                type="email"
                required
                value={subscriberEmail}
                onChange={(e) => setSubscriberEmail(e.target.value)}
                placeholder="Enter your email address..."
                className="flex-1 px-4 py-3 rounded-xl bg-white border border-gray-300 text-sm focus:outline-none focus:border-[#EA580C]"
              />
              <button
                type="submit"
                className="px-5 py-3 rounded-xl bg-[#181A20] hover:bg-[#EA580C] text-white font-bold text-xs uppercase tracking-wider transition"
              >
                Join
              </button>
            </form>
          </div>

          <div className="lg:col-span-7 bg-white border border-[#E5E7EB] rounded-3xl p-7">
            <h3 className="text-lg font-black uppercase text-[#181A20] mb-4">
              Frequently Asked Questions (FAQ)
            </h3>
            <div className="divide-y divide-gray-200">
              {STORE_FAQS.map((faq, idx) => {
                const open = openFaqIdx === idx;
                return (
                  <div key={idx} className="py-3.5">
                    <button
                      type="button"
                      onClick={() => setOpenFaqIdx(open ? null : idx)}
                      className="w-full flex items-center justify-between text-left font-bold text-sm text-[#181A20]"
                    >
                      <span>{faq.q}</span>
                      <ChevronDown
                        className={`w-4 h-4 shrink-0 text-gray-500 transition-transform ${
                          open ? 'rotate-180 text-[#EA580C]' : ''
                        }`}
                      />
                    </button>
                    {open && (
                      <p className="mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                        {faq.a}
                      </p>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        </section>
      </div>

      <ImageLightbox src={lightboxSrc} onClose={() => setLightboxSrc(null)} />
      <WriteReviewModal
        product={product}
        defaultVariant={`${selectedColor} · ${selectedVariant}`}
        open={writeModalOpen}
        onClose={() => setWriteModalOpen(false)}
      />
    </div>
  );
}
