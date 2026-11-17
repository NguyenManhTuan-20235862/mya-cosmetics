'use client';
import { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { productPricing } from '@/lib/catalog';
import { categoryGroups } from '@/lib/category-tree';
import { selectHomepageProducts } from '@/lib/homepage-products';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { ProductCard } from './product-card';
export function ProductExplorer({ offerIds }: { offerIds: string[] }) {
  const { data } = useStorefront();
  const categories = categoryGroups(data.categories);
  const products = selectHomepageProducts(data.products, data.categories, offerIds);

  return (
    <section id="products" className="container section home-products" aria-labelledby="products-title" tabIndex={-1}>
      <div className="section-heading">
        <h2 id="products-title">Gợi ý dành cho bạn</h2>
        <Link className="text-link" href="/products">Xem tất cả sản phẩm <span aria-hidden="true">↗</span></Link>
      </div>
      {categories.length > 0 && (
        <nav className="category-tabs" aria-label="Khám phá danh mục cấp cao">
          {categories.map(({ category }) => <Link key={category.id} href={`/categories/${category.slug}`}>{category.name}</Link>)}
        </nav>
      )}
      {products.length > 0 ? (
        <div className="product-grid">{products.map(product => <ProductCard key={product.id} product={product} />)}</div>
      ) : <p className="empty-state">Chưa có sản phẩm để khám phá.</p>}
    </section>
  );
}

export function Offers({ products: available }: { products: Product[] }) {
  const products = available.filter(product =>
    product.is_active && product.variants.some(variant => variant.is_active) && productPricing(product).discount > 0
  ).slice(0, 8);
  const track = useRef<HTMLDivElement>(null);
  const [position, setPosition] = useState({ start: true, end: false, scrollable: false });
  useEffect(() => {
    const element = track.current;
    if (!element) return;
    const update = () => setPosition({
      start: element.scrollLeft <= 1,
      end: element.scrollLeft + element.clientWidth >= element.scrollWidth - 1,
      scrollable: element.scrollWidth > element.clientWidth + 1,
    });
    update();
    element.addEventListener('scroll', update, { passive: true });
    const observer = new ResizeObserver(update);
    observer.observe(element);
    return () => { element.removeEventListener('scroll', update); observer.disconnect(); };
  }, [products.length]);
  const scroll = (direction: number) => track.current?.scrollBy({ left: direction * track.current.clientWidth, behavior: 'smooth' });

  return products.length > 0 && (
    <section id="offers" className="offers section" aria-labelledby="offers-title">
      <div className="container">
        <div className="section-heading">
          <h2 id="offers-title">Giá ưu đãi</h2>
          <Link className="text-link" href="/products?sale=1">Xem tất cả ưu đãi <span aria-hidden="true">↗</span></Link>
        </div>
        {position.scrollable && <div className="offer-controls" aria-label="Điều hướng sản phẩm ưu đãi">
          <button type="button" onClick={() => scroll(-1)} disabled={position.start} aria-label="Xem ưu đãi trước">←</button>
          <button type="button" onClick={() => scroll(1)} disabled={position.end} aria-label="Xem ưu đãi tiếp theo">→</button>
        </div>}
        <div className="offer-track" ref={track} role="region" aria-label="Sản phẩm ưu đãi" tabIndex={0}>
          {products.map(product => <ProductCard key={product.id} product={product} />)}
        </div>
      </div>
    </section>
  );
}
