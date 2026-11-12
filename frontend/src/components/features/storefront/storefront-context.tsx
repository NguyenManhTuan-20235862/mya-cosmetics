'use client';
import { createContext, useContext, useState, type ReactNode } from 'react';
import { usePathname, useRouter } from 'next/navigation';
import { catalogDocumentHref } from '@/lib/catalog-list';
import type { HomepageData, Product } from '@/types/catalog';

type StorefrontState = {
  data: HomepageData; category: string; searchText: string; appliedSearch: string; selectedProduct: Product | null;
  setSearchText: (text: string) => void; submitSearch: () => void; clearSearch: () => void;
  selectCategory: (id: string) => void; resetFilters: () => void;
  openProduct: (product: Product) => void; closeProduct: () => void;
};
const Context = createContext<StorefrontState | null>(null);
export function StorefrontProvider({ data, children, initialSearch = '', initialCategory = 'all' }: { data: HomepageData; children: ReactNode; initialSearch?: string; initialCategory?: string }) {
  const router = useRouter();
  const pathname = usePathname();
  const [category, setCategory] = useState(initialCategory);
  const [searchText, setSearchText] = useState(initialSearch);
  const [appliedSearch, setAppliedSearch] = useState('');
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  function resetFilters() { setCategory('all'); setSearchText(''); setAppliedSearch(''); }
  return <Context.Provider value={{ data, category, searchText, appliedSearch, selectedProduct, setSearchText,
    submitSearch: () => {
      const query = searchText.trim();
      const href = query ? `/search?q=${encodeURIComponent(query)}` : '/search';
      if (pathname === '/search') window.location.assign(catalogDocumentHref(href));
      else router.push(href);
    },
    clearSearch: () => { setSearchText(''); setAppliedSearch(''); },
    selectCategory: id => { const selected = data.categories.find(c => c.id === id); router.push(selected ? `/categories/${selected.slug}` : '/products'); }, resetFilters,
    openProduct: setSelectedProduct, closeProduct: () => setSelectedProduct(null),
  }}>{children}</Context.Provider>;
}
export function useStorefront() { const value = useContext(Context); if (!value) throw new Error('Missing StorefrontProvider'); return value; }
