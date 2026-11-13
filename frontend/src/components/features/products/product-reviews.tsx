'use client';
import { useEffect, useState } from 'react';
import { api } from '@/lib/api';

type Row = {
  id: string;
  rating: number;
  content: string | null;
  admin_reply: string | null;
  created_at: string;
  author: string;
};

function alignFocusedReviews(list: HTMLDivElement | null) {
  const anchor = list?.closest('#product-reviews');
  // Realign after the lazy content mounts, unless the user has moved focus away.
  if (anchor && document.activeElement === anchor && window.location.hash === '#product-reviews') {
    anchor.scrollIntoView({ block: 'start', behavior: 'instant' });
  }
}

export function ProductReviews({ slug }: { slug: string }) {
  const [rows, setRows] = useState<Row[]>([]);
  const [page, setPage] = useState(1);
  const [last, setLast] = useState(1);
  const [ready, setReady] = useState(false);
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);

  useEffect(() => {
    let active = true;
    setReady(false);
    setError('');
    api<{ data: Row[]; meta: { last_page: number } }>(`products/${encodeURIComponent(slug)}/reviews?page=${page}`)
      .then(r => { if (active) { setRows(r.data); setLast(r.meta.last_page); } })
      .catch(e => { if (active) setError(e.message); })
      .finally(() => { if (active) setReady(true); });
    return () => { active = false; };
  }, [slug, page, reload]);

  return <div className="product-review-list" ref={alignFocusedReviews}>
      {error ? <p role="alert">{error} <button onClick={() => setReload(n => n + 1)}>Thử lại</button></p>
        : !ready ? <p role="status">Đang tải…</p>
        : !rows.length ? <p>Chưa có đánh giá được duyệt.</p>
        : rows.map(r => <article className="product-review-card" key={r.id}>
          <h3>{r.rating}/5 · {r.author}</h3>
          <p>{r.content}</p>
          <time dateTime={r.created_at}>{new Date(r.created_at).toLocaleDateString('vi-VN')}</time>
          {r.admin_reply?.trim() && <div className="product-review-reply">
            <h4>Phản hồi từ shop</h4>
            <p>{r.admin_reply}</p>
          </div>}
        </article>)}
      <div className="product-review-pagination">
        {page > 1 && <button onClick={() => setPage(n => n - 1)}>Trang trước</button>}
        {page < last && <button onClick={() => setPage(n => n + 1)}>Trang sau</button>}
      </div>
  </div>;
}
