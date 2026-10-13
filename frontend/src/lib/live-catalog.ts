import type { Category, Product } from '@/types/catalog';
export type PublicProduct = Omit<Product,'brand'|'category'> & { brand: Product['brand'] | null; category: Category | null };
export function adaptProduct(product: PublicProduct): Product {
  return {...product,brand:product.brand ?? {id:'',name:'Chưa cập nhật thương hiệu'},category:product.category ?? {id:'',slug:'',name:'Chưa phân loại',image_index:0,is_active:true}};
}
