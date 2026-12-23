'use client';
import { useState } from 'react';
import Link from 'next/link';
import type { Product } from '@/types/catalog';
import { formatPrice, productPricing, stockLabel } from '@/lib/catalog';
import { productUrl } from '@/lib/product-detail';
import { ProductImage } from '../products/product-image';
import { AddToCart } from '../cart/add-to-cart';
import { FavoriteButton } from './favorite-button';

export function WishlistProduct({ product }: { product: Product }) {
  const variants = product.variants.filter(variant => variant.is_active);
  const [selectedId, setSelectedId] = useState('');
  const selected = variants.find(variant => variant.id === selectedId);
  const displayed = selected ?? productPricing(product).variant;
  const comparePrice = displayed.compare_price !== null && displayed.compare_price > displayed.price ? displayed.compare_price : null;

  return <article className="wishlist-product">
    <div className="wishlist-product-visual">
      <Link href={productUrl(product, displayed)} aria-label={`Xem chi tiết ${product.name}`}>
        <ProductImage image={displayed.image} sizes="(max-width: 768px) 96px, 250px" fit="contain" />
      </Link>
      <FavoriteButton id={product.id} name={product.name} compact />
    </div>
    <div className="wishlist-product-body">
      <p className="product-brand">{product.brand.name}</p>
      <h3><Link href={productUrl(product, displayed)}>{product.name}</Link></h3>
      <p className="wishlist-product-price"><strong>{formatPrice(displayed.price)}</strong>{comparePrice !== null && <del>{formatPrice(comparePrice)}</del>}</p>
      <p className="wishlist-product-stock">{displayed.price_stale ? 'Giá lần cập nhật trước · Chưa xác định tồn kho' : stockLabel(displayed.stock_status)}</p>
      <label htmlFor={`wish-${product.id}`}>Chọn phiên bản</label>
      <select id={`wish-${product.id}`} value={selectedId} onChange={event => setSelectedId(event.target.value)}>
        <option value="">Chọn màu / quy cách</option>
        {variants.map(variant => <option key={variant.id} value={variant.id}>{variant.name}{variant.stock_status === 'out' ? ' · Hết hàng' : variant.stock_status === null ? ' · Chưa xác định tồn' : ''}</option>)}
      </select>
      {selected && <AddToCart key={selected.id} variant={selected} />}
    </div>
  </article>;
}
