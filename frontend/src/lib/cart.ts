import type { Product } from '@/types/catalog';
export const CART_KEY = 'mya.cart.preview.v1';
// Keep equal to backend config('shop.max_quantity_per_sku') (SHOP_MAX_QTY_PER_SKU, default 30).
export const MAX_QUANTITY = 30;
export const cartQuantityLimit = (variant?: Product['variants'][number] | null) =>
  !variant?.price_stale && (variant?.stock_status === 'in' || variant?.stock_status === 'low') ? Math.min(MAX_QUANTITY, variant.previewStock ?? MAX_QUANTITY) : 0;
export type CartEntry = { variantId: string; quantity: number };
export function readCart(raw: string | null): CartEntry[] {
  if (!raw) return [];
  const parsed = JSON.parse(raw);
  if (parsed?.version !== 1 || !Array.isArray(parsed.items) || parsed.items.length > 200) throw new Error('Invalid cart');
  const seen = new Set<string>();
  return parsed.items.map((item: CartEntry) => {
    if (!item || typeof item.variantId !== 'string' || !item.variantId || item.variantId.length > 120 || seen.has(item.variantId) || !Number.isSafeInteger(item.quantity) || item.quantity < 1 || item.quantity > MAX_QUANTITY) throw new Error('Invalid cart item');
    seen.add(item.variantId);
    return { variantId: item.variantId, quantity: item.quantity };
  });
}
export function cartRow(entry: CartEntry, products: Product[]) {
  const product = products.find(p => p.variants.some(v => v.id === entry.variantId));
  const variant = product?.variants.find(v => v.id === entry.variantId);
  const reason = !product?.is_active || !product.category.is_active || !variant?.is_active ? 'Sản phẩm không còn khả dụng' : (variant.price_stale || variant.stock_status === null) ? 'Chưa xác định tồn kho' : variant.stock_status === 'out' ? 'Tạm hết hàng' : variant.previewStock !== undefined && entry.quantity > variant.previewStock ? 'Số lượng vượt tồn minh họa' : null;
  const amount = product?.is_active && product.category.is_active && variant?.is_active ? variant.price * entry.quantity : 0;
  return { ...entry, product, variant, reason, amount };
}
