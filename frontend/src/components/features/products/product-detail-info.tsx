'use client';
import '@/styles/detail.css';
import { useState } from 'react';
import Link from 'next/link';
import type { Product } from '@/types/catalog';
import { formatPrice, stockLabel } from '@/lib/catalog';
import { initialVariant, variantGallery } from '@/lib/product-detail';
import { ProductGallery } from './product-gallery';
import { AddToCart } from '../cart/add-to-cart';
import { FavoriteButton } from '../account/favorite-button';

export function ProductDetailInfo({ product, requestedVariant, threshold }: { product: Product; requestedVariant?: string; threshold: number }) {
  const [variant, setVariant] = useState(() => initialVariant(product, requestedVariant));
  const [notice, setNotice] = useState('');
  const variants = product.variants.filter(v => v.is_active);
  const gallery = variantGallery(product, variant);
  const discount = variant.compare_price !== null && variant.compare_price > variant.price ? Math.round((1 - variant.price / variant.compare_price) * 100) : 0;
  const stock = variant.sellable_stock;
  return <section className="product-detail-main" aria-labelledby="product-title">
    <ProductGallery key={variant.id} images={gallery} name={product.name} />
    <div className="detail-info"><p className="eyebrow">{product.brand.name} / {product.category.name}</p><h1 id="product-title">{product.name}</h1><a className="detail-review-link" href="#product-reviews">{product.rating_count ? `${product.rating_avg}/5 · ${product.rating_count} đánh giá` : 'Chưa có đánh giá được duyệt'} ↓</a>
      <div className="detail-price" aria-live="polite"><strong>{formatPrice(variant.price)}</strong>{discount > 0 && <><del>{formatPrice(variant.compare_price!)}</del><span>−{discount}%</span></>}</div>
      <p className={`stock detail-stock ${stock !== null && stock <= 0 ? 'unavailable' : stock !== null && stock <= threshold ? 'low' : ''}`} aria-live="polite">{stockLabel(stock, threshold)}</p>
      <p className="detail-short-description">{product.short_desc}</p>
      <fieldset className="variant-picker detail-variants"><legend>Chọn phiên bản <span>{variant.name}</span></legend>{variants.map(v => <button key={v.id} aria-pressed={variant.id === v.id} onClick={() => {
        setVariant(v); setNotice(`Đã chọn ${v.name}`);
        const url = new URL(window.location.href); url.searchParams.set('variant', v.id);
        // Replace preserves sharing/reload without adding a history entry per swatch.
        window.history.replaceState(null, '', `${url.pathname}${url.search}${url.hash}`);
      }}>{v.option_values.color && <span className="swatch" style={{ backgroundColor: v.option_values.color }} />}{v.name}{v.id === variant.id && <span aria-hidden="true">✓</span>}{v.sellable_stock === 0 && <small>Hết hàng</small>}</button>)}</fieldset>
      <p className="sr-only" role="status">{notice}</p>
      <dl className="product-details detail-specification"><div><dt>Mã SKU</dt><dd>{variant.sku}</dd></div>{variant.option_values.shade && <div><dt>Sắc độ</dt><dd>{variant.option_values.shade}</dd></div>}{variant.option_values.size && <div><dt>Quy cách</dt><dd>{variant.option_values.size}</dd></div>}</dl>
      <AddToCart key={variant.id} variant={variant} /><FavoriteButton id={product.id} name={product.name} />
      <div className="detail-preview-box"><strong>Lựa chọn của bạn</strong><p>Thêm vào giỏ chưa giữ hàng. Shop kiểm tra tồn và xác nhận sau khi nhận đơn.</p><p>Phiên bản hết hàng vẫn có thể chọn để xem thông tin.</p></div>
      <div className="detail-links"><a className="button" href="#product-description">Đọc thông tin sản phẩm ↓</a><Link className="text-link" href={`/categories/${product.category.slug}`}>Khám phá {product.category.name.toLocaleLowerCase('vi')} ↗</Link></div>
    </div>
  </section>;
}
