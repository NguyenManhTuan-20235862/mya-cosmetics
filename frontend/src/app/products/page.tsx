import { CatalogPage } from '@/components/features/products/catalog-page';
import { parseFilters, type Query } from '@/lib/catalog-list';
export async function generateMetadata({ searchParams }: { searchParams: Promise<Query> }) {
  const { sale } = parseFilters(await searchParams);
  return { title: `${sale ? 'Sản phẩm giá ưu đãi' : 'Khám phá sản phẩm'} — Mya Cosmetics` };
}
export default async function Products({ searchParams }: { searchParams: Promise<Query> }) { return <CatalogPage mode="products" query={await searchParams} />; }
