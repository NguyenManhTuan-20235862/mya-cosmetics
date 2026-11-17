import type { Category, Product } from '@/types/catalog';
import { categoryGroups } from './category-tree';

export function selectHomepageProducts(products: Product[], categories: Category[], offerIds: string[], limit = 8): Product[] {
  const offerSet = new Set(offerIds);
  const ranked = products
    .filter(product => product.is_active && product.variants.some(variant => variant.is_active))
    .sort((a, b) => Number(b.is_featured) - Number(a.is_featured));
  const distinct = ranked.filter(product => !offerSet.has(product.id));
  const candidates = distinct.length >= limit ? distinct : [...distinct, ...ranked.filter(product => offerSet.has(product.id))];
  const groups = categoryGroups(categories);
  const firstByCategory = new Map<string, Product>();
  for (const product of candidates) {
    const root = groups.find(({ category, children }) => category.id === product.category.id || children.some(child => child.id === product.category.id));
    const key = root?.category.id ?? product.category.id;
    if (!firstByCategory.has(key)) firstByCategory.set(key, product);
  }
  const varied = [...firstByCategory.values()];
  const selectedIds = new Set(varied.map(product => product.id));
  return [...varied, ...candidates.filter(product => !selectedIds.has(product.id))].slice(0, limit);
}
