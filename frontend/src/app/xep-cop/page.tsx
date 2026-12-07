import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CaseBuilder } from '@/components/features/case-builder/case-builder';
import { StorefrontProvider } from '@/components/features/storefront/storefront-context';
import { LazyQuickView } from '@/components/features/products/lazy-quick-view';
import '@/styles/case-builder.css';

export const metadata: Metadata = { title: 'Xếp cốp của bạn — Mya Cosmetics' };

export default async function CasePreviewPage() {
  if (process.env.STOREFRONT_MODE !== 'preview') notFound();
  const { homepagePreview } = await import('@/data/homepage-preview');
  return <StorefrontProvider data={homepagePreview}><CaseBuilder /><LazyQuickView /></StorefrontProvider>;
}
