'use client';
import dynamic from 'next/dynamic';
import { useEffect, useRef, useState } from 'react';
import type { ReviewRow } from '@/lib/reviews';
import type { RatingSummary } from '@/lib/rating';
import { ReviewSummary } from './review-summary';
import { ReviewPreview } from './review-preview';
import { ReviewWriter } from './review-writer';

const Reviews = dynamic(() => import('./product-reviews').then(m => m.ProductReviews), { ssr: false, loading: () => <p role="status">Đang tải đánh giá…</p> });
const ReviewDetail = dynamic(() => import('./review-detail'), { ssr: false });

export function LazyProductReviews({ slug, productId, productName }: { slug: string; productId: string; productName: string }) {
  const anchor = useRef<HTMLElement>(null);
  const [visible, setVisible] = useState(false);
  const [active, setActive] = useState<ReviewRow | null>(null);
  const [summary, setSummary] = useState<RatingSummary | null>(null);
  const [detail, setDetail] = useState<{ review: ReviewRow; index: number } | null>(null);
  useEffect(() => {
    const observer = new IntersectionObserver(([entry]) => { if (entry.isIntersecting) { setVisible(true); observer.disconnect(); } }, { rootMargin: '250px' });
    if (anchor.current) observer.observe(anchor.current);
    return () => observer.disconnect();
  }, []);
  return <section id="product-reviews" ref={anchor} className="detail-content-section product-reviews-section" tabIndex={-1} aria-labelledby="product-reviews-title" style={{ minHeight: 160 }}>
    <div className="detail-section-heading review-heading">
      <h2 id="product-reviews-title">Đánh giá sản phẩm</h2>
      {summary && <ReviewSummary summary={summary} />}
      <ReviewWriter slug={slug} productId={productId} productName={productName} />
      <ReviewPreview review={active} onOpen={index => { if (active) setDetail({ review: active, index }); }} />
    </div>
    <div>
      {visible
        ? <Reviews slug={slug} onActive={setActive} onSummary={setSummary} onOpen={(review, index) => setDetail({ review, index })} />
        : <button type="button" className="text-link" onClick={() => setVisible(true)}>Xem đánh giá ↓</button>}
    </div>
    {detail && <ReviewDetail review={detail.review} startIndex={detail.index} onClose={() => setDetail(null)} />}
  </section>;
}
