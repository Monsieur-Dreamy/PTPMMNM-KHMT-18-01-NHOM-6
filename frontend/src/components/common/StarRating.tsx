import { Star } from 'lucide-react';

interface StarRatingProps {
  rating: number;
  size?: 'xs' | 'sm' | 'md' | 'lg';
  interactive?: boolean;
  onChange?: (rating: number) => void;
}

export function StarRating({
  rating,
  size = 'sm',
  interactive = false,
  onChange,
}: StarRatingProps) {
  const sizeClass =
    size === 'xs'
      ? 'w-3.5 h-3.5'
      : size === 'sm'
      ? 'w-4 h-4'
      : size === 'md'
      ? 'w-5 h-5'
      : 'w-7 h-7';

  return (
    <div className="inline-flex items-center gap-0.5" aria-label={`${rating} trên 5 sao`}>
      {[1, 2, 3, 4, 5].map((star) => {
        const filled = rating >= star - 0.25;
        if (interactive) {
          return (
            <button
              key={star}
              type="button"
              onClick={() => onChange?.(star)}
              className="p-0.5 transition-transform hover:scale-110 focus:outline-none"
              aria-label={`Chọn ${star} sao`}
            >
              <Star
                className={`${sizeClass} ${
                  star <= rating
                    ? 'fill-[#EA580C] text-[#EA580C]'
                    : 'fill-transparent text-gray-300 hover:text-[#EA580C]'
                }`}
              />
            </button>
          );
        }
        return (
          <Star
            key={star}
            className={`${sizeClass} ${
              filled ? 'fill-[#EA580C] text-[#EA580C]' : 'fill-gray-200 text-gray-200'
            }`}
          />
        );
      })}
    </div>
  );
}
