import 'server-only';
import { cache } from 'react';
import type { HomepageData, Product, StoreBanner } from '@/types/catalog';
import { serverApi as api, serverNavigation } from '@/lib/server-api';
import { adaptProduct, type PublicProduct } from '@/lib/live-catalog';
import { parseFilters, skinParam } from '@/lib/catalog-list';

// Fixtures are opt-in only; API failures never fall back to fictional data.
export const getHomepageData=cache(async (): Promise<HomepageData> => {
  if(process.env.STOREFRONT_MODE === 'preview') return (await import('@/data/homepage-preview')).homepagePreview;
  const {data}=await api<{data:Omit<HomepageData,'products'> & {products:PublicProduct[]}}>('storefront');
  return {...data,products:data.products.map(adaptProduct)};
});
export const getNavigationData=cache(async():Promise<HomepageData>=>{
  if(process.env.STOREFRONT_MODE==='preview')return getHomepageData();
  return serverNavigation();
});
export const getBrands=cache(async()=> (await api<{data:{id:string;name:string}[]}>('brands')).data);
export const getProduct=cache(async(slug:string):Promise<Product | null> => {
  if(process.env.STOREFRONT_MODE==='preview') return (await getHomepageData()).products.find(p=>p.slug===slug) ?? null;
  try { const {data}=await api<{data:PublicProduct}>(`products/${encodeURIComponent(slug)}`);return adaptProduct(data); }
  catch(error){ if(error instanceof Error && 'status' in error && error.status===404)return null;throw error; }
});
export async function getCatalog(query:Record<string,string | string[] | undefined>,category?:string,perPage=12) {
  const params=new URLSearchParams();
  const f=parseFilters(query);if(f.q)params.set('q',f.q);const brands=f.brands.filter(id=>/^\d+$/.test(id));if(brands.length)params.set('brand',brands.join(','));
  if(f.skins.length)params.set('skin',skinParam(f.skins));
  if(f.min!==null)params.set('min',String(f.min));if(f.max!==null)params.set('max',String(f.max));if(f.sale)params.set('sale','1');if(f.stock)params.set('stock',f.stock);params.set('sort',f.sort);params.set('page',String(Math.min(f.page,100000)));
  if(category)params.set('category',category);params.set('per_page',String(Math.max(1,Math.min(48,perPage))));
  const result=await api<{data:PublicProduct[];meta:{page:number;per_page:number;total:number;last_page:number};banner:StoreBanner | null}>(`products?${params}`);
  return {...result,data:result.data.map(adaptProduct)};
}
