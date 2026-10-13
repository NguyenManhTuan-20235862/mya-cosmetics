'use client';
import { useEffect,useRef,useState,type ReactNode } from 'react';
import type { Product } from '@/types/catalog';
import { CartContext as Context } from './cart-context';
import { CART_KEY,MAX_QUANTITY,cartRow,readCart,type CartEntry } from '@/lib/cart';
import { remainingCart } from '@/lib/checkout';
export default function PreviewCartProvider({ products, children }: { products: Product[]; children: ReactNode }) {
  const [entries, setEntries] = useState<CartEntry[]>([]);
  const current = useRef<CartEntry[]>([]);
  const [ready, setReady] = useState(false);
  const [message, setMessage] = useState('');
  useEffect(() => {
    function load(raw: string | null) { try { const rows = readCart(raw); current.current = rows; setEntries(rows); } catch { current.current = []; setEntries([]); setMessage('Giỏ đã lưu không hợp lệ. Vui lòng thêm lại sản phẩm.'); } }
    try { load(localStorage.getItem(CART_KEY)); } catch { setMessage('Không thể đọc giỏ đã lưu trên trình duyệt.'); }
    setReady(true);
    function sync(event: StorageEvent) { if (event.storageArea === localStorage && (event.key === CART_KEY || event.key === null)) load(event.newValue); }
    window.addEventListener('storage', sync);
    return () => window.removeEventListener('storage', sync);
  }, []);
  function save(next: CartEntry[], notice: string) {
    current.current = next; setEntries(next);
    try { localStorage.setItem(CART_KEY, JSON.stringify({ version: 1, items: next })); setMessage(notice); }
    catch { setMessage(`${notice} Không thể lưu trên trình duyệt; giỏ có thể mất khi tải lại.`); }
  }
  function valid(id: string, quantity: number) {
    if (!ready || !Number.isSafeInteger(quantity) || quantity < 1 || quantity > MAX_QUANTITY) { setMessage(`Số lượng phải là số nguyên từ 1 đến ${MAX_QUANTITY}.`); return false; }
    const row = cartRow({ variantId: id, quantity }, products);
    if (row.reason) { setMessage(row.reason); return false; } return true;
  }
  return <Context.Provider value={{ entries, ready, message, products,
    add: (id, quantity) => { const existing = current.current.find(r => r.variantId === id); const total = (existing?.quantity ?? 0) + quantity; if (!existing && current.current.length >= 200) { setMessage('Giỏ đã đạt giới hạn 200 phiên bản.'); return false; } if (!Number.isSafeInteger(quantity) || quantity < 1 || !valid(id, total)) return false; save(existing ? current.current.map(r => r.variantId === id ? { ...r, quantity: total } : r) : [...current.current, { variantId: id, quantity }], 'Đã thêm vào giỏ hàng minh họa.'); return true; },
    update: (id, quantity) => { const old = current.current.find(r => r.variantId === id); if (!old) return; const reducing = ready && Number.isSafeInteger(quantity) && quantity >= 1 && quantity < old.quantity; if (reducing || valid(id, quantity)) save(current.current.map(r => r.variantId === id ? { ...r, quantity } : r), 'Đã cập nhật số lượng.'); },
    remove: id => save(current.current.filter(r => r.variantId !== id), 'Đã xóa sản phẩm khỏi giỏ.'),
    complete: reviewed => {
      // Persist before clearing state; a storage failure keeps the original cart.
      let latest = current.current;
      const saved = localStorage.getItem(CART_KEY);
      if (saved !== null) latest = readCart(saved);
      const next = remainingCart(latest, reviewed);
      localStorage.setItem(CART_KEY, JSON.stringify({ version: 1, items: next }));
      current.current = next; setEntries(next); setMessage('Đã lưu đơn minh họa; chưa gửi đến shop.');
    },
  }}>{children}</Context.Provider>;
}
