'use client';

import Image from 'next/image';
import Link from 'next/link';
import { useEffect, useRef, useState } from 'react';
import { Header } from '@/components/features/storefront/header';
import { ProductImage } from '@/components/features/products/product-image';
import { Modal } from '@/components/ui/modal';
import { caseItems, caseTemplates, groupCaseItems, itemsInSlot, slotProducts, type CaseSlot, type CaseTemplate } from '@/data/case-preview';
import { chooseCaseVariant, removeCaseVariant, setCaseVariantQuantity, summarizeCase, type CaseDraft } from '@/lib/case-draft';
import { cartQuantityLimit, type CartEntry } from '@/lib/cart';
import { formatPrice } from '@/lib/catalog';
import { available, CasePicker, CaseSlotDetail } from './case-picker';
import { CaseSelector } from './case-selector';

const storageKey = 'mya.case-preview.v1';
const emptyDraft: CaseDraft = {};
type PackedCase = { id: string; templateId: string; draft: CaseDraft };
type DemoSession = { templateId: string; drafts: Record<string, CaseDraft>; cart: PackedCase[] };
const emptySession: DemoSession = { templateId: caseTemplates[0].id, drafts: {}, cart: [] };

function restoreSession(): DemoSession {
  try {
    const raw = sessionStorage.getItem(storageKey);
    if (!raw) return emptySession;
    const saved = JSON.parse(raw) as DemoSession;
    if (!saved || !saved.drafts || !Array.isArray(saved.cart)) return emptySession;
    return {
      templateId: caseTemplates.some(template => template.id === saved.templateId) ? saved.templateId : emptySession.templateId,
      drafts: Object.fromEntries(caseTemplates.map(template => [template.id, restoreDraft(saved.drafts[template.id], template)])),
      cart: saved.cart.flatMap(entry => {
        if (!entry || typeof entry.id !== 'string') return [];
        const template = caseTemplates.find(item => item.id === entry.templateId);
        if (!template) return [];
        const draft = restoreDraft(entry.draft, template);
        return caseSummary(template, draft).canAdd ? [{ id: entry.id, templateId: template.id, draft }] : [];
      }),
    };
  } catch {
    return emptySession;
  }
}

function restoreDraft(stored: Record<string, unknown> | undefined, template: CaseTemplate): CaseDraft {
  return Object.fromEntries(template.slots.map(slot => {
    const ids = stored?.[slot.id];
    const limits = new Map(slotProducts[slot.group].flatMap(product => product.variants.filter(available).map(variant => [variant.id, cartQuantityLimit(variant)] as const)));
    const choices = new Map<string, CartEntry>();
    const entries: unknown[] = Array.isArray(ids) ? ids : [];
    for (const entry of entries) {
      const saved = typeof entry === 'string' ? { variantId: entry, quantity: 1 } : entry;
      if (!saved || typeof saved !== 'object' || !('variantId' in saved) || !('quantity' in saved)) continue;
      const { variantId, quantity } = saved;
      if (typeof variantId !== 'string' || typeof quantity !== 'number') continue;
      const limit = limits.get(variantId);
      if (!limit || !Number.isSafeInteger(quantity) || quantity < 1 || choices.has(variantId)) continue;
      choices.set(variantId, { variantId, quantity: template.multiple ? Math.min(quantity, limit) : 1 });
      if (!template.multiple) break;
    }
    return [slot.id, [...choices.values()]];
  }));
}

function caseSummary(template: CaseTemplate, draft: CaseDraft) {
  return summarizeCase(template.slots.map(slot => slot.id), draft, id => caseItems.get(id)?.variant.price, template.coverPrice, template.multiple);
}

