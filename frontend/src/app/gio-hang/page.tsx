import { getNavigationData } from '@/services/homepage';
import { StorefrontProvider } from '@/components/features/storefront/storefront-context';
import { Header } from '@/components/features/storefront/header';
import { Footer } from '@/components/features/storefront/footer';
import { LazyQuickView as QuickView } from '@/components/features/products/lazy-quick-view';
import { CartPage } from '@/components/features/cart/cart-page';
export const metadata = { title: 'Giỏ hàng — Mya Cosmetics' };
export default async function Page() {
  const data = await getNavigationData();
  return <StorefrontProvider data={data}><div id="top" /><a className="skip-link" href="#main-content">Bỏ qua điều hướng</a><Header /><main id="main-content">{data.source==='preview' && <div className="preview-notice">Bản xem trước / Giỏ hàng minh họa</div>}<CartPage /></main><Footer /><QuickView /></StorefrontProvider>;
}
