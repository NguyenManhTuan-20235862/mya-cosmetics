'use client';
import '@/styles/detail.css';
import { useState } from 'react';
import type { Product } from '@/types/catalog';
import { formatPrice, stockLabel } from '@/lib/catalog';
import { initialVariant, variantGallery, productIllustration } from '@/lib/product-detail';
import { WRITE_REVIEW_EVENT } from '@/lib/reviews';
import { ratingDisplay } from '@/lib/rating';
import { ProductGallery } from './product-gallery';
import { ProductDescription } from './product-description';
import { DeliveryArea } from './delivery-area';
import { AddToCart } from '../cart/add-to-cart';
import { FavoriteButton } from '../account/favorite-button';
import { useStorefront } from '../storefront/storefront-context';

export function ProductDetailInfo({ product, requestedVariant, showReviews }: {
  product: Product;
  requestedVariant?: string;
  showReviews: boolean;
}) {
  const { data: { source } } = useStorefront();
  const [variant, setVariant] = useState(() => initialVariant(product, requestedVariant));
  const [notice, setNotice] = useState('');
  const rating = ratingDisplay(product.rating_avg, product.rating_count);
  const ratingLabel = rating.kind === 'score' ? `${rating.label}/5 · ${rating.count} đánh giá` : rating.kind === 'few' ? `Mới có ${rating.count} đánh giá` : 'Chưa có đánh giá được duyệt';
  const variants = product.variants.filter(v => v.is_active);
  const hasVariantChoices = variants.length > 1;
  const gallery = variantGallery(product, variant);
  const originalPrice = variant.compare_price !== null && variant.compare_price > variant.price ? variant.compare_price : null;
  const discount = originalPrice === null ? 0 : Math.round((1 - variant.price / originalPrice) * 100);
  const soldOut = variant.stock_status === 'out';

  return <>
    <section className="product-detail-main" aria-labelledby="product-title">
      <header className="detail-heading">
        <p className="eyebrow">{product.brand.name}</p>
        <h1 id="product-title">{product.name}</h1>
        <div className="detail-heading-meta">
          <div className="detail-price" aria-live="polite">
            <strong>{formatPrice(variant.price)}</strong>
            {originalPrice !== null && <del>{formatPrice(originalPrice)}</del>}
            {discount > 0 && <span>−{discount}%</span>}
          </div>
          {showReviews && <a className="detail-review-link" href="#product-reviews">{ratingLabel} ↓</a>}
        </div>
      </header>
      <ProductGallery key={variant.id} images={gallery} name={product.name} />
      <div className="detail-info">
        <div className="detail-purchase">
          {hasVariantChoices ? <fieldset className="variant-picker detail-variants">
            <legend>Chọn phiên bản <span>{variant.name}</span></legend>
            {variants.map(v => <button key={v.id} type="button" aria-pressed={variant.id === v.id} onClick={() => {
              setVariant(v);
              setNotice(`Đã chọn ${v.name}`);
              const url = new URL(window.location.href);
              url.searchParams.set('variant', v.id);
              window.history.replaceState(null, '', `${url.pathname}${url.search}${url.hash}`);
            }}>
              {v.option_values.color && <span className="swatch" style={{ backgroundColor: v.option_values.color }} />}
              {v.name}{v.id === variant.id && <span aria-hidden="true">✓</span>}
            </button>)}
          </fieldset> : <p className="detail-variant-summary">Phiên bản <strong>{variant.name}</strong></p>}
          <p className="sr-only" role="status">{notice}</p>
          {variant.price_stale && <p className="stock unavailable detail-stock" role="status">Giá lần cập nhật trước · Chưa xác định tồn kho.</p>}
          {soldOut && <p className="stock unavailable detail-stock" role="status">
            Phiên bản này tạm hết hàng.
            {hasVariantChoices && ' Bạn vẫn có thể xem thông tin hoặc chọn phiên bản khác.'}
          </p>}
          {!soldOut && variant.stock_status !== null && <p className={`stock detail-stock${variant.stock_status === 'low' ? ' low' : ''}`} role="status">
            {stockLabel(variant.stock_status)}
          </p>}
          <AddToCart key={variant.id} variant={variant} stockMessageShown={soldOut || variant.price_stale} />
          <p className="detail-hold-note">Thêm vào giỏ chưa giữ hàng. Shop kiểm tra tồn sau khi nhận đơn.</p>
          <DeliveryArea key={source} source={source} />
        </div>
        <div className="detail-links">
          <FavoriteButton id={product.id} name={product.name} />
          {showReviews && <button type="button" className="detail-review-link detail-review-write" onClick={() => window.dispatchEvent(new Event(WRITE_REVIEW_EVENT))}>Viết đánh giá</button>}
        </div>
        {product.short_desc && <p className="detail-short-description">{product.short_desc}</p>}
        <a className="detail-review-link" href="#product-description">Đọc thông tin sản phẩm ↓</a>
      </div>
    </section>
    <ProductDescription product={product} variant={variant} illustration={productIllustration(product)} />
  </>;
}
