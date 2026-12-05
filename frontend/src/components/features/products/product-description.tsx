'use client';

import { useId, useState } from 'react';
import { Icon } from '@/components/ui/icon';
import type { CatalogImage, Product, ProductVariant } from '@/types/catalog';
import { ProductImage } from './product-image';

const attributeLabels = new Map([['finish', 'Hiệu ứng'], ['coverage', 'Độ che phủ'], ['volume', 'Dung tích'], ['collection', 'Bộ sưu tập']]);
const descriptionLimit = 300;

export function ProductDescription({ product, variant, illustration }: { product: Product; variant: ProductVariant; illustration?: CatalogImage }) {
  const copyId = useId();
  const [expanded, setExpanded] = useState(false);
  const shortDescription = product.short_desc?.trim();
  const description = product.description?.trim() || shortDescription;
  const canExpand = Boolean(description && description.length > descriptionLimit);
  let visibleDescription = description;
  if (description && canExpand && !expanded) {
    const excerpt = Array.from(description).slice(0, descriptionLimit).join('').trimEnd();
    const preview = excerpt.replace(/\s+\S*$/, '') || excerpt;
    visibleDescription = shortDescription && shortDescription.length <= descriptionLimit
      ? shortDescription
      : `${preview}…`;
  }

  const highlights = [
    ['finish', product.attributes?.finish?.trim()],
    ['coverage', product.attributes?.coverage?.trim()],
    ['volume', product.attributes?.volume?.trim() || variant.option_values.size?.trim()],
  ] as const;
  const visibleHighlights = highlights.filter(([, value]) => value);
  const specifications = Object.entries(product.attributes ?? {}).filter(([key, value]) =>
    value.trim() && !visibleHighlights.some(([highlight]) => highlight === key)
  );
  const disclosures = [
    { title: 'Thành phần', content: product.ingredients_raw?.trim() },
    { title: 'Cách sử dụng', content: product.how_to_use?.trim() },
  ].filter(section => section.content);

  return <section id="product-description" className="detail-content-section" aria-labelledby="description-title">
    <h2 id="description-title">Thông tin <em>sản phẩm</em></h2>
    {visibleHighlights.length > 0 && <section className="detail-content-row" aria-labelledby="detail-highlights-title">
      <h3 id="detail-highlights-title">Điểm nổi bật</h3>
      <ul className="detail-highlight-list">
        {visibleHighlights.map(([key, value]) => <li key={key}>{attributeLabels.get(key)} {value}</li>)}
      </ul>
    </section>}
    <section className="detail-content-row" aria-labelledby="detail-about-title">
      <div>
        <h3 id="detail-about-title">Giới thiệu sản phẩm</h3>
        <dl className="product-details detail-specification">
          <div><dt>Mã SKU</dt><dd>{variant.sku}</dd></div>
          {variant.option_values.shade && <div><dt>Sắc độ</dt><dd>{variant.option_values.shade}</dd></div>}
          {variant.option_values.size && <div><dt>Quy cách</dt><dd>{variant.option_values.size}</dd></div>}
          {product.origin_country && <div><dt>Xuất xứ</dt><dd>{product.origin_country === 'VN' ? 'Việt Nam' : product.origin_country}</dd></div>}
          {specifications.map(([key, value]) =>
            <div key={key}><dt>{attributeLabels.get(key) ?? key}</dt><dd>{value}</dd></div>
          )}
        </dl>
      </div>
      {(description || illustration) && <div className="detail-about-copy">
        {description && <p id={copyId}>{visibleDescription}</p>}
        {canExpand && <button type="button" className="text-link detail-description-toggle" aria-controls={copyId}
          aria-expanded={expanded} onClick={() => setExpanded(current => !current)}>
          {expanded ? 'Thu gọn' : 'Xem thêm'}<Icon name="chevron" />
        </button>}
        {illustration && <figure>
          <ProductImage image={illustration} className="detail-story-image" fit="contain" sizes="(max-width: 768px) calc(100vw - 40px), 420px" />
          <figcaption>{illustration.alt_text}</figcaption>
        </figure>}
      </div>}
    </section>
    {disclosures.map(section => <details className="detail-disclosure" key={section.title}>
      <summary>{section.title}<Icon name="chevron" /></summary>
      <p>{section.content}</p>
    </details>)}
  </section>;
}
