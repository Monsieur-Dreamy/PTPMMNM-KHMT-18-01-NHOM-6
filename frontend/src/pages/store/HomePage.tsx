import {
  ArrowRight,
  Headphones,
  RotateCcw,
  ShieldCheck,
  Sparkles,
  Truck,
} from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ProductCard } from '../../components/store/ProductCard';
import { CATEGORIES } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';
import { CategorySlug } from '../../types';

const HERO_SLIDES = [
  {
    badge: 'NEW SEASON FLAGSHIPS',
    title: 'Elevate Everyday Living With Smart Curated Gear',
    description:
      'Discover aerospace titanium smartphones, studio-grade ANC headphones, and waterproof travel backpacks — backed by transparent AI aspect-verified customer reviews.',
    image:
      'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=1000&q=80',
    discountTag: 'UP TO 50% OFF',
    ctaLink: '/shop',
    featuredProductName: 'Urban Peak 40L Waterproof Backpack',
  },
  {
    badge: 'NEXT-GEN PERFORMANCE',
    title: 'Titanium Powerhouse & Studio Noise Canceling',
    description:
      'Experience A17 Pro console-grade speed and Sony 8-microphone silence. Every aspect of battery, audio and camera rated transparently by real buyers.',
    image:
      'https://images.unsplash.com/photo-1618366712010-f4ae9c647dcb?auto=format&fit=crop&w=1000&q=80',
    discountTag: 'SAVE UP TO 35%',
    ctaLink: '/product/p-sony-wh1000xm5',
    featuredProductName: 'Sony WH-1000XM5 Wireless ANC',
  },
  {
    badge: 'ERGONOMIC WORKSPACE',
    title: 'Crafted For 10-Hour Comfort & Deep Focus',
    description:
      'Upgrade your studio with adaptive 4D lumbar mesh seating, dual-motor bamboo standing desks, and café-grade espresso extraction.',
    image:
      'https://images.unsplash.com/photo-1505843490538-5133c6c7d0e1?auto=format&fit=crop&w=1000&q=80',
    discountTag: 'UP TO 50% OFF',
    ctaLink: '/product/p-modern-office-chair',
    featuredProductName: 'ErgoFlow Modern Mesh Office Chair',
  },
];

const SERVICE_PROMISES = [
  {
    icon: Truck,
    title: 'Free Shipping',
    desc: 'Fast nationwide delivery on orders over $99',
  },
  {
    icon: RotateCcw,
    title: 'Easy Returns',
    desc: '30-day hassle-free exchange & refund policy',
  },
  {
    icon: ShieldCheck,
    title: 'Secure Payment',
    desc: '256-bit SSL checkout & Verified Purchase badge',
  },
  {
    icon: Headphones,
    title: '24/7 Support',
    desc: 'Dedicated specialist & AI feedback resolution',
  },
];

