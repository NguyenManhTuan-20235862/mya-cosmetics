'use client';

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import Link from 'next/link';
import { CatalogNavigationLink } from '../products/catalog-navigation-link';
import { usePathname, useSearchParams } from 'next/navigation';
import { createPortal } from 'react-dom';
import { categoryGroups } from '@/lib/category-tree';
import { Icon } from '@/components/ui/icon';
import { useStorefront } from './storefront-context';

export function CategoryNavigation() {
  const { data, category } = useStorefront();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const groups = useMemo(() => categoryGroups(data.categories), [data.categories]);
  const categories = useMemo(() => groups.map(group => group.category), [groups]);
  const selected = pathname.startsWith('/categories/')
    ? data.categories.find(item => `/categories/${item.slug}` === pathname)
    : data.categories.find(item => item.id === category);
  const activeId = selected?.parent_id || selected?.id;
  const saleActive = pathname === '/products' && searchParams.get('sale') === '1';
  const allActive = pathname === '/products' && !saleActive;
  const viewport = useRef<HTMLDivElement>(null);
  const track = useRef<HTMLDivElement>(null);
  const activeLink = useRef<HTMLAnchorElement>(null);
  const scrollId = useId();
  const [edges, setEdges] = useState({ overflow: false, left: false, right: false });
  const [open, setOpen] = useState<{ id: string; left: number; top: number; width: number; maxHeight: number } | null>(null);
  const roots = useRef(new Map<string, HTMLDivElement>());
  const toggles = useRef(new Map<string, HTMLButtonElement>());
  const panel = useRef<HTMLDivElement>(null);
  const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const suppressFocus = useRef(false);
  const focusPanel = useRef(false);
  const panelId = `${scrollId}-children`;
  const openGroup = groups.find(group => group.category.id === open?.id);

  function cancelClose() { if (closeTimer.current) clearTimeout(closeTimer.current); closeTimer.current = null; }
  function closeSoon() { cancelClose(); closeTimer.current = setTimeout(() => setOpen(null), 180); }
  function openFor(id: string) {
    cancelClose();
    const bounds = roots.current.get(id)?.getBoundingClientRect();
    if (!bounds) return;
    const width = Math.min(320, window.innerWidth - 32);
    setOpen({ id, width, left: Math.max(16, Math.min(bounds.left, window.innerWidth - width - 16)), top: bounds.bottom,
      maxHeight: Math.max(100, Math.min(400, window.innerHeight - bounds.bottom - 16)) });
  }

  useEffect(() => {
    if (!open) return;
    if (focusPanel.current) { focusPanel.current = false; panel.current?.querySelector<HTMLAnchorElement>('a')?.focus(); }
    const id = open.id;
    const outside = (event: PointerEvent) => {
      if (!panel.current?.contains(event.target as Node) && !roots.current.get(id)?.contains(event.target as Node)) setOpen(null);
    };
    const key = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      event.preventDefault(); cancelClose(); setOpen(null); suppressFocus.current = true;
      toggles.current.get(id)?.focus({ preventScroll: true });
      queueMicrotask(() => { suppressFocus.current = false; });
    };
    const close = () => setOpen(null);
    document.addEventListener('pointerdown', outside); document.addEventListener('keydown', key);
    window.addEventListener('resize', close); window.addEventListener('scroll', close, { passive: true });
    viewport.current?.addEventListener('scroll', close, { passive: true });
    const scroller = viewport.current;
    return () => {
      cancelClose(); document.removeEventListener('pointerdown', outside); document.removeEventListener('keydown', key);
      window.removeEventListener('resize', close); window.removeEventListener('scroll', close); scroller?.removeEventListener('scroll', close);
    };
  }, [open]);

  useEffect(() => { setOpen(null); }, [pathname, searchParams]);

  // Only move this scroll container: scrollIntoView can also move the whole page.
  function revealLink(link: HTMLElement) {
    const scroller = viewport.current;
    if (!scroller) return;
    const bounds = scroller.getBoundingClientRect();
    const item = link.getBoundingClientRect();
    const inset = 4;
    const delta = item.width > bounds.width - inset * 2 || item.left < bounds.left + inset
      ? item.left - bounds.left - inset
      : item.right > bounds.right - inset ? item.right - bounds.right + inset : 0;
    if (Math.abs(delta) > 1) scroller.scrollBy({ left: delta, behavior: 'instant' });
  }

  useEffect(() => {
    const scroller = viewport.current;
    const list = track.current;
    if (!scroller || !list) return;
    const update = () => {
      const max = Math.max(0, scroller.scrollWidth - scroller.clientWidth);
      const left = Math.max(0, Math.min(scroller.scrollLeft, max));
      const next = { overflow: max > 1, left: left > 1, right: left < max - 1 };
      setEdges(previous => previous.overflow === next.overflow && previous.left === next.left && previous.right === next.right ? previous : next);
    };
    const resize = () => { if (activeLink.current) revealLink(activeLink.current); update(); };
    const wheel = (event: WheelEvent) => {
      // Preserve native horizontal trackpad/Shift-wheel and Ctrl-wheel zoom.
      if (event.ctrlKey || event.deltaX || !event.deltaY) return;
      const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? scroller.clientWidth : 1;
      const max = Math.max(0, scroller.scrollWidth - scroller.clientWidth);
      const target = Math.max(0, Math.min(max, scroller.scrollLeft + event.deltaY * scale));
      if (Math.abs(target - scroller.scrollLeft) <= 1) return;
      event.preventDefault();
      scroller.scrollLeft = target;
    };
    scroller.addEventListener('scroll', update, { passive: true });
    scroller.addEventListener('wheel', wheel, { passive: false });
    const observer = new ResizeObserver(resize);
    observer.observe(scroller);
    observer.observe(list); // Includes font loading, long names and updated API data.
    resize();
    return () => {
      observer.disconnect();
      scroller.removeEventListener('scroll', update);
      scroller.removeEventListener('wheel', wheel);
    };
  }, [activeId, categories]);

  function move(direction: number) {
    const scroller = viewport.current;
    if (!scroller) return;
    scroller.scrollBy({ left: direction * Math.max(120, scroller.clientWidth * .8), behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
  }

  return <nav className="container category-navigation" aria-label="Danh mục chính">
    <div className="category-navigation__start">
      <CatalogNavigationLink className="category-navigation__edge category-navigation__all" href="/products" onFocus={() => setOpen(null)} aria-current={allActive ? 'page' : undefined}>Tất cả sản phẩm</CatalogNavigationLink>
      {data.source === 'preview' && <Link className="case-nav-link" href="/xep-cop" onFocus={() => setOpen(null)} aria-current={pathname === '/xep-cop' ? 'page' : undefined}>Xếp cốp</Link>}
    </div>
    <div className="category-navigation__middle">
      <button type="button" className="category-navigation__arrow category-navigation__previous" aria-label="Cuộn danh mục sang trái" aria-controls={scrollId} aria-hidden={!edges.overflow} disabled={!edges.left} onClick={() => move(-1)}><Icon name="chevron" /></button>
      <div className="category-navigation__viewport" ref={viewport} id={scrollId} role="group" aria-label="Danh mục sản phẩm có thể cuộn ngang" tabIndex={categories.length ? 0 : -1} onKeyDown={event => {
        if (event.target !== event.currentTarget) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); move(event.key === 'ArrowLeft' ? -1 : 1); }
        if (event.key === 'Home' || event.key === 'End') { event.preventDefault(); event.currentTarget.scrollTo({ left: event.key === 'Home' ? 0 : event.currentTarget.scrollWidth, behavior: 'instant' }); }
      }}>
        <div className="category-navigation__track" ref={track}>{groups.map(({ category: item, children }) => <div key={item.id} className="category-navigation__parent"
          ref={element => { if (element) roots.current.set(item.id, element); else roots.current.delete(item.id); }}
          data-active={item.id === activeId || undefined}
          onPointerEnter={event => { if (event.pointerType === 'mouse') { if (children.length) openFor(item.id); else setOpen(null); } }}
          onPointerLeave={closeSoon}
          onKeyDown={event => { if (children.length && event.key === 'ArrowDown') { event.preventDefault(); focusPanel.current = true; openFor(item.id); } }}
          onFocusCapture={() => { if (!suppressFocus.current && children.length) openFor(item.id); }}
          onBlurCapture={event => { if (!event.currentTarget.contains(event.relatedTarget) && !panel.current?.contains(event.relatedTarget)) closeSoon(); }}>
          <Link ref={item.id === activeId ? activeLink : undefined} data-category-id={item.id}
            aria-current={item.id === activeId ? selected?.id === item.id ? 'page' : 'location' : undefined}
            href={`/categories/${item.slug}`} onClick={() => setOpen(null)} onFocus={event => revealLink(event.currentTarget)}>{item.name}</Link>
          {children.length > 0 && <button type="button" className="category-navigation__toggle" ref={element => { if (element) toggles.current.set(item.id, element); else toggles.current.delete(item.id); }}
            aria-label={`${open?.id === item.id ? 'Đóng' : 'Mở'} danh mục con của ${item.name}`} aria-expanded={open?.id === item.id} aria-controls={open?.id === item.id ? panelId : undefined}
            onClick={() => { if (open?.id === item.id) setOpen(null); else openFor(item.id); }}><Icon name="chevron" /></button>}
        </div>)}</div>
      </div>
      <button type="button" className="category-navigation__arrow" aria-label="Cuộn danh mục sang phải" aria-controls={scrollId} aria-hidden={!edges.overflow} disabled={!edges.right} onClick={() => move(1)}><Icon name="chevron" /></button>
    </div>
    <CatalogNavigationLink className="category-navigation__edge category-navigation__sale" href="/products?sale=1" onFocus={() => setOpen(null)} aria-current={saleActive ? 'page' : undefined}>Giá ưu đãi <span aria-hidden="true">✦</span></CatalogNavigationLink>
    {open && openGroup && createPortal(<div ref={panel} id={panelId} className="category-dropdown" style={{ left: open.left, top: open.top, width: open.width, maxHeight: open.maxHeight }}
      onPointerEnter={cancelClose} onPointerLeave={closeSoon} onFocusCapture={cancelClose}
      onKeyDown={event => {
        if (event.key !== 'Tab') return;
        const links = Array.from(event.currentTarget.querySelectorAll<HTMLAnchorElement>('a'));
        if ((event.shiftKey && document.activeElement === links[0]) || (!event.shiftKey && document.activeElement === links.at(-1))) {
          event.preventDefault(); suppressFocus.current = true;
          const next = groups[groups.findIndex(group => group.category.id === open.id) + 1];
          const target = event.shiftKey ? toggles.current.get(open.id) : next ? roots.current.get(next.category.id)?.querySelector<HTMLAnchorElement>('a') : document.querySelector<HTMLAnchorElement>('.category-navigation__sale');
          target?.focus({ preventScroll: true }); setOpen(null); queueMicrotask(() => { suppressFocus.current = false; });
        }
      }}
      onBlurCapture={event => { if (!event.currentTarget.contains(event.relatedTarget) && !roots.current.get(open.id)?.contains(event.relatedTarget)) closeSoon(); }}>
      <Link className="category-dropdown__all" href={`/categories/${openGroup.category.slug}`} onClick={() => setOpen(null)}>Xem tất cả {openGroup.category.name.toLocaleLowerCase('vi')}</Link>
      <ul>{openGroup.children.map(child => <li key={child.id}><Link href={`/categories/${child.slug}`} aria-current={selected?.id === child.id ? 'page' : undefined} onClick={() => setOpen(null)}>{child.name}</Link></li>)}</ul>
    </div>, document.body)}
  </nav>;
}
