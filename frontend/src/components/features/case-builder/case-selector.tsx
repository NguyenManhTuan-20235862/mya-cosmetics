'use client';

import Image from 'next/image';
import Link from 'next/link';
import { useRef, useState, type Ref } from 'react';
import { Icon } from '@/components/ui/icon';
import { caseTemplates, type CaseTemplate } from '@/data/case-preview';

const zones = {
  S: { left: '1%', width: '28%', top: '31%' },
  M: { left: '29%', width: '31%', top: '17%' },
  L: { left: '60%', width: '39%', top: '1%' },
};

function dimensions(template: CaseTemplate) {
  return template.fit.dimensions.join(' × ');
}

const mobilePhotos = {
  S: { src: '/images/xep-cop/so-do-co-s.webp', width: 411, height: 240 },
  M: { src: '/images/xep-cop/so-do-co-m.webp', width: 477, height: 295 },
  L: { src: '/images/xep-cop/so-do-co-l.webp', width: 576, height: 349 },
};
const dimensionLegend = 'W: Rộng · D: Sâu · H: Cao (đơn vị cm)';

function FitPhoto({ template }: { template: CaseTemplate }) {
  const { src, width, height } = mobilePhotos[template.fit.size];
  return <Image src={src} alt={`Cốp ${template.fit.size} với đường đo kích thước ngoài`}
    width={width} height={height} data-case-size={template.fit.size} sizes="(max-width: 600px) 92vw, 350px" />;
}

function CaseComparison({ heading, onClose }: { heading: Ref<HTMLHeadingElement>; onClose: () => void }) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);

  return <div className="case-fit__compare">
    <div className="container case-fit__compare-inner">
      <p className="case-breadcrumb">Xếp cốp / So sánh kích thước</p>
      <header className="case-fit__intro">
        <h1 ref={heading} tabIndex={-1}>So sánh {caseTemplates.length} cốp</h1>
        <p>Vuốt ngang để xem rõ đường kích thước.</p>
      </header>
      <div className="case-fit__compare-track" ref={track} tabIndex={0} role="region" aria-label="Ảnh so sánh kích thước"
        onScroll={event => {
          const { scrollLeft, clientWidth } = event.currentTarget;
          if (clientWidth) setIndex(Math.round(scrollLeft / clientWidth));
        }}>
        {caseTemplates.map(template => <figure key={template.id}>
          <FitPhoto template={template} />
          <figcaption>Cốp {template.fit.size}</figcaption>
        </figure>)}
      </div>
      <p className="case-fit__legend">{dimensionLegend}</p>
      <div className="case-fit__compare-progress" aria-hidden="true">
        <span style={{ width: `${100 / caseTemplates.length}%`, transform: `translateX(${index * 100}%)` }} />
      </div>
      <ul className="case-fit__compare-list">
        {caseTemplates.map((template, position) => <li key={template.id}>
          <button type="button" onClick={() => {
            const list = track.current;
            list?.scrollTo({ left: list.clientWidth * position, behavior: 'instant' });
          }}><strong>Cốp {template.fit.size} · {template.slots.length} ngăn</strong><span>{dimensions(template)} cm</span></button>
        </li>)}
      </ul>
    </div>
    <div className="case-status case-fit__compare-footer">
      <button type="button" className="case-primary" aria-label="Đóng so sánh" onClick={onClose}>Đóng</button>
    </div>
  </div>;
}

