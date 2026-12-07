'use client';
import { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { CatalogNavigationLink } from '../products/catalog-navigation-link';
import { Icon } from '@/components/ui/icon';
import { Modal } from '@/components/ui/modal';
import { api } from '@/lib/api';
import { adaptProduct,type PublicProduct } from '@/lib/live-catalog';
import type { Product } from '@/types/catalog';
import { matchesProduct } from '@/lib/catalog';
import { ProductImage } from '../products/product-image';
import { useStorefront } from './storefront-context';
import { useCart } from '../cart/cart-context';
import { CategoryNavigation } from './category-navigation';
import { MobileCategories } from './mobile-categories';

export function Header({ compactMobile = false, onOpenDemoCart, demoCartCount = 0 }: {
  compactMobile?: boolean; onOpenDemoCart?: () => void; demoCartCount?: number;
}) {
  const { entries, ready } = useCart();
  const cartCount = entries.reduce((n, row) => n + row.quantity, 0);
  const { data, searchText, setSearchText, submitSearch, clearSearch, openProduct } = useStorefront();
  const [menu, setMenu] = useState(false);
  const [suggesting, setSuggesting] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  const [remote,setRemote]=useState<Product[]>([]);const [searchError,setSearchError]=useState('');const [searchLoading,setSearchLoading]=useState(false);
  useEffect(()=>{if(data.source!=='live' || !searchText.trim())return;const controller=new AbortController();const timer=setTimeout(()=>{setSearchLoading(true);setSearchError('');api<{data:PublicProduct[]}>('products?q='+encodeURIComponent(searchText.trim())+'&per_page=5',{signal:controller.signal}).then(r=>{if(!controller.signal.aborted)setRemote(r.data.map(adaptProduct));}).catch(e=>{if(!controller.signal.aborted)setSearchError(e.message);}).finally(()=>{if(!controller.signal.aborted)setSearchLoading(false);});},250);return()=>{clearTimeout(timer);controller.abort();};},[searchText,data.source]);
  const suggestions = data.source==='live' ? remote : data.products.filter(p => p.is_active && p.variants.some(v => v.is_active) && matchesProduct(p, searchText)).slice(0, 5);
  return <>
    <div className="announcement"><Link href="/chinh-sach-giao-hang">Xem chính sách giao hàng <span aria-hidden="true">↗</span></Link></div>
    <header className={compactMobile ? 'site-header site-header--compact-mobile' : 'site-header'}><div className="container header-main">
      {!compactMobile && <button type="button" className="icon-button menu-toggle" aria-label="Mở danh mục" aria-haspopup="dialog" aria-expanded={menu} onClick={() => setMenu(true)}><Icon name="menu" /></button>}
      <Link href="/" className="wordmark" aria-label="Mya Cosmetics, trang chủ">mya<span>.</span><small>COSMETICS</small></Link>
      <form className="search" role="search" onSubmit={e => { e.preventDefault(); setSuggesting(false); submitSearch(); }} onBlur={e => { if (!e.currentTarget.contains(e.relatedTarget)) setSuggesting(false); }}>
        <Icon name="search" /><label htmlFor="product-search" className="sr-only">Tìm sản phẩm, thương hiệu hoặc mã SKU</label>
        <input ref={inputRef} id="product-search" placeholder="Tìm sản phẩm, thương hiệu hoặc mã SKU" autoComplete="off" maxLength={120} value={searchText} onChange={e => { setSearchText(e.target.value); setSuggesting(true); }} onFocus={() => setSuggesting(true)} onKeyDown={e => { if (e.key === 'Escape') setSuggesting(false); }} />
        {searchText && <button type="button" className="icon-button" aria-label="Xóa tìm kiếm" onClick={clearSearch}><Icon name="close" /></button>}
        <button className="icon-button search-submit" aria-label="Tìm kiếm"><Icon name="arrow" /></button>
        {suggesting && searchText.trim() && <div className="search-results" aria-label="Gợi ý sản phẩm">
          <p className="eyebrow">GỢI Ý CHO BẠN</p>
          {suggestions.map(p => <button key={p.id} type="button" onClick={() => { inputRef.current?.focus(); setSuggesting(false); openProduct(p); }}><ProductImage image={p.variants.find(v => v.is_active)!.image} sizes="48px" /><span>{p.name}<small>{p.brand.name}</small></span><Icon name="arrow" /></button>)}
          {searchLoading && <p role="status">Đang tìm…</p>}{searchError && <p role="alert">{searchError}</p>}{!searchLoading && !searchError && !suggestions.length && <p>Chưa tìm thấy. Thử “son” hoặc “phấn má”.</p>}
          <button className="search-all" type="submit">Xem kết quả trong bộ sưu tập <Icon name="arrow" /></button>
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
