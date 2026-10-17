import { CatalogPage } from '@/components/features/products/catalog-page';
import type { Query } from '@/lib/catalog-list';
import { getNavigationData } from '@/services/homepage';
export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  const data = await getNavigationData();
  const category = data.categories.find(c => c.slug === slug && c.is_active);
  return { title: `${category?.name ?? 'Danh mục trang điểm'} — Mya Cosmetics` };
}
export default async function Category({ params, searchParams }: { params: Promise<{ slug: string }>; searchParams: Promise<Query> }) { return <CatalogPage mode="category" slug={(await params).slug} query={await searchParams} />; }
