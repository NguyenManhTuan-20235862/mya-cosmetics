'use client';
import Link from 'next/link';
import { productPricing } from '@/lib/catalog';
import { selectHomepageProducts } from '@/lib/homepage-products';
import type { Product } from '@/types/catalog';
import { useStorefront } from '../storefront/storefront-context';
import { HomeRail } from '../homepage/home-rail';
import { ProductCard } from './product-card';
export function ProductExplorer({ offerIds }: { offerIds: string[] }) {
  const { data } = useStorefront();
  const products = selectHomepageProducts(data.products, data.categories, offerIds);

  return (
    <section id="products" className="container section home-products" aria-labelledby="products-title" tabIndex={-1}>
      <div className="section-heading home-row-heading">
        <h2 id="products-title">Gợi ý dành cho bạn</h2>
        <Link className="text-link" href="/products">Xem tất cả sản phẩm <span aria-hidden="true">↗</span></Link>
      </div>
      {products.length > 0 ? (
        <HomeRail trackClassName="home-product-track" label="Sản phẩm gợi ý có thể cuộn ngang"
          controlsLabel="Sản phẩm gợi ý" itemCount={products.length}>
          {products.map(product => <ProductCard key={product.id} product={product} imageSizes="(max-width: 480px) 44vw, (max-width: 768px) 30vw, (max-width: 1300px) 20vw, 235px" />)}
        </HomeRail>
      ) : <p className="empty-state">Chưa có sản phẩm để khám phá.</p>}
    </section>
  );
}

export function Offers({ products: available }: { products: Product[] }) {
  const products = available.filter(product =>
    product.is_active && product.variants.some(variant => variant.is_active) && productPricing(product).discount > 0
  ).slice(0, 8);
  return products.length > 0 && (
    <section id="offers" className="offers section" aria-labelledby="offers-title">
      <div className="container">
        <div className="section-heading home-row-heading">
          <h2 id="offers-title">Giá ưu đãi</h2>
          <Link className="text-link" href="/products?sale=1">Xem tất cả ưu đãi <span aria-hidden="true">↗</span></Link>
        </div>
        <HomeRail trackClassName="offer-track" label="Sản phẩm ưu đãi" controlsLabel="Xem ưu đãi" itemCount={products.length}>
          {products.map(product => <ProductCard key={product.id} product={product} />)}
        </HomeRail>
      </div>
    </section>
  );
}
