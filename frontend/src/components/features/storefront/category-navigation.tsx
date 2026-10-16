'use client';

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import Link from 'next/link';
import { usePathname, useSearchParams } from 'next/navigation';
import { Icon } from '@/components/ui/icon';
import { useStorefront } from './storefront-context';

export function CategoryNavigation() {
  const { data, category } = useStorefront();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const categories = useMemo(() => data.categories.filter(item => item.is_active), [data.categories]);
  const activeId = pathname.startsWith('/categories/')
    ? categories.find(item => `/categories/${item.slug}` === pathname)?.id
    : category !== 'all' ? category : undefined;
  const saleActive = pathname === '/products' && searchParams.get('sale') === '1';
  const allActive = pathname === '/products' && !saleActive;
  const viewport = useRef<HTMLDivElement>(null);
  const track = useRef<HTMLDivElement>(null);
  const activeLink = useRef<HTMLAnchorElement>(null);
  const scrollId = useId();
  const [edges, setEdges] = useState({ overflow: false, left: false, right: false });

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
    <Link className="category-navigation__edge category-navigation__all" href="/products" aria-current={allActive ? 'page' : undefined}>Tất cả sản phẩm</Link>
    <div className="category-navigation__middle">
      <button type="button" className="category-navigation__arrow category-navigation__previous" aria-label="Cuộn danh mục sang trái" aria-controls={scrollId} aria-hidden={!edges.overflow} disabled={!edges.left} onClick={() => move(-1)}><Icon name="chevron" /></button>
      <div className="category-navigation__viewport" ref={viewport} id={scrollId} role="group" aria-label="Danh mục sản phẩm có thể cuộn ngang" tabIndex={categories.length ? 0 : -1} onKeyDown={event => {
        if (event.target !== event.currentTarget) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); move(event.key === 'ArrowLeft' ? -1 : 1); }
        if (event.key === 'Home' || event.key === 'End') { event.preventDefault(); event.currentTarget.scrollTo({ left: event.key === 'Home' ? 0 : event.currentTarget.scrollWidth, behavior: 'instant' }); }
      }}>
        <div className="category-navigation__track" ref={track}>{categories.map(item => <Link key={item.id} ref={item.id === activeId ? activeLink : undefined} data-category-id={item.id} aria-current={item.id === activeId ? 'page' : undefined} href={`/categories/${item.slug}`} onFocus={event => revealLink(event.currentTarget)}>{item.name}</Link>)}</div>
      </div>
      <button type="button" className="category-navigation__arrow" aria-label="Cuộn danh mục sang phải" aria-controls={scrollId} aria-hidden={!edges.overflow} disabled={!edges.right} onClick={() => move(1)}><Icon name="chevron" /></button>
    </div>
    <Link className="category-navigation__edge category-navigation__sale" href="/products?sale=1" aria-current={saleActive ? 'page' : undefined}>Giá ưu đãi <span aria-hidden="true">✦</span></Link>
  </nav>;
}
