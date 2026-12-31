'use client';
import { useEffect, useId, useRef, useState } from 'react';
import { Modal } from '@/components/ui/modal';
import { Icon } from '@/components/ui/icon';
import {
  catalogResultsUrl, hasInvertedPriceRange, CATALOG_RESULTS_ID,
  CLEAR_CATALOG_FILTERS, MAX_SKIN_TYPES, PRICE_RANGE_ERROR, type CatalogFilters,
} from '@/lib/catalog-list';

type Props = { path: string; filters: CatalogFilters; brands: { id: string; name: string }[]; skinTypes: string[] };

function navigateCatalogResults(path: string, filters: CatalogFilters, changes: Partial<CatalogFilters>) {
  window.location.assign(catalogResultsUrl(path, filters, changes));
}

function FilterForm({ path, filters, brands, skinTypes, onDone, mobile = false }: Props & { onDone?: () => void; mobile?: boolean }) {
  const [error, setError] = useState(() => hasInvertedPriceRange(filters) ? PRICE_RANGE_ERROR : '');
  const errorId = useId();
  const skinErrorId = useId();
  const [skinError, setSkinError] = useState(false);
  const skinRef = useRef<HTMLFieldSetElement>(null);
  const minRef = useRef<HTMLInputElement>(null);
  const maxRef = useRef<HTMLInputElement>(null);
  const brandFields = brands.length > 0 && <fieldset><legend>Thương hiệu</legend>{brands.map(b => <label className="check-row" key={b.id}><input type="checkbox" name="brand" value={b.id} defaultChecked={filters.brands.includes(b.id)} />{b.name}</label>)}</fieldset>;
  return <form className="catalog-filter-form" onSubmit={event => {
    event.preventDefault(); const form = new FormData(event.currentTarget);
    const skins = form.getAll('skin').map(String);
    if (skins.length > MAX_SKIN_TYPES) {
      setSkinError(true);
      skinRef.current?.querySelector<HTMLInputElement>('input:checked')?.focus();
      return;
    }
    const minText = String(form.get('min') ?? '').trim(); const maxText = String(form.get('max') ?? '').trim();
    const min = minText ? Number(minText) : null; const max = maxText ? Number(maxText) : null;
    const invalidMin = minText && !/^\d{1,9}$/.test(minText);
    const invalidMax = maxText && !/^\d{1,9}$/.test(maxText);
    if (invalidMin || invalidMax || hasInvertedPriceRange({ min, max })) {
      setError(invalidMin || invalidMax ? 'Nhập giá nguyên không âm, tối đa 9 chữ số.' : PRICE_RANGE_ERROR);
      (invalidMax && !invalidMin ? maxRef : minRef).current?.focus();
      return;
    }
    onDone?.();
    navigateCatalogResults(path, filters, {
      brands: form.getAll('brand').map(String),
      skins,
      min,
      max,
      sale: form.get('sale') === '1',
      stock: String(form.get('stock') ?? ''),
      page: 1,
    });
  }}>
    <div className="filter-fields">
    {!mobile && brandFields}
    {skinTypes.length > 0 && <fieldset ref={skinRef} aria-describedby={skinError ? skinErrorId : undefined} onChange={() => setSkinError(false)}>
      <legend>Loại da</legend>
      {skinTypes.map(skin => <label className="check-row" key={skin}><input type="checkbox" name="skin" value={skin}
        defaultChecked={filters.skins.some(selected => selected.toLowerCase() === skin.toLowerCase())} />{skin}</label>)}
      {skinError && <p id={skinErrorId} className="filter-error" role="alert">Chọn tối đa {MAX_SKIN_TYPES} loại da.</p>}
    </fieldset>}
    <fieldset><legend>Khoảng giá <small>(₫)</small></legend><div className="price-inputs"><label>Từ<input ref={minRef} name="min" type="number" inputMode="numeric" min="0" max="999999999" step="1" placeholder="0" defaultValue={filters.min ?? ''} aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined} onChange={() => setError('')} /></label><label>Đến<input ref={maxRef} name="max" type="number" inputMode="numeric" min="0" max="999999999" step="1" placeholder="Tối đa" defaultValue={filters.max ?? ''} aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined} onChange={() => setError('')} /></label></div>{error && <p id={errorId} className="filter-error" role="alert">{error}</p>}</fieldset>
    <fieldset><legend>Giá ưu đãi</legend><label className="check-row"><input name="sale" type="checkbox" value="1" defaultChecked={filters.sale} />Chỉ sản phẩm giảm giá</label></fieldset>
    <fieldset><legend>Tình trạng hàng</legend>{[['', 'Tất cả'], ['in', 'Còn hàng'], ['out', 'Có phiên bản hết hàng']].map(([value, label]) => <label className="check-row" key={value}><input type="radio" name="stock" value={value} defaultChecked={filters.stock === value} />{label}</label>)}</fieldset>
    {mobile && brandFields}
    </div>
    <div className="filter-actions">
      <button className="button" type="submit">Áp dụng bộ lọc <Icon name="arrow" /></button>
      <button className="text-link" type="button" onClick={() => {
        onDone?.();
        navigateCatalogResults(path, filters, CLEAR_CATALOG_FILTERS);
      }}>Xóa bộ lọc</button>
    </div>
  </form>;
}
export function CatalogFiltersPanel(props: Props) { return <aside className="catalog-sidebar"><p className="eyebrow">CHỌN ĐIỀU BẠN CẦN</p><h2>Bộ lọc</h2><FilterForm key={JSON.stringify(props.filters)} {...props} /></aside>; }
export function CatalogToolbar(props: Props & { total: number | null; live: boolean; invalidSkin: boolean }) {
  const [open, setOpen] = useState(false);
  const invalidPrice = hasInvertedPriceRange(props.filters);
  const toolbarRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (invalidPrice && window.matchMedia('(max-width: 768px)').matches) setOpen(true);
  }, [invalidPrice]);

  useEffect(() => {
    if (window.location.hash !== `#${CATALOG_RESULTS_ID}`) return;
    let frame: number;
    const scheduleFocus = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        const results = toolbarRef.current?.closest<HTMLElement>(`#${CATALOG_RESULTS_ID}`);
        const active = document.activeElement;
        if (!results?.getClientRects().length || (active !== document.body && active !== results)) return;
        results.focus({ preventScroll: true });
        results.scrollIntoView({ block: 'start', behavior: 'instant' });
      });
    };

    // Streaming can move the results after the initial fragment jump.
    scheduleFocus();
    window.addEventListener('pageshow', scheduleFocus);
    return () => {
      cancelAnimationFrame(frame);
      window.removeEventListener('pageshow', scheduleFocus);
    };
  }, []);

  return <>
    <div className="catalog-toolbar" ref={toolbarRef}>
      <p role="status" aria-live="polite">{invalidPrice ? 'Khoảng giá chưa hợp lệ' : props.invalidSkin ? 'Loại da chưa hợp lệ' : <><strong>{props.total}</strong> sản phẩm</>}</p>
      <button type="button" className="mobile-filter-button" aria-haspopup="dialog" aria-expanded={open} onClick={() => setOpen(true)}><Icon name="menu" />Bộ lọc</button>
      <label>Sắp xếp
        <select value={props.filters.sort} disabled={invalidPrice}
          onChange={event => navigateCatalogResults(props.path, props.filters, { sort: event.target.value, page: 1 })}>
          <option value="default">Mặc định</option>
          <option value="newest" disabled={!props.live}>Mới nhất</option>
          <option value="featured">Nổi bật</option>
          <option value="price-asc">Giá tăng dần</option>
          <option value="price-desc">Giá giảm dần</option>
        </select>
      </label>
    </div>
    {open && <Modal titleId="filter-title" className="filter-modal" onClose={() => setOpen(false)}>
      <p className="eyebrow">THU HẸP LỰA CHỌN</p>
      <h2 id="filter-title">Bộ lọc sản phẩm</h2>
      <FilterForm {...props} mobile onDone={() => setOpen(false)} />
    </Modal>}
  </>;
}
