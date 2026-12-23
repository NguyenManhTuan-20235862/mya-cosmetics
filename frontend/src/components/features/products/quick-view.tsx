'use client';
import { useState } from 'react';
import Link from 'next/link';
import { Modal } from '@/components/ui/modal';
import { formatPrice, stockLabel } from '@/lib/catalog';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { ProductImage } from './product-image';
import { initialVariant, productUrl } from '@/lib/product-detail';
import { AddToCart } from '../cart/add-to-cart';
import { useCart } from '../cart/cart-context';

function ProductDetails({ product }: { product: Product }) {
  const { data, closeProduct } = useStorefront();
  const { busy, ready, message, refresh } = useCart();
  const variants = product.variants.filter(item => item.is_active);
  const [variant, setVariant] = useState(() => initialVariant(product));
  const originalPrice = variant.compare_price;
  const soldOut = variant.stock_status === 'out';
  const stockClass = soldOut ? ' unavailable' : variant.stock_status === 'low' ? ' low' : '';

  return <Modal titleId="quick-title" onClose={closeProduct} className="quick-view">
    <div className="quick-grid">
      <ProductImage image={variant.image} fit="contain" sizes="(max-width: 768px) 350px, 430px" />
      <div className="quick-copy">
        <header>
          <p className="eyebrow">{product.brand.name} / {product.category.name}</p>
          <h2 id="quick-title">{product.name}</h2>
          <dl className="quick-spec">
            <div><dt>Mã SKU</dt><dd>{variant.sku}</dd></div>
            {variant.option_values.size && <div><dt>Quy cách</dt><dd>{variant.option_values.size}</dd></div>}
          </dl>
        </header>
        {product.short_desc && <p className="quick-description">{product.short_desc}</p>}
        <Link className="text-link quick-detail-link" href={productUrl(product, variant)} onClick={closeProduct}>
          Xem chi tiết sản phẩm <span aria-hidden="true">↗</span>
        </Link>
        {variants.length > 1 ? <fieldset className="variant-picker quick-variants">
          <legend>Chọn phiên bản</legend>
          {variants.map(item => <button key={item.id} type="button" disabled={busy}
            aria-pressed={variant.id === item.id} onClick={() => setVariant(item)}>
            {item.option_values.color && <span className="swatch" style={{ backgroundColor: item.option_values.color }} />}
            {item.name}
            {item.stock_status === 'out' && <small>Hết hàng</small>}
          </button>)}
        </fieldset> : <p className="quick-variant-name">Phiên bản <strong>{variant.name}</strong></p>}
        <p className={`stock${stockClass}`} aria-live="polite">{variant.price_stale ? 'Giá lần cập nhật trước · Chưa xác định tồn kho' : stockLabel(variant.stock_status)}</p>
        {data.source === 'preview' && <p className="preview-detail">Sản phẩm, giá và tồn kho minh họa.</p>}
        <div className="quick-purchase">
          <div className="product-price" aria-live="polite">
            <strong>{formatPrice(variant.price)}</strong>
            {originalPrice !== null && originalPrice > variant.price && <del>{formatPrice(originalPrice)}</del>}
          </div>
          <div className="quick-purchase-actions">
            <AddToCart key={variant.id} variant={variant} stockMessageShown={soldOut || variant.stock_status === null} />
            {!ready && <p className="cart-help" role="status">{message || 'Đang tải giỏ hàng…'}</p>}
            {!ready && message && refresh && <button type="button" className="text-link" onClick={() => void refresh()}>
              Thử tải lại giỏ
            </button>}
          </div>
        </div>
      </div>
    </div>
  </Modal>;
}
export function QuickView() { const { selectedProduct } = useStorefront(); return selectedProduct ? <ProductDetails key={selectedProduct.id} product={selectedProduct} /> : null; }
