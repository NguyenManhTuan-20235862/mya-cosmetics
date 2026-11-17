'use client';
import '@/styles/reviews.css';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { Modal } from '@/components/ui/modal';
import { api } from '@/lib/api';
import { ReviewForm } from './review-form';

type Eligible = { id: string; order_code: string; delivered_at: string | null };
type State =
  | { kind: 'loading' }
  | { kind: 'error'; message: string }
  | { kind: 'ready'; orders: Eligible[]; purchased: number };

/** Asks the server which delivered orders of this customer can still review the product, then shows the form. */
export default function ReviewDialog({ productId, productName, onClose }: { productId: string; productName: string; onClose: () => void }) {
  const [state, setState] = useState<State>({ kind: 'loading' });
  const [orderId, setOrderId] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [sent, setSent] = useState(false);

  useEffect(() => {
    let active = true;
    setState({ kind: 'loading' });
    api<{ data: Eligible[]; meta: { purchased: number } }>(`customer/products/${encodeURIComponent(productId)}/reviewable-orders`)
      .then(reply => { if (!active) return; setState({ kind: 'ready', orders: reply.data, purchased: reply.meta.purchased }); setOrderId(reply.data[0]?.id ?? ''); })
      .catch(error => { if (active) setState({ kind: 'error', message: error instanceof Error ? error.message : 'Không thể kiểm tra đơn hàng.' }); });
    return () => { active = false; };
  }, [productId, attempt]);

  return <Modal titleId="review-dialog-title" onClose={onClose} className="review-dialog">
    <h2 id="review-dialog-title">Đánh giá sản phẩm</h2>
    {state.kind === 'loading' && <p role="status">Đang kiểm tra đơn hàng của bạn…</p>}
    {state.kind === 'error' && <>
      <p role="alert">{state.message}</p>
      <button type="button" className="button" onClick={() => setAttempt(n => n + 1)}>Thử lại</button>
    </>}
    {state.kind === 'ready' && state.orders.length === 0 && <>
      <p>{state.purchased > 0
        ? 'Bạn đã đánh giá sản phẩm này cho mọi đơn đã nhận. Cảm ơn bạn!'
        : 'Chỉ khách đã nhận hàng mới đánh giá được. Khi đơn có sản phẩm này được giao thành công, bạn sẽ đánh giá được tại đây hoặc trong trang đơn hàng.'}</p>
      <Link className="text-link" href="/tai-khoan/don-hang" onClick={onClose}>Xem đơn hàng của tôi</Link>
    </>}
    {state.kind === 'ready' && state.orders.length > 0 && <>
      {!sent && state.orders.length > 1 && <div className="checkout-field">
        <label htmlFor="review-order">Đơn hàng đã mua</label>
        <select id="review-order" value={orderId} onChange={event => setOrderId(event.target.value)}>
          {state.orders.map(order => <option key={order.id} value={order.id}>
            {order.order_code}{order.delivered_at ? ` · giao ${new Date(order.delivered_at).toLocaleDateString('vi-VN')}` : ''}
          </option>)}
        </select>
      </div>}
      <ReviewForm key={orderId} orderId={orderId} products={[{ id: productId, name: productName }]} onSubmitted={() => setSent(true)} />
      {sent && <button type="button" className="button" onClick={onClose}>Đóng</button>}
    </>}
  </Modal>;
}
