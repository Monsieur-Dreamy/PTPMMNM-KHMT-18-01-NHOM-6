import { create } from 'zustand';
import {
  AiSettings,
  CartItem,
  CurrencyCode,
  Order,
  OrderItem,
  Product,
  Review,
  ServiceHealthState,
  ToastMessage,
} from '../types';
import { CATEGORY_MAP } from '../mock-data/categories';
import { analyzeReviewWithAi, checkAiHealth } from '../services/aiService';
import { reviewApi } from '../services/reviewApi';

const initialLoaded = reviewApi.loadInitialState();

interface CheckoutModalState {
  open: boolean;
  directItem: CartItem | null; // null => thanh toán toàn bộ giỏ hàng
}

interface AppStoreState {
  products: Product[];
  reviews: Review[];
  orders: Order[];
  cart: CartItem[];
  wishlist: string[];
  currency: CurrencyCode;
  globalSearch: string;
  isCartOpen: boolean;
  checkoutModal: CheckoutModalState;
  aiSettings: AiSettings;
  health: ServiceHealthState;
  toasts: ToastMessage[];

  // UI & Storefront actions
  setCurrency: (code: CurrencyCode) => void;
  setGlobalSearch: (query: string) => void;
  toggleWishlist: (productId: string) => void;
  pushToast: (toast: Omit<ToastMessage, 'id'>) => void;
  dismissToast: (id: string) => void;

  // Cart & Step 1 Purchase actions
  openCart: () => void;
  closeCart: () => void;
  addToCart: (item: CartItem) => void;
  updateCartQuantity: (index: number, quantity: number) => void;
  removeCartItem: (index: number) => void;
  openCartCheckout: () => void;
  openDirectCheckout: (item: CartItem) => void;
  closeCheckout: () => void;
  completeCheckoutOrder: (payload: {
    customerName: string;
    customerEmail: string;
    shippingAddress: string;
    paymentMethod: string;
  }) => Promise<Order>;
  getVerifiedPurchaseInfo: (productId: string) => {
    verified: boolean;
    purchasedVariants: string[];
  };

  // Step 2–4 Review & Parallel AI Analysis actions
  submitReviewAndAnalyze: (payload: {
    productId: string;
    authorName: string;
    rating: number;
    variantPurchased: string;
    content: string;
    images: string[];
    onStepChange?: (step: 'saving' | 'analyzing' | 'done') => void;
  }) => Promise<{ review: Review; aiSucceeded: boolean }>;
  retryAiForReview: (reviewId: string) => Promise<boolean>;
  toggleHelpfulReview: (reviewId: string) => void;

  // Admin actions (sync back to Interface 2)
  setReviewWorkflowStatus: (reviewId: string, status: 'Pending' | 'Resolved') => void;
  submitAdminReply: (reviewId: string, replyText: string) => void;
  updateAiSettings: (patch: Partial<AiSettings>) => void;
  refreshServicesHealth: () => Promise<ServiceHealthState>;
  resetDemoDataset: () => void;
}

