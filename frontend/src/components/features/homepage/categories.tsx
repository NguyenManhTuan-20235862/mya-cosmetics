'use client';
import type { ReactNode } from 'react';
import Link from 'next/link';
import { ProductImage } from '../products/product-image';
import { useStorefront } from '../storefront/storefront-context';
import { categoryGroups, categoryImage } from '@/lib/category-tree';
export function Categories() { const { data } = useStorefront(); return <section id="categories" className="container section categories" aria-labelledby="categories-title"><div className="section-heading"><div><p className="eyebrow">BẮT ĐẦU TỪ ĐIỀU BẠN YÊU</p><h2 id="categories-title">Một thế giới <em>sắc màu.</em></h2></div><p>Từ lớp nền đến nét son cuối cùng.</p></div><div className="category-grid">{categoryGroups(data.categories).map(({ category: c }) => <Link key={c.id} href={`/categories/${c.slug}`}><ProductImage image={categoryImage(c,data.source)} sizes="(max-width: 390px) calc((100vw - 56px) / 3), (max-width: 768px) calc((100vw - 64px) / 3), (max-width: 1100px) calc((100vw - 130px) / 5), (max-width: 1300px) calc((100vw - 140px) / 5), 232px" /><span>{c.name} <span aria-hidden="true">↗</span></span></Link>)}</div></section>; }
export function CategoryAction({ slug, children }: { slug: string; children: ReactNode }) { const { data } = useStorefront(); const category = data.categories.find(c => c.slug === slug); return <Link className="button" href={category ? `/categories/${category.slug}` : '/products'}>{category ? children : 'Khám phá sản phẩm'}<span aria-hidden="true">↗</span></Link>; }
