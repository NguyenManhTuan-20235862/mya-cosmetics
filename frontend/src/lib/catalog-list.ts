import { matchesProduct, productPricing } from './catalog';
import type { Category, Product } from '@/types/catalog';

export type Query = Record<string, string | string[] | undefined>;
export type CatalogFilters = { q: string; brands: string[]; skins: string[]; min: number | null; max: number | null; sale: boolean; stock: string; sort: string; page: number };
export const PAGE_SIZE = 4;
export const CATALOG_RESULTS_ID = 'catalog-results';
export const PRICE_RANGE_ERROR = 'Giá tối thiểu không được lớn hơn giá tối đa.';
export const MAX_SKIN_TYPES = 5;
export const CLEAR_CATALOG_FILTERS = {
  brands: [], skins: [], min: null, max: null, sale: false, stock: '', page: 1,
} satisfies Partial<CatalogFilters>;

export function hasInvertedPriceRange({ min, max }: Pick<CatalogFilters, 'min' | 'max'>) {
  return min !== null && max !== null && min > max;
}
const first = (value: Query[string]) => Array.isArray(value) ? value[0] ?? '' : value ?? '';
const price = (value: string) => /^\d{1,9}$/.test(value) ? Number(value) : null;

function parseSkinTypes(value: string) {
  const labels = value.split(/,(?=(?:[^"]*"[^"]*")*[^"]*$)/).map(field => {
    const label = field.trim();
    return label.startsWith('"') && label.endsWith('"') ? label.slice(1, -1).replaceAll('""', '"').trim() : label;
  });
  return labels.filter((label, index) => label && labels.findIndex(item => item.toLowerCase() === label.toLowerCase()) === index)
    .slice(0, MAX_SKIN_TYPES);
}

export function skinParam(labels: string[]) {
  return labels.map(label => /[",]/.test(label) ? `"${label.replaceAll('"', '""')}"` : label).join(',');
}

export function parseFilters(query: Query): CatalogFilters {
  return { q: first(query.q).trim().slice(0, 120), brands: first(query.brand).split(',').filter(Boolean).slice(0, 20), skins: parseSkinTypes(first(query.skin).slice(0, 1640)), min: price(first(query.min)), max: price(first(query.max)), sale: first(query.sale) === '1', stock: ['in', 'out'].includes(first(query.stock)) ? first(query.stock) : '', sort: ['price-asc', 'price-desc', 'newest', 'featured'].includes(first(query.sort)) ? first(query.sort) : 'default', page: /^\d{1,6}$/.test(first(query.page)) ? Math.max(1, Number(first(query.page))) : 1 };
}
export function queryUrl(path: string, filters: CatalogFilters, changes: Partial<CatalogFilters> = {}) {
  const f = { ...filters, ...changes }; const params = new URLSearchParams();
  if (f.q) params.set('q', f.q);
  if (f.brands.length) params.set('brand', f.brands.join(','));
  if (f.skins.length) params.set('skin', skinParam(f.skins));
  if (f.min !== null) params.set('min', String(f.min));
  if (f.max !== null) params.set('max', String(f.max));
  if (f.sale) params.set('sale', '1');
  if (f.stock) params.set('stock', f.stock);
  if (f.sort !== 'default') params.set('sort', f.sort);
  if (f.page > 1) params.set('page', String(f.page));
  return `${path}${params.size ? `?${params}` : ''}`;
}

// Use with native links or location.assign until a stable Next.js passes the production E2E.
export function catalogDocumentHref(href: string) {
  return `${href}#${CATALOG_RESULTS_ID}`;
}

export function catalogResultsUrl(path: string, filters: CatalogFilters, changes: Partial<CatalogFilters>) {
  return catalogDocumentHref(queryUrl(path, filters, changes));
}
export function categoryScope(categories: Category[], root?: Category) {
  if (!root) return new Set(categories.filter(c => c.is_active).map(c => c.id));
  const ids = new Set([root.id]); let changed = true;
  while (changed) { changed = false; for (const c of categories) if (c.is_active && c.parent_id && ids.has(c.parent_id) && !ids.has(c.id)) { ids.add(c.id); changed = true; } }
  return ids;
}
export function filterCatalog(products: Product[], categories: Category[], filters: CatalogFilters, category?: Category) {
  const scope = categoryScope(categories, category);
  const result = products.filter(p => p.is_active && scope.has(p.category.id) && matchesProduct(p, filters.q) && (!filters.brands.length || filters.brands.includes(p.brand.id))).flatMap(p => {
    // All variant filters must match the SAME SKU. Cards show that SKU's price.
    const variants = p.variants.filter(v => v.is_active && matchesProduct({ ...p, variants: [v] }, filters.q) && (filters.min === null || v.price >= filters.min) && (filters.max === null || v.price <= filters.max) && (!filters.sale || (v.compare_price !== null && v.compare_price > v.price)) && (filters.stock === 'in' ? (v.stock_status === 'in' || v.stock_status === 'low') : filters.stock === 'out' ? v.stock_status === 'out' : true));
    return variants.length ? [{ ...p, variants }] : [];
  });
  if (filters.sort === 'featured') result.sort((a, b) => Number(b.is_featured) - Number(a.is_featured));
  if (filters.sort === 'price-asc' || filters.sort === 'price-desc') result.sort((a, b) => (productPricing(a).variant.price - productPricing(b).variant.price) * (filters.sort === 'price-desc' ? -1 : 1) || a.name.localeCompare(b.name, 'vi'));
  return result;
}
