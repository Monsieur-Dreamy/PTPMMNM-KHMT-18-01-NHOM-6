import { Minus, Plus, ShoppingBag, Trash2, X } from 'lucide-react';
import { useAppStore } from '../../store/useAppStore';
import { formatCurrency } from '../../utils/currency';

export function CartDrawer() {
  const isOpen = useAppStore((s) => s.isCartOpen);
  const closeCart = useAppStore((s) => s.closeCart);
  const cart = useAppStore((s) => s.cart);
  const products = useAppStore((s) => s.products);
  const currency = useAppStore((s) => s.currency);
  const updateCartQuantity = useAppStore((s) => s.updateCartQuantity);
  const removeCartItem = useAppStore((s) => s.removeCartItem);
  const openCartCheckout = useAppStore((s) => s.openCartCheckout);

  if (!isOpen) return null;

  const detailedItems = cart
    .map((item, index) => {
      const product = products.find((p) => p.id === item.productId);
      return product ? { item, product, index } : null;
    })
    .filter(Boolean) as Array<{
    item: (typeof cart)[number];
    product: (typeof products)[number];
    index: number;
  }>;

  const subtotalUsd = detailedItems.reduce(
    (sum, entry) => sum + entry.product.price * entry.item.quantity,
    0
  );

  return (
    <div className="fixed inset-0 z-[80] flex justify-end bg-black/50 backdrop-blur-[1px]">
      <div className="w-full max-w-md bg-white h-full shadow-2xl flex flex-col">
        <div className="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <ShoppingBag className="w-5 h-5 text-[#EA580C]" />
            <h2 className="font-bold text-lg text-[#181A20]">
              Shopping Cart ({cart.reduce((s, c) => s + c.quantity, 0)})
            </h2>
          </div>
          <button
            type="button"
            onClick={closeCart}
            className="p-1.5 rounded-lg hover:bg-gray-100 text-gray-500"
            aria-label="Đóng giỏ hàng"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-5 space-y-4">
          {detailedItems.length === 0 ? (
            <div className="text-center py-16 text-gray-500">
              <ShoppingBag className="w-12 h-12 mx-auto text-gray-300 mb-3" />
              <p className="font-medium">Giỏ hàng của bạn đang trống</p>
              <p className="text-xs text-gray-400 mt-1">
                Hãy chọn sản phẩm để đặt hàng và trải nghiệm đánh giá Verified Purchase.
              </p>
            </div>
          ) : (
            detailedItems.map(({ item, product, index }) => (
              <div
                key={`${item.productId}-${item.selectedColor}-${item.selectedVariant}`}
                className="flex gap-3.5 p-3 rounded-xl border border-gray-200 bg-[#FAF9F6]"
              >
                <img
                  src={product.images[0]}
                  alt={product.name}
                  className="w-20 h-20 rounded-lg object-cover bg-white border border-gray-100 shrink-0"
                />
                <div className="flex-1 min-w-0">
                  <h3 className="text-sm font-semibold text-[#181A20] line-clamp-1">
                    {product.name}
                  </h3>
                  <p className="text-xs text-gray-500 mt-0.5">
                    {item.selectedColor} · {item.selectedVariant}
                  </p>
                  <p className="text-sm font-bold text-[#EA580C] mt-1">
                    {formatCurrency(product.price * item.quantity, currency)}
                  </p>

                  <div className="flex items-center justify-between mt-2">
                    <div className="inline-flex items-center border border-gray-300 rounded-lg bg-white">
                      <button
                        type="button"
                        onClick={() => updateCartQuantity(index, item.quantity - 1)}
                        className="p-1 hover:bg-gray-100 text-gray-600"
                        aria-label="Giảm số lượng"
                      >
                        <Minus className="w-3.5 h-3.5" />
                      </button>
                      <span className="px-2.5 text-xs font-semibold">{item.quantity}</span>
                      <button
                        type="button"
                        onClick={() => updateCartQuantity(index, item.quantity + 1)}
                        className="p-1 hover:bg-gray-100 text-gray-600"
                        aria-label="Tăng số lượng"
                      >
                        <Plus className="w-3.5 h-3.5" />
                      </button>
                    </div>

                    <button
                      type="button"
                      onClick={() => removeCartItem(index)}
                      className="text-gray-400 hover:text-red-600 p-1"
                      aria-label="Xóa sản phẩm"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

        {detailedItems.length > 0 && (
          <div className="p-5 border-t border-gray-200 bg-gray-50 space-y-3">
            <div className="flex items-center justify-between text-sm">
              <span className="text-gray-600">Tạm tính (Subtotal)</span>
              <span className="text-lg font-bold text-[#181A20]">
                {formatCurrency(subtotalUsd, currency)}
              </span>
            </div>
            <button
              type="button"
              onClick={openCartCheckout}
              className="w-full py-3 px-4 rounded-xl bg-[#EA580C] hover:bg-[#C2410C] text-white font-semibold text-sm shadow-md transition"
            >
              Checkout Now &amp; Xác nhận Mua hàng
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
