import Link from 'next/link';
import type { Product } from '@/types/catalog';
import { getCatalog } from '@/services/homepage';
import { ProductCard } from './product-card';
import { RelatedProductComparison } from './related-product-comparison';

const foundationCategories = new Set(['kem-nen', 'demo-kem-nen']);

function RelatedHeading({ product }: { product: Product }) {
  return <div className="section-heading"><div><p className="eyebrow">THÊM MỘT LỰA CHỌN</p><h2 id="related-title">Cùng một <em>sắc thái.</em></h2></div><Link className="text-link" href={`/categories/${product.category.slug}`}>Xem {product.category.name.toLocaleLowerCase('vi')} ↗</Link></div>;
}

export function RelatedProductsSkeleton({ product }: { product: Product }) {
  return <section className="detail-related" aria-labelledby="related-title" aria-busy="true"><RelatedHeading product={product} /><p role="status">Đang tải sản phẩm liên quan…</p><div className="product-grid" aria-hidden="true">{[0,1,2,3].map(index=><div key={index}><div style={{aspectRatio:'1',background:'var(--blush)'}} /><div style={{minHeight:140}} /></div>)}</div></section>;
}

/** Optional recommendations stream independently from the product being viewed. */
export async function RelatedProducts({ product, previewProducts }: { product: Product; previewProducts?: Product[] }) {
  let candidates: Product[];
  try {
    // Five candidates allow the current product to be excluded while showing four.
    candidates=previewProducts ?? (await getCatalog({},product.category.slug,5)).data;
  } catch {
    return <section className="detail-related" aria-labelledby="related-title"><RelatedHeading product={product} /><p>Bạn có thể xem thêm sản phẩm tại danh mục này.</p></section>;
  }
  const related=candidates.filter(item=>item.id!==product.id && item.is_active && item.variants.some(variant=>variant.is_active)).slice(0,4);
  if(!related.length)return null;
  return <section className="detail-related" aria-labelledby="related-title"><RelatedHeading product={product} />{foundationCategories.has(product.category.slug)
    ? <RelatedProductComparison product={product} related={related} preview={previewProducts !== undefined} />
    : <div className="product-grid">{related.map(item => <ProductCard key={item.id} product={item} />)}</div>}
  </section>;
}
