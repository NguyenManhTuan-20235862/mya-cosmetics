import '@/styles/rating.css';
import { formatRating, ratingDisplay } from '@/lib/rating';

/** Five stars filled in proportion to the average (4.2 fills 84%). */
export function RatingStars({ value }: { value: number }) {
  const percent = Math.min(5, Math.max(0, value)) / 5 * 100;
  return <span className="rating-stars" role="img" aria-label={`${formatRating(value)} trên 5 sao`}>
    <span aria-hidden="true">★★★★★<span className="rating-stars-fill" style={{ width: `${percent}%` }}>★★★★★</span></span>
  </span>;
}

/** Compact rating line for product cards: nothing without reviews, only the count under three. */
export function ProductRating({ average, count }: { average?: number | null; count?: number | null }) {
  const display = ratingDisplay(average, count);
  if (display.kind === 'none') return null;
  if (display.kind === 'few') return <p className="product-rating product-rating--few">Mới có {display.count} đánh giá</p>;
  return <p className="product-rating">
    <RatingStars value={display.average} />
    <span className="product-rating-score">{display.label}</span>
    <span className="product-rating-count">({display.count})<span className="sr-only"> đánh giá</span></span>
  </p>;
}
