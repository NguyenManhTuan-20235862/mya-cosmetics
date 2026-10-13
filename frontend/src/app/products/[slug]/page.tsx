import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getNavigationData, getProduct, getCatalog } from '@/services/homepage';
import { StorefrontProvider } from '@/components/features/storefront/storefront-context';
import { Header } from '@/components/features/storefront/header';
import { Footer } from '@/components/features/storefront/footer';
import { ProductDetailInfo } from '@/components/features/products/product-detail-info';
import { ProductDescription } from '@/components/features/products/product-description';
import { ProductCard } from '@/components/features/products/product-card';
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
  const candidates=data.source==='live' && product.category.slug ? (await getCatalog({},product.category.slug)).data : data.products;
  const related = product.category.slug ? candidates.filter(p => p.id !== product.id && p.is_active && p.variants.some(v => v.is_active)).slice(0, 4) : [];
  const ancestors = []; const seen = new Set([product.category.id]); let parentId = product.category.parent_id;
  while (parentId && !seen.has(parentId)) { seen.add(parentId); const parent = data.categories.find(c => c.id === parentId && c.is_active); if (!parent) break; ancestors.unshift(parent); parentId = parent.parent_id; }
  return <StorefrontProvider key={`${slug}:${requestedVariant ?? ''}`} data={data} initialCategory={product.category.id}><div id="top" /><a className="skip-link" href="#main-content">Bỏ qua điều hướng</a><Header /><main id="main-content">{data.source==='preview' && <div className="preview-notice">Bản xem trước / Sản phẩm, ảnh & giá minh họa</div>}<div className="container detail-page"><nav className="breadcrumb" aria-label="Breadcrumb"><Link href="/">Trang chủ</Link><span>/</span><Link href="/products">Sản phẩm</Link>{ancestors.map(c => <span key={c.id}> / <Link href={`/categories/${c.slug}`}>{c.name}</Link></span>)}<span>/</span>{product.category.slug && <Link href={'/categories/'+product.category.slug}>{product.category.name}</Link>}<span>/</span><span aria-current="page">{product.name}</span></nav><ProductDetailInfo key={`${product.id}:${requestedVariant ?? ''}`} product={product} requestedVariant={requestedVariant} threshold={data.low_stock_threshold} /><ProductDescription product={product} />{data.source==='live' && <ProductReviews slug={slug}/>}{related.length > 0 && <section className="detail-related" aria-labelledby="related-title"><div className="section-heading"><div><p className="eyebrow">THÊM MỘT LỰA CHỌN</p><h2 id="related-title">Cùng một <em>sắc thái.</em></h2></div><Link className="text-link" href={'/categories/'+product.category.slug}>Xem {product.category.name.toLocaleLowerCase('vi')} ↗</Link></div><div className="product-grid">{related.map(p => <ProductCard key={p.id} product={p} />)}</div></section>}</div></main><Footer /><QuickView /></StorefrontProvider>;
}
