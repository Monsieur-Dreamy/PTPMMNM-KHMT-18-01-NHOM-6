import { useEffect } from 'react';
import {
  BrowserRouter,
  Navigate,
  Outlet,
  Route,
  Routes,
  useLocation,
} from 'react-router-dom';
import { AdminLayout } from './components/admin/AdminLayout';
import { ToastContainer } from './components/common/ToastContainer';
import { StoreLayout } from './components/store/StoreLayout';
import { AdminClustersPage } from './pages/admin/AdminClustersPage';
import { AdminDashboardPage } from './pages/admin/AdminDashboardPage';
import { AdminInsightsPage } from './pages/admin/AdminInsightsPage';
import { AdminReportsPage } from './pages/admin/AdminReportsPage';
import { AdminSettingsPage } from './pages/admin/AdminSettingsPage';
import { HomePage } from './pages/store/HomePage';
import { ProductDetailPage } from './pages/store/ProductDetailPage';
import { ShopPage } from './pages/store/ShopPage';

function ScrollToTop() {
  const { pathname } = useLocation();

  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'instant' as ScrollBehavior });
  }, [pathname]);

  return null;
}

function StoreShell() {
  return (
    <StoreLayout>
      <Outlet />
    </StoreLayout>
  );
}

export function App() {
  return (
    <BrowserRouter>
      <ScrollToTop />
      <ToastContainer />
      <Routes>
        {/* Giao diện 1 & 2: Cửa hàng Thương mại điện tử & Chi tiết sản phẩm */}
        <Route element={<StoreShell />}>
          <Route path="/" element={<HomePage />} />
          <Route path="/shop" element={<ShopPage />} />
          <Route path="/product/:id" element={<ProductDetailPage />} />
        </Route>

        {/* Giao diện 3: Admin Dashboard Phân tích phản hồi (feedia) */}
        <Route path="/admin" element={<AdminLayout />}>
          <Route index element={<AdminDashboardPage />} />
          <Route path="insights" element={<AdminInsightsPage />} />
          <Route path="clusters" element={<AdminClustersPage />} />
          <Route path="reports" element={<AdminReportsPage />} />
          <Route path="settings" element={<AdminSettingsPage />} />
        </Route>

        {/* Fallback */}
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </BrowserRouter>
  );
}

export default App;
