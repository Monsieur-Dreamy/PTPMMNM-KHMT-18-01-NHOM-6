import { Product, Review } from '../types';

function escapeCsvCell(value: string | number | boolean | null | undefined): string {
  const raw = value === null || value === undefined ? '' : String(value);
  if (raw.includes('"') || raw.includes(',') || raw.includes('\n') || raw.includes('\r')) {
    return `"${raw.replace(/"/g, '""')}"`;
  }
  return raw;
}

/**
 * Xuất báo cáo đánh giá & phân tích AI ra tệp CSV chuẩn UTF-8 BOM (mở đúng tiếng Việt trên Excel).
 */
export function exportReviewsToCsv(
  reviews: Review[],
  productsMap: Map<string, Product>,
  filenamePrefix = 'feedia_absa_report'
): void {
  const headers = [
    'Review ID',
    'Created At',
    'Product SKU',
    'Product Name',
    'Category',
    'Author',
    'Verified Purchase',
    'Rating (Stars)',
    'Variant',
    'Overall Sentiment',
    'AI Aspect Pairs',
    'Extracted Evidences',
    'Review Content',
    'Status',
    'Admin Reply',
  ];

  const lines: string[] = [headers.map(escapeCsvCell).join(',')];

  for (const rev of reviews) {
    const prod = productsMap.get(rev.productId);
    const pairsText = rev.pairs.map((p) => `${p.topic}:${p.sentiment}`).join(' | ');
    const evText = rev.pairs.map((p) => `${p.topic}="${p.evidence}"`).join(' | ');

    const row = [
      rev.id,
      rev.createdAt,
      prod?.sku ?? rev.productId,
      prod?.name ?? 'Unknown Product',
      prod?.category ?? '',
      rev.authorName,
      rev.verifiedPurchase ? 'Yes' : 'No',
      rev.rating,
      rev.variantPurchased,
      rev.overallSentiment,
      pairsText,
      evText,
      rev.content,
      rev.status,
      rev.adminReply?.text ?? '',
    ];

    lines.push(row.map(escapeCsvCell).join(','));
  }

  const bom = '\uFEFF';
  const csvContent = bom + lines.join('\r\n');
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');

  const link = document.createElement('a');
  link.href = url;
  link.setAttribute('download', `${filenamePrefix}_${stamp}.csv`);
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}
