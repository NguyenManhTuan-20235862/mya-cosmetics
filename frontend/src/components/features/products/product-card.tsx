'use client';
import Link from 'next/link';
import { productUrl } from '@/lib/product-detail';
import { formatPrice, productPricing, stockLabel } from '@/lib/catalog';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { ProductImage } from './product-image';
import { ProductRating } from './product-rating';
import { FavoriteButton } from '../account/favorite-button';
export function ProductCard({ product, priority = false, imageSizes='(max-width: 390px) calc((100vw - 44px) / 2), (max-width: 768px) calc((100vw - 54px) / 2), (max-width: 1300px) calc((100vw - 129px) / 4), 293px' }: { product: Product; imageSizes?: string; priority?: boolean }) {
  const { openProduct } = useStorefront(); const { variant, ranged, discount } = productPricing(product); const active = product.variants.filter(v => v.is_active); const stock = active.some(v => v.stock_status === 'in') ? 'in' : active.some(v => v.stock_status === 'low') ? 'low' : active.some(v => v.stock_status === null) ? null : 'out';
  return <article className="product-card"><div className="product-visual"><FavoriteButton id={product.id} name={product.name} compact /><Link className="product-image-link" href={productUrl(product, variant)} aria-label={`Xem chi tiết ${product.name}`}><ProductImage image={variant.image} sizes={imageSizes} priority={priority} /></Link>{discount > 0 ? <span className="product-badge">−{discount}%</span> : product.is_featured && <span className="product-badge subtle">Nổi bật</span>}<button className="quick-button" onClick={() => openProduct(product)} aria-label={`Xem nhanh ${product.name}`}>Xem nhanh <span aria-hidden="true">↗</span></button></div><div className="product-info"><p className="product-brand">{product.brand.name}</p><h3><Link href={productUrl(product, variant)}>{product.name}</Link></h3><p className="product-options">{product.variants.filter(v => v.is_active).length > 1 ? `${product.variants.filter(v => v.is_active).length} lựa chọn sắc độ` : variant.name}</p><ProductRating average={product.rating_avg} count={product.rating_count} /><div className="product-price"><strong>{ranged && <small>Từ </small>}{formatPrice(variant.price)}</strong>{discount > 0 && <del>{formatPrice(variant.compare_price!)}</del>}</div><p className={`stock ${stock === 'out' ? 'unavailable' : stock === 'low' ? 'low' : ''}`}>{stockLabel(stock)}</p></div></article>;
}
