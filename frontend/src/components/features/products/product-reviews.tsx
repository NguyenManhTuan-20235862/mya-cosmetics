'use client';
import '@/styles/reviews.css';
import { useCallback, useEffect, useRef, useState, type UIEvent } from 'react';
import { api } from '@/lib/api';
import { firstReviewWithImages, type ReviewRow } from '@/lib/reviews';
import type { RatingSummary } from '@/lib/rating';
import { ReviewStars } from './review-stars';

type Page = { data: ReviewRow[]; meta: { last_page: number; summary?: RatingSummary } };

function alignFocusedReviews(list: HTMLDivElement | null) {
  const anchor = list?.closest('#product-reviews');
  // Realign after the lazy content mounts, unless the user has moved focus away.
  if (anchor && document.activeElement === anchor && window.location.hash === '#product-reviews') {
    anchor.scrollIntoView({ block: 'start', behavior: 'instant' });
  }
}

export function ProductReviews({ slug, onActive, onOpen, onSummary }: {
  slug: string;
  onActive: (review: ReviewRow | null) => void;
  onSummary?: (summary: RatingSummary) => void;
  onOpen: (review: ReviewRow, index: number) => void;
}) {
  const [rows, setRows] = useState<ReviewRow[]>([]);
  const [loaded, setLoaded] = useState(0);
  const [last, setLast] = useState(1);
  const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');
  const [fetching, setFetching] = useState(false);
  const busy = useRef(false);
  const generation = useRef(0);
  const onActiveRef = useRef(onActive);
  const onSummaryRef = useRef(onSummary);
  useEffect(() => { onActiveRef.current = onActive; onSummaryRef.current = onSummary; }, [onActive, onSummary]);

  const load = useCallback(async (page: number) => {
    if (busy.current) return;
    busy.current = true; setFetching(true); setError('');
    const version = generation.current;
    try {
      const reply = await api<Page>(`products/${encodeURIComponent(slug)}/reviews?page=${page}`);
      if (version !== generation.current) return;
      // A response cached before photos existed has no images field.
      const incoming = reply.data.map(row => ({ ...row, images: row.images ?? [] }));
      if (page === 1) {
        onActiveRef.current(firstReviewWithImages(incoming));
        // A response cached before summaries existed has no summary; the section then shows none.
        if (reply.meta.summary) onSummaryRef.current?.(reply.meta.summary);
      }
      setRows(previous => {
        if (page === 1) return incoming;
        const seen = new Set(previous.map(row => row.id));
        return [...previous, ...incoming.filter(row => !seen.has(row.id))];
      });
      setLoaded(page); setLast(reply.meta.last_page); setStatus('ready');
    } catch (failure) {
      if (version !== generation.current) return;
      setError(failure instanceof Error ? failure.message : 'Không thể tải đánh giá.');
      setStatus(current => (current === 'loading' ? 'error' : current));
    } finally {
      if (version === generation.current) { busy.current = false; setFetching(false); }
    }
  }, [slug]);

  useEffect(() => {
    generation.current += 1; busy.current = false;
    setRows([]); setLoaded(0); setLast(1); setStatus('loading');
    void load(1);
    return () => { generation.current += 1; };
  }, [slug, load]);

  const hasMore = loaded < last;
  function onScroll(event: UIEvent<HTMLDivElement>) {
    const box = event.currentTarget;
    if (hasMore && !busy.current && box.scrollHeight - box.scrollTop - box.clientHeight < 140) void load(loaded + 1);
  }

  // The wrapper exists in every state so the section can be realigned once the lazy chunk mounts.
  let body;
  if (status === 'loading') body = <p role="status">Đang tải đánh giá…</p>;
  else if (status === 'error') body = <p role="alert">{error} <button type="button" className="text-link" onClick={() => void load(1)}>Thử lại</button></p>;
  else if (!rows.length) body = <p>Chưa có đánh giá được duyệt. Hãy là người đầu tiên chia sẻ trải nghiệm.</p>;
  else body = <div className="review-scroll" role="region" aria-label="Danh sách đánh giá, cuộn để xem thêm" tabIndex={0} onScroll={onScroll}>
    <ul className="review-items">
      {rows.map(row => <li key={row.id}>
        <article className="product-review-card" aria-labelledby={`review-${row.id}`}
          onMouseEnter={() => onActive(row)} onFocusCapture={() => onActive(row)}>
          <h3 id={`review-${row.id}`}><ReviewStars rating={row.rating} /> <span>{row.author}</span></h3>
          {row.content?.trim() && <p className="review-text">{row.content}</p>}
          <div className="review-card-meta">
            <time dateTime={row.created_at}>{new Date(row.created_at).toLocaleDateString('vi-VN')}</time>
            {row.images.length > 0 && <span>{row.images.length} ảnh</span>}
            {row.admin_reply?.trim() && <span>Shop đã phản hồi</span>}
            <button type="button" className="review-open text-link" onClick={() => onOpen(row, 0)}
              aria-label={`Xem chi tiết đánh giá ${row.rating} sao${row.images.length ? `, có ${row.images.length} ảnh` : ''}`}>Xem chi tiết</button>
          </div>
        </article>
      </li>)}
    </ul>
    {hasMore && <div className="review-more">
      {error ? <p role="alert">{error}</p> : null}
      <button type="button" className="text-link" disabled={fetching} onClick={() => void load(loaded + 1)}>{fetching ? 'Đang tải…' : 'Xem thêm đánh giá'}</button>
    </div>}
  </div>;
  return <div className="product-review-list" ref={alignFocusedReviews}>{body}</div>;
}
