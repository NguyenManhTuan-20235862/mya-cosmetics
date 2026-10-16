import { getImageProps } from 'next/image';
import type { StoreBanner as BannerData } from '@/types/catalog';
import { mediaUrl } from '@/lib/media';
import '@/styles/banner.css';

/** Native picture selects one optimized source before download, without hydration or JS. */
export function BannerImage({ banner, sizes }: { banner: BannerData; sizes: string }) {
  const { props } = getImageProps({ src: mediaUrl(banner.image), alt: banner.alt, fill: true, sizes, priority: true });
  const mobile = banner.mobile_image ? getImageProps({ src: mediaUrl(banner.mobile_image), alt: banner.alt, fill: true, sizes, priority: true }).props : null;
  const picture = <picture className="banner-picture">
    {mobile && <source media="(max-width: 768px)" srcSet={mobile.srcSet} sizes={sizes} />}
    {/* getImageProps supplies Next's optimized srcSet, dimensions and loading attributes. */}
    <img {...props} alt={banner.alt} />
  </picture>;
  return banner.link_url ? <a className="banner-link" href={banner.link_url}>{picture}</a> : picture;
}

export function StoreBanner({ banner, compact = false }: { banner?: BannerData | null; compact?: boolean }) {
  if (!banner) return null;
  return <div className={`catalog-banner${compact ? ' catalog-banner--compact' : ''}`}>
    <BannerImage banner={banner} sizes="(max-width: 768px) 100vw, (max-width: 1440px) 95vw, 1320px" />
  </div>;
}
