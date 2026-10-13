'use client';
import { useState } from 'react';
import Link from 'next/link';
import { Modal } from '@/components/ui/modal';
import { formatPrice, stockLabel } from '@/lib/catalog';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { ProductImage } from './product-image';
import { initialVariant, productUrl } from '@/lib/product-detail';
function ProductDetails({ product }: { product: Product }) {
  const { data, closeProduct } = useStorefront(); const variants = product.variants.filter(v => v.is_active); const [variant, setVariant] = useState(initialVariant(product));
  return <Modal titleId="quick-title" onClose={closeProduct} className="quick-view"><div className="quick-grid"><ProductImage image={variant.image} /><div className="quick-copy"><p className="eyebrow">{product.brand.name} / {product.category.name}</p><h2 id="quick-title">{product.name}</h2><div className="product-price"><strong>{formatPrice(variant.price)}</strong>{variant.compare_price && variant.compare_price > variant.price && <del>{formatPrice(variant.compare_price)}</del>}</div><p className={`stock ${variant.sellable_stock !== null && variant.sellable_stock <= 0 ? 'unavailable' : variant.sellable_stock !== null && variant.sellable_stock <= data.low_stock_threshold ? 'low' : ''}`} aria-live="polite">{stockLabel(variant.sellable_stock, data.low_stock_threshold)}</p><p>{product.short_desc}</p><fieldset className="variant-picker"><legend>Chọn phiên bản</legend>{variants.map(v => <button key={v.id} aria-pressed={variant.id === v.id} onClick={() => setVariant(v)}>{v.option_values.color && <span className="swatch" style={{ backgroundColor: v.option_values.color }} />}{v.name}{v.sellable_stock === 0 && <small>Hết hàng</small>}</button>)}</fieldset><dl className="product-details"><div><dt>Mã sản phẩm</dt><dd>{variant.sku}</dd></div>{variant.option_values.size && <div><dt>Quy cách</dt><dd>{variant.option_values.size}</dd></div>}</dl>{data.source==='preview' && <p className="preview-detail">Sản phẩm, giá và tồn kho minh họa.</p>}<Link className="button" href={productUrl(product, variant)} onClick={closeProduct}>Xem chi tiết sản phẩm ↗</Link><button className="text-link" onClick={closeProduct}>Tiếp tục khám phá</button></div></div></Modal>;
}
export function QuickView() { const { selectedProduct } = useStorefront(); return selectedProduct ? <ProductDetails key={selectedProduct.id} product={selectedProduct} /> : null; }
