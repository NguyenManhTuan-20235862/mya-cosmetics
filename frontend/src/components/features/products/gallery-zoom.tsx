'use client';

import { Modal } from '@/components/ui/modal';
import type { CatalogImage } from '@/types/catalog';
import { GalleryThumbnails } from './gallery-thumbnails';
import { ProductImage } from './product-image';

export default function GalleryZoom({ images, name, index, onChange, onClose }: {
  images: CatalogImage[];
  name: string;
  index: number;
  onChange: (index: number) => void;
  onClose: () => void;
}) {
  return <Modal titleId="gallery-title" className="gallery-modal" onClose={onClose}>
    <h2 id="gallery-title">{name}</h2>
    <div className="gallery-modal-image"><ProductImage image={images[index]} fit="contain" sizes="(max-width: 680px) 85vw, 600px" /></div>
    {images.length > 1 && <>
      <div className="gallery-navigation">
        <button type="button" className="button" disabled={index === 0} onClick={() => onChange(index - 1)}>Ảnh trước</button>
        <p aria-live="polite">{index + 1} / {images.length}</p>
        <button type="button" className="button" disabled={index === images.length - 1} onClick={() => onChange(index + 1)}>Ảnh sau</button>
      </div>
      <GalleryThumbnails images={images} name={name} index={index} onChange={onChange} />
    </>}
  </Modal>;
}