function CaseItems({ template, draft }: { template: CaseTemplate; draft: CaseDraft }) {
  return <ul className="case-summary-items">
    {template.slots.flatMap(slot => groupCaseItems(itemsInSlot(draft, slot)).map(({ product, variants }) => <li key={`${slot.id}-${product.id}`}>
      <strong>{product.name}</strong>
      <small>{slot.name}</small>
      {variants.map(({ variant, quantity }) => <div className="case-summary-items__variant" key={variant.id}>
        <span>{variant.name} · SL {quantity}</span><span>{formatPrice(variant.price * quantity)}</span>
      </div>)}
    </li>))}
  </ul>;
}

function DemoCart({ cart, onRemove }: { cart: PackedCase[]; onRemove: (id: string) => void }) {
  const groups = cart.flatMap(entry => {
    const template = caseTemplates.find(item => item.id === entry.templateId);
    return template ? [{ ...entry, template, summary: caseSummary(template, entry.draft) }] : [];
  });
  return <>
    <header className="case-sheet__header"><h2 id="case-dialog-title">Giỏ demo</h2><p>{groups.length} cốp đã xếp</p></header>
    <div className="case-sheet__body case-cart">
      {groups.length ? groups.map(({ id, template, summary, draft }) => <article className="case-cart__group" key={id}>
        <div className="case-cart__heading">
          <h3>{template.name}</h3>
          <button className="case-link" type="button" aria-label={`Bỏ ${template.name.toLocaleLowerCase('vi')}`} onClick={() => onRemove(id)}>Bỏ cốp</button>
        </div>
        <p className="case-sheet__total"><span>Vỏ cốp</span><span>{formatPrice(template.coverPrice)}</span></p>
        <CaseItems template={template} draft={draft} />
        <p className="case-sheet__total"><strong>Tổng cốp</strong><strong>{formatPrice(summary.total)}</strong></p>
      </article>) : <p className="case-empty">Giỏ demo đang trống. Chọn một mẫu cốp để bắt đầu.</p>}
    </div>
    <footer className="case-sheet__footer">
      <p className="case-sheet__total"><span>Tổng giỏ demo</span><strong>{formatPrice(groups.reduce((total, group) => total + group.summary.total, 0))}</strong></p>
    </footer>
  </>;
}

type Panel = { kind: 'cart' } | { kind: 'picker' | 'detail'; slot: CaseSlot; fromDetail?: boolean };

