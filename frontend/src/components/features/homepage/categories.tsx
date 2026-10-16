'use client';
import type { ReactNode } from 'react';
import { ProductImage } from '../products/product-image';
import { useStorefront } from '../storefront/storefront-context';
import { categoryGroups, categoryImage } from '@/lib/category-tree';
export function Categories() { const { data, category, selectCategory } = useStorefront(); return <section id="categories" className="container section categories" aria-labelledby="categories-title"><div className="section-heading"><div><p className="eyebrow">BẮT ĐẦU TỪ ĐIỀU BẠN YÊU</p><h2 id="categories-title">Một thế giới <em>sắc màu.</em></h2></div><p>Từ lớp nền đến nét son cuối cùng.</p></div><div className="category-grid">{categoryGroups(data.categories).map(({ category: c }) => <button key={c.id} aria-pressed={category === c.id} onClick={() => selectCategory(c.id)}><ProductImage image={categoryImage(c,data.source)} sizes="(max-width: 600px) 45vw, (max-width: 1100px) 25vw, 17vw" /><span>{c.name} <span aria-hidden="true">↗</span></span></button>)}</div></section>; }
export function CategoryAction({ slug, children }: { slug: string; children: ReactNode }) { const { data, selectCategory } = useStorefront(); const category = data.categories.find(c => c.slug === slug); return category ? <button className="button" onClick={() => selectCategory(category.id)}>{children}<span aria-hidden="true">↗</span></button> : null; }
