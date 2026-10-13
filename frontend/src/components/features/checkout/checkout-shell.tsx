import type { ReactNode } from 'react';
import { getNavigationData } from '@/services/homepage';
import { StorefrontProvider } from '../storefront/storefront-context';
import { Header } from '../storefront/header';
import { Footer } from '../storefront/footer';
import { LazyQuickView as QuickView } from '../products/lazy-quick-view';
export async function CheckoutShell({ children, notice = 'Bản xem trước / Đặt hàng minh họa · Chưa gửi đơn đến shop' }: { children: ReactNode; notice?: string }) {
  const data = await getNavigationData();
  return <StorefrontProvider data={data}><div id="top" /><a className="skip-link" href="#main-content">Bỏ qua điều hướng</a><Header /><main id="main-content">{data.source==='preview' && <div className="preview-notice">{notice}</div>}{children}</main><Footer /><QuickView /></StorefrontProvider>;
}
