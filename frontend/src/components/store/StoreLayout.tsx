import {
  BarChart3,
  Heart,
  Mail,
  Phone,
  Search,
  ShoppingCart,
  Truck,
  User,
} from 'lucide-react';
import { FormEvent, ReactNode } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { CATEGORIES } from '../../mock-data/categories';
import { useAppStore } from '../../store/useAppStore';
import { CurrencyCode } from '../../types';
import { CartDrawer } from './CartDrawer';
import { CheckoutModal } from './CheckoutModal';

interface StoreLayoutProps {
  children: ReactNode;
}

export function StoreLayout({ children }: StoreLayoutProps) {
  const location = useLocation();
  const navigate = useNavigate();

  const currency = useAppStore((s) => s.currency);
  const setCurrency = useAppStore((s) => s.setCurrency);
  const globalSearch = useAppStore((s) => s.globalSearch);
  const setGlobalSearch = useAppStore((s) => s.setGlobalSearch);
  const wishlist = useAppStore((s) => s.wishlist);
  const cart = useAppStore((s) => s.cart);
  const orders = useAppStore((s) => s.orders);
  const openCart = useAppStore((s) => s.openCart);

  const totalCartItems = cart.reduce((sum, item) => sum + item.quantity, 0);

  const handleSearchSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (location.pathname !== '/shop') {
      navigate('/shop');
    }
  };

  const navItems = [
    { label: 'Home', to: '/', match: location.pathname === '/' },
    {
      label: 'Shop',
      to: '/shop',
      match: location.pathname === '/shop' && !location.search.includes('deals=1'),
    },
    { label: 'Categories', to: '/#categories-strip', match: false },
    {
      label: 'Deals',
      to: '/shop?deals=1',
      match: location.pathname === '/shop' && location.search.includes('deals=1'),
    },
    { label: 'About Us', to: '/#service-promises', match: false },
    { label: 'Contact', to: '/#store-footer', match: false },
  ];

  return (
    <div className="min-h-screen flex flex-col bg-white text-[#181A20]">
      {/* Top Bar tối #181A20 chuẩn mẫu Laravel eCommerce */}
      <div className="bg-[#181A20] text-gray-200 text-xs">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 py-2 flex flex-wrap items-center justify-between gap-2">
          <div className="flex flex-wrap items-center gap-4">
            <span className="inline-flex items-center gap-1.5 font-medium text-orange-300">
              <Truck className="w-3.5 h-3.5 text-[#EA580C]" />
              Free Express Shipping on Orders Over $99
            </span>
            <span className="hidden md:inline-flex items-center gap-1 text-gray-400">
              <Phone className="w-3 h-3" /> +84 1900 6868
            </span>
            <span className="hidden lg:inline-flex items-center gap-1 text-gray-400">
              <Mail className="w-3 h-3" /> support@velomart.vn
            </span>
          </div>

          <div className="flex items-center gap-3">
            {/* Bộ chuyển tiền tệ USD / VND / EUR quy đổi toàn trang */}
            <div className="inline-flex items-center bg-white/10 rounded-lg p-0.5">
              {(['USD', 'VND', 'EUR'] as CurrencyCode[]).map((code) => (
                <button
                  key={code}
                  type="button"
                  onClick={() => setCurrency(code)}
                  className={`px-2 py-0.5 rounded-md text-[11px] font-bold transition ${
                    currency === code
                      ? 'bg-[#EA580C] text-white'
                      : 'text-gray-300 hover:text-white'
                  }`}
                >
                  {code}
                </button>
              ))}
            </div>

            {/* Nút chuyển nhanh sang Giao diện 3: Admin Dashboard (/admin) */}
            <Link
              to="/admin"
              className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-[#A5E838] hover:bg-[#93d827] text-[#181A20] font-bold text-xs transition shadow-sm"
            >
              <BarChart3 className="w-3.5 h-3.5" />
              <span>Admin Dashboard</span>
            </Link>
          </div>
        </div>
      </div>

      {/* Sticky Navbar trắng */}
      <header className="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-[#E5E7EB]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
          {/* Logo túi mua sắm có chữ 'v' cam cháy #EA580C */}
          <Link to="/" className="flex items-center gap-2.5 shrink-0">
            <div className="w-10 h-10 rounded-xl bg-[#181A20] flex items-center justify-center shadow-sm">
              <svg
                viewBox="0 0 32 32"
                className="w-6 h-6"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
              >
                <path
                  d="M7 11H25L23.5 26.5C23.4 27.6 22.5 28.5 21.4 28.5H10.6C9.5 28.5 8.6 27.6 8.5 26.5L7 11Z"
                  stroke="#FFFFFF"
                  strokeWidth="2.1"
                  strokeLinejoin="round"
                />
                <path
                  d="M11.5 11V8.5C11.5 6 13.5 4 16 4C18.5 4 20.5 6 20.5 8.5V11"
                  stroke="#FFFFFF"
                  strokeWidth="2.1"
                  strokeLinecap="round"
                />
                <path
                  d="M12.2 16.5L15.6 23L19.8 16.5"
                  stroke="#EA580C"
                  strokeWidth="2.8"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                />
              </svg>
            </div>
            <div>
              <span className="text-lg font-extrabold tracking-tight text-[#181A20]">
                Velo<span className="text-[#EA580C]">Mart</span>
              </span>
              <span className="block text-[10px] text-gray-400 -mt-1 font-medium">
                Laravel eCommerce
              </span>
            </div>
          </Link>

          {/* Menu giữa có gạch chân cam ở trang đang chọn */}
          <nav className="hidden lg:flex items-center gap-6">
            {navItems.map((item) => (
              <Link
                key={item.label}
                to={item.to}
                className={`relative py-5 text-sm font-semibold transition-colors ${
                  item.match ? 'text-[#EA580C]' : 'text-gray-700 hover:text-[#EA580C]'
                }`}
              >
                {item.label}
                {item.match && (
                  <span className="absolute bottom-0 left-0 right-0 h-0.5 bg-[#EA580C] rounded-full" />
                )}
              </Link>
            ))}
          </nav>

          {/* Thanh tìm kiếm bo tròn lọc trực tiếp + Icons Account, Wishlist, Cart */}
          <div className="flex items-center gap-2.5 flex-1 lg:flex-initial justify-end">
            <form onSubmit={handleSearchSubmit} className="relative w-full max-w-[240px] sm:max-w-xs">
              <Search className="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="search"
                value={globalSearch}
                onChange={(e) => {
                  setGlobalSearch(e.target.value);
                  if (location.pathname !== '/shop' && e.target.value.trim().length > 1) {
                    navigate('/shop');
                  }
                }}
                placeholder="Search products, brands..."
                className="w-full pl-9 pr-3.5 py-2 text-xs sm:text-sm bg-gray-100/90 hover:bg-gray-100 focus:bg-white border border-transparent focus:border-[#EA580C] rounded-full focus:outline-none transition"
              />
            </form>

            {/* Account + số đơn đã mua */}
            <div
              title={
                orders.length > 0
                  ? `Tài khoản đã có ${orders.length} đơn hàng Verified Purchase`
                  : 'Tài khoản khách hàng'
              }
              className="relative p-2 rounded-full hover:bg-gray-100 text-gray-700 cursor-pointer"
            >
              <User className="w-5 h-5" />
              {orders.length > 0 && (
                <span className="absolute -top-0.5 -right-0.5 w-4 h-4 rounded-full bg-emerald-600 text-white text-[10px] font-bold flex items-center justify-center">
                  {orders.length}
                </span>
              )}
            </div>

            {/* Wishlist badge đếm */}
            <Link
              to="/shop?wishlist=1"
              className="relative p-2 rounded-full hover:bg-gray-100 text-gray-700"
              title="Danh sách Yêu thích"
            >
              <Heart className="w-5 h-5" />
              {wishlist.length > 0 && (
                <span className="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-[#EA580C] text-white text-[10px] font-bold flex items-center justify-center">
                  {wishlist.length}
                </span>
              )}
            </Link>

            {/* Cart badge đếm + mở CartDrawer */}
            <button
              type="button"
              onClick={openCart}
              className="relative p-2 rounded-full hover:bg-gray-100 text-gray-700"
              aria-label="Mở giỏ hàng"
            >
              <ShoppingCart className="w-5 h-5" />
              <span className="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-[#EA580C] text-white text-[10px] font-bold flex items-center justify-center">
                {totalCartItems}
              </span>
            </button>
          </div>
        </div>
      </header>

      <main className="flex-1">{children}</main>

      {/* Footer đồng bộ */}
      <footer id="store-footer" className="bg-[#181A20] text-gray-300 pt-14 pb-8 mt-12">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 grid grid-cols-1 md:grid-cols-4 gap-8 pb-10 border-b border-white/10">
          <div>
            <div className="flex items-center gap-2 mb-3">
              <span className="text-xl font-extrabold text-white">
                Velo<span className="text-[#EA580C]">Mart</span>
              </span>
            </div>
            <p className="text-xs text-gray-400 leading-relaxed">
              Nền tảng Thương mại điện tử tích hợp trí tuệ nhân tạo phân tích phản hồi theo khía cạnh &amp; cảm xúc (ABSA) theo thời gian thực.
            </p>
          </div>

          <div>
            <h4 className="text-sm font-bold text-white uppercase tracking-wider mb-3">
              Top Categories
            </h4>
            <ul className="space-y-2 text-xs text-gray-400">
              {CATEGORIES.slice(0, 5).map((cat) => (
                <li key={cat.slug}>
                  <Link
                    to={`/shop?category=${cat.slug}`}
                    className="hover:text-[#EA580C] transition"
                  >
                    {cat.name} — {cat.viName}
                  </Link>
                </li>
              ))}
            </ul>
          </div>

          <div>
            <h4 className="text-sm font-bold text-white uppercase tracking-wider mb-3">
              Customer Service
            </h4>
            <ul className="space-y-2 text-xs text-gray-400">
              <li>Verified Purchase Protection</li>
              <li>30-Day Hassle-Free Returns</li>
              <li>AI Aspect Review Transparency</li>
              <li>
                <Link to="/admin" className="text-[#A5E838] hover:underline font-semibold">
                  Feedia ABSA Admin Analytics &rarr;
                </Link>
              </li>
            </ul>
          </div>

          <div>
            <h4 className="text-sm font-bold text-white uppercase tracking-wider mb-3">
              Contact &amp; Showroom
            </h4>
            <p className="text-xs text-gray-400 leading-relaxed">
              268 Lý Thường Kiệt, Quận 10, TP.HCM
              <br />
              Hotline: +84 1900 6868 (8:00 – 22:00)
              <br />
              Email: support@velomart.vn
            </p>
          </div>
        </div>

        <div className="max-w-7xl mx-auto px-4 sm:px-6 pt-6 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500">
          <span>© 2026 VeloMart eCommerce × Feedia ABSA Engine (MIT License).</span>
          <span>Connected to FastAPI /v1/analyze &amp; MySQL 8.4</span>
        </div>
      </footer>

      <CartDrawer />
      <CheckoutModal />
    </div>
  );
}
