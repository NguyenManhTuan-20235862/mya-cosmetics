'use client';

import { useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { adaptProduct, type PublicProduct } from '@/lib/live-catalog';
import { readRecentlyViewed, recentlyViewedKey } from '@/lib/recently-viewed';
import type { Product } from '@/types/catalog';
import { ProductCard } from '../products/product-card';
import { useStorefront } from '../storefront/storefront-context';
import { HomeRail } from './home-rail';

export function RecentlyViewed() {
  const { data: { source, products } } = useStorefront();
  const [recent, setRecent] = useState<Product[]>([]);

  useEffect(() => {
    let request: AbortController | undefined;

    function load() {
      request?.abort();
      const slugs = readRecentlyViewed(source);
      const controller = new AbortController();
      request = controller;
      const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(5000)]);

      void Promise.all(slugs.map(async slug => {
        const current = products.find(product => product.slug === slug);
        if (current || source === 'preview') return current ?? null;

        try {
          const { data } = await api<{ data: PublicProduct }>(`products/${encodeURIComponent(slug)}`, { signal });
          return adaptProduct(data);
        } catch {
          return null;
        }
      })).then(items => {
        if (controller.signal.aborted) return;
        setRecent(items.filter((item): item is Product => item !== null && item.is_active
          && item.variants.some(variant => variant.is_active)));
      });
    }

    function syncStorage(event: StorageEvent) {
      if (event.key === recentlyViewedKey(source) || event.key === null) load();
    }

    function syncPage(event: PageTransitionEvent) {
      if (event.persisted) load();
    }

    load();
    window.addEventListener('storage', syncStorage);
    window.addEventListener('pageshow', syncPage);
    return () => {
      request?.abort();
      window.removeEventListener('storage', syncStorage);
      window.removeEventListener('pageshow', syncPage);
    };
  }, [products, source]);

  if (!recent.length) return null;

  return <section id="recently-viewed" className="container section home-products" aria-labelledby="recently-viewed-title">
    <div className="section-heading home-row-heading">
      <h2 id="recently-viewed-title">Đã xem gần đây</h2>
    </div>
    <HomeRail trackClassName="home-product-track" label="Sản phẩm đã xem" controlsLabel="Sản phẩm đã xem" itemCount={recent.length}>
      {recent.map(product => <ProductCard key={product.id} product={product}
        imageSizes="(max-width: 480px) 45vw, (max-width: 768px) 30vw, (max-width: 1300px) 20vw, 235px" />)}
    </HomeRail>
  </section>;
}
