'use client';
import Link from 'next/link';
import { productPricing } from '@/lib/catalog';
import { categoryGroups } from '@/lib/category-tree';
import { useStorefront } from '../storefront/storefront-context';
import { ProductCard } from './product-card';
export function ProductExplorer() {
  const { data } = useStorefront();
  const categories = categoryGroups(data.categories);
  const available = data.products.filter(product => product.is_active && product.variants.some(variant => variant.is_active));
  const products = available.sort((a, b) => Number(b.is_featured) - Number(a.is_featured)).slice(0, 4);

  return (
    <section id="products" className="container section home-products" aria-labelledby="products-title" tabIndex={-1}>
      <div className="section-heading">
        <h2 id="products-title">Sản phẩm nổi bật</h2>
        <Link className="text-link" href="/products">Xem tất cả sản phẩm <span aria-hidden="true">↗</span></Link>
      </div>
      {categories.length > 0 && (
        <nav className="category-tabs" aria-label="Khám phá danh mục cấp cao">
          {categories.map(({ category }) => <Link key={category.id} href={`/categories/${category.slug}`}>{category.name}</Link>)}
        </nav>
      )}
      {products.length > 0 ? (
        <div className="product-grid">{products.map(product => <ProductCard key={product.id} product={product} />)}</div>
      ) : <p className="empty-state">Chưa có sản phẩm nổi bật.</p>}
    </section>
  );
}

export function Offers() {
  const { data } = useStorefront();
  const products = data.products.filter(product =>
    product.is_active && product.variants.some(variant => variant.is_active) && productPricing(product).discount > 0
  ).slice(0, 4);

  return products.length > 0 && (
    <section id="offers" className="offers section" aria-labelledby="offers-title">
      <div className="container">
        <div className="section-heading">
          <h2 id="offers-title">Giá ưu đãi</h2>
          <Link className="text-link" href="/products?sale=1">Xem tất cả ưu đãi <span aria-hidden="true">↗</span></Link>
        </div>
        <div className="product-grid">{products.map(product => <ProductCard key={product.id} product={product} />)}</div>
      </div>
    </section>
  );
}
