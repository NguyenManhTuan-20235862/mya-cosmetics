import type { Product } from '@/types/catalog';

export function normalizeSearch(value: string): string {
  return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLocaleLowerCase('vi').trim();
}
export function matchesProduct(product: Product, search: string): boolean {
  const tokens = normalizeSearch(search).split(/\s+/).filter(Boolean);
  const text = normalizeSearch([product.name, product.brand.name, product.category.name, ...product.variants.filter(v => v.is_active).map(v => `${v.sku} ${v.name}`)].join(' '));
  return tokens.every(token => text.includes(token));
}
export const formatPrice = (value: number) => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(value);
export function productPricing(product: Product) {
  const variants = product.variants.filter(v => v.is_active).sort((a, b) => a.price - b.price);
  const variant = variants[0];
  return { variant, ranged: variants.some(v => v.price !== variant.price), discount: variant.compare_price && variant.compare_price > variant.price ? Math.round((1 - variant.price / variant.compare_price) * 100) : 0 };
}
export const stockLabel = (status: Product['variants'][number]['stock_status']) => status === null ? 'Chưa xác định tồn kho' : status === 'out' ? 'Tạm hết hàng' : status === 'low' ? 'Tồn thấp' : 'Còn hàng';
