'use client';
import { useEffect, useId, useRef, useState } from 'react';
import Link from 'next/link';
import { CatalogNavigationLink } from '../products/catalog-navigation-link';
import { Icon } from '@/components/ui/icon';
import { Modal } from '@/components/ui/modal';
import { searchSuggestions } from '@/lib/api';
import type { CatalogImage, Product, SearchSuggestion } from '@/types/catalog';
import { matchesProduct } from '@/lib/catalog';
import { ProductImage } from '../products/product-image';
import { useStorefront } from './storefront-context';
import { useCart } from '../cart/cart-context';
import { CategoryNavigation } from './category-navigation';
import { MobileCategories } from './mobile-categories';

const suggestionGroups = [
  { type: 'product', label: 'Sản phẩm' },
  { type: 'brand', label: 'Thương hiệu' },
  { type: 'category', label: 'Danh mục' },
] as const;
type SuggestionRow = {
  type: SearchSuggestion['type']; name: string; slug: string; image?: CatalogImage; brand?: string;
} & ({ href: string } | { product: Product });

function liveSuggestion(item: SearchSuggestion): SuggestionRow {
  if (item.type === 'product') return { ...item, brand: item.brand?.name, href: `/products/${encodeURIComponent(item.slug)}` };
  return { ...item, href: item.type === 'category'
    ? `/categories/${encodeURIComponent(item.slug)}`
    : `/search?q=${encodeURIComponent(item.name)}` };
}

