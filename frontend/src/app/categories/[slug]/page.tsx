import { CatalogPage } from '@/components/features/products/catalog-page';
import type { Query } from '@/lib/catalog-list';
export const metadata = { title: 'Danh mục trang điểm — Mya Cosmetics' };
export default async function Category({ params, searchParams }: { params: Promise<{ slug: string }>; searchParams: Promise<Query> }) { return <CatalogPage mode="category" slug={(await params).slug} query={await searchParams} />; }
