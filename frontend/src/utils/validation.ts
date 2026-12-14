import { Review } from '../types';

export interface ReviewValidationInput {
  productId: string;
  authorName: string;
  rating: number;
  content: string;
  files?: File[];
}

export interface ReviewValidationResult {
  valid: boolean;
  errors: {
    authorName?: string;
    rating?: string;
    content?: string;
    images?: string;
    duplicate?: string;
  };
  firstErrorMessage?: string;
}

const ALLOWED_MIME_TYPES = new Set(['image/jpeg', 'image/jpg', 'image/png', 'image/webp']);
const MAX_IMAGE_BYTES = 5 * 1024 * 1024; // 5MB
const MAX_IMAGE_COUNT = 5;

export function normalizeReviewContentForDedup(text: string): string {
  return text.trim().replace(/\s+/g, ' ').toLowerCase();
}

function isSpamContent(text: string): boolean {
  const trimmed = text.trim();
  // Lặp 1 ký tự liên tiếp >= 6 lần (VD: "aaaaaaaaaa", "1111111111")
  if (/(.)\1{5,}/u.test(trimmed)) {
    return true;
  }
  // Không chứa chữ cái hợp lệ nào (toàn ký tự đặc biệt / số)
  if (!/[\p{L}]/u.test(trimmed)) {
    return true;
  }
  const words = trimmed
    .toLowerCase()
    .split(/\s+/)
    .filter((w) => w.length > 0);
  if (words.length < 3) {
    return true;
  }
  // Tỷ lệ từ duy nhất quá thấp (VD: "ok ok ok ok ok")
  const uniqueWords = new Set(words);
  if (words.length >= 4 && uniqueWords.size === 1) {
    return true;
  }
  return false;
}

/**
 * Bước 3 — Kiểm tra chặt chẽ tính hợp lệ của đánh giá trước khi lưu Database.
 */
export function validateReviewSubmission(
  input: ReviewValidationInput,
  existingReviews: Review[]
): ReviewValidationResult {
  const errors: ReviewValidationResult['errors'] = {};

  if (!input.authorName || input.authorName.trim().length < 2) {
    errors.authorName = 'Vui lòng nhập tên hiển thị của bạn (tối thiểu 2 ký tự).';
  }

  if (!Number.isInteger(input.rating) || input.rating < 1 || input.rating > 5) {
    errors.rating = 'Vui lòng chọn mức đánh giá từ 1 đến 5 sao.';
  }

  const trimmedContent = (input.content || '').trim();
  if (trimmedContent.length === 0) {
    errors.content = 'Nội dung đánh giá không được để trống.';
  } else if (trimmedContent.length < 10) {
    errors.content = `Nội dung đánh giá quá ngắn (${trimmedContent.length}/10 ký tự tối thiểu). Hãy chia sẻ trải nghiệm cụ thể hơn.`;
  } else if (trimmedContent.length > 2000) {
    errors.content = `Nội dung đánh giá vượt quá giới hạn 2000 ký tự (${trimmedContent.length} ký tự).`;
  } else if (isSpamContent(trimmedContent)) {
    errors.content =
      'Nội dung chứa ký tự lặp vô nghĩa hoặc quá ít từ ngữ có nghĩa (nghi vấn spam). Vui lòng viết nhận xét thực tế.';
  }

  if (input.files && input.files.length > 0) {
    if (input.files.length > MAX_IMAGE_COUNT) {
      errors.images = `Chỉ được đính kèm tối đa ${MAX_IMAGE_COUNT} hình ảnh cho mỗi đánh giá.`;
    } else {
      for (const file of input.files) {
        if (!ALLOWED_MIME_TYPES.has(file.type.toLowerCase())) {
          errors.images = `Ảnh "${file.name}" sai định dạng. Chỉ chấp nhận JPG, PNG hoặc WEBP.`;
          break;
        }
        if (file.size > MAX_IMAGE_BYTES) {
          const mb = (file.size / (1024 * 1024)).toFixed(1);
          errors.images = `Ảnh "${file.name}" có dung lượng ${mb}MB vượt quá giới hạn 5MB.`;
          break;
        }
      }
    }
  }

  if (!errors.content) {
    const normalizedCandidate = normalizeReviewContentForDedup(trimmedContent);
    const duplicateExists = existingReviews.some(
      (rev) =>
        rev.productId === input.productId &&
        normalizeReviewContentForDedup(rev.content) === normalizedCandidate
    );
    if (duplicateExists) {
      errors.duplicate =
        'Đánh giá này bị trùng lặp nội dung với một nhận xét đã tồn tại trên sản phẩm này.';
    }
  }

  const orderedMessages = [
    errors.rating,
    errors.authorName,
    errors.content,
    errors.images,
    errors.duplicate,
  ].filter(Boolean) as string[];

  return {
    valid: orderedMessages.length === 0,
    errors,
    firstErrorMessage: orderedMessages[0],
  };
}
