import { CheckCircle2, CreditCard, ShieldCheck, Truck, X } from 'lucide-react';
import { useState } from 'react';
import { useAppStore } from '../../store/useAppStore';
import { formatCurrency } from '../../utils/currency';

export function CheckoutModal() {
  const modal = useAppStore((s) => s.checkoutModal);
  const cart = useAppStore((s) => s.cart);
  const products = useAppStore((s) => s.products);
  const currency = useAppStore((s) => s.currency);
  const closeCheckout = useAppStore((s) => s.closeCheckout);
  const completeCheckoutOrder = useAppStore((s) => s.completeCheckoutOrder);

  const [customerName, setCustomerName] = useState('Nguyễn Minh Anh');
  const [customerEmail, setCustomerEmail] = useState('minhanh.customer@velomart.vn');
  const [shippingAddress, setShippingAddress] = useState('268 Lý Thường Kiệt, Quận 10, TP. Hồ Chí Minh');
  const [paymentMethod, setPaymentMethod] = useState('COD — Thanh toán khi nhận hàng');
  const [submitting, setSubmitting] = useState(false);

  if (!modal.open) return null;

  const rawItems = modal.directItem ? [modal.directItem] : cart;
  const resolved = rawItems
    .map((ci) => {
      const prod = products.find((p) => p.id === ci.productId);
      return prod ? { ci, prod } : null;
    })
    .filter(Boolean) as Array<{
    ci: (typeof rawItems)[number];
    prod: (typeof products)[number];
  }>;

  const totalUsd = resolved.reduce((s, r) => s + r.prod.price * r.ci.quantity, 0);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!customerName.trim() || !shippingAddress.trim() || resolved.length === 0) return;
    setSubmitting(true);
    try {
      await completeCheckoutOrder({
        customerName,
        customerEmail,
        shippingAddress,
        paymentMethod,
      });
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-[90] bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div className="bg-white rounded-2xl max-w-xl w-full shadow-2xl border border-gray-200 overflow-hidden my-6">
        <div className="px-6 py-4 bg-[#181A20] text-white flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <CreditCard className="w-5 h-5 text-[#EA580C]" />
            <h2 className="font-bold text-base">
              Bước 1: Hoàn tất Đặt hàng (Ghi nhận Verified Purchase)
            </h2>
          </div>
          <button
            type="button"
            onClick={closeCheckout}
            className="text-gray-400 hover:text-white p-1"
            aria-label="Đóng"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="p-6 space-y-4">
          {/* Tóm tắt sản phẩm đặt mua */}
          <div className="bg-[#FAF9F6] border border-gray-200 rounded-xl p-3.5 space-y-2.5 max-h-48 overflow-y-auto">
            {resolved.map(({ ci, prod }) => (
              <div
                key={`${ci.productId}-${ci.selectedColor}-${ci.selectedVariant}`}
                className="flex items-center justify-between gap-3 text-sm"
              >
                <div className="flex items-center gap-2.5 min-w-0">
                  <img
                    src={prod.images[0]}
                    alt={prod.name}
                    className="w-11 h-11 rounded-lg object-cover border bg-white shrink-0"
                  />
                  <div className="min-w-0">
                    <p className="font-semibold text-[#181A20] truncate">{prod.name}</p>
                    <p className="text-xs text-gray-500">
                      {ci.selectedColor} · {ci.selectedVariant} × {ci.quantity}
                    </p>
                  </div>
                </div>
                <span className="font-bold text-[#EA580C] shrink-0">
                  {formatCurrency(prod.price * ci.quantity, currency)}
                </span>
              </div>
            ))}
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <label className="block text-xs font-semibold text-gray-700 mb-1">
                Họ và tên người nhận *
              </label>
              <input
                type="text"
                required
                value={customerName}
                onChange={(e) => setCustomerName(e.target.value)}
                className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#EA580C] focus:outline-none"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-gray-700 mb-1">
                Email nhận hóa đơn *
              </label>
              <input
                type="email"
                required
                value={customerEmail}
                onChange={(e) => setCustomerEmail(e.target.value)}
                className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#EA580C] focus:outline-none"
              />
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-gray-700 mb-1">
              Địa chỉ giao hàng *
            </label>
            <input
              type="text"
              required
              value={shippingAddress}
              onChange={(e) => setShippingAddress(e.target.value)}
              className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#EA580C] focus:outline-none"
            />
          </div>

          <div>
            <label className="block text-xs font-semibold text-gray-700 mb-1">
              Phương thức thanh toán
            </label>
            <select
              value={paymentMethod}
              onChange={(e) => setPaymentMethod(e.target.value)}
              className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#EA580C] focus:outline-none bg-white"
            >
              <option>COD — Thanh toán khi nhận hàng</option>
              <option>Thẻ Visa / MasterCard / JCB</option>
              <option>Ví MoMo / VNPay QR</option>
            </select>
          </div>

          <div className="flex items-center justify-between pt-3 border-t border-gray-200">
            <div className="flex items-center gap-2 text-xs text-emerald-700 font-medium">
              <ShieldCheck className="w-4 h-4" />
              <span>Kích hoạt ngay huy hiệu "Đã mua hàng" để viết đánh giá</span>
            </div>
            <div className="text-right">
              <span className="text-xs text-gray-500 block">Tổng thanh toán</span>
              <span className="text-xl font-extrabold text-[#EA580C]">
                {formatCurrency(totalUsd, currency)}
              </span>
            </div>
          </div>

          <div className="flex items-center justify-end gap-2.5 pt-2">
            <button
              type="button"
              onClick={closeCheckout}
              className="px-4 py-2.5 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50"
            >
              Hủy
            </button>
            <button
              type="submit"
              disabled={submitting || resolved.length === 0}
              className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white text-sm font-bold shadow-md disabled:opacity-60 transition"
            >
              <CheckCircle2 className="w-4 h-4" />
              {submitting ? 'Đang xử lý đơn...' : 'Xác nhận Đặt hàng ngay'}
              <Truck className="w-4 h-4" />
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
