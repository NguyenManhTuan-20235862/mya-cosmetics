import Link from 'next/link';
import { BannerImage } from '../storefront/store-banner';
import { ProductImage } from '../products/product-image';
import { Icon } from '@/components/ui/icon';
import { productPricing } from '@/lib/catalog';
import { categoryGroups, categoryImage, hasCatalogImage } from '@/lib/category-tree';
import type { HomepageData, Product } from '@/types/catalog';
import { HomeRail } from './home-rail';

const imageSizes = '(max-width: 480px) 84vw, (max-width: 768px) 58vw, 40vw';

export function Hero({ data, offers }: { data: HomepageData; offers: Product[] }) {
  const offer = offers
    .filter(product => product.is_active && product.variants.some(variant => variant.is_active))
    .map(product => ({ categoryId: product.category.id, ...productPricing(product) }))
    .find(({ discount, variant }) => discount > 0 && hasCatalogImage(variant.image));
  const illustrated = categoryGroups(data.categories)
    .filter(({ category }) => hasCatalogImage(categoryImage(category, data.source)));
  const category = (illustrated.find(({ category, children }) => category.id !== offer?.categoryId
    && !children.some(child => child.id === offer?.categoryId)) ?? illustrated[0])?.category;
  const cardCount = 1 + Number(Boolean(category)) + Number(Boolean(offer));
  const bannerSizes = cardCount === 3
    ? imageSizes
    : cardCount === 2 ? '(max-width: 480px) 84vw, (max-width: 768px) 58vw, 50vw' : '100vw';

  return <section className="hero" aria-labelledby="hero-title">
    <HomeRail trackClassName="hero-track" label="Khám phá sản phẩm và ưu đãi" controlsLabel="Banner"
      itemCount={cardCount}>
      <div className="hero-feature">
        <div className="hero-image">
          <BannerImage banner={data.hero} sizes={bannerSizes} />
        </div>
        <div className="hero-copy">
          <h1 id="hero-title">Sắc màu của riêng bạn.</h1>
          <p>Khám phá trang điểm mỗi ngày cùng Mya.</p>
          <Link className="hero-action" href="/products">Xem sản phẩm <Icon name="arrow" /></Link>
        </div>
      </div>
      {category && <Link className="hero-feature hero-feature--category" href={`/categories/${category.slug}`}>
        <div className="hero-image">
          <ProductImage image={{ ...categoryImage(category, data.source), alt_text: '' }} sizes={bannerSizes} />
        </div>
        <div className="hero-copy">
          <h2>{category.name}</h2>
          <span className="hero-action">Xem danh mục <Icon name="arrow" /></span>
        </div>
      </Link>}
      {offer && <Link className="hero-feature hero-feature--offers" href="/products?sale=1">
        <div className="hero-image">
          <ProductImage image={{ ...offer.variant.image, alt_text: '' }} fit="contain" sizes={bannerSizes} />
        </div>
        <div className="hero-copy">
          <h2>Sản phẩm ưu đãi</h2>
          <span className="hero-action">Xem ưu đãi <Icon name="arrow" /></span>
        </div>
      </Link>}
    </HomeRail>
  </section>;
}
