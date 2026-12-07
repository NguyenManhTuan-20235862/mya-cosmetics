'use client';

import { useEffect, useRef, useState } from 'react';
import { ProductImage } from '@/components/features/products/product-image';
import { formatPrice } from '@/lib/catalog';
import { cartQuantityLimit, type CartEntry } from '@/lib/cart';
import { groupCaseItems, slotProducts, type CaseItem, type CaseSlot } from '@/data/case-preview';
import type { Product, ProductVariant } from '@/types/catalog';

function searchable(value: string) {
  return value.toLocaleLowerCase('vi').normalize('NFD').replace(/\p{Diacritic}/gu, '').replace(/đ/g, 'd');
}

export function available(variant: ProductVariant) {
  return variant.is_active && cartQuantityLimit(variant) > 0;
}

function CaseQuantity({ variant, quantity, onChange }: {
  variant: ProductVariant;
  quantity: number;
  onChange: (quantity: number) => void;
}) {
  return <div className="case-quantity" role="group" aria-label={`Số lượng ${variant.name}`}>
    <button type="button" disabled={quantity <= 1} aria-label={`Giảm số lượng ${variant.name}`} onClick={() => onChange(quantity - 1)}>−</button>
    <output aria-label="Số lượng">{quantity}</output>
    <button type="button" disabled={quantity >= cartQuantityLimit(variant)} aria-label={`Tăng số lượng ${variant.name}`} onClick={() => onChange(quantity + 1)}>+</button>
  </div>;
}

function useStepFocus<T extends HTMLElement>() {
  const target = useRef<T>(null);
  useEffect(() => {
    const frame = requestAnimationFrame(() => target.current?.focus({ preventScroll: true }));
    return () => cancelAnimationFrame(frame);
  }, []);
  return target;
}

function CaseProductCard({ product, selected, onChoose }: {
  product: Product;
  selected: string[];
  onChoose: (variantId: string) => void;
}) {
  const [variantId, setVariantId] = useState(() => (
    product.variants.find(variant => selected.includes(variant.id))?.id
      ?? product.variants.find(variant => available(variant) && !selected.includes(variant.id))?.id
      ?? product.variants[0].id
  ));
  const variant = product.variants.find(option => option.id === variantId) ?? product.variants[0];
  const alreadySelected = selected.includes(variant.id);
  const disabled = !available(variant) || alreadySelected;
  return <article className="case-product">
    <ProductImage image={variant.image} className="case-product__image" />
    <h3>{product.name}</h3>
    <p className="case-product__price">{formatPrice(variant.price)}</p>
    <select aria-label="Phiên bản" value={variant.id} onChange={event => setVariantId(event.target.value)}>
      {product.variants.map(option => <option key={option.id} value={option.id}>{option.name}</option>)}
    </select>
    <button className="case-primary" type="button" disabled={disabled} onClick={() => onChoose(variant.id)}>
      {!available(variant) ? 'Hết hàng' : alreadySelected ? 'Đã chọn' : 'Chọn'}
    </button>
  </article>;
}

function MultiCaseProductCard({ product, selected, pending, onToggle, onQuantity }: {
  product: Product;
  selected: string[];
  pending: CartEntry[];
  onToggle: (id: string, checked: boolean) => void;
  onQuantity: (id: string, quantity: number) => void;
}) {
  return <article className="case-product">
    <ProductImage image={product.variants[0].image} className="case-product__image" />
    <h3>{product.name}</h3>
    <div className="case-variant-choices" role="group" aria-label={`Phiên bản ${product.name}`}>
      {product.variants.map(variant => {
        const inSlot = selected.includes(variant.id);
        const inStock = available(variant);
        const choice = pending.find(item => item.variantId === variant.id);
        return <div key={variant.id}>
          <label className="case-variant-choice">
            <input type="checkbox" checked={inSlot || !!choice} disabled={inSlot || !inStock}
              onChange={event => onToggle(variant.id, event.target.checked)} />
            <span>{variant.name}<small>{!inStock ? 'Hết hàng' : inSlot ? 'Đã có trong ngăn' : formatPrice(variant.price)}</small></span>
          </label>
          {choice && <CaseQuantity variant={variant} quantity={choice.quantity} onChange={quantity => onQuantity(variant.id, quantity)} />}
        </div>;
      })}
    </div>
  </article>;
}