export function HomePage() {
  const products = useAppStore((s) => s.products);
  const [slideIdx, setSlideIdx] = useState(0);
  const [selectedCategory, setSelectedCategory] = useState<CategorySlug | 'all'>('all');

  const slide = HERO_SLIDES[slideIdx];

  const displayedProducts = products
    .filter((p) => (selectedCategory === 'all' ? true : p.category === selectedCategory))
    .slice(0, 12);

  const dealProducts = products
    .filter((p) => p.originalPrice && p.originalPrice > p.price)
    .slice(0, 6);

  return (
    <div>
      {/* Hero Banner nền kem ấm #F5EFE6 */}
      <section className="bg-[#F5EFE6] border-b border-[#E5E7EB]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 py-10 lg:py-16">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
            <div className="lg:col-span-7 space-y-5">
              <span className="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full bg-white border border-orange-200 text-[#EA580C] text-xs font-bold tracking-wider uppercase shadow-sm">
                <Sparkles className="w-3.5 h-3.5" />
                {slide.badge}
              </span>

              <h1 className="text-3xl sm:text-5xl font-extrabold text-[#181A20] tracking-tight leading-[1.12]">
                {slide.title}
              </h1>

              <p className="text-sm sm:text-base text-gray-600 max-w-xl leading-relaxed">
                {slide.description}
              </p>

              <div className="flex flex-wrap items-center gap-3.5 pt-2">
                <Link
                  to={slide.ctaLink}
                  className="inline-flex items-center gap-2 px-7 py-3.5 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white font-bold text-sm shadow-md transition"
                >
                  <span>Shop Now</span>
                  <ArrowRight className="w-4 h-4" />
                </Link>
                <Link
                  to="/shop?deals=1"
                  className="inline-flex items-center gap-2 px-7 py-3.5 rounded-xl bg-white hover:bg-[#181A20] text-[#181A20] hover:text-white border border-[#181A20] font-bold text-sm transition"
                >
                  Explore Deals
                </Link>
              </div>

              {/* 3 chấm chuyển slide */}
              <div className="flex items-center gap-2 pt-3">
                {HERO_SLIDES.map((_, idx) => (
                  <button
                    key={idx}
                    type="button"
                    onClick={() => setSlideIdx(idx)}
                    aria-label={`Slide ${idx + 1}`}
                    className={`h-2.5 rounded-full transition-all ${
                      slideIdx === idx
                        ? 'w-8 bg-[#EA580C]'
                        : 'w-2.5 bg-gray-300 hover:bg-gray-400'
                    }`}
                  />
                ))}
              </div>
            </div>

            {/* Ảnh sản phẩm nổi bật + thẻ nổi UP TO 50% OFF */}
            <div className="lg:col-span-5 relative">
              <div className="relative rounded-3xl overflow-hidden bg-white p-3 shadow-xl border border-white">
                <img
                  src={slide.image}
                  alt={slide.featuredProductName}
                  className="w-full h-[320px] sm:h-[380px] object-cover rounded-2xl"
                />
                <div className="absolute top-6 right-6 bg-[#EA580C] text-white px-4 py-2 rounded-2xl shadow-lg font-extrabold text-xs sm:text-sm tracking-wide">
                  {slide.discountTag}
                </div>
                <div className="absolute bottom-6 left-6 right-6 bg-white/95 backdrop-blur px-4 py-3 rounded-2xl shadow-md border border-gray-100 flex items-center justify-between">
                  <div>
                    <p className="text-[11px] uppercase font-bold text-[#EA580C]">Featured Pick</p>
                    <p className="text-sm font-bold text-[#181A20] truncate">
                      {slide.featuredProductName}
                    </p>
                  </div>
                  <Link
                    to={slide.ctaLink}
                    className="text-xs font-bold text-[#EA580C] hover:underline shrink-0"
                  >
                    View &rarr;
                  </Link>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* Dải 4 cam kết dịch vụ */}
      <section id="service-promises" className="border-b border-[#E5E7EB] bg-white">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 py-7 grid grid-cols-2 lg:grid-cols-4 gap-5">
          {SERVICE_PROMISES.map((item) => {
            const Icon = item.icon;
            return (
              <div key={item.title} className="flex items-start gap-3.5">
                <div className="w-11 h-11 rounded-xl bg-[#F5EFE6] text-[#EA580C] flex items-center justify-center shrink-0">
                  <Icon className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="text-sm font-bold text-[#181A20]">{item.title}</h3>
                  <p className="text-xs text-gray-500 mt-0.5 leading-snug">{item.desc}</p>
                </div>
              </div>
            );
          })}
        </div>
      </section>

      {/* Dải Categories dạng ảnh tròn (10 ngành hàng) — bấm vào lọc ngay */}
      <section id="categories-strip" className="max-w-7xl mx-auto px-4 sm:px-6 pt-12 pb-6">
        <div className="flex items-end justify-between gap-4 mb-6">
          <div>
            <h2 className="text-xl sm:text-2xl font-extrabold text-[#181A20]">
              Shop by Categories
            </h2>
            <p className="text-xs sm:text-sm text-gray-500 mt-0.5">
              Chọn danh mục bất kỳ để lọc ngay sản phẩm bên dưới (mỗi ngành có bộ chủ đề AI riêng)
            </p>
          </div>
          {selectedCategory !== 'all' && (
            <button
              type="button"
              onClick={() => setSelectedCategory('all')}
              className="text-xs font-bold text-[#EA580C] hover:underline"
            >
              Hiển thị tất cả ngành hàng
            </button>
          )}
        </div>

        <div className="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-10 gap-4">
          {CATEGORIES.map((cat) => {
            const active = selectedCategory === cat.slug;
            return (
              <button
                key={cat.slug}
                type="button"
                onClick={() =>
                  setSelectedCategory((prev) => (prev === cat.slug ? 'all' : cat.slug))
                }
                className="group flex flex-col items-center text-center focus:outline-none"
              >
                <div
                  className={`w-16 h-16 sm:w-20 sm:h-20 rounded-full p-1 transition-all ${
                    active
                      ? 'ring-2 ring-[#EA580C] bg-orange-50 scale-105'
                      : 'ring-1 ring-gray-200 group-hover:ring-[#EA580C] bg-[#FAF9F6]'
                  }`}
                >
                  <img
                    src={cat.image}
                    alt={cat.name}
                    loading="lazy"
                    className="w-full h-full rounded-full object-cover"
                  />
                </div>
                <span
                  className={`mt-2 text-xs font-bold transition-colors ${
                    active ? 'text-[#EA580C]' : 'text-[#181A20] group-hover:text-[#EA580C]'
                  }`}
                >
                  {cat.name}
                </span>
              </button>
            );
          })}
        </div>
      </section>

      {/* Lưới Featured Products (6 cột desktop, responsive xuống 2–3 cột) */}
      <section className="max-w-7xl mx-auto px-4 sm:px-6 py-8">
        <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
          <div>
            <h2 className="text-xl sm:text-2xl font-extrabold text-[#181A20]">
              {selectedCategory === 'all'
                ? 'Featured Products'
                : `Danh mục: ${
                    CATEGORIES.find((c) => c.slug === selectedCategory)?.name ?? selectedCategory
                  }`}
            </h2>
            <p className="text-xs sm:text-sm text-gray-500 mt-0.5">
              Điểm sao trung bình &amp; tổng lượt đánh giá được tính động theo thời gian thực
            </p>
          </div>
          <Link
            to={selectedCategory === 'all' ? '/shop' : `/shop?category=${selectedCategory}`}
            className="inline-flex items-center gap-1.5 text-sm font-bold text-[#EA580C] hover:underline"
          >
            <span>View All Products</span>
            <ArrowRight className="w-4 h-4" />
          </Link>
        </div>

        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-4">
          {displayedProducts.map((product) => (
            <ProductCard key={product.id} product={product} />
          ))}
        </div>
      </section>

      {/* Flash Deals Section */}
      <section className="max-w-7xl mx-auto px-4 sm:px-6 pt-4 pb-8">
        <div className="bg-[#FAF9F6] border border-[#E5E7EB] rounded-3xl p-6 sm:p-8">
          <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
            <div>
              <span className="text-xs font-extrabold uppercase tracking-wider text-[#EA580C]">
                Limited Time Offers
              </span>
              <h2 className="text-xl sm:text-2xl font-extrabold text-[#181A20] mt-0.5">
                Hot Deals &amp; Verified Bestsellers
              </h2>
            </div>
            <Link
              to="/shop?deals=1"
              className="px-4 py-2 rounded-xl bg-[#181A20] hover:bg-[#EA580C] text-white text-xs font-bold transition"
            >
              See All Deals &rarr;
            </Link>
          </div>

          <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            {dealProducts.map((product) => (
              <ProductCard key={product.id} product={product} />
            ))}
          </div>
        </div>
      </section>
    </div>
  );
}
