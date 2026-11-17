'use client';
import '@/styles/reviews.css';
import { reviewImageUrl, type ReviewRow } from '@/lib/reviews';

/** Photos of the review under the pointer, shown in the free space under the section heading. */
export function ReviewPreview({ review, onOpen }: { review: ReviewRow | null; onOpen: (index: number) => void }) {
  const images = review?.images ?? [];
  return <div className="review-preview" aria-live="polite">
    {!review && <p className="review-preview-empty">Rê chuột vào một đánh giá để xem ảnh của đánh giá đó.</p>}
    {review && !images.length && <p className="review-preview-empty">Đánh giá này không có ảnh.</p>}
    {review && images.length > 0 && <>
      <p className="eyebrow">ẢNH TỪ KHÁCH HÀNG</p>
      <button type="button" className="review-preview-main" onClick={() => onOpen(0)} aria-label={`Xem ảnh lớn của đánh giá ${review.rating} sao`}>
        {/* Private-bucket review photo served by the API; not part of the Next image optimizer. */}
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img key={review.id} src={reviewImageUrl(images[0])} alt={`Ảnh 1 trong đánh giá ${review.rating} sao`} decoding="async" />
      </button>
      {images.length > 1 && <ul className="review-preview-thumbs">
        {images.slice(1).map((path, index) => <li key={path}>
          <button type="button" onClick={() => onOpen(index + 1)} aria-label={`Xem ảnh ${index + 2}`}>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={reviewImageUrl(path)} alt="" loading="lazy" decoding="async" />
          </button>
        </li>)}
      </ul>}
    </>}
  </div>;
}