export function Header({ compactMobile = false, onOpenDemoCart, demoCartCount = 0 }: {
  compactMobile?: boolean; onOpenDemoCart?: () => void; demoCartCount?: number;
}) {
  const { entries, ready } = useCart();
  const cartCount = entries.reduce((n, row) => n + row.quantity, 0);
  const { data, searchText, setSearchText, submitSearch, clearSearch, openProduct } = useStorefront();
  const [menu, setMenu] = useState(false);
  const [suggesting, setSuggesting] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  const listId = useId();
  const [activeIndex, setActiveIndex] = useState(-1);
  const [attempt, setAttempt] = useState(0);
  const [response, setResponse] = useState<{ query: string; attempt: number; rows: SearchSuggestion[] | null }>();
  const query = searchText.trim();
  const expanded = suggesting && Boolean(query);
  const live = data.source === 'live';

  useEffect(() => {
    if (!live || !expanded) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
      const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(10000)]);
      try {
        const { data: rows } = await searchSuggestions(query, signal);
        if (!controller.signal.aborted) setResponse({ query, attempt, rows });
      } catch {
        if (!controller.signal.aborted) setResponse({ query, attempt, rows: null });
      }
    }, 250);
    return () => { clearTimeout(timer); controller.abort(); };
  }, [attempt, expanded, live, query]);

  const current = response?.query === query && response.attempt === attempt ? response : undefined;
  const loading = live && !current;
  const failed = live && current?.rows === null;
  const suggestions: SuggestionRow[] = !expanded ? [] : live
    ? (current?.rows ?? []).slice(0, 8).map(liveSuggestion)
    : data.products.filter(p => p.is_active && p.variants.some(v => v.is_active) && matchesProduct(p, query)).slice(0, 5)
      .map(product => ({ type: 'product', name: product.name, slug: product.slug,
        image: product.variants.find(v => v.is_active)?.image, brand: product.brand.name, product }));
  const ordered = suggestionGroups.flatMap(group => suggestions.filter(item => item.type === group.type));
  const activeId = activeIndex >= 0 && activeIndex < ordered.length ? `${listId}-${activeIndex}` : undefined;
  function closeSuggestions() {
    setSuggesting(false);
    setActiveIndex(-1);
    setResponse(undefined);
  }
  return <>
    <div className="announcement"><Link href="/chinh-sach-giao-hang">Xem chính sách giao hàng <span aria-hidden="true">↗</span></Link></div>
    <header className={compactMobile ? 'site-header site-header--compact-mobile' : 'site-header'}><div className="container header-main">
      {!compactMobile && <button type="button" className="icon-button menu-toggle" aria-label="Mở danh mục" aria-haspopup="dialog" aria-expanded={menu} onClick={() => setMenu(true)}><Icon name="menu" /></button>}
      <Link href="/" className="wordmark" aria-label="Mya Cosmetics, trang chủ">mya<span>.</span><small>COSMETICS</small></Link>
      <form className="search" role="search" onSubmit={e => { e.preventDefault(); closeSuggestions(); submitSearch(); }} onBlur={e => { if (!e.currentTarget.contains(e.relatedTarget)) closeSuggestions(); }}
        onKeyDown={e => { if (e.key === 'Escape' && expanded) { e.preventDefault(); inputRef.current?.focus(); closeSuggestions(); } }}>
        <Icon name="search" /><label htmlFor="product-search" className="sr-only">Tìm sản phẩm, thương hiệu hoặc mã SKU</label>
        <input ref={inputRef} id="product-search" placeholder="Tìm sản phẩm, thương hiệu hoặc mã SKU" autoComplete="off" maxLength={120} value={searchText}
          role="combobox" aria-autocomplete="list" aria-expanded={expanded} aria-controls={expanded ? listId : undefined} aria-activedescendant={activeId}
          onChange={e => {
            const value = e.target.value;
            if (value.trim() !== query) setResponse(undefined);
            setSearchText(value);
            setActiveIndex(-1);
            setSuggesting(true);
          }}
          onFocus={() => setSuggesting(true)}
          onKeyDown={e => {
            if (e.nativeEvent.isComposing) return;
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && query) {
              e.preventDefault();
              setSuggesting(true);
              if (!ordered.length) return;
              const next = e.key === 'ArrowDown'
                ? (activeIndex + 1) % ordered.length
                : activeIndex <= 0 ? ordered.length - 1 : activeIndex - 1;
              setActiveIndex(next);
              document.getElementById(`${listId}-${next}`)?.scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' && activeId) {
              e.preventDefault();
              document.getElementById(activeId)?.click();
            }
          }} />
        {searchText && <button type="button" className="icon-button" aria-label="Xóa tìm kiếm" onClick={() => { clearSearch(); setResponse(undefined); closeSuggestions(); inputRef.current?.focus(); }}><Icon name="close" /></button>}
        <button className="icon-button search-submit" aria-label="Tìm kiếm"><Icon name="arrow" /></button>
        {expanded && <div className="search-results">
          <div id={listId} role="listbox" aria-label="Gợi ý tìm kiếm" aria-busy={loading}>
            {suggestionGroups.map(group => {
              const rows = ordered.filter(item => item.type === group.type);
              return rows.length > 0 && <div key={group.type} role="group" aria-label={group.label}>
                <p className="eyebrow" aria-hidden="true">{group.label}</p>
                {rows.map(item => {
                  const index = ordered.indexOf(item);
                  const props = { id: `${listId}-${index}`, role: 'option', tabIndex: -1,
                    'aria-selected': index === activeIndex, className: 'search-option' };
                  const content = <>
                    {item.image && <ProductImage image={{ ...item.image, alt_text: '' }} sizes="48px" as="span" />}
                    <span>{item.name}{item.brand && <small>{item.brand}</small>}</span><Icon name="arrow" />
                  </>;
                  if ('href' in item && item.type === 'product') {
                    return <Link key={item.slug} {...props} href={item.href} prefetch={false} onClick={closeSuggestions}>{content}</Link>;
                  }
                  return 'href' in item
                    ? <CatalogNavigationLink key={item.slug} {...props} href={item.href} onClick={closeSuggestions}>{content}</CatalogNavigationLink>
                    : <button key={item.slug} {...props} type="button" onClick={() => {
                      inputRef.current?.focus(); closeSuggestions(); openProduct(item.product);
                    }}>{content}</button>;
                })}
              </div>;
            })}
          </div>
          {loading && <p role="status">Đang tìm…</p>}
          {failed && <><p role="alert">Không tải được gợi ý tìm kiếm.</p>
            <button className="search-all" type="button" onClick={() => { inputRef.current?.focus(); setAttempt(value => value + 1); }}>Thử lại</button>
          </>}
          {!loading && !failed && !ordered.length && <>
            <p role="status">Chưa tìm thấy gợi ý. Thử từ khóa ngắn hơn hoặc xem danh mục.</p>
            <CatalogNavigationLink href="/products" className="search-all" onClick={closeSuggestions}>Xem danh mục sản phẩm <Icon name="arrow" /></CatalogNavigationLink>
          </>}
          {ordered.length > 0 && <button className="search-all" type="submit">Xem kết quả trong bộ sưu tập <Icon name="arrow" /></button>}
        </div>}
      </form><Link className="header-account" href="/tai-khoan" aria-label="Tài khoản khách hàng"><Icon name="user" /><span>Tài khoản</span></Link>
      {onOpenDemoCart ? <button className="header-cart header-cart--case-demo" type="button" aria-haspopup="dialog" aria-label={`Giỏ demo, ${demoCartCount} cốp`} onClick={onOpenDemoCart}>
        <Icon name="bag" /><span>Giỏ demo</span>{demoCartCount > 0 && <small>{demoCartCount}</small>}
      </button> : <Link className="header-cart" href="/gio-hang" aria-label={`Giỏ hàng${ready ? `, ${cartCount} sản phẩm` : ''}`}><Icon name="bag" /><span>Giỏ hàng</span>{ready && cartCount > 0 && <small>{cartCount}</small>}</Link>}
    </div>
    <CategoryNavigation />
    {compactMobile && <nav className={`container home-mobile-nav${data.source === 'preview' ? ' home-mobile-nav--preview' : ''}`} aria-label="Danh mục chính">
      <button type="button" aria-haspopup="dialog" aria-expanded={menu} onClick={() => setMenu(true)}>
        <Icon name="menu" /> Danh mục
      </button>
      <CatalogNavigationLink href="/products">Tất cả sản phẩm</CatalogNavigationLink>
      {data.source === 'preview' && <Link className="case-nav-link" href="/xep-cop" aria-current={onOpenDemoCart ? 'page' : undefined}>Xếp cốp</Link>}
      <CatalogNavigationLink href="/products?sale=1">Ưu đãi</CatalogNavigationLink>
    </nav>}
    </header>
    {menu && <Modal titleId="menu-title" onClose={() => setMenu(false)} className="mobile-menu"><h2 id="menu-title">Khám phá Mya</h2><nav aria-label="Danh mục trên điện thoại"><CatalogNavigationLink href="/products" onClick={() => setMenu(false)}>Tất cả sản phẩm <Icon name="arrow" /></CatalogNavigationLink>
      {data.source === 'preview' && <Link className="case-nav-link" href="/xep-cop" aria-current={onOpenDemoCart ? 'page' : undefined} onClick={() => setMenu(false)}>Xếp cốp <Icon name="arrow" /></Link>}
      <MobileCategories categories={data.categories} onNavigate={() => setMenu(false)} /><CatalogNavigationLink href="/products?sale=1" onClick={() => setMenu(false)}>Giá ưu đãi <Icon name="arrow" /></CatalogNavigationLink></nav></Modal>}
  </>;
}