export const useAppStore = create<AppStoreState>((set, get) => ({
  products: initialLoaded.products,
  reviews: initialLoaded.reviews,
  orders: initialLoaded.orders,
  cart: initialLoaded.cart,
  wishlist: initialLoaded.wishlist,
  currency: initialLoaded.currency,
  globalSearch: '',
  isCartOpen: false,
  checkoutModal: { open: false, directItem: null },
  aiSettings: initialLoaded.aiSettings,
  health: {
    aiOnline: true,
    aiReady: true,
    aiProvider: 'checking...',
    aiModel: '...',
    aiMessage: 'Đang kiểm tra kết nối AI...',
    dbOnline: true,
    dbMessage: 'Đang kiểm tra CSDL...',
    checkedAt: new Date().toISOString(),
  },
  toasts: [],

  setCurrency: (currency) => {
    reviewApi.persistCurrency(currency);
    set({ currency });
  },

  setGlobalSearch: (globalSearch) => set({ globalSearch }),

  pushToast: (toast) => {
    const id = `toast-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    set((s) => ({ toasts: [...s.toasts, { ...toast, id }] }));
    window.setTimeout(() => {
      set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) }));
    }, 4500);
  },

  dismissToast: (id) =>
    set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) })),

  toggleWishlist: (productId) => {
    const state = get();
    const exists = state.wishlist.includes(productId);
    const updated = exists
      ? state.wishlist.filter((id) => id !== productId)
      : [...state.wishlist, productId];
    reviewApi.persistWishlist(updated);
    set({ wishlist: updated });

    const prod = state.products.find((p) => p.id === productId);
    state.pushToast({
      type: 'info',
      title: exists ? 'Đã xóa khỏi Yêu thích' : 'Đã thêm vào Yêu thích',
      description: prod?.name,
    });
  },

  openCart: () => set({ isCartOpen: true }),
  closeCart: () => set({ isCartOpen: false }),

  addToCart: (newItem) => {
    const state = get();
    const nextCart = [...state.cart];
    const existingIdx = nextCart.findIndex(
      (c) =>
        c.productId === newItem.productId &&
        c.selectedColor === newItem.selectedColor &&
        c.selectedVariant === newItem.selectedVariant
    );
    if (existingIdx >= 0) {
      nextCart[existingIdx] = {
        ...nextCart[existingIdx],
        quantity: nextCart[existingIdx].quantity + newItem.quantity,
      };
    } else {
      nextCart.push(newItem);
    }
    reviewApi.persistCart(nextCart);
    set({ cart: nextCart });

    const prod = state.products.find((p) => p.id === newItem.productId);
    state.pushToast({
      type: 'success',
      title: 'Đã thêm vào giỏ hàng',
      description: `${prod?.name ?? ''} (${newItem.selectedColor} · ${newItem.selectedVariant})`,
    });
  },

  updateCartQuantity: (index, quantity) => {
    const nextCart = [...get().cart];
    if (index < 0 || index >= nextCart.length) return;
    if (quantity <= 0) {
      nextCart.splice(index, 1);
    } else {
      nextCart[index] = { ...nextCart[index], quantity };
    }
    reviewApi.persistCart(nextCart);
    set({ cart: nextCart });
  },

  removeCartItem: (index) => {
    const nextCart = get().cart.filter((_, i) => i !== index);
    reviewApi.persistCart(nextCart);
    set({ cart: nextCart });
  },

  openCartCheckout: () => set({ isCartOpen: false, checkoutModal: { open: true, directItem: null } }),

  openDirectCheckout: (item) =>
    set({ isCartOpen: false, checkoutModal: { open: true, directItem: item } }),

  closeCheckout: () => set({ checkoutModal: { open: false, directItem: null } }),

  completeCheckoutOrder: async (payload) => {
    const state = get();
    const sourceItems = state.checkoutModal.directItem
      ? [state.checkoutModal.directItem]
      : state.cart;

    const orderItems: OrderItem[] = sourceItems
      .map((ci) => {
        const prod = state.products.find((p) => p.id === ci.productId);
        if (!prod) return null;
        return {
          productId: prod.id,
          productName: prod.name,
          price: prod.price,
          quantity: ci.quantity,
          selectedColor: ci.selectedColor,
          selectedVariant: ci.selectedVariant,
        };
      })
      .filter(Boolean) as OrderItem[];

    const totalUsd = orderItems.reduce((sum, it) => sum + it.price * it.quantity, 0);

    const newOrder: Order = {
      id: `ORD-${Date.now().toString().slice(-6)}`,
      customerName: payload.customerName.trim(),
      customerEmail: payload.customerEmail.trim(),
      shippingAddress: payload.shippingAddress.trim(),
      paymentMethod: payload.paymentMethod,
      items: orderItems,
      totalUsd,
      createdAt: new Date().toISOString(),
    };

    const nextOrders = await reviewApi.saveOrder(newOrder, state.orders);

    // Cập nhật lượt bán sản phẩm tức thì
    const qtyByProd = new Map<string, number>();
    for (const oi of orderItems) {
      qtyByProd.set(oi.productId, (qtyByProd.get(oi.productId) ?? 0) + oi.quantity);
    }
    const nextProducts = state.products.map((p) => {
      const addQty = qtyByProd.get(p.id);
      if (!addQty) return p;
      return {
        ...p,
        soldCount: p.soldCount + addQty,
        stock: Math.max(0, p.stock - addQty),
      };
    });
    reviewApi.persistProducts(nextProducts);

    const nextCart = state.checkoutModal.directItem ? state.cart : [];
    reviewApi.persistCart(nextCart);

    set({
      orders: nextOrders,
      products: nextProducts,
      cart: nextCart,
      checkoutModal: { open: false, directItem: null },
    });

    state.pushToast({
      type: 'success',
      title: `Đặt hàng thành công (${newOrder.id})!`,
      description:
        'Sản phẩm đã được ghi nhận trạng thái "Đã mua hàng (Verified Purchase)". Bạn có thể gửi đánh giá thực tế ngay!',
    });

    return newOrder;
  },

  getVerifiedPurchaseInfo: (productId) => {
    const orders = get().orders;
    const variants: string[] = [];
    for (const ord of orders) {
      for (const it of ord.items) {
        if (it.productId === productId) {
          const label = `${it.selectedColor} · ${it.selectedVariant}`;
          if (!variants.includes(label)) {
            variants.push(label);
          }
        }
      }
    }
    return {
      verified: variants.length > 0,
      purchasedVariants: variants,
    };
  },

  submitReviewAndAnalyze: async ({
    productId,
    authorName,
    rating,
    variantPurchased,
    content,
    images,
    onStepChange,
  }) => {
    const state = get();
    const product = state.products.find((p) => p.id === productId);
    const categoryCfg = product ? CATEGORY_MAP[product.category] : undefined;
    const purchaseInfo = state.getVerifiedPurchaseInfo(productId);

    onStepChange?.('saving');

    // Bước 4 - Nhánh A: Lưu ngay vào Database & cập nhật thống kê sao/lượt đánh giá sản phẩm real-time
    const reviewId = `rev-${Date.now()}`;
    const initialSentiment = rating >= 4 ? 'Positive' : rating <= 2 ? 'Negative' : 'Neutral';

    const baseReview: Review = {
      id: reviewId,
      productId,
      authorName: authorName.trim(),
      authorAvatar: `https://ui-avatars.com/api/?name=${encodeURIComponent(
        authorName.trim()
      )}&background=F5EFE6&color=EA580C&bold=true`,
      rating,
      variantPurchased,
      verifiedPurchase: purchaseInfo.verified,
      content: content.trim(),
      images,
      createdAt: new Date().toISOString(),
      helpfulCount: 0,
      status: rating <= 3 ? 'Pending' : 'Resolved',
      aiStatus: 'analyzing',
      overallSentiment: initialSentiment,
      pairs: [],
      keywords: [],
    };

    const afterSaveList = await reviewApi.saveReview(baseReview, get().reviews);
    set({ reviews: afterSaveList });

    // Bước 4 - Nhánh B: Gọi tiến trình AI phân tích nội dung sẵn có (/v1/analyze)
    onStepChange?.('analyzing');

    try {
      const aiResult = await analyzeReviewWithAi({
        text: baseReview.content,
        domain: categoryCfg?.domain ?? 'Thương mại điện tử',
        topics: categoryCfg?.topics ?? [{ name: 'Chất lượng', description: 'chất lượng, tốt, tệ' }],
        rating,
        settings: get().aiSettings,
      });

      const hasNegPair = aiResult.pairs.some((p) => p.sentiment === 'Negative');

      const enrichedReview: Review = {
        ...baseReview,
        aiStatus: aiResult.status,
        aiProvider: aiResult.provider,
        aiModel: aiResult.model,
        aiError: undefined,
        overallSentiment: aiResult.overallSentiment,
        pairs: aiResult.pairs,
        keywords: aiResult.keywords,
        status:
          aiResult.overallSentiment === 'Negative' || hasNegPair || rating <= 3
            ? 'Pending'
            : 'Resolved',
      };

      const nextReviews = get().reviews.map((r) => (r.id === reviewId ? enrichedReview : r));
      reviewApi.persistReviews(nextReviews);
      set({ reviews: nextReviews });
      onStepChange?.('done');

      get().pushToast({
        type: 'success',
        title: 'Đã lưu đánh giá & hoàn tất phân tích AI!',
        description:
          aiResult.pairs.length > 0
            ? `AI tách được ${aiResult.pairs.length} khía cạnh (${aiResult.pairs
                .map((p) => `${p.topic}: ${p.sentiment}`)
                .join(', ')})`
            : 'Đã cập nhật điểm sao & tổng lượt đánh giá trên toàn hệ thống.',
      });

      return { review: enrichedReview, aiSucceeded: true };
    } catch (err) {
      const errMsg =
        err instanceof Error ? err.message : 'Không kết nối được tiến trình AI Python.';
      const erroredReview: Review = {
        ...baseReview,
        aiStatus: 'error',
        aiError: errMsg,
      };
      const nextReviews = get().reviews.map((r) => (r.id === reviewId ? erroredReview : r));
      reviewApi.persistReviews(nextReviews);
      set({ reviews: nextReviews });
      onStepChange?.('done');

      get().pushToast({
        type: 'warning',
        title: 'Đã lưu đánh giá — Tiến trình AI tạm thời chưa phản hồi',
        description: 'Bạn có thể bấm nút "Thử lại AI" ngay trên thẻ đánh giá hoặc trong Admin.',
      });

      return { review: erroredReview, aiSucceeded: false };
    }
  },

  retryAiForReview: async (reviewId) => {
    const state = get();
    const target = state.reviews.find((r) => r.id === reviewId);
    if (!target) return false;

    const product = state.products.find((p) => p.id === target.productId);
    const categoryCfg = product ? CATEGORY_MAP[product.category] : undefined;

    set((s) => ({
      reviews: s.reviews.map((r) =>
        r.id === reviewId ? { ...r, aiStatus: 'analyzing', aiError: undefined } : r
      ),
    }));

    try {
      const aiResult = await analyzeReviewWithAi({
        text: target.content,
        domain: categoryCfg?.domain ?? 'Thương mại điện tử',
        topics: categoryCfg?.topics ?? [{ name: 'Chất lượng', description: 'chất lượng, tốt, tệ' }],
        rating: target.rating,
        settings: get().aiSettings,
      });

      const updatedList = get().reviews.map((r) =>
        r.id === reviewId
          ? {
              ...r,
              aiStatus: aiResult.status,
              aiProvider: aiResult.provider,
              aiModel: aiResult.model,
              aiError: undefined,
              overallSentiment: aiResult.overallSentiment,
              pairs: aiResult.pairs,
              keywords: aiResult.keywords,
            }
          : r
      );
      reviewApi.persistReviews(updatedList);
      set({ reviews: updatedList });

      get().pushToast({
        type: 'success',
        title: 'Phân tích lại AI thành công!',
        description: `Tách được ${aiResult.pairs.length} khía cạnh cảm xúc.`,
      });
      return true;
    } catch (err) {
      const errMsg = err instanceof Error ? err.message : 'Tiến trình AI chưa sẵn sàng.';
      const updatedList = get().reviews.map((r) =>
        r.id === reviewId ? { ...r, aiStatus: 'error' as const, aiError: errMsg } : r
      );
      reviewApi.persistReviews(updatedList);
      set({ reviews: updatedList });

      get().pushToast({
        type: 'error',
        title: 'Thử lại AI thất bại',
        description: errMsg,
      });
      return false;
    }
  },

  toggleHelpfulReview: (reviewId) => {
    const next = get().reviews.map((r) => {
      if (r.id !== reviewId) return r;
      const voted = !r.helpfulVoted;
      return {
        ...r,
        helpfulVoted: voted,
        helpfulCount: Math.max(0, r.helpfulCount + (voted ? 1 : -1)),
      };
    });
    reviewApi.persistReviews(next);
    set({ reviews: next });
  },

  setReviewWorkflowStatus: (reviewId, status) => {
    const next = get().reviews.map((r) => (r.id === reviewId ? { ...r, status } : r));
    reviewApi.persistReviews(next);
    set({ reviews: next });
    get().pushToast({
      type: 'info',
      title: `Đã chuyển trạng thái sang ${status}`,
    });
  },

  submitAdminReply: (reviewId, replyText) => {
    const cleaned = replyText.trim();
    if (!cleaned) return;
    const next = get().reviews.map((r) =>
      r.id === reviewId
        ? {
            ...r,
            status: 'Resolved' as const,
            adminReply: {
              text: cleaned,
              repliedAt: new Date().toISOString(),
            },
          }
        : r
    );
    reviewApi.persistReviews(next);
    set({ reviews: next });
    get().pushToast({
      type: 'success',
      title: 'Đã gửi phản hồi từ Admin',
      description: 'Phản hồi đã hiển thị trực tiếp trên trang Chi tiết Sản phẩm.',
    });
  },

  updateAiSettings: (patch) => {
    const next = { ...get().aiSettings, ...patch };
    reviewApi.persistAiSettings(next);
    set({ aiSettings: next });
    get().pushToast({
      type: 'success',
      title: 'Đã lưu cấu hình AI Engine',
    });
  },

  refreshServicesHealth: async () => {
    const [aiRes, dbRes] = await Promise.all([
      checkAiHealth(get().aiSettings),
      reviewApi.checkDatabaseHealth(),
    ]);

    const nextHealth: ServiceHealthState = {
      aiOnline: aiRes.online,
      aiReady: aiRes.ready,
      aiProvider: aiRes.provider,
      aiModel: aiRes.model,
      aiMessage: aiRes.message,
      dbOnline: dbRes.online,
      dbMessage: dbRes.message,
      checkedAt: new Date().toISOString(),
    };
    set({ health: nextHealth });
    return nextHealth;
  },

  resetDemoDataset: () => {
    const reset = reviewApi.resetAllToSeed();
    set({
      products: reset.products,
      reviews: reset.reviews,
      orders: reset.orders,
      cart: reset.cart,
    });
    get().pushToast({
      type: 'info',
      title: 'Đã khôi phục bộ dữ liệu mẫu gốc',
      description: `${reset.products.length} sản phẩm & ${reset.reviews.length} đánh giá mẫu đa sắc thái.`,
    });
  },
}));
