'use client';
import '@/styles/reviews.css';
import { useState } from 'react';
import { Modal } from '@/components/ui/modal';
import { reviewImageUrl, type ReviewRow } from '@/lib/reviews';
import { ReviewStars } from './review-stars';

/** Full review: complete text, shop reply and a photo viewer. */
export default function ReviewDetail({ review, startIndex = 0, onClose }: { review: ReviewRow; startIndex?: number; onClose: () => void }) {
  const [index, setIndex] = useState(Math.min(startIndex, Math.max(0, review.images.length - 1)));
  return <Modal titleId="review-detail-title" onClose={onClose} className="review-modal">
    <h2 id="review-detail-title"><ReviewStars rating={review.rating} /> <span>{review.author}</span></h2>
    <time dateTime={review.created_at}>{new Date(review.created_at).toLocaleDateString('vi-VN')}</time>
    {review.content?.trim() ? <p className="review-modal-text">{review.content}</p> : <p className="review-modal-text review-modal-muted">Khách không viết nhận xét.</p>}
    {review.images.length > 0 && <div className="review-modal-photos">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img key={review.images[index]} src={reviewImageUrl(review.images[index])} alt={`Ảnh ${index + 1} trên ${review.images.length} trong đánh giá`} decoding="async" />
      {review.images.length > 1 && <ul>
        {review.images.map((path, position) => <li key={path}>
          <button type="button" aria-pressed={position === index} aria-label={`Xem ảnh ${position + 1}`} onClick={() => setIndex(position)}>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={reviewImageUrl(path)} alt="" loading="lazy" decoding="async" />
          </button>
        </li>)}
      </ul>}
    </div>}
    {review.admin_reply?.trim() && <div className="product-review-reply">
      <h3>Phản hồi từ shop</h3>
      <p>{review.admin_reply}</p>
    </div>}
  </Modal>;
}
