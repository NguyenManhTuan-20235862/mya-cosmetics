import type { CatalogImage, Product, ProductVariant } from '@/types/catalog';

export function initialVariant(product: Product, requested?: string) {
  const variants = product.variants.filter(v => v.is_active);
  return variants.find(v => v.id === requested || v.sku === requested)
    ?? variants.find(v => v.stock_status === 'in' || v.stock_status === 'low')
    ?? variants[0];
}
export function variantGallery(product: Product, variant: ProductVariant): CatalogImage[] {
  const images = [variant.image, ...(variant.gallery ?? []), ...(product.gallery ?? [])];
  return Array.from(new Map(images.filter(i => i.url).map(i => [`${i.url}:${i.sprite_index ?? 'full'}`, i])).values());
}
export function productUrl(product: Product, variant?: ProductVariant) {
  return `/products/${encodeURIComponent(product.slug)}${variant ? `?variant=${encodeURIComponent(variant.id)}` : ''}`;
}

export function productIllustration(product: Product): CatalogImage | undefined {
  return product.usage_image ?? undefined;
}
