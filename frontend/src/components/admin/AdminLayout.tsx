import { useEffect, useMemo, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useOutletContext } from 'react-router-dom';
import {
  ArrowLeft,
  BarChart3,
  Cpu,
  Database,
  FileSpreadsheet,
  Layers,
  LayoutDashboard,
  Menu,
  PanelLeftClose,
  PanelLeftOpen,
  RefreshCw,
  Search,
  Settings,
  Sparkles,
  X,
} from 'lucide-react';
import { useAnalytics } from '../../hooks/useAnalytics';
import { useAppStore } from '../../store/useAppStore';
import { FeedbackDrawer } from './FeedbackDrawer';

export interface AdminOutletContext {
  openReviewDrawer: (reviewId: string) => void;
  adminSearch: string;
  setAdminSearch: (q: string) => void;
}

export function useAdminOutlet(): AdminOutletContext {
  return useOutletContext<AdminOutletContext>();
}

const NAV_ITEMS = [
  { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/admin/insights', label: 'Insights', icon: BarChart3, end: false },
  { to: '/admin/clusters', label: 'Clusters', icon: Layers, end: false },
  { to: '/admin/reports', label: 'Reports', icon: FileSpreadsheet, end: false },
  { to: '/admin/settings', label: 'Settings', icon: Settings, end: false },
];

export function AdminLayout() {
  const location = useLocation();
  const reviews = useAppStore((s) => s.reviews);
  const products = useAppStore((s) => s.products);
  const health = useAppStore((s) => s.health);
  const refreshServicesHealth = useAppStore((s) => s.refreshServicesHealth);
  const { kpis } = useAnalytics();

  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [selectedReviewId, setSelectedReviewId] = useState<string | null>(null);
  const [adminSearch, setAdminSearch] = useState('');
  const [checkingHealth, setCheckingHealth] = useState(false);

  useEffect(() => {
    refreshServicesHealth();
  }, [refreshServicesHealth]);

  useEffect(() => {
    setMobileOpen(false);
  }, [location.pathname]);

  const handleManualHealthCheck = async () => {
    setCheckingHealth(true);
    await refreshServicesHealth();
    setCheckingHealth(false);
  };

  const quickSearchMatches = useMemo(() => {
    const q = adminSearch.trim().toLowerCase();
    if (q.length < 2) return [];
    const prodMap = new Map(products.map((p) => [p.id, p]));
    return reviews
      .filter((r) => {
        const prod = prodMap.get(r.productId);
        return (
          r.content.toLowerCase().includes(q) ||
          r.authorName.toLowerCase().includes(q) ||
          (prod?.name.toLowerCase().includes(q) ?? false) ||
          (prod?.sku.toLowerCase().includes(q) ?? false) ||
          r.pairs.some((p) => p.topic.toLowerCase().includes(q) || p.evidence.toLowerCase().includes(q))
        );
      })
      .slice(0, 6);
  }, [adminSearch, reviews, products]);

  const currentPageTitle = useMemo(() => {
    if (location.pathname.startsWith('/admin/insights')) return 'Customer Rating & Category Insights';
    if (location.pathname.startsWith('/admin/clusters')) return 'Aspect-Sentiment Clusters & Traceability';
    if (location.pathname.startsWith('/admin/reports')) return 'Actionable Reports & Improvement Proposals';
    if (location.pathname.startsWith('/admin/settings')) return 'AI Engine & Data Source Settings';
    return 'Feedback Intelligence Overview';
  }, [location.pathname]);

  const sidebarContent = (isMobile = false) => {
    const isNarrow = !isMobile && collapsed;
    return (
      <div className="flex flex-col h-full bg-white border-r border-[#EEF2F6] select-none">
        {/* Brand Header */}
        <div className="h-16 px-4 flex items-center justify-between border-b border-[#EEF2F6]">
          <Link to="/admin" className="flex items-center gap-2.5 min-w-0">
            <div className="w-9 h-9 rounded-xl bg-[#A5E838] flex items-center justify-center shadow-sm shrink-0">
              <Sparkles className="w-5 h-5 text-[#181A20]" />
            </div>
            {!isNarrow && (
              <div className="leading-tight truncate">
                <span className="font-extrabold text-lg tracking-tight text-[#181A20]">feedia</span>
                <span className="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                  ABSA Analytics
                </span>
              </div>
            )}
          </Link>

          {isMobile ? (
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100"
              aria-label="Đóng menu"
            >
              <X className="w-5 h-5" />
            </button>
          ) : (
            <button
              type="button"
              onClick={() => setCollapsed((c) => !c)}
              className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-[#F7F9FB] transition"
              title={collapsed ? 'Mở rộng thanh bên' : 'Thu gọn thanh bên'}
            >
              {collapsed ? <PanelLeftOpen className="w-4 h-4" /> : <PanelLeftClose className="w-4 h-4" />}
            </button>
          )}
        </div>

        {/* Quick Search */}
        {!isNarrow && (
          <div className="p-3.5 border-b border-[#EEF2F6] relative">
            <div className="relative">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={adminSearch}
                onChange={(e) => setAdminSearch(e.target.value)}
                placeholder="Tìm nhanh phản hồi, SKU..."
                className="w-full pl-9 pr-7 py-2 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:ring-2 focus:ring-[#A5E838] transition"
              />
              {adminSearch && (
                <button
                  type="button"
                  onClick={() => setAdminSearch('')}
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>

            {quickSearchMatches.length > 0 && (
              <div className="mt-2 rounded-xl border border-[#EEF2F6] bg-white shadow-lg overflow-hidden divide-y divide-[#EEF2F6] max-h-60 overflow-y-auto">
                {quickSearchMatches.map((rev) => (
                  <button
                    key={rev.id}
                    type="button"
                    onClick={() => {
                      setSelectedReviewId(rev.id);
                      setAdminSearch('');
                    }}
                    className="w-full text-left px-3 py-2 hover:bg-[#F7F9FB] transition block"
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-[11px] font-bold text-slate-800 truncate">
                        {rev.authorName}
                      </span>
                      <span
                        className={`text-[10px] font-bold px-1.5 py-0.5 rounded ${
                          rev.overallSentiment === 'Positive'
                            ? 'bg-emerald-50 text-emerald-700'
                            : rev.overallSentiment === 'Negative'
                            ? 'bg-red-50 text-red-700'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {rev.rating}★ · {rev.overallSentiment}
                      </span>
                    </div>
                    <p className="text-[11px] text-slate-500 line-clamp-1 mt-0.5">{rev.content}</p>
                  </button>
                ))}
              </div>
            )}
          </div>
        )}

        {/* Main Menu */}
        <div className="flex-1 overflow-y-auto px-3 py-4 space-y-6">
          <div>
            {!isNarrow && (
              <p className="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                Main Menu
              </p>
            )}
            <nav className="space-y-1">
              {NAV_ITEMS.map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    title={isNarrow ? item.label : undefined}
                    className={({ isActive }) =>
                      `flex items-center ${
                        isNarrow ? 'justify-center px-2' : 'justify-between px-3'
                      } py-2.5 rounded-xl text-sm transition ${
                        isActive
                          ? 'bg-[#A5E838] text-[#181A20] font-bold shadow-sm'
                          : 'text-slate-600 hover:bg-[#F7F9FB] hover:text-slate-900 font-medium'
                      }`
                    }
                  >
                    <span className="flex items-center gap-3">
                      <Icon className="w-4 h-4 shrink-0" />
                      {!isNarrow && <span>{item.label}</span>}
                    </span>
                    {!isNarrow && item.to === '/admin' && kpis.alertsFlaggedToday > 0 && (
                      <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-red-500 text-white">
                        {kpis.alertsFlaggedToday}
                      </span>
                    )}
                  </NavLink>
                );
              })}
            </nav>
          </div>

          {/* Data Sources Status */}
          <div>
            {!isNarrow && (
              <div className="px-3 mb-2 flex items-center justify-between">
                <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                  Data Sources
                </p>
                <button
                  type="button"
                  onClick={handleManualHealthCheck}
                  className="text-slate-400 hover:text-slate-700 transition"
                  title="Kiểm tra lại trạng thái kết nối"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${checkingHealth ? 'animate-spin' : ''}`} />
                </button>
              </div>
            )}

            <div className={`space-y-2 ${isNarrow ? 'px-1' : 'px-2'}`}>
              {/* MySQL Database */}
              <div
                className={`p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center ${
                  isNarrow ? 'justify-center' : 'gap-2.5'
                }`}
                title={health.dbMessage}
              >
                <div className="relative shrink-0">
                  <Database className="w-4 h-4 text-slate-600" />
                  <span
                    className={`absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full ring-2 ring-white ${
                      health.dbOnline ? 'bg-[#22C55E]' : 'bg-amber-500'
                    }`}
                  />
                </div>
                {!isNarrow && (
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center justify-between">
                      <p className="text-xs font-bold text-slate-800 truncate">MySQL Database</p>
                      <span
                        className={`text-[10px] font-bold ${
                          health.dbOnline ? 'text-emerald-600' : 'text-amber-600'
                        }`}
                      >
                        {health.dbOnline ? 'Connected' : 'Local Sync'}
                      </span>
                    </div>
                    <p className="text-[11px] text-slate-500 truncate">{health.dbMessage}</p>
                  </div>
                )}
              </div>

              {/* Python AI Engine */}
              <div
                className={`p-2.5 rounded-xl border border-[#EEF2F6] bg-[#F7F9FB] flex items-center ${
                  isNarrow ? 'justify-center' : 'gap-2.5'
                }`}
                title={health.aiMessage}
              >
                <div className="relative shrink-0">
                  <Cpu className="w-4 h-4 text-slate-600" />
                  <span
                    className={`absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full ring-2 ring-white ${
                      health.aiOnline ? 'bg-[#22C55E]' : 'bg-[#EF4444]'
                    }`}
                  />
                </div>
                {!isNarrow && (
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center justify-between">
                      <p className="text-xs font-bold text-slate-800 truncate">Python AI Engine</p>
                      <span
                        className={`text-[10px] font-bold ${
                          health.aiOnline ? 'text-emerald-600' : 'text-red-600'
                        }`}
                      >
                        {health.aiOnline ? 'Online' : 'Offline'}
                      </span>
                    </div>
                    <p className="text-[11px] text-slate-500 truncate">
                      {health.aiOnline
                        ? `${health.aiProvider} · ${health.aiModel}`
                        : 'POST /v1/analyze tạm ngắt'}
                    </p>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>

        {/* Footer Back to Storefront */}
        <div className="p-3 border-t border-[#EEF2F6]">
          <Link
            to="/"
            title="Quay lại Cửa hàng Thương mại điện tử"
            className={`flex items-center ${
              isNarrow ? 'justify-center px-2' : 'gap-2.5 px-3.5'
            } py-2.5 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm`}
          >
            <ArrowLeft className="w-4 h-4 text-[#A5E838] shrink-0" />
            {!isNarrow && <span>Quay lại Cửa hàng (/)</span>}
          </Link>
        </div>
      </div>
    );
  };

  return (
    <div className="min-h-screen bg-[#F7F9FB] text-slate-900 flex">
      {/* Desktop Sidebar */}
      <aside
        className={`hidden lg:block shrink-0 transition-all duration-200 no-print ${
          collapsed ? 'w-20' : 'w-64'
        }`}
      >
        <div className={`fixed top-0 left-0 bottom-0 z-30 ${collapsed ? 'w-20' : 'w-64'}`}>
          {sidebarContent(false)}
        </div>
      </aside>

      {/* Mobile Drawer Sidebar */}
      {mobileOpen && (
        <div
          className="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-[1px] lg:hidden no-print"
          onClick={() => setMobileOpen(false)}
        >
          <div className="w-72 h-full" onClick={(e) => e.stopPropagation()}>
            {sidebarContent(true)}
          </div>
        </div>
      )}

      {/* Main Content Area */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Top Bar */}
        <header className="h-16 bg-white/90 backdrop-blur border-b border-[#EEF2F6] px-4 sm:px-6 lg:px-8 flex items-center justify-between sticky top-0 z-20 no-print">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="lg:hidden p-2 rounded-xl border border-[#EEF2F6] text-slate-600 hover:bg-[#F7F9FB]"
              aria-label="Mở menu quản trị"
            >
              <Menu className="w-5 h-5" />
            </button>
            <div className="min-w-0">
              <h1 className="text-base sm:text-lg font-extrabold text-[#181A20] truncate">
                {currentPageTitle}
              </h1>
              <p className="text-xs text-slate-500 hidden sm:block">
                Đồng bộ thời gian thực từ Cửa hàng & Tiến trình AI FastAPI (/v1/analyze)
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            <div className="hidden md:flex items-center gap-2 px-3 py-1.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs">
              <span
                className={`w-2 h-2 rounded-full ${
                  health.aiOnline ? 'bg-[#22C55E]' : 'bg-[#EF4444]'
                }`}
              />
              <span className="font-semibold text-slate-700">
                AI: {health.aiOnline ? health.aiProvider : 'Offline'}
              </span>
              <span className="text-slate-300">|</span>
              <span className="text-slate-600">
                Tổng: <strong className="text-slate-900">{kpis.totalFeedback}</strong> đánh giá
              </span>
            </div>

            <Link
              to="/admin/reports"
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#A5E838] hover:bg-[#95d82c] text-[#181A20] font-bold text-xs transition shadow-sm"
            >
              <FileSpreadsheet className="w-3.5 h-3.5" />
              <span className="hidden sm:inline">Báo cáo & Xuất CSV</span>
            </Link>
          </div>
        </header>

        {/* Active Screen */}
        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-[1440px] w-full mx-auto">
          <Outlet
            context={{
              openReviewDrawer: (id: string) => setSelectedReviewId(id),
              adminSearch,
              setAdminSearch,
            }}
          />
        </main>
      </div>

      {/* Slide-over Feedback Detail & Reply Drawer */}
      <FeedbackDrawer reviewId={selectedReviewId} onClose={() => setSelectedReviewId(null)} />
    </div>
  );
}
