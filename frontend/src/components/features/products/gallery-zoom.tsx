'use client';
import { Modal } from '@/components/ui/modal';
import { ProductImage } from './product-image';
import type { CatalogImage } from '@/types/catalog';
export default function GalleryZoom({image,name,index,count,onChange,onClose}:{image:CatalogImage;name:string;index:number;count:number;onChange:(index:number)=>void;onClose:()=>void}){
  return <Modal titleId="gallery-title" className="gallery-modal" onClose={onClose}><h2 id="gallery-title">{name}</h2><ProductImage image={image} fit="contain" sizes="90vw"/>{count>1 && <div className="gallery-navigation"><button className="button" disabled={index===0} onClick={()=>onChange(index-1)}>Ảnh trước</button><p aria-live="polite">{index+1} / {count}</p><button className="button" disabled={index===count-1} onClick={()=>onChange(index+1)}>Ảnh sau</button></div>}</Modal>;
}
