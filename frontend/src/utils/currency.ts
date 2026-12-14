import { CurrencyCode } from '../types';

const EXCHANGE_RATES: Record<CurrencyCode, number> = {
  USD: 1,
  VND: 25400,
  EUR: 0.92,
};

export function convertPrice(usdAmount: number, currency: CurrencyCode): number {
  return usdAmount * EXCHANGE_RATES[currency];
}

export function formatCurrency(usdAmount: number, currency: CurrencyCode): string {
  const converted = convertPrice(usdAmount, currency);
  if (currency === 'VND') {
    const rounded = Math.round(converted / 1000) * 1000;
    return new Intl.NumberFormat('vi-VN').format(rounded) + ' ₫';
  }
  if (currency === 'EUR') {
    return new Intl.NumberFormat('de-DE', {
      style: 'currency',
      currency: 'EUR',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(converted);
  }
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(converted);
}

export function discountPercent(price: number, originalPrice?: number): number {
  if (!originalPrice || originalPrice <= price) {
    return 0;
  }
  return Math.round(((originalPrice - price) / originalPrice) * 100);
}
