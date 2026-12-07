'use client';
import { useState } from 'react';
import Image from 'next/image';
import type { CatalogImage } from '@/types/catalog';
import { mediaUrl } from '@/lib/media';

export function ProductImage({ image, className = '', sizes = '(max-width: 600px) 50vw, 25vw', fit = 'cover', priority = false, as: Wrapper = 'div' }: { image: CatalogImage; className?: string; sizes?: string; fit?: 'cover' | 'contain'; priority?: boolean; as?: 'div' | 'span' }) {
  const index = image.sprite_index;
  const [failedUrl, setFailedUrl] = useState<string | null>(null);
  return <Wrapper className={`product-image ${className}`}>
    {failedUrl === image.url ? <span className="image-unavailable" role="img" aria-label={image.alt_text || 'Ảnh chưa có'}>Ảnh đang cập nhật</span> : index === undefined ? <Image src={mediaUrl(image.url)} alt={image.alt_text} fill priority={priority} sizes={sizes} onError={() => setFailedUrl(image.url)} style={{ objectFit: fit }} /> :
      <Image src={image.url} alt={image.alt_text} width={1536} height={1024} priority={priority} sizes="1536px" className="product-sprite" onError={() => setFailedUrl(image.url)} style={{ left: `${-(index % 3) * 100}%`, top: `${-Math.floor(index / 3) * 100}%` }} />}
  </Wrapper>;
}