export function CaseBuilder() {
  const [stored, setStored] = useState<DemoSession | null>(null);
  const [panel, setPanel] = useState<Panel | null>(null);
  const [notice, setNotice] = useState('');
  const [isPacking, setIsPacking] = useState(false);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const moved = useRef(false);
  const session = stored ?? emptySession;
  const template = caseTemplates.find(item => item.id === session.templateId) ?? caseTemplates[0];
  const draft = session.drafts[template.id] ?? emptyDraft;
  const summary = caseSummary(template, draft);

  useEffect(() => { setStored(restoreSession()); }, []);
  useEffect(() => {
    if (!stored) return;
    try { sessionStorage.setItem(storageKey, JSON.stringify(stored)); } catch { /* Continue in memory. */ }
  }, [stored]);

  useEffect(() => {
    if (!moved.current) return;
    window.scrollTo({ top: 0, behavior: 'instant' });
    heading.current?.focus({ preventScroll: true });
  }, [isPacking]);

  function changeStep(next: boolean) {
    if (next && !selectedId) return;
    if (next && selectedId) setStored(previous => ({ ...(previous ?? emptySession), templateId: selectedId }));
    setNotice('');
    moved.current = true;
    setIsPacking(next);
  }

  function updateDraft(update: (previous: CaseDraft) => CaseDraft) {
    setNotice('');
    setStored(previous => {
      const current = previous ?? emptySession;
      return { ...current, drafts: { ...current.drafts, [template.id]: update(current.drafts[template.id] ?? emptyDraft) } };
    });
  }

  function choose(slot: CaseSlot, selections: CartEntry[], replacing?: string) {
    const limits = new Map(slotProducts[slot.group].flatMap(product => product.variants.filter(available).map(variant => [variant.id, cartQuantityLimit(variant)] as const)));
    const choices = selections.filter(item => limits.has(item.variantId));
    if (choices.length) updateDraft(previous => choices.reduce(
      (next, item) => {
        const limit = limits.get(item.variantId) ?? 0;
        if (!template.multiple) return chooseCaseVariant(next, slot.id, item.variantId, false);
        if (replacing) {
          const old = next[slot.id]?.find(entry => entry.variantId === replacing);
          return old && old.quantity <= limit ? chooseCaseVariant(next, slot.id, item.variantId, true, replacing) : next;
        }
        return setCaseVariantQuantity(next, slot.id, item.variantId, item.quantity, limit);
      }, previous,
    ));
  }

  function openCart() { setPanel({ kind: 'cart' }); }

  function addToCart() {
    if (!summary.canAdd) return;
    const entry = { id: crypto.randomUUID(), templateId: template.id, draft };
    setStored(previous => {
      const current = previous ?? emptySession;
      return { ...current, cart: [...current.cart, entry] };
    });
    setNotice(`Đã thêm cốp ${template.slots.length} ngăn vào giỏ demo.`);
  }

  return <>
    <a className="skip-link" href="#main-content">Bỏ qua điều hướng</a>
    <Header compactMobile onOpenDemoCart={openCart} demoCartCount={session.cart.length} />
    {!isPacking ? <CaseSelector selectedId={selectedId} onSelect={setSelectedId} onContinue={() => changeStep(true)} headingRef={heading} onOpenCart={openCart} cartCount={session.cart.length} /> :
    <main className={`case-page${panel && panel.kind !== 'cart' ? ' case-page--choosing' : ''}`} id="main-content">
      <div className="container case-page__inner">
        <nav className="case-breadcrumb" aria-label="Đường dẫn"><Link href="/">Trang chủ</Link><span aria-hidden="true">/</span><span>Xếp cốp</span></nav>
        <header className="case-intro">
          <p className="eyebrow">Bước 2/2 · Xếp mỹ phẩm</p>
          <h1 ref={heading} tabIndex={-1}>Xếp cốp của bạn</h1>
          <p>Bấm từng ngăn để chọn những món trang điểm bạn yêu thích.</p>
        </header>
        <div className="case-template-banner">
          <strong>Cốp {template.fit.size} · {template.slots.length} ngăn · {template.fit.dimensions.join(' × ')} cm</strong>
          <button className="case-link" type="button" onClick={() => changeStep(false)}>Đổi mẫu cốp</button>
        </div>
        <div className={`case-workspace${summary.canAdd ? ' case-workspace--filled' : ''}`}>
          <div className="case-board" key={template.id}>
            <Image src={template.image.src} alt={`Ảnh ${template.name.toLocaleLowerCase('vi')} đang mở`} width={template.image.width} height={template.image.height}
              priority sizes="(max-width: 740px) 96vw, 780px" className="case-board__photo" />
            <div className="case-board__slots" role="group" aria-label="Các ngăn trong cốp">
              {template.slots.map(slot => {
                const items = itemsInSlot(draft, slot);
                const units = items.reduce((sum, item) => sum + item.quantity, 0);
                const active = panel && panel.kind !== 'cart' && panel.slot.id === slot.id;
                const first = items[0];
                return <button type="button" key={slot.id} className="case-slot" data-filled={items.length > 0} data-active={!!active}
                  style={{ left: `${slot.x}%`, top: `${slot.y}%`, width: `${slot.width}%`, height: `${slot.height}%` }}
                  aria-haspopup="dialog" aria-label={`${slot.name}, ${units ? `${units} sản phẩm` : 'chưa có sản phẩm'}`}
                  onClick={() => setPanel({ kind: template.multiple && items.length ? 'detail' : 'picker', slot })}>
                  <span className="case-slot__name">{slot.name}</span>
                  {first ? <span className="case-slot__selection" key={first.variant.id}>
                    <ProductImage as="span" image={first.variant.image} className="case-slot__image" />
                    <span>{units > 1 ? `${units} sản phẩm` : first.variant.name}</span>
                  </span> : <span className="case-slot__hint" aria-hidden="true">{active ? 'Đang chọn' : '+ Chọn'}</span>}
                  {units > 1 && <span className="case-slot__count" aria-hidden="true">{units}</span>}
                </button>;
              })}
            </div>
          </div>
          {summary.canAdd && <aside className="case-summary" aria-label="Bộ cốp của bạn">
            <h2>Bộ cốp của bạn</h2>
            <p className="case-sheet__total"><span>Vỏ cốp</span><span>{formatPrice(template.coverPrice)}</span></p>
            <CaseItems template={template} draft={draft} />
            <p className="case-sheet__total"><strong>Tổng dự kiến</strong><strong>{formatPrice(summary.total)}</strong></p>
          </aside>}
        </div>
        <p className="case-page__hint">{template.multiple ? 'Mỗi ngăn có thể thêm nhiều sản phẩm.' : `Chọn một sản phẩm cho mỗi ngăn. Thêm cả cốp khi đủ ${template.slots.length} ngăn.`}</p>
      </div>
      <section className="case-status" aria-label="Tiến độ và tạm tính">
        <div className="container case-status__inner">
          <div className="case-status__progress">
            <strong>{summary.filled}/{template.slots.length} ngăn · {summary.count} sản phẩm</strong>
            <div role="progressbar" aria-label="Số ngăn đã xếp" aria-valuemin={0} aria-valuemax={template.slots.length} aria-valuenow={summary.filled}
              className="case-progress"><span style={{ transform: `scaleX(${summary.filled / template.slots.length})` }} /></div>
          </div>
          <div className="case-status__price"><small>Vỏ {formatPrice(template.coverPrice)} + mỹ phẩm {formatPrice(summary.itemsTotal)}</small><strong>{formatPrice(summary.total)}</strong></div>
          <button className="case-primary" type="button" onClick={addToCart} disabled={!summary.canAdd}>Thêm cả cốp vào giỏ</button>
          {notice && <div className="case-status__confirmation"><p role="status">{notice}</p><button className="case-link" type="button" onClick={openCart}>Xem giỏ demo</button></div>}
        </div>
      </section>
    </main>}
    {panel && <Modal className="case-sheet" titleId="case-dialog-title" onClose={() => setPanel(null)}>
      {panel.kind === 'cart' ? <DemoCart cart={session.cart} onRemove={id => {
        setNotice('');
        setStored(previous => previous && { ...previous, cart: previous.cart.filter(entry => entry.id !== id) });
      }} /> : panel.kind === 'detail' ? <CaseSlotDetail key={panel.slot.id} slot={panel.slot} items={itemsInSlot(draft, panel.slot)}
        onAdd={() => setPanel({ kind: 'picker', slot: panel.slot, fromDetail: true })}
        onRemove={id => updateDraft(previous => removeCaseVariant(previous, panel.slot.id, id))}
        onQuantity={(id, quantity) => updateDraft(previous => setCaseVariantQuantity(previous, panel.slot.id, id, quantity, cartQuantityLimit(caseItems.get(id)?.variant)))}
        onReplace={(previous, next) => choose(panel.slot, [{ variantId: next, quantity: 1 }], previous)} onClose={() => setPanel(null)} /> :
        <CasePicker key={panel.slot.id} slot={panel.slot} multiple={template.multiple} selected={draft[panel.slot.id] ?? []}
          onChoose={ids => { choose(panel.slot, ids); setPanel(panel.fromDetail ? { kind: 'detail', slot: panel.slot } : null); }}
          onBack={panel.fromDetail ? () => setPanel({ kind: 'detail', slot: panel.slot }) : undefined}
          onRemove={id => { updateDraft(previous => removeCaseVariant(previous, panel.slot.id, id)); setPanel(null); }} />}
    </Modal>}
  </>;
}