export function CaseSelector({ selectedId, onSelect, onContinue, headingRef, onOpenCart, cartCount }: {
  selectedId: string | null;
  onSelect: (id: string) => void;
  onContinue: () => void;
  headingRef: Ref<HTMLHeadingElement>;
  onOpenCart: () => void;
  cartCount: number;
}) {
  const [highlighted, setHighlighted] = useState<string | null>(null);
  const [viewedId, setViewedId] = useState<string | null>(null);
  const [comparing, setComparing] = useState(false);
  const compareButton = useRef<HTMLButtonElement>(null);
  const compareHeading = useRef<HTMLHeadingElement>(null);
  const previousScroll = useRef(0);
  const selected = caseTemplates.find(template => template.id === selectedId);
  const viewed = caseTemplates.find(template => template.id === viewedId) ?? selected ?? caseTemplates[0];

  function openComparison() {
    previousScroll.current = window.scrollY;
    setComparing(true);
    requestAnimationFrame(() => {
      window.scrollTo({ top: 0, behavior: 'instant' });
      compareHeading.current?.focus({ preventScroll: true });
    });
  }

  function closeComparison() {
    setComparing(false);
    requestAnimationFrame(() => {
      window.scrollTo({ top: previousScroll.current, behavior: 'instant' });
      compareButton.current?.focus({ preventScroll: true });
    });
  }

  return <main className="case-page case-fit" id="main-content" data-comparing={comparing}>
    <header className="case-fit__mobile-header">
      {comparing
        ? <button type="button" className="icon-button" aria-label="Quay lại chọn cốp" onClick={closeComparison}><Icon name="chevron" className="case-fit__back-icon" /></button>
        : <Link href="/" className="icon-button" aria-label="Quay về trang chủ"><Icon name="chevron" className="case-fit__back-icon" /></Link>}
      <Link href="/" className="case-fit__mobile-brand" aria-label="Mya Cosmetics, trang chủ">mya</Link>
      <button type="button" className="icon-button" aria-haspopup="dialog" aria-label={`Giỏ demo, ${cartCount} cốp`} onClick={onOpenCart}>
        <Icon name="bag" />{cartCount > 0 && <span>{cartCount}</span>}
      </button>
    </header>
    <div className="container case-fit__inner">
      <nav className="case-breadcrumb" aria-label="Đường dẫn"><Link href="/">Trang chủ</Link><span aria-hidden="true">/</span><span>Xếp cốp</span></nav>
      <header className="case-fit__intro">
        <p className="eyebrow">Bước 1/2 · Chọn cốp</p>
        <h1 ref={headingRef} tabIndex={-1}>Chọn cốp phù hợp với xe của bạn</h1>
        <p><span className="case-fit__desktop-copy">Mỗi loại cốp có kích thước và số ngăn khác nhau. Chọn loại vừa với cốp xe của bạn rồi bắt đầu xếp.</span><span className="case-fit__mobile-case">Chọn loại vừa cốp xe. Mỗi loại có kích thước và số ngăn khác nhau.</span></p>
      </header>
      <div className="case-fit__mobile-case">
        <div className="case-fit__mobile-tabs" role="group" aria-label="Xem kích thước cốp">
          {caseTemplates.map(template => <button key={template.id} type="button" aria-pressed={viewed.id === template.id}
            aria-label={`Xem cốp ${template.fit.size}`} onClick={() => setViewedId(template.id)}>Cốp {template.fit.size}</button>)}
        </div>
        <button type="button" className="case-fit__mobile-photo" aria-pressed={selectedId === viewed.id}
          aria-label={`Chọn cốp ${viewed.fit.size} trên ảnh`} onClick={() => onSelect(viewed.id)}>
          <FitPhoto template={viewed} />
        </button>
      </div>
      <figure className="case-fit__figure">
        <div className="case-fit__scene">
          <Image src="/images/xep-cop/cac-co-co-danh-do.webp" alt="Ba mẫu cốp hồng S, M và L với đường đo kích thước ngoài"
            width={1440} height={366} sizes="(max-width: 1100px) 96vw, 1080px" priority />
          {caseTemplates.map(template => <button type="button" className="case-fit__zone" key={template.id}
            style={zones[template.fit.size]} aria-label={`Chọn cốp ${template.fit.size} trên ảnh`}
            aria-pressed={selectedId === template.id} data-highlighted={highlighted === template.id}
            onFocus={() => setHighlighted(template.id)} onBlur={() => setHighlighted(null)}
            onPointerEnter={event => { if (event.pointerType === 'mouse') setHighlighted(template.id); }}
            onPointerLeave={() => setHighlighted(null)} onClick={() => onSelect(template.id)}>
            <span>Cốp {template.fit.size}</span>
          </button>)}
        </div>
        <figcaption>{dimensionLegend}</figcaption>
      </figure>
      <div className="case-fit__cards" role="group" aria-label="Các mẫu cốp">
        {caseTemplates.map(template => {
          const isSelected = selectedId === template.id;
          const [width, depth, height] = template.fit.dimensions;
          return <article className="case-fit__card" key={template.id} data-selected={isSelected} data-viewed={viewed.id === template.id} data-highlighted={highlighted === template.id}
            onPointerEnter={event => { if (event.pointerType === 'mouse') setHighlighted(template.id); }} onPointerLeave={() => setHighlighted(null)}>
            <header><h2>Cốp {template.fit.size}</h2><span>{template.slots.length} ngăn{isSelected && <span aria-hidden="true"> ✓</span>}</span></header>
            <p><strong>Rộng {width} × Sâu {depth} × Cao {height} cm</strong></p>
            <p className="case-fit__description">{template.fit.description}</p>
            <div className="case-fit__vehicle"><p>Phù hợp với</p>
              <ul>{template.fit.vehicles.map(vehicle => <li key={vehicle}>{vehicle}</li>)}</ul>
            </div>
            <button type="button" className="case-primary" aria-label={`Chọn cốp ${template.fit.size}`} aria-pressed={isSelected}
              onFocus={() => setHighlighted(template.id)} onBlur={() => setHighlighted(null)} onClick={() => onSelect(template.id)}>
              {isSelected ? 'Đã chọn' : 'Chọn cốp này'}
            </button>
          </article>;
        })}
      </div>
      <button type="button" className="case-link case-fit__compare-link" ref={compareButton} onClick={openComparison}>So sánh cả {caseTemplates.length} cốp</button>
      <aside className="case-fit__tip" id="meo-do-cop" aria-labelledby="case-fit-tip-title">
        <h2 id="case-fit-tip-title">Mẹo đo cốp xe</h2>
        <p>Đo phần trống bên trong cốp xe theo chiều rộng, sâu và cao. Chọn mẫu có cả ba kích thước ngoài nhỏ hơn số đo tương ứng của xe.</p>
        <p>Nhóm xe và kích thước trên màn hình là thông tin tham khảo trong bản demo.</p>
      </aside>
    </div>
    <section className="case-status" aria-label="Mẫu cốp đã chọn">
      <div className="container case-status__inner case-fit__footer">
        <strong aria-live="polite">{selected ? `Cốp ${selected.fit.size} · ${selected.slots.length} ngăn · ${dimensions(selected)} cm` : 'Chưa chọn cốp'}</strong>
        <a className="case-link" href="#meo-do-cop">Xem mẹo đo cốp xe</a>
        <button className="case-primary" type="button" disabled={!selected} onClick={onContinue}>Tiếp tục xếp cốp</button>
        <small className="case-fit__mobile-case">Số ngăn cố định theo từng loại cốp</small>
      </div>
    </section>
    {comparing && <CaseComparison heading={compareHeading} onClose={closeComparison} />}
  </main>;
}
