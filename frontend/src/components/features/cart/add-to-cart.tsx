'use client';
import { useState } from 'react';
import Link from 'next/link';
import type { ProductVariant } from '@/types/catalog';
import { MAX_QUANTITY } from '@/lib/cart';
import { useCart } from './cart-context';
export function AddToCart({ variant }: { variant: ProductVariant }) {
  const { add, entries, ready, message } = useCart();
  const [quantity, setQuantity] = useState(1);
  const [feedback, setFeedback] = useState(false); const [busy,setBusy]=useState(false);
  const inCart = entries.find(r => r.variantId === variant.id)?.quantity ?? 0;
  const limit = Math.max(0, Math.min(MAX_QUANTITY, variant.sellable_stock ?? 0) - inCart);
  return <div className="add-cart"><div className="add-cart-controls"><div className="quantity-control" aria-label="Số lượng thêm vào giỏ"><button aria-label="Giảm số lượng thêm" disabled={quantity <= 1} onClick={() => setQuantity(quantity - 1)}>−</button><output aria-label="Số lượng thêm">{quantity}</output><button aria-label="Tăng số lượng thêm" disabled={quantity >= limit} onClick={() => setQuantity(quantity + 1)}>+</button></div><button className="button" disabled={busy || !ready || quantity > limit || !variant.is_active} onClick={async () => { setBusy(true); await add(variant.id, quantity); setFeedback(true); setBusy(false); }}>Thêm vào giỏ</button></div>{limit === 0 && <p className="cart-help">{variant.sellable_stock === null ? 'Chưa xác định tồn kho.' : variant.sellable_stock === 0 ? 'Phiên bản này tạm hết hàng.' : 'Giỏ đã đạt số lượng có thể thêm.'}</p>}{feedback && <p role="status" className="cart-help">{message} <Link href="/gio-hang">Xem giỏ hàng ↗</Link></p>}</div>;
}
