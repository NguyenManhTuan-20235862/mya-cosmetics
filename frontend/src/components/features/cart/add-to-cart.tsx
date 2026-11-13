'use client';
import { useState } from 'react';
import Link from 'next/link';
import type { ProductVariant } from '@/types/catalog';
import { cartQuantityLimit } from '@/lib/cart';
import { useCart } from './cart-context';
export function AddToCart({ variant, stockMessageShown = false }: { variant: ProductVariant; stockMessageShown?: boolean }) {
  const { add, entries, ready, message } = useCart();
  const [quantity, setQuantity] = useState(1);
  const [feedback, setFeedback] = useState<{ variantId: string; added: boolean }>();
  const [busy, setBusy] = useState(false);
  const inCart = entries.find(r => r.variantId === variant.id)?.quantity ?? 0;
  const limit = Math.max(0, cartQuantityLimit(variant) - inCart);
  async function submit() {
    setBusy(true);
    setFeedback(undefined);
    try {
      const added = await add(variant.id, quantity);
      setFeedback({ variantId: variant.id, added });
    } catch {
      setFeedback({ variantId: variant.id, added: false });
    } finally {
      setBusy(false);
    }
  }

  return <div className="add-cart">
    <div className="add-cart-controls">
      <div className="quantity-control" role="group" aria-label="Số lượng thêm vào giỏ">
        <button type="button" aria-label="Giảm số lượng thêm" disabled={busy || quantity <= 1} onClick={() => setQuantity(quantity - 1)}>−</button>
        <output aria-label="Số lượng thêm">{quantity}</output>
        <button type="button" aria-label="Tăng số lượng thêm" disabled={busy || quantity >= limit} onClick={() => setQuantity(quantity + 1)}>+</button>
      </div>
      <button type="button" className="button" disabled={busy || !ready || quantity > limit || !variant.is_active} onClick={submit}>
        {busy ? 'Đang thêm…' : 'Thêm vào giỏ'}
      </button>
    </div>
    {limit === 0 && !stockMessageShown && <p className="cart-help">{variant.stock_status === null ? 'Chưa xác định tồn kho.' : variant.stock_status === 'out' ? 'Phiên bản này tạm hết hàng.' : 'Giỏ đã đạt số lượng có thể thêm.'}</p>}
    <p role="status" className="cart-help">
      {feedback?.variantId === variant.id && <>{message || (feedback.added ? 'Đã cập nhật giỏ hàng.' : 'Không thể cập nhật giỏ. Vui lòng thử lại.')}{feedback.added && <> <Link href="/gio-hang">Xem giỏ hàng ↗</Link></>}</>}
    </p>
  </div>;
}
