import type { Product } from '@/types/catalog';
export const CART_KEY = 'mya.cart.preview.v1';
export const MAX_QUANTITY = 999;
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
  const reason = !product?.is_active || !product.category.is_active || !variant?.is_active ? 'Sản phẩm không còn khả dụng' : variant.sellable_stock === null ? 'Chưa xác định tồn kho' : variant.sellable_stock <= 0 ? 'Tạm hết hàng' : entry.quantity > variant.sellable_stock ? `Chỉ còn ${variant.sellable_stock} sản phẩm, vui lòng giảm số lượng` : null;
  const amount = product?.is_active && product.category.is_active && variant?.is_active ? variant.price * entry.quantity : 0;
  return { ...entry, product, variant, reason, amount };
}
