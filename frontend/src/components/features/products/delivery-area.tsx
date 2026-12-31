'use client';

import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { vietnamProvinces } from '@/data/vietnam-provinces';
import { api } from '@/lib/api';
import type { HomepageData } from '@/types/catalog';

type CheckoutAreas = { enabled: false } | { enabled: true; provinces: [string, string][] };
type ProvinceList = { status: 'idle' | 'loading' | 'error' } | { status: 'ready'; names: readonly string[] };

export function DeliveryArea({ source }: { source: HomepageData['source'] }) {
  const id = useId();
  const area = useRef<HTMLDivElement>(null);
  const loading = useRef(false);
  const storageKey = `mya.delivery-area.${source}.v1`;
  const [province, setProvince] = useState('');
  const [areas, setAreas] = useState<ProvinceList>(() => source === 'preview'
    ? { status: 'ready', names: vietnamProvinces }
    : { status: 'idle' });

  useEffect(() => {
    try {
      setProvince(window.localStorage.getItem(storageKey) ?? '');
    } catch {
      // Storage restrictions should not affect selection or purchase.
    }
  }, [storageKey]);

  const loadAreas = useCallback(async () => {
    if (loading.current) return;
    loading.current = true;
    setAreas({ status: 'loading' });
    try {
      const { data } = await api<{ data: CheckoutAreas }>('checkout/areas');
      setAreas({ status: 'ready', names: data.enabled ? data.provinces.map(row => row[1]) : vietnamProvinces });
    } catch {
      setAreas({ status: 'error' });
    } finally {
      loading.current = false;
    }
  }, []);

  useEffect(() => {
    if (source !== 'live' || !area.current) return;
    if (typeof IntersectionObserver === 'undefined') {
      void loadAreas();
      return;
    }

    let observing = true;
    const observer = new IntersectionObserver(entries => {
      if (!observing || !entries.some(entry => entry.isIntersecting)) return;
      stopObserving();
      void loadAreas();
    });
    function stopObserving() {
      observing = false;
      observer.disconnect();
    }
    observer.observe(area.current);
    return () => { if (observing) stopObserving(); };
  }, [source, loadAreas]);

  function saveProvince(value: string) {
    setProvince(value);
    try {
      if (value) window.localStorage.setItem(storageKey, value);
      else window.localStorage.removeItem(storageKey);
    } catch {
      // The current selection remains usable in memory.
    }
  }

  const names = areas.status === 'ready' ? areas.names : [];
  const available = names.includes(province);
  let message = '';
  if (areas.status === 'idle' || areas.status === 'loading') message = 'Đang tải danh sách khu vực…';
  else if (areas.status === 'error') message = 'Chưa tải được danh sách khu vực';
  else if (areas.status === 'ready' && province) message = available
    ? `Giao được tới ${province}. Hình thức và phí giao chọn ở bước đặt hàng.`
    : 'Chưa giao tới khu vực này. Vui lòng chọn lại tỉnh hoặc thành phố.';
  else if (areas.status === 'ready' && names.length === 0) message = 'Danh sách khu vực hiện đang trống.';

  return <div ref={area} tabIndex={-1} className="detail-delivery-area">
    <label htmlFor={id}>Khu vực giao hàng</label>
    <select
      id={id}
      value={province}
      disabled={areas.status !== 'ready'}
      aria-describedby={`${id}-result`}
      onChange={event => saveProvince(event.target.value)}
    >
      <option value="">Chọn tỉnh hoặc thành phố</option>
      {province && !available && <option value={province} disabled>{province} (đã lưu)</option>}
      {names.map(name => <option key={name} value={name}>{name}</option>)}
    </select>
    <p id={`${id}-result`} aria-live="polite">{message}</p>
    {areas.status === 'error' && <button type="button" className="detail-review-link detail-review-write" onClick={() => {
      area.current?.focus();
      void loadAreas();
    }}>Thử lại</button>}
  </div>;
}
