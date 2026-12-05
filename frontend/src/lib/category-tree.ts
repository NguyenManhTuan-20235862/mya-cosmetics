import type { Category, CatalogImage } from '@/types/catalog';

const placeholderImage = '/images/product-placeholder.svg';

export function hasCatalogImage(image?: CatalogImage): boolean {
  return Boolean(image?.url && image.url !== placeholderImage);
}

export function categoryGroups(categories: Category[]) {
  const groups = categories.filter(item => item.is_active && !item.parent_id).map(category => ({ category, children: [] as Category[] }));
  const parents = new Map(groups.map(group => [group.category.id, group]));
  for (const category of categories) {
    if (category.is_active && category.parent_id) parents.get(category.parent_id)?.children.push(category);
  }
  return groups;
}

export function categoryImage(category: Category, source: 'live' | 'preview'): CatalogImage {
  if (category.image) return category.image;
  return source === 'preview'
    ? { url: '/images/makeup-products.webp', alt_text: category.name, sprite_index: category.image_index ?? undefined }
    : { url: placeholderImage, alt_text: category.name };
}
