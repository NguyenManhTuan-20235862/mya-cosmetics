'use client';

import type { CatalogImage } from '@/types/catalog';
import { ProductImage } from './product-image';

export function GalleryThumbnails({ images, name, index, onChange }: {
  images: CatalogImage[];
  name: string;
  index: number;
  onChange: (index: number) => void;
}) {
  return <div className="gallery-thumbnails" role="group" aria-label="Chọn ảnh sản phẩm">
    {images.map((image, position) => (
      <button key={`${image.url}:${image.sprite_index ?? 'full'}`} type="button"
        aria-label={`Xem ảnh ${position + 1} của ${name}`}
        aria-pressed={index === position} onClick={() => onChange(position)}>
        <ProductImage image={{ ...image, alt_text: '' }} fit="contain" sizes="80px" />
      </button>
    ))}
  </div>;
}
