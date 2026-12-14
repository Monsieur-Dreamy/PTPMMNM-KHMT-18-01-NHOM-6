import { AiSettings, CartItem, CurrencyCode, Order, Product, Review } from '../types';
import { INITIAL_PRODUCTS } from '../mock-data/products';
import { INITIAL_REVIEWS } from '../mock-data/reviews';

const STORAGE_KEYS = {
  PRODUCTS: 'cfa_ecom_products_v1',
  REVIEWS: 'cfa_ecom_reviews_v1',
  ORDERS: 'cfa_ecom_orders_v1',
  CART: 'cfa_ecom_cart_v1',
  WISHLIST: 'cfa_ecom_wishlist_v1',
  SETTINGS: 'cfa_ecom_ai_settings_v1',
  CURRENCY: 'cfa_ecom_currency_v1',
} as const;

export const DEFAULT_AI_SETTINGS: AiSettings = {
  analyzeEndpoint: 'http://127.0.0.1:8000/v1/analyze',
  healthEndpoint: 'http://127.0.0.1:8000/health',
  fallbackEnabled: false,
};

function safeReadJson<T>(key: string, fallback: T): T {
  try {
    const raw = window.localStorage.getItem(key);
    if (!raw) return fallback;
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function safeWriteJson<T>(key: string, value: T): void {
  try {
    window.localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // Bỏ qua nếu quota localStorage đầy (ví dụ ảnh quá lớn)
  }
}

/**
 * Lớp dịch vụ lưu trữ & đồng bộ dữ liệu Sản phẩm, Đơn hàng, Đánh giá
 * và kiểm tra kết nối trực tiếp tới MySQL/PHP backend (`/api/db/embed.php?format=json`).
 */
export const reviewApi = {
  loadInitialState(): {
    products: Product[];
    reviews: Review[];
    orders: Order[];
    cart: CartItem[];
    wishlist: string[];
    aiSettings: AiSettings;
    currency: CurrencyCode;
  } {
    const products = safeReadJson<Product[]>(STORAGE_KEYS.PRODUCTS, INITIAL_PRODUCTS);
    const reviews = safeReadJson<Review[]>(STORAGE_KEYS.REVIEWS, INITIAL_REVIEWS);
    const orders = safeReadJson<Order[]>(STORAGE_KEYS.ORDERS, []);
    const cart = safeReadJson<CartItem[]>(STORAGE_KEYS.CART, []);
    const wishlist = safeReadJson<string[]>(STORAGE_KEYS.WISHLIST, ['p-iphone-15-pro-max', 'p-travel-backpack']);
    const aiSettings = safeReadJson<AiSettings>(STORAGE_KEYS.SETTINGS, DEFAULT_AI_SETTINGS);
    const currency = safeReadJson<CurrencyCode>(STORAGE_KEYS.CURRENCY, 'USD');

    return {
      products: products.length > 0 ? products : INITIAL_PRODUCTS,
      reviews: reviews.length > 0 ? reviews : INITIAL_REVIEWS,
      orders,
      cart,
      wishlist,
      aiSettings: { ...DEFAULT_AI_SETTINGS, ...aiSettings },
      currency,
    };
  },

  persistReviews(reviews: Review[]): void {
    safeWriteJson(STORAGE_KEYS.REVIEWS, reviews);
  },

  persistProducts(products: Product[]): void {
    safeWriteJson(STORAGE_KEYS.PRODUCTS, products);
  },

  persistOrders(orders: Order[]): void {
    safeWriteJson(STORAGE_KEYS.ORDERS, orders);
  },

  persistCart(cart: CartItem[]): void {
    safeWriteJson(STORAGE_KEYS.CART, cart);
  },

  persistWishlist(wishlist: string[]): void {
    safeWriteJson(STORAGE_KEYS.WISHLIST, wishlist);
  },

  persistAiSettings(settings: AiSettings): void {
    safeWriteJson(STORAGE_KEYS.SETTINGS, settings);
  },

  persistCurrency(currency: CurrencyCode): void {
    safeWriteJson(STORAGE_KEYS.CURRENCY, currency);
  },

  async saveReview(newReview: Review, currentReviews: Review[]): Promise<Review[]> {
    const updated = [newReview, ...currentReviews];
    this.persistReviews(updated);
    return updated;
  },

  async saveOrder(newOrder: Order, currentOrders: Order[]): Promise<Order[]> {
    const updated = [newOrder, ...currentOrders];
    this.persistOrders(updated);
    return updated;
  },

  resetAllToSeed(): {
    products: Product[];
    reviews: Review[];
    orders: Order[];
    cart: CartItem[];
  } {
    safeWriteJson(STORAGE_KEYS.PRODUCTS, INITIAL_PRODUCTS);
    safeWriteJson(STORAGE_KEYS.REVIEWS, INITIAL_REVIEWS);
    safeWriteJson(STORAGE_KEYS.ORDERS, []);
    safeWriteJson(STORAGE_KEYS.CART, []);
    return {
      products: INITIAL_PRODUCTS,
      reviews: INITIAL_REVIEWS,
      orders: [],
      cart: [],
    };
  },

  async checkDatabaseHealth(): Promise<{ online: boolean; message: string }> {
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), 4000);
    try {
      const res = await fetch('/api/db/embed.php?format=json', {
        method: 'GET',
        headers: { Accept: 'application/json' },
        signal: controller.signal,
      });
      if (res.ok) {
        return {
          online: true,
          message: 'MySQL 8.4 (feedback_db) kết nối ổn định',
        };
      }
      return {
        online: false,
        message: 'Đồng bộ qua Local Store (PHP API trả HTTP ' + res.status + ')',
      };
    } catch {
      return {
        online: false,
        message: 'Đồng bộ tức thời qua Local Store (127.0.0.1:8080 tắt)',
      };
    } finally {
      window.clearTimeout(timer);
    }
  },
};
