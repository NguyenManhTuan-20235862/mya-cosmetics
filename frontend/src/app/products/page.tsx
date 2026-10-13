import { CatalogPage } from '@/components/features/products/catalog-page';
import type { Query } from '@/lib/catalog-list';
export const metadata = { title: 'Khám phá sản phẩm — Mya Cosmetics' };
export default async function Products({ searchParams }: { searchParams: Promise<Query> }) { return <CatalogPage mode="products" query={await searchParams} />; }
