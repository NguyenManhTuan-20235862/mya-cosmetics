'use client';
import { useState } from 'react';
import dynamic from 'next/dynamic';
import { ProductImage } from './product-image';
import type { CatalogImage } from '@/types/catalog';
const GalleryZoom=dynamic(()=>import('./gallery-zoom'),{ssr:false});

export function ProductGallery({ images, name }: { images: CatalogImage[]; name: string }) {
  const [index, setIndex] = useState(0);
  const [zoom, setZoom] = useState(false);
  const selected = images[index] ?? images[0];
  if (!selected) return <div className="gallery-empty" role="img" aria-label={`Chưa có ảnh ${name}`}>Ảnh đang cập nhật</div>;
  const rail = images.length > 1 ? 72 : 0;
  const sizes = `(max-width: 768px) min(calc(100vw - 32px), 420px), (max-width: 1000px) calc(54vw - 60.4px), (max-width: 1100px) calc(54vw - ${60.4 + rail}px), (max-width: 1300px) calc(54vw - ${77.4 + rail}px), ${625 - rail}px`;
  return <div className="detail-gallery">
    <div className="gallery-stage"><ProductImage image={selected} priority={index === 0} fit="contain" sizes={sizes} /><button type="button" className="gallery-zoom" aria-haspopup="dialog" onClick={() => setZoom(true)} aria-label={`Phóng to ảnh ${name}`}>Xem ảnh lớn ↗</button></div>
    {images.length > 1 && <div className="gallery-thumbnails" aria-label="Chọn ảnh sản phẩm">{images.map((image, n) => <button key={`${image.url}:${image.sprite_index ?? 'full'}`} aria-label={`Xem ảnh ${n + 1} của ${name}`} aria-pressed={index === n} onClick={() => setIndex(n)}><ProductImage image={{ ...image, alt_text: '' }} fit="contain" sizes="80px" /></button>)}</div>}
    <p className="gallery-disclosure">Sắc độ hiển thị có thể khác giữa các màn hình.</p>
    {zoom && <GalleryZoom image={selected} name={name} index={index} count={images.length} onChange={setIndex} onClose={()=>setZoom(false)}/>}
  </div>;
}