export function CasePicker({ slot, selected, multiple, onChoose, onRemove, onBack }: {
  slot: CaseSlot;
  selected: CartEntry[];
  multiple: boolean;
  onChoose: (choices: CartEntry[]) => void;
  onRemove: (variantId: string) => void;
  onBack?: () => void;
}) {
  const [search, setSearch] = useState('');
  const [brand, setBrand] = useState('');
  const [sort, setSort] = useState('suggested');
  const [pending, setPending] = useState<CartEntry[]>([]);
  const pendingCount = pending.reduce((sum, item) => sum + item.quantity, 0);
  const selectedIds = selected.map(item => item.variantId);
  const focusTarget = useStepFocus<HTMLElement>();
  const products = slotProducts[slot.group];
  const brands = [...new Set(products.map(product => product.brand.name))];
  const term = searchable(search.trim());
  const results = products.filter(product => (!brand || brand === product.brand.name) && searchable(product.name).includes(term));
  if (sort !== 'suggested') {
    const lowestPrice = (product: Product) => Math.min(...product.variants.map(variant => variant.price));
    results.sort((a, b) => (lowestPrice(a) - lowestPrice(b)) * (sort === 'lowest' ? 1 : -1));
  }
  return <>
    <header className="case-sheet__header">
      {onBack && <button className="case-link" type="button" onClick={onBack}>← Về chi tiết ngăn</button>}
      <h2 id="case-dialog-title" tabIndex={-1} ref={element => { if (!onBack) focusTarget.current = element; }}>Chọn {slot.name.toLocaleLowerCase('vi')}</h2>
      <p>{results.length} sản phẩm · {multiple ? 'Tích các phiên bản muốn thêm' : 'Chọn 1 món cho ngăn này'}</p>
    </header>
    <div className="case-picker__filters">
      <input aria-label="Tìm theo tên sản phẩm" type="search" placeholder="Tìm theo tên sản phẩm" value={search}
        ref={element => { if (onBack) focusTarget.current = element; }} onChange={event => setSearch(event.target.value)} />
      <select aria-label="Thương hiệu" value={brand} onChange={event => setBrand(event.target.value)}>
        <option value="">Thương hiệu</option>
        {brands.map(name => <option key={name} value={name}>{name}</option>)}
      </select>
      <select aria-label="Sắp xếp" value={sort} onChange={event => setSort(event.target.value)}>
        <option value="suggested">Đề xuất</option>
        <option value="lowest">Giá thấp đến cao</option>
        <option value="highest">Giá cao đến thấp</option>
      </select>
    </div>
    <div className="case-sheet__body">
      {results.length ? <div className="case-product-grid">
        {results.map(product => multiple
          ? <MultiCaseProductCard key={product.id} product={product} selected={selectedIds} pending={pending}
            onToggle={(id, checked) => setPending(previous => checked ? [...previous, { variantId: id, quantity: 1 }] : previous.filter(choice => choice.variantId !== id))}
            onQuantity={(id, quantity) => setPending(previous => previous.map(choice => choice.variantId === id ? { ...choice, quantity } : choice))} />
          : <CaseProductCard key={product.id} product={product} selected={selectedIds} onChoose={id => onChoose([{ variantId: id, quantity: 1 }])} />)}
      </div> : <p className="case-empty">Không tìm thấy sản phẩm. Thử tên hoặc thương hiệu khác.</p>}
    </div>
    <footer className="case-sheet__footer">
      {multiple ? <button className="case-primary" type="button" disabled={!pending.length} onClick={() => onChoose(pending)}>
        {pendingCount ? `Thêm ${pendingCount} sản phẩm vào ngăn` : 'Thêm sản phẩm đã chọn vào ngăn'}
      </button> : <>
        {selected[0] && <button className="case-link" type="button" onClick={() => onRemove(selected[0].variantId)}>Bỏ sản phẩm đang chọn</button>}
        <p>Chọn màu hoặc phiên bản trước khi thêm vào cốp.</p>
      </>}
    </footer>
  </>;
}

