'use client';
import { useId, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import { Modal } from '@/components/ui/modal';
import { Icon } from '@/components/ui/icon';
import { queryUrl, type CatalogFilters } from '@/lib/catalog-list';

type Props = { path: string; filters: CatalogFilters; brands: { id: string; name: string }[] };
function FilterForm({ path, filters, brands, onDone }: Props & { onDone?: () => void }) {
  const router = useRouter(); const [error, setError] = useState('');
  const errorId = useId();
  const minRef = useRef<HTMLInputElement>(null);
  const maxRef = useRef<HTMLInputElement>(null);
  return <form className="catalog-filter-form" onSubmit={event => {
    event.preventDefault(); const form = new FormData(event.currentTarget);
    const minText = String(form.get('min') ?? '').trim(); const maxText = String(form.get('max') ?? '').trim();
    const min = minText ? Number(minText) : null; const max = maxText ? Number(maxText) : null;
    if ([minText, maxText].some(v => v && !/^\d{1,9}$/.test(v)) || (min !== null && max !== null && min > max)) {
      setError('Nhập giá nguyên không âm; giá tối thiểu không được lớn hơn giá tối đa.');
      (minText && !/^\d{1,9}$/.test(minText) ? minRef : maxText && !/^\d{1,9}$/.test(maxText) ? maxRef : minRef).current?.focus();
      return;
    }
    router.push(queryUrl(path, filters, { brands: form.getAll('brand').map(String), min, max, sale: form.get('sale') === '1', stock: String(form.get('stock') ?? ''), page: 1 })); onDone?.();
  }}>
    <div className="filter-fields">
    <fieldset><legend>Thương hiệu</legend>{brands.map(b => <label className="check-row" key={b.id}><input type="checkbox" name="brand" value={b.id} defaultChecked={filters.brands.includes(b.id)} />{b.name}</label>)}</fieldset>
    <fieldset><legend>Khoảng giá <small>(₫)</small></legend><div className="price-inputs"><label>Từ<input ref={minRef} name="min" type="number" inputMode="numeric" min="0" max="999999999" step="1" placeholder="0" defaultValue={filters.min ?? ''} aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined} onChange={() => setError('')} /></label><label>Đến<input ref={maxRef} name="max" type="number" inputMode="numeric" min="0" max="999999999" step="1" placeholder="Tối đa" defaultValue={filters.max ?? ''} aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined} onChange={() => setError('')} /></label></div>{error && <p id={errorId} className="filter-error" role="alert">{error}</p>}</fieldset>
    <fieldset><legend>Giá ưu đãi</legend><label className="check-row"><input name="sale" type="checkbox" value="1" defaultChecked={filters.sale} />Chỉ sản phẩm giảm giá</label></fieldset>
    <fieldset><legend>Tình trạng hàng</legend>{[['', 'Tất cả'], ['in', 'Còn hàng'], ['out', 'Có phiên bản hết hàng']].map(([value, label]) => <label className="check-row" key={value}><input type="radio" name="stock" value={value} defaultChecked={filters.stock === value} />{label}</label>)}</fieldset>
    </div>
    <div className="filter-actions"><button className="button" type="submit">Áp dụng bộ lọc <Icon name="arrow" /></button><button className="text-link" type="button" onClick={() => { router.push(queryUrl(path, filters, { brands: [], min: null, max: null, sale: false, stock: '', page: 1 })); onDone?.(); }}>Xóa bộ lọc</button></div>
  </form>;
}
export function CatalogFiltersPanel(props: Props) { return <aside className="catalog-sidebar"><p className="eyebrow">CHỌN ĐIỀU BẠN CẦN</p><h2>Bộ lọc</h2><FilterForm key={JSON.stringify(props.filters)} {...props} /></aside>; }
export function CatalogToolbar(props: Props & { total: number }) {
  const router = useRouter(); const [open, setOpen] = useState(false);
  return <><div className="catalog-toolbar"><p role="status" aria-live="polite"><strong>{props.total}</strong> sản phẩm</p><button className="mobile-filter-button" onClick={() => setOpen(true)}><Icon name="menu" />Bộ lọc</button><label>Sắp xếp<select value={props.filters.sort} onChange={e => router.push(queryUrl(props.path, props.filters, { sort: e.target.value, page: 1 }))}><option value="default">Mặc định</option><option value="price-asc">Giá tăng dần</option><option value="price-desc">Giá giảm dần</option></select></label></div>{open && <Modal titleId="filter-title" className="filter-modal" onClose={() => setOpen(false)}><p className="eyebrow">THU HẸP LỰA CHỌN</p><h2 id="filter-title">Bộ lọc sản phẩm</h2><FilterForm {...props} onDone={() => setOpen(false)} /></Modal>}</>;
}
