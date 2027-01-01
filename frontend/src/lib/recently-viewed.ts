import type { HomepageData } from '@/types/catalog';

const limit = 12;
type CatalogSource = HomepageData['source'];

export function recentlyViewedKey(source: CatalogSource) {
  return `mya.recently-viewed.${source}.v1`;
}

function isProductSlug(value: unknown): value is string {
  return typeof value === 'string' && /^[a-z0-9][a-z0-9._-]{0,279}$/i.test(value);
}

export function readRecentlyViewed(source: CatalogSource): string[] {
  try {
    const stored: unknown = JSON.parse(window.localStorage.getItem(recentlyViewedKey(source)) ?? '[]');
    return Array.isArray(stored) ? [...new Set(stored.filter(isProductSlug))].slice(0, limit) : [];
  } catch {
    return [];
  }
}

export function rememberProductView(source: CatalogSource, slug: string) {
  if (!isProductSlug(slug)) return;
  const previous = readRecentlyViewed(source);
  if (previous[0] === slug) return;
  const next = [slug, ...previous.filter(item => item !== slug)].slice(0, limit);

  try {
    window.localStorage.setItem(recentlyViewedKey(source), JSON.stringify(next));
  } catch {
    // A private or full browser store must not interrupt the product page.
  }
}