export function CaseSlotDetail({ slot, items, onAdd, onReplace, onRemove, onQuantity, onClose }: {
  slot: CaseSlot;
  items: CaseItem[];
  onAdd: () => void;
  onReplace: (previous: string, next: string) => void;
  onRemove: (variantId: string) => void;
  onQuantity: (variantId: string, quantity: number) => void;
  onClose: () => void;
}) {
  const [editing, setEditing] = useState<string | null>(null);
  const [variantId, setVariantId] = useState('');
  const heading = useStepFocus<HTMLHeadingElement>();
  const select = useRef<HTMLSelectElement>(null);
  const editButtons = useRef(new Map<string, HTMLButtonElement>());
  const subtotal = items.reduce((sum, { variant, quantity }) => sum + variant.price * quantity, 0);
  const units = items.reduce((sum, { quantity }) => sum + quantity, 0);

  useEffect(() => { if (editing) select.current?.focus(); }, [editing]);

  function finishEdit(id: string) {
    setEditing(null);
    requestAnimationFrame(() => (editButtons.current.get(id) ?? heading.current)?.focus({ preventScroll: true }));
  }
  return <>
    <header className="case-sheet__header">
      <h2 id="case-dialog-title" ref={heading} tabIndex={-1}>{slot.name} · {units} sản phẩm</h2>
    </header>
    <div className="case-sheet__body">
      {items.length ? <ul className="case-slot-items">
        {groupCaseItems(items).map(({ product, variants }) => <li key={product.id}>
          <ProductImage image={variants[0].variant.image} className="case-slot-items__image" />
          <div>
            <h3>{product.name}</h3>
            {variants.map(({ variant, quantity }) => {
              const replacements = product.variants.filter(option => option.id !== variant.id && available(option)
                && cartQuantityLimit(option) >= quantity && !items.some(item => item.variant.id === option.id));
              const canSave = replacements.some(option => option.id === variantId);
              return <div className="case-slot-items__variant" key={variant.id}>
                <p>{variant.name}</p>
                <b>{formatPrice(variant.price * quantity)}</b>
                <CaseQuantity variant={variant} quantity={quantity} onChange={next => onQuantity(variant.id, next)} />
                <div className="case-slot-items__actions">
                  {editing === variant.id ? <>
                    <select ref={select} aria-label="Phiên bản" aria-describedby="case-shade-status" value={variantId} onChange={event => setVariantId(event.target.value)}>
                      {product.variants.map(option => <option key={option.id} value={option.id}
                        disabled={option.id !== variant.id && !replacements.some(replacement => replacement.id === option.id)}>
                        {option.name}
                      </option>)}
                    </select>
                    <button className="case-link" type="button" disabled={!canSave} onClick={() => {
                      onReplace(variant.id, variantId);
                      finishEdit(variantId);
                    }}>Lưu</button>
                    <button className="case-link" type="button" onClick={() => finishEdit(variant.id)}>Hủy</button>
                  </> : <>
                    {replacements.length > 0 &&
                      <button className="case-link" type="button" ref={element => {
                        if (element) editButtons.current.set(variant.id, element);
                        else editButtons.current.delete(variant.id);
                      }} aria-label={`Đổi màu ${variant.name}`} onClick={() => { setVariantId(variant.id); setEditing(variant.id); }}>Đổi màu</button>}
                    <button className="case-link" type="button" aria-label={`Bỏ ${variant.name}`} onClick={() => {
                      onRemove(variant.id);
                      heading.current?.focus({ preventScroll: true });
                    }}>Bỏ</button>
                  </>}
                </div>
                {editing === variant.id && <p id="case-shade-status" role="status">
                  {variantId !== variant.id && !canSave && 'Màu đã chọn không đủ hàng. Hãy giảm số lượng hoặc chọn màu khác.'}
                </p>}
              </div>;
            })}
          </div>
        </li>)}
      </ul> : <p className="case-empty">Ngăn này chưa có sản phẩm.</p>}
    </div>
    <footer className="case-sheet__footer">
      <button className="case-secondary" type="button" onClick={onAdd}><span aria-hidden="true">+ </span>Thêm sản phẩm</button>
      <p className="case-sheet__total"><span>Tổng ngăn này</span><strong>{formatPrice(subtotal)}</strong></p>
      <button className="case-primary" type="button" onClick={onClose}>Xong</button>
    </footer>
  </>;
}
