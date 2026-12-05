import Link from 'next/link';
import { Suspense } from 'react';
import { notFound } from 'next/navigation';
import { getNavigationData, getProduct } from '@/services/homepage';
import { StorefrontProvider } from '@/components/features/storefront/storefront-context';
import { Header } from '@/components/features/storefront/header';
import { Footer } from '@/components/features/storefront/footer';
import { ProductDetailInfo } from '@/components/features/products/product-detail-info';
import { RecordProductView } from '@/components/features/products/record-product-view';
import { RelatedProducts, RelatedProductsSkeleton } from '@/components/features/products/related-products';
import { LazyQuickView as QuickView } from '@/components/features/products/lazy-quick-view';
import { LazyProductReviews as ProductReviews } from '@/components/features/products/lazy-product-reviews';
import type { Query } from '@/lib/catalog-list';

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const slug = (await params).slug;
  const found = await getProduct(slug);
  return { title: `${found?.name ?? 'Sản phẩm'} — Mya Cosmetics` };
}
export default async function ProductPage({ params, searchParams }: { params: Promise<{ slug: string }>; searchParams: Promise<Query> }) {
  const slug = (await params).slug; const query = await searchParams;
  const [data,product]=await Promise.all([getNavigationData(),getProduct(slug)]);
  if (!product) notFound();
  const requestedVariant = Array.isArray(query.variant) ? query.variant[0] : query.variant;
  const categoryHref = product.category.slug ? `/categories/${product.category.slug}` : '/products';
  return <StorefrontProvider key={slug} data={data} initialCategory={product.category.id}>
    <div id="top" />
    <a className="skip-link" href="#main-content">Bỏ qua điều hướng</a>
    <Header />
    <main id="main-content">
      {data.source === 'preview' && <div className="preview-notice">Bản xem trước / Sản phẩm, ảnh & giá minh họa</div>}
      <div className="container detail-page">
        <nav className="breadcrumb detail-breadcrumb" aria-label="Đường dẫn sản phẩm">
          <Link href={categoryHref}><span aria-hidden="true">←</span> {product.category.slug ? product.category.name : 'Tất cả sản phẩm'}</Link>
        </nav>
        <ProductDetailInfo key={`${product.id}:${requestedVariant ?? ''}`} product={product} requestedVariant={requestedVariant} showReviews={data.source === 'live'} />
        <RecordProductView source={data.source} slug={product.slug} />
        {data.source === 'live' && <ProductReviews slug={slug} productId={product.id} productName={product.name} />}
        {product.category.slug && <Suspense fallback={<RelatedProductsSkeleton product={product} />}>
          <RelatedProducts product={product} previewProducts={data.source === 'preview' ? data.products : undefined} />
        </Suspense>}
      </div>
    </main>
    <Footer />
    <QuickView />
  </StorefrontProvider>;
}
