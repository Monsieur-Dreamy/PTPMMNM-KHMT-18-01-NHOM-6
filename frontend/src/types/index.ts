export type CurrencyCode = 'USD' | 'VND' | 'EUR';

export type SentimentType = 'Positive' | 'Neutral' | 'Negative';

export type CategorySlug =
  | 'electronics'
  | 'audio'
  | 'fashion'
  | 'shoes'
  | 'watches'
  | 'bags'
  | 'home-kitchen'
  | 'beauty'
  | 'books'
  | 'office-furniture';

export interface TopicDefinition {
  name: string;
  description: string;
}

export interface CategoryInfo {
  slug: CategorySlug;
  name: string;
  viName: string;
  domain: string;
  image: string;
  description: string;
  variantLabel: string;
  topics: TopicDefinition[];
}

export interface ColorOption {
  name: string;
  hex: string;
}

export interface Product {
  id: string;
  sku: string;
  name: string;
  brand: string;
  category: CategorySlug;
  price: number; // Base USD
  originalPrice?: number; // Base USD
  isNew?: boolean;
  isFeatured?: boolean;
  soldCount: number;
  stock: number;
  images: string[];
  shortDescription: string;
  description: string;
  specifications: Record<string, string>;
  features: string[];
  colors: ColorOption[];
  variantType: 'Size' | 'Storage' | 'Capacity' | 'Material' | 'Edition';
  variantOptions: string[];
}

export interface AspectPair {
  topic: string;
  sentiment: SentimentType;
  evidence: string;
  start: number | null;
  end: number | null;
  evidenceFound?: boolean;
}

export interface Review {
  id: string;
  productId: string;
  authorName: string;
  authorAvatar: string;
  rating: number; // 1..5
  variantPurchased: string;
  verifiedPurchase: boolean;
  content: string;
  images: string[];
  createdAt: string; // ISO string
  helpfulCount: number;
  helpfulVoted?: boolean;
  status: 'Pending' | 'Resolved';
  adminReply?: {
    text: string;
    repliedAt: string;
  };
  // Kết quả từ tiến trình AI
  aiStatus: 'analyzed' | 'analyzing' | 'unclassified' | 'error';
  aiProvider?: string;
  aiModel?: string;
  aiError?: string;
  overallSentiment: SentimentType;
  pairs: AspectPair[];
  keywords: string[];
}

export interface CartItem {
  productId: string;
  quantity: number;
  selectedColor: string;
  selectedVariant: string;
}

export interface OrderItem {
  productId: string;
  productName: string;
  price: number;
  quantity: number;
  selectedColor: string;
  selectedVariant: string;
}

export interface Order {
  id: string;
  customerName: string;
  customerEmail: string;
  shippingAddress: string;
  paymentMethod: string;
  items: OrderItem[];
  totalUsd: number;
  createdAt: string;
}

export interface AiSettings {
  analyzeEndpoint: string;
  healthEndpoint: string;
  fallbackEnabled: boolean;
}

export interface ServiceHealthState {
  aiOnline: boolean;
  aiReady: boolean;
  aiProvider: string;
  aiModel: string;
  aiMessage: string;
  dbOnline: boolean;
  dbMessage: string;
  checkedAt: string;
}

export interface ToastMessage {
  id: string;
  type: 'success' | 'error' | 'info' | 'warning';
  title: string;
  description?: string;
}
