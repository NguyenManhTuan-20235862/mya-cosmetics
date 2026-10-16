import './globals.css';
import '@/styles/storefront-surfaces.css';
export const dynamic = 'force-dynamic'; // Fresh CSP nonce for every HTML render.
import type { Metadata } from 'next';
import { Be_Vietnam_Pro, Playfair_Display } from 'next/font/google';
import { CartProvider } from '@/components/features/cart/cart-context';
import { AccountPreviewProvider } from '@/components/features/account/account-context';
const bodyFont = Be_Vietnam_Pro({ subsets: ['latin', 'vietnamese'], weight: ['400', '500', '600', '700'], variable: '--font-body', display: 'swap' });
const displayFont = Playfair_Display({ subsets: ['latin', 'vietnamese'], weight: ['400'], style: ['normal', 'italic'], variable: '--font-display', display: 'swap', preload:false });
export const metadata: Metadata = { title: 'Mya Cosmetics — Sắc màu mỗi ngày', description: 'Khám phá trang điểm theo cách của bạn: son môi, lớp nền, phấn má và dụng cụ trong một bộ sưu tập vừa tầm.', robots: { index: false, follow: false } };
export default async function Layout({ children }: Readonly<{ children: React.ReactNode }>) {
  const live=process.env.STOREFRONT_MODE!=='preview';
  const products=live ? [] : (await import('@/data/homepage-preview')).homepagePreview.products;
  return <html lang="vi" data-scroll-behavior="smooth" className={`${bodyFont.variable} ${displayFont.variable}`}><body><CartProvider products={products} live={live}><AccountPreviewProvider live={live}>{children}</AccountPreviewProvider></CartProvider></body></html>;
}
