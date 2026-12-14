import { Filter, RotateCcw, Star } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ProductCard } from '../../components/store/ProductCard';
import { useProductRatingsMap } from '../../hooks/useAnalytics';
import { CATEGORIES } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';
import { CategorySlug } from '../../types';
import { formatCurrency } from '../../utils/currency';

type SortOption = 'popular' | 'price-asc' | 'price-desc' | 'rating-desc';

const PAGE_SIZE = 12;

export function ShopPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const products = useAppStore((s) => s.products);
  const wishlist = useAppStore((s) => s.wishlist);
  const currency = useAppStore((s) => s.currency);
  const globalSearch = useAppStore((s) => s.globalSearch);
  const setGlobalSearch = useAppStore((s) => s.setGlobalSearch);
  const ratingsMap = useProductRatingsMap();

  const urlCat = (searchParams.get('category') as CategorySlug | null) || 'all';
  const urlDeals = searchParams.get('deals') === '1';
  const urlWish = searchParams.get('wishlist') === '1';

  const [category, setCategory] = useState<CategorySlug | 'all'>(urlCat);
  const [selectedBrand, setSelectedBrand] = useState<string>('all');
  const [maxPriceUsd, setMaxPriceUsd] = useState<number>(1300);
  const [minStars, setMinStars] = useState<number>(0);
  const [onlyDeals, setOnlyDeals] = useState<boolean>(urlDeals);
  const [onlyWishlist, setOnlyWishlist] = useState<boolean>(urlWish);
  const [sortBy, setSortBy] = useState<SortOption>('popular');
  const [page, setPage] = useState<number>(1);

  useEffect(() => {
    setCategory(((searchParams.get('category') as CategorySlug | null) || 'all'));
    setOnlyDeals(searchParams.get('deals') === '1');
    setOnlyWishlist(searchParams.get('wishlist') === '1');
    setPage(1);
  }, [searchParams]);

  const brands = useMemo(
    () => Array.from(new Set(products.map((p) => p.brand))).sort(),
    [products]
  );

  const filteredProducts = useMemo(() => {
    const q = globalSearch.trim().toLowerCase();

    const list = products.filter((p) => {
      if (category !== 'all' && p.category !== category) return false;
      if (selectedBrand !== 'all' && p.brand !== selectedBrand) return false;
      if (p.price > maxPriceUsd) return false;
      if (onlyDeals && (!p.originalPrice || p.originalPrice <= p.price)) return false;
      if (onlyWishlist && !wishlist.includes(p.id)) return false;

      const avg = ratingsMap.get(p.id)?.avgRating ?? 0;
      if (minStars > 0 && avg < minStars) return false;

      if (q) {
        const hay = `${p.name} ${p.brand} ${p.category} ${p.shortDescription}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }

      return true;
    });

    list.sort((a, b) => {
      if (sortBy === 'price-asc') return a.price - b.price;
      if (sortBy === 'price-desc') return b.price - a.price;
      if (sortBy === 'rating-desc') {
        const ra = ratingsMap.get(a.id)?.avgRating ?? 0;
        const rb = ratingsMap.get(b.id)?.avgRating ?? 0;
        return rb - ra || b.soldCount - a.soldCount;
      }
      return b.soldCount - a.soldCount;
    });

    return list;
  }, [
    products,
    category,
    selectedBrand,
    maxPriceUsd,
    onlyDeals,
    onlyWishlist,
    minStars,
    globalSearch,
    sortBy,
    wishlist,
    ratingsMap,
  ]);

  const totalPages = Math.max(1, Math.ceil(filteredProducts.length / PAGE_SIZE));
  const safePage = Math.min(page, totalPages);
  const pagedProducts = filteredProducts.slice(
    (safePage - 1) * PAGE_SIZE,
    safePage * PAGE_SIZE
  );

  const resetAllFilters = () => {
    setCategory('all');
    setSelectedBrand('all');
    setMaxPriceUsd(1300);
    setMinStars(0);
    setOnlyDeals(false);
    setOnlyWishlist(false);
    setGlobalSearch('');
    setSearchParams({});
    setPage(1);
  };

  return (
    <div className="max-w-7xl mx-auto px-4 sm:px-6 py-8">
      <div className="flex flex-wrap items-center justify-between gap-4 pb-6 border-b border-gray-200">
        <div>
          <h1 className="text-2xl font-extrabold text-[#181A20]">
            {onlyWishlist ? 'My Wishlist' : onlyDeals ? 'Special Deals & Offers' : 'All Products'}
          </h1>
          <p className="text-xs sm:text-sm text-gray-500 mt-0.5">
            Hiển thị <strong>{filteredProducts.length}</strong> sản phẩm khớp bộ lọc
            {globalSearch.trim() ? ` cho từ khóa "${globalSearch.trim()}"` : ''}
          </p>
        </div>

        <div className="flex items-center gap-2.5">
          <label className="text-xs font-semibold text-gray-500">Sort by:</label>
          <select
            value={sortBy}
            onChange={(e) => {
              setSortBy(e.target.value as SortOption);
              setPage(1);
            }}
            className="px-3.5 py-2 text-xs sm:text-sm border border-gray-300 rounded-xl bg-white font-semibold focus:outline-none focus:border-[#EA580C]"
          >
            <option value="popular">Most Popular (Bán chạy)</option>
            <option value="rating-desc">Highest Rated (Điểm sao cao nhất)</option>
            <option value="price-asc">Price: Low to High (Giá tăng dần)</option>
            <option value="price-desc">Price: High to Low (Giá giảm dần)</option>
          </select>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 pt-6">
        {/* Sidebar bộ lọc */}
        <aside className="lg:col-span-3 space-y-6">
          <div className="bg-[#FAF9F6] border border-[#E5E7EB] rounded-2xl p-5 space-y-5">
            <div className="flex items-center justify-between">
              <span className="inline-flex items-center gap-1.5 font-bold text-sm text-[#181A20]">
                <Filter className="w-4 h-4 text-[#EA580C]" /> Filters
              </span>
              <button
                type="button"
                onClick={resetAllFilters}
                className="inline-flex items-center gap-1 text-xs font-semibold text-[#EA580C] hover:underline"
              >
                <RotateCcw className="w-3 h-3" /> Reset
              </button>
            </div>

            {/* Lọc danh mục */}
            <div>
              <h3 className="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2.5">
                Categories
              </h3>
              <div className="space-y-1.5 max-h-60 overflow-y-auto pr-1">
                <button
                  type="button"
                  onClick={() => {
                    setCategory('all');
                    setPage(1);
                  }}
                  className={`w-full text-left px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                    category === 'all'
                      ? 'bg-[#EA580C] text-white'
                      : 'hover:bg-gray-200/70 text-gray-700'
                  }`}
                >
                  All Categories ({products.length})
                </button>
                {CATEGORIES.map((cat) => (
                  <button
                    key={cat.slug}
                    type="button"
                    onClick={() => {
                      setCategory(cat.slug);
                      setPage(1);
                    }}
                    className={`w-full text-left px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                      category === cat.slug
                        ? 'bg-[#EA580C] text-white'
                        : 'hover:bg-gray-200/70 text-gray-700'
                    }`}
                  >
                    {cat.name}
                  </button>
                ))}
              </div>
            </div>

            {/* Lọc thương hiệu */}
            <div>
              <h3 className="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">
                Brand
              </h3>
              <select
                value={selectedBrand}
                onChange={(e) => {
                  setSelectedBrand(e.target.value);
                  setPage(1);
                }}
                className="w-full px-3 py-2 text-xs font-semibold border border-gray-300 rounded-xl bg-white"
              >
                <option value="all">All Brands</option>
                {brands.map((b) => (
                  <option key={b} value={b}>
                    {b}
                  </option>
                ))}
              </select>
            </div>

            {/* Khoảng giá */}
            <div>
              <div className="flex items-center justify-between text-xs mb-1.5">
                <span className="font-bold uppercase tracking-wider text-gray-500">Max Price</span>
                <span className="font-bold text-[#EA580C]">
                  {formatCurrency(maxPriceUsd, currency)}
                </span>
              </div>
              <input
                type="range"
                min={25}
                max={1300}
                step={25}
                value={maxPriceUsd}
                onChange={(e) => {
                  setMaxPriceUsd(Number(e.target.value));
                  setPage(1);
                }}
                className="w-full accent-[#EA580C]"
              />
            </div>

            {/* Mức sao tối thiểu */}
            <div>
              <h3 className="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">
                Minimum Rating
              </h3>
              <div className="space-y-1.5">
                {[4, 3, 0].map((st) => (
                  <button
                    key={st}
                    type="button"
                    onClick={() => {
                      setMinStars(st);
                      setPage(1);
                    }}
                    className={`w-full flex items-center justify-between px-3 py-1.5 rounded-lg text-xs font-semibold border transition ${
                      minStars === st
                        ? 'border-[#EA580C] bg-orange-50 text-[#EA580C]'
                        : 'border-transparent bg-white text-gray-700 hover:border-gray-200'
                    }`}
                  >
                    <span className="inline-flex items-center gap-1">
                      {st > 0 ? (
                        <>
                          <Star className="w-3.5 h-3.5 fill-[#EA580C] text-[#EA580C]" />
                          {st}.0★ &amp; Up
                        </>
                      ) : (
                        'All Ratings'
                      )}
                    </span>
                  </button>
                ))}
              </div>
            </div>

            {/* Công tắc nhanh Deals & Wishlist */}
            <div className="space-y-2 pt-2 border-t border-gray-200 text-xs">
              <label className="flex items-center gap-2 cursor-pointer font-semibold text-gray-700">
                <input
                  type="checkbox"
                  checked={onlyDeals}
                  onChange={(e) => {
                    setOnlyDeals(e.target.checked);
                    setPage(1);
                  }}
                  className="accent-[#EA580C] rounded"
                />
                <span>On Sale / Discounted Only</span>
              </label>
              <label className="flex items-center gap-2 cursor-pointer font-semibold text-gray-700">
                <input
                  type="checkbox"
                  checked={onlyWishlist}
                  onChange={(e) => {
                    setOnlyWishlist(e.target.checked);
                    setPage(1);
                  }}
                  className="accent-[#EA580C] rounded"
                />
                <span>My Wishlist Only ({wishlist.length})</span>
              </label>
            </div>
          </div>
        </aside>

        {/* Lưới sản phẩm + Phân trang */}
        <div className="lg:col-span-9">
          {pagedProducts.length === 0 ? (
            <div className="bg-[#FAF9F6] border border-gray-200 rounded-2xl p-12 text-center">
              <p className="text-base font-bold text-[#181A20]">
                Không tìm thấy sản phẩm khớp bộ lọc
              </p>
              <p className="text-xs text-gray-500 mt-1 mb-4">
                Hãy thử nới rộng khoảng giá hoặc đặt lại bộ lọc tìm kiếm.
              </p>
              <button
                type="button"
                onClick={resetAllFilters}
                className="px-5 py-2.5 rounded-xl bg-[#EA580C] text-white text-xs font-bold"
              >
                Reset All Filters
              </button>
            </div>
          ) : (
            <>
              <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4">
                {pagedProducts.map((prod) => (
                  <ProductCard key={prod.id} product={prod} />
                ))}
              </div>

              {totalPages > 1 && (
                <div className="flex items-center justify-center gap-2 mt-8">
                  <button
                    type="button"
                    disabled={safePage <= 1}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    className="px-3.5 py-2 rounded-xl border border-gray-300 text-xs font-bold disabled:opacity-40 hover:bg-gray-50"
                  >
                    Prev
                  </button>
                  {Array.from({ length: totalPages }, (_, i) => i + 1).map((num) => (
                    <button
                      key={num}
                      type="button"
                      onClick={() => setPage(num)}
                      className={`w-9 h-9 rounded-xl text-xs font-bold transition ${
                        num === safePage
                          ? 'bg-[#EA580C] text-white shadow-sm'
                          : 'border border-gray-200 hover:border-[#EA580C] text-gray-700'
                      }`}
                    >
                      {num}
                    </button>
                  ))}
                  <button
                    type="button"
                    disabled={safePage >= totalPages}
                    onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                    className="px-3.5 py-2 rounded-xl border border-gray-300 text-xs font-bold disabled:opacity-40 hover:bg-gray-50"
                  >
                    Next
                  </button>
                </div>
              )}
            </>
          )}
        </div>
      </div>
    </div>
  );
}
