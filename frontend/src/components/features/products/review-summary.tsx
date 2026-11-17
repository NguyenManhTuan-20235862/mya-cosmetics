import '@/styles/rating.css';
import { formatRating, ratingDisplay, type RatingSummary } from '@/lib/rating';
import { RatingStars } from './product-rating';

/** Average, stars and the share of each star, shown under the reviews heading. */
export function ReviewSummary({ summary }: { summary: RatingSummary }) {
  const display = ratingDisplay(summary.average, summary.count);
  if (display.kind === 'none') return null;
  if (display.kind === 'few') return <p className="review-summary-few">Mới có {display.count} đánh giá</p>;
  return <div className="review-summary">
    <div className="review-summary-score">
      <strong>{display.label}</strong>
      <span>/5</span>
      <RatingStars value={display.average} />
      <p>{display.count} đánh giá</p>
    </div>
    <ul className="review-summary-bars" aria-label={`Phân bố số sao, điểm trung bình ${formatRating(display.average)} trên 5`}>
      {[5, 4, 3, 2, 1].map(star => {
        const total = summary.distribution[String(star)] ?? 0;
        return <li key={star}>
          <span>{star} sao</span>
          <span className="review-summary-bar" aria-hidden="true"><span style={{ width: `${display.count ? total / display.count * 100 : 0}%` }} /></span>
          <span>{total}<span className="sr-only"> đánh giá</span></span>
        </li>;
      })}
    </ul>
  </div>;
}
