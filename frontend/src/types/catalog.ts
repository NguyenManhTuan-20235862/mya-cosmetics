export type Category = { id: string; slug: string; name: string; image_index: number | null; is_active: boolean; parent_id?: string | null; image?: CatalogImage };
export type CatalogImage = { url: string; alt_text: string; sprite_index?: number };
export type SearchSuggestion =
  | { type: 'product'; name: string; slug: string; image: CatalogImage; brand: Product['brand'] | null; price: number; price_max: number; compare_price: number | null }
  | { type: 'brand' | 'category'; name: string; slug: string };
export type StoreBanner = { id?: string; image: string; mobile_image?: string | null; alt: string; link_url?: string | null };
export type ProductVariant = {
  id: string; sku: string; name: string; option_values: Record<string, string>;
  price: number; compare_price: number | null; stock_status: 'in' | 'low' | 'out' | null; previewStock?: number; is_active: boolean;
  image: CatalogImage; gallery?: CatalogImage[];
  store_product_id?: string; store_category_id?: string | null; store_category_name?: string | null;
  store_brand_id?: string | null; store_brand_name?: string | null; store_base_unit_name?: string; price_stale?: boolean;
};
export type Product = {
  id: string; slug: string; name: string; short_desc: string;
  category: Category; brand: { id: string; name: string }; is_active: boolean; is_featured: boolean;
  variants: ProductVariant[]; gallery?: CatalogImage[]; usage_image?: CatalogImage | null; description?: string;
  how_to_use?: string; ingredients_raw?: string; attributes?: Record<string, string>;
  origin_country?: string;
  badges?: string[];
  rating_count?:number;rating_avg?:number;
};
export type HomepageData = {
  source: 'preview' | 'live'; categories: Category[]; products: Product[];
  low_stock_threshold: number | null; hero: StoreBanner;
  budgets?: number[]; skin_types?: string[];
};
