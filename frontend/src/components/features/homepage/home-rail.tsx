'use client';

import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { Icon } from '@/components/ui/icon';

export function HomeRail({ trackClassName, label, controlsLabel, itemCount, children }: {
  trackClassName: string;
  label: string;
  controlsLabel: string;
  itemCount: number;
  children: ReactNode;
}) {
  const trackId = useId();
  const track = useRef<HTMLDivElement>(null);
  const [edges, setEdges] = useState({ canGoBack: false, canGoForward: false });

  useEffect(() => {
    const element = track.current;
    if (!element) return;

    const update = () => {
      const canGoBack = element.scrollLeft > 1;
      const canGoForward = element.scrollWidth - element.clientWidth - element.scrollLeft > 1;
      setEdges(current => current.canGoBack === canGoBack && current.canGoForward === canGoForward
        ? current
        : { canGoBack, canGoForward });
    };

    update();
    element.addEventListener('scroll', update, { passive: true });
    const resize = new ResizeObserver(update);
    resize.observe(element);
    return () => {
      resize.disconnect();
      element.removeEventListener('scroll', update);
    };
  }, [itemCount]);

  function scroll(direction: -1 | 1) {
    const element = track.current;
    if (!element || !(direction < 0 ? edges.canGoBack : edges.canGoForward)) return;

    element.scrollBy({
      left: element.clientWidth * direction,
      behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
    });
  }

  return <div className="home-rail">
    {(edges.canGoBack || edges.canGoForward) && <>
      <button type="button" className="home-rail-control home-rail-control--previous" aria-controls={trackId}
        aria-label={`${controlsLabel} trước`} aria-disabled={!edges.canGoBack} onClick={() => scroll(-1)}>
        <Icon name="chevron" />
      </button>
      <button type="button" className="home-rail-control home-rail-control--next" aria-controls={trackId}
        aria-label={`${controlsLabel} tiếp theo`} aria-disabled={!edges.canGoForward} onClick={() => scroll(1)}>
        <Icon name="chevron" />
      </button>
    </>}
    <div id={trackId} className={`home-rail-track ${trackClassName}`} ref={track} role="region"
      aria-label={label} tabIndex={itemCount > 1 ? 0 : undefined}>
      {children}
    </div>
  </div>;
}
