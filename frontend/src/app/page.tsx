import { getHomepageData } from '@/services/homepage';
import { StorefrontProvider } from '@/components/features/storefront/storefront-context';
import { Header } from '@/components/features/storefront/header';
import { Footer } from '@/components/features/storefront/footer';
import { Hero } from '@/components/features/homepage/hero';
import { Categories } from '@/components/features/homepage/categories';
import { Editorial } from '@/components/features/homepage/editorial';
import { ProductExplorer, Offers } from '@/components/features/products/product-explorer';
import { LazyQuickView as QuickView } from '@/components/features/products/lazy-quick-view';

export default async function Home() {
  const data = await getHomepageData();
  return (
    <StorefrontProvider data={data}>
      <div id="top" />
      <a className="skip-link" href="#main-content">Bỏ qua điều hướng</a>
      <Header compactMobile />
      <main id="main-content">
        {data.source === 'preview' && <div className="preview-notice"><span aria-hidden="true" />Bản xem trước <span className="notice-divider">/</span> Sản phẩm, ảnh & giá minh họa</div>}
        <Hero hero={data.hero} />
        <Categories />
        <ProductExplorer />
        <Offers />
        <Editorial />
      </main>
      <Footer />
      <QuickView />
    </StorefrontProvider>
  );
}
