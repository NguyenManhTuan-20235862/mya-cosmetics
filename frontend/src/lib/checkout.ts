import type { CatalogImage, Product } from '@/types/catalog';
import { cartRow, readCart, type CartEntry } from './cart';

export const ORDER_PREVIEW_KEY = 'mya.order.preview.v1';
export const ORDER_PREVIEW_TTL = 30 * 60 * 1000;
export type Receiver = { receiver_name: string; receiver_phone: string; province: string; ward: string; street: string; customer_note: string };
export type ReceiverErrors = Partial<Record<keyof Receiver, string>>;
export type OrderPreview = {
  version: 1; mode: 'preview'; status: 'new'; code: string; createdAt: number; expiresAt: number;
  receiver: Receiver; items: { variantId: string; productName: string; variantName: string; sku: string; quantity: number; unitPrice: number; lineTotal: number; image: CatalogImage }[];
  subtotal: number; discount: 0; shippingFee: null; total: number;
};
export function validateReceiver(input: Receiver): { value: Receiver; errors: ReceiverErrors } {
  const trim = (text: string) => typeof text === 'string' ? text.trim() : '';
  const value: Receiver = {
    receiver_name: trim(input.receiver_name),
    receiver_phone: trim(input.receiver_phone),
    province: trim(input.province),
    ward: trim(input.ward),
    street: trim(input.street),
    customer_note: trim(input.customer_note),
  };
  const phone = value.receiver_phone.replace(/[\s().-]/g, '').replace(/^\+84/, '0').replace(/^84(?=\d{9}$)/, '0');
  value.receiver_phone = phone;
  const errors: ReceiverErrors = {};
  const required: [keyof Receiver, number, string][] = [['receiver_name', 150, 'họ tên người nhận'], ['province', 100, 'tỉnh / thành phố'], ['ward', 100, 'phường / xã'], ['street', 255, 'số nhà, tên đường']];
  for (const [key, max, label] of required) {
    if (!value[key]) errors[key] = `Vui lòng nhập ${label}.`;
    else if (value[key].length > max) errors[key] = `Thông tin tối đa ${max} ký tự.`;
  }
  if (!/^0[35789]\d{8}$/.test(phone)) errors.receiver_phone = 'Nhập số di động Việt Nam gồm 10 số, hoặc dạng +84.';
  if (value.customer_note.length > 2000) errors.customer_note = 'Ghi chú tối đa 2.000 ký tự.';
  return { value, errors };
}
export function createOrderPreview(entries: CartEntry[], products: Product[], receiver: Receiver, key: string, now: number): OrderPreview {
  const validated = validateReceiver(receiver);
  if (Object.keys(validated.errors).length) throw new Error('Vui lòng kiểm tra thông tin người nhận.');
  const normalized = readCart(JSON.stringify({ version: 1, items: entries }));
  if (!normalized.length) throw new Error('Giỏ hàng đang trống.');
  if (!/^[a-f0-9-]{36}$/i.test(key)) throw new Error('Không thể tạo mã đơn minh họa.');
  const items = normalized.map(entry => {
    const row = cartRow(entry, products);
    if (row.reason || !row.variant || !row.product) throw new Error(row.reason ?? 'Sản phẩm không còn khả dụng.');
    return { variantId: entry.variantId, productName: row.product.name, variantName: row.variant.name, sku: row.variant.sku, quantity: entry.quantity, unitPrice: row.variant.price, lineTotal: row.amount, image: { ...row.variant.image } };
  });
  const subtotal = items.reduce((sum, item) => sum + item.lineTotal, 0);
  return { version: 1, mode: 'preview', status: 'new', code: `DEMO-${key.toUpperCase()}`, createdAt: now, expiresAt: now + ORDER_PREVIEW_TTL, receiver: validated.value, items, subtotal, discount: 0, shippingFee: null, total: subtotal };
}
// Removes only the reviewed quantities; newly added items/units remain in the cart.
export function remainingCart(current: CartEntry[], reviewed: CartEntry[]): CartEntry[] {
  return current.flatMap(entry => {
    const used = reviewed.find(row => row.variantId === entry.variantId)?.quantity ?? 0;
    return entry.quantity > used ? [{ ...entry, quantity: entry.quantity - used }] : [];
  });
}
export function persistOrderPreview(order: OrderPreview, storage: Pick<Storage, 'setItem' | 'removeItem'>, complete: () => void): void {
  storage.setItem(ORDER_PREVIEW_KEY, JSON.stringify(order));
  try { complete(); } catch {
    try { storage.removeItem(ORDER_PREVIEW_KEY); } catch { /* A later retry overwrites this incomplete attempt with the same request key. */ }
    throw new Error('Không thể cập nhật giỏ đã lưu. Thông tin nhập vẫn được giữ; vui lòng thử lại.');
  }
}
export function readOrderPreview(raw: string | null, now: number): OrderPreview | null {
  if (!raw) return null;
  try {
    const data = JSON.parse(raw) as OrderPreview;
    if (data.version !== 1 || data.mode !== 'preview' || data.status !== 'new' || !/^DEMO-[A-F0-9-]{36}$/.test(data.code) || !Number.isSafeInteger(data.createdAt) || !Number.isSafeInteger(data.expiresAt) || data.createdAt > now || data.expiresAt !== data.createdAt + ORDER_PREVIEW_TTL || data.expiresAt <= now || data.shippingFee !== null || data.discount !== 0 || !data.receiver || !Array.isArray(data.items) || !data.items.length || data.items.length > 200) return null;
    if (['receiver_name', 'receiver_phone', 'province', 'ward', 'street', 'customer_note'].some(key => typeof data.receiver[key as keyof Receiver] !== 'string')) return null;
    if (Object.keys(validateReceiver(data.receiver).errors).length) return null;
    const seen = new Set<string>();
    for (const item of data.items) {
      if (!item || typeof item.variantId !== 'string' || !item.variantId || seen.has(item.variantId) || !Number.isSafeInteger(item.quantity) || item.quantity < 1 || item.quantity > 999 || !Number.isSafeInteger(item.unitPrice) || item.unitPrice < 0 || !Number.isSafeInteger(item.lineTotal) || item.lineTotal !== item.unitPrice * item.quantity || [item.productName, item.variantName, item.sku].some(text => typeof text !== 'string' || !text.trim() || text.length > 255) || item.image?.url !== '/images/makeup-products.webp' || typeof item.image.alt_text !== 'string' || (item.image.sprite_index !== undefined && (!Number.isInteger(item.image.sprite_index) || item.image.sprite_index < 0 || item.image.sprite_index > 5))) return null;
      seen.add(item.variantId);
    }
    const sum = data.items.reduce((n, item) => n + item.lineTotal, 0);
    return Number.isSafeInteger(sum) && data.subtotal === sum && data.total === sum ? data : null;
  } catch { return null; }
}
