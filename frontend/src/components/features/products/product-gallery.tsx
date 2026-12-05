'use client';

import { useState } from 'react';
import dynamic from 'next/dynamic';
import { Icon } from '@/components/ui/icon';
import type { CatalogImage } from '@/types/catalog';
import { GalleryThumbnails } from './gallery-thumbnails';
import { ProductImage } from './product-image';

const GalleryZoom = dynamic(() => import('./gallery-zoom'), { ssr: false });

export function ProductGallery({ images, name }: { images: CatalogImage[]; name: string }) {
  const [index, setIndex] = useState(0);
  const [zoom, setZoom] = useState(false);
  const selected = images[index] ?? images[0];
  if (!selected) return <div className="gallery-empty" role="img" aria-label={`Chưa có ảnh ${name}`}>Ảnh đang cập nhật</div>;

  const hasMultiple = images.length > 1;
  const rail = hasMultiple ? 72 : 0;
  const sizes = `(max-width: 768px) min(calc(100vw - 32px), 420px), (max-width: 1000px) calc(54vw - 60.4px), (max-width: 1100px) calc(54vw - ${60.4 + rail}px), (max-width: 1300px) calc(54vw - ${77.4 + rail}px), ${625 - rail}px`;

  return <div className="detail-gallery">
    <div className="gallery-stage">
      <ProductImage image={selected} priority={index === 0} fit="contain" sizes={sizes} />
      {hasMultiple && <>
        <button type="button" className="gallery-arrow gallery-arrow--previous" aria-label="Ảnh trước"
          aria-disabled={index === 0} onClick={() => setIndex(current => Math.max(0, current - 1))}>
          <Icon name="chevron" />
        </button>
        <button type="button" className="gallery-arrow gallery-arrow--next" aria-label="Ảnh sau"
          aria-disabled={index === images.length - 1} onClick={() => setIndex(current => Math.min(images.length - 1, current + 1))}>
          <Icon name="chevron" />
        </button>
        <span className="sr-only" role="status">Ảnh {index + 1} / {images.length}</span>
      </>}
      <button type="button" className="gallery-zoom" aria-haspopup="dialog" onClick={() => setZoom(true)}
        aria-label={`Phóng to ảnh ${name}`}>Xem ảnh lớn ↗</button>
    </div>
    {hasMultiple && <GalleryThumbnails images={images} name={name} index={index} onChange={setIndex} />}
    <div className="gallery-footer">
      <p className="gallery-disclosure">Sắc độ hiển thị có thể khác giữa các màn hình.</p>
      {hasMultiple && <button type="button" className="text-link gallery-all" aria-haspopup="dialog"
        onClick={() => setZoom(true)}>Xem tất cả {images.length} ảnh</button>}
    </div>
    {zoom && <GalleryZoom images={images} name={name} index={index} onChange={setIndex} onClose={() => setZoom(false)} />}
  </div>;
}
