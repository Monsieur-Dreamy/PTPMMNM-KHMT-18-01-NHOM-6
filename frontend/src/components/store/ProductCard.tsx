import { Heart, ShoppingCart } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useProductRatingsMap } from '../../hooks/useAnalytics';
import { useAppStore } from '../../store/useAppStore';
import { Product } from '../../types';
import { discountPercent, formatCurrency } from '../../utils/currency';
import { StarRating } from '../common/StarRating';

interface ProductCardProps {
  product: Product;
}

export function ProductCard({ product }: ProductCardProps) {
  const currency = useAppStore((s) => s.currency);
  const wishlist = useAppStore((s) => s.wishlist);
  const toggleWishlist = useAppStore((s) => s.toggleWishlist);
  const addToCart = useAppStore((s) => s.addToCart);
  const ratingsMap = useProductRatingsMap();

  const stats = ratingsMap.get(product.id);
  const avgRating = stats?.avgRating ?? 0;
  const totalReviews = stats?.totalReviews ?? 0;
  const discount = discountPercent(product.price, product.originalPrice);
  const isWished = wishlist.includes(product.id);

  const handleQuickAdd = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    addToCart({
      productId: product.id,
      quantity: 1,
      selectedColor: product.colors[0]?.name ?? 'Default',
      selectedVariant: product.variantOptions[0] ?? 'Standard',
    });
  };

  const handleToggleWish = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    toggleWishlist(product.id);
  };

  return (
    <Link
      to={`/product/${product.id}`}
      className="group bg-white border border-[#E5E7EB] rounded-2xl overflow-hidden hover:shadow-lg hover:border-orange-200 transition-all flex flex-col"
    >
      <div className="relative aspect-square bg-[#FAF9F6] overflow-hidden">
        <img
          src={product.images[0]}
          alt={product.name}
          loading="lazy"
          onError={(e) => {
            (e.currentTarget as HTMLImageElement).src =
              'https://placehold.co/600x600/F5EFE6/181A20?text=' +
              encodeURIComponent(product.brand);
          }}
          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
        />

        {/* Badges New / Discount */}
        <div className="absolute top-2.5 left-2.5 flex flex-col gap-1.5">
          {product.isNew && (
            <span className="px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide rounded-full bg-emerald-600 text-white shadow-sm">
              New
            </span>
          )}
          {discount > 0 && (
            <span className="px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-red-600 text-white shadow-sm">
              -{discount}%
            </span>
          )}
        </div>

        {/* Nút Yêu thích */}
        <button
          type="button"
          onClick={handleToggleWish}
          aria-label="Yêu thích"
          className={`absolute top-2.5 right-2.5 w-8 h-8 rounded-full flex items-center justify-center shadow-sm transition ${
            isWished
              ? 'bg-red-50 text-red-600'
              : 'bg-white/90 text-gray-600 hover:bg-white hover:text-red-600'
          }`}
        >
          <Heart className={`w-4 h-4 ${isWished ? 'fill-red-600' : ''}`} />
        </button>

        {/* Nút thêm nhanh giỏ hàng */}
        <button
          type="button"
          onClick={handleQuickAdd}
          className="absolute bottom-2.5 right-2.5 bg-[#181A20] hover:bg-[#EA580C] text-white p-2.5 rounded-xl shadow-md transition-colors"
          title="Thêm nhanh vào giỏ hàng"
          aria-label="Thêm nhanh vào giỏ hàng"
        >
          <ShoppingCart className="w-4 h-4" />
        </button>
      </div>

      <div className="p-3.5 flex-1 flex flex-col justify-between">
        <div>
          <p className="text-[11px] uppercase tracking-wider text-gray-400 font-semibold">
            {product.brand}
          </p>
          <h3 className="text-sm font-semibold text-[#181A20] group-hover:text-[#EA580C] transition-colors line-clamp-2 mt-0.5 min-h-[2.5rem]">
            {product.name}
          </h3>

          {/* Chấm màu biến thể */}
          {product.colors.length > 0 && (
            <div className="flex items-center gap-1.5 mt-2">
              {product.colors.slice(0, 4).map((c) => (
                <span
                  key={c.name}
                  title={c.name}
                  className="w-3 h-3 rounded-full border border-gray-300"
                  style={{ backgroundColor: c.hex }}
                />
              ))}
            </div>
          )}
        </div>

        <div className="mt-3 pt-2.5 border-t border-gray-100">
          {/* Sao trung bình & tổng lượt đánh giá tính động 100% */}
          <div className="flex items-center gap-1.5 mb-1.5">
            <StarRating rating={avgRating} size="xs" />
            <span className="text-xs font-semibold text-gray-700">
              {avgRating > 0 ? avgRating.toFixed(1) : '—'}
            </span>
            <span className="text-xs text-gray-400">({totalReviews})</span>
          </div>

          <div className="flex items-baseline gap-2 flex-wrap">
            <span className="text-base font-bold text-[#EA580C]">
              {formatCurrency(product.price, currency)}
            </span>
            {product.originalPrice && product.originalPrice > product.price && (
              <span className="text-xs text-gray-400 line-through">
                {formatCurrency(product.originalPrice, currency)}
              </span>
            )}
          </div>
        </div>
      </div>
    </Link>
  );
}
