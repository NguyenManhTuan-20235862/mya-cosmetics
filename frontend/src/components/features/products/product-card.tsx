'use client';
import Link from 'next/link';
import { productUrl } from '@/lib/product-detail';
import { formatPrice, productPricing, stockLabel } from '@/lib/catalog';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { ProductImage } from './product-image';
import { FavoriteButton } from '../account/favorite-button';
export function ProductCard({ product, priority = false, imageSizes='(max-width: 390px) calc((100vw - 44px) / 2), (max-width: 768px) calc((100vw - 54px) / 2), (max-width: 1300px) calc((100vw - 129px) / 4), 293px' }: { product: Product; imageSizes?: string; priority?: boolean }) {
  const { openProduct, data } = useStorefront(); const { variant, ranged, discount } = productPricing(product); const active = product.variants.filter(v => v.is_active); const stock = active.some(v => v.sellable_stock === null) ? null : active.reduce((sum, v) => sum + (v.sellable_stock ?? 0), 0);
  return <article className="product-card"><div className="product-visual"><FavoriteButton id={product.id} name={product.name} compact /><Link className="product-image-link" href={productUrl(product, variant)} aria-label={`Xem chi tiết ${product.name}`}><ProductImage image={variant.image} sizes={imageSizes} priority={priority} /></Link>{discount > 0 ? <span className="product-badge">−{discount}%</span> : product.is_featured && <span className="product-badge subtle">Nổi bật</span>}<button className="quick-button" onClick={() => openProduct(product)} aria-label={`Xem nhanh ${product.name}`}>Xem nhanh <span aria-hidden="true">↗</span></button></div><div className="product-info"><p className="product-brand">{product.brand.name}</p><h3><Link href={productUrl(product, variant)}>{product.name}</Link></h3><p className="product-options">{product.variants.filter(v => v.is_active).length > 1 ? `${product.variants.filter(v => v.is_active).length} lựa chọn sắc độ` : variant.name}</p><div className="product-price"><strong>{ranged && <small>Từ </small>}{formatPrice(variant.price)}</strong>{discount > 0 && <del>{formatPrice(variant.compare_price!)}</del>}</div><p className={`stock ${stock !== null && stock <= 0 ? 'unavailable' : stock !== null && stock <= data.low_stock_threshold ? 'low' : ''}`}>{stockLabel(stock, data.low_stock_threshold)}</p></div></article>;
}
