'use client';
import type { ReactNode } from 'react';
import Link from 'next/link';
import { ProductImage } from '../products/product-image';
import { useStorefront } from '../storefront/storefront-context';
import { categoryGroups, categoryImage } from '@/lib/category-tree';
export function Categories() {
  const { data } = useStorefront();
  const groups = categoryGroups(data.categories);
  return (
    <section id="categories" className="container section categories" aria-labelledby="categories-title" tabIndex={-1}>
      <div className="section-heading">
        <h2 id="categories-title">Danh mục</h2>
        <p>Từ lớp nền đến nét son cuối cùng.</p>
      </div>
      {groups.length > 0 ? <div className="category-grid">
        {groups.map(({ category }) => (
          <Link key={category.id} href={`/categories/${category.slug}`}>
            <ProductImage image={categoryImage(category, data.source)} sizes="(max-width: 390px) calc((100vw - 56px) / 3), (max-width: 768px) calc((100vw - 64px) / 3), (max-width: 1100px) calc((100vw - 130px) / 5), (max-width: 1300px) calc((100vw - 140px) / 5), 232px" />
            <span>{category.name} <span aria-hidden="true">↗</span></span>
          </Link>
        ))}
      </div> : <p>Chưa có danh mục để khám phá.</p>}
    </section>
  );
}
export function CategoryAction({ slug, children }: { slug: string; children: ReactNode }) { const { data } = useStorefront(); const category = data.categories.find(c => c.slug === slug); return <Link className="button" href={category ? `/categories/${category.slug}` : '/products'}>{category ? children : 'Khám phá sản phẩm'}<span aria-hidden="true">↗</span></Link>; }
