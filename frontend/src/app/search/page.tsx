import { CatalogPage } from '@/components/features/products/catalog-page';
import type { Query } from '@/lib/catalog-list';
export const metadata = { title: 'Tìm kiếm sản phẩm — Mya Cosmetics' };
export default async function Search({ searchParams }: { searchParams: Promise<Query> }) { return <CatalogPage mode="search" query={await searchParams} />; }
