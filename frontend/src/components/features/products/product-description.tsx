import type { CatalogImage, Product, ProductVariant } from '@/types/catalog';
import { ProductImage } from './product-image';

const attributeLabels = new Map([['finish', 'Hiệu ứng'], ['collection', 'Bộ sưu tập']]);

export function ProductDescription({ product, variant, illustration }: { product: Product; variant: ProductVariant; illustration?: CatalogImage }) {
  const description = product.description || product.short_desc;
  const sections = [
    { title: 'Thành phần', content: product.ingredients_raw },
    { title: 'Cách sử dụng', content: product.how_to_use },
  ].filter(section => section.content);

  return <section id="product-description" className={`detail-content-section${illustration ? ' detail-content-section--with-image' : ''}`} aria-labelledby="description-title">
    <div className="detail-section-heading">
      <h2 id="description-title">Thông tin <em>sản phẩm</em></h2>
      {illustration && <figure><ProductImage image={illustration} className="detail-story-image" fit="contain" sizes="(max-width: 768px) calc(100vw - 40px), (max-width: 1300px) 38vw, 440px" /><figcaption>{illustration.alt_text}</figcaption></figure>}
    </div>
    <div className="detail-description">
      <dl className="product-details detail-specification">
        <div><dt>Mã SKU</dt><dd>{variant.sku}</dd></div>
        {variant.option_values.shade && <div><dt>Sắc độ</dt><dd>{variant.option_values.shade}</dd></div>}
        {variant.option_values.size && <div><dt>Quy cách</dt><dd>{variant.option_values.size}</dd></div>}
        {product.origin_country && <div><dt>Xuất xứ</dt><dd>{product.origin_country === 'VN' ? 'Việt Nam' : product.origin_country}</dd></div>}
        {Object.entries(product.attributes ?? {}).map(([key, value]) =>
          <div key={key}><dt>{attributeLabels.get(key) ?? key}</dt><dd>{value}</dd></div>
        )}
      </dl>
      {description && <div className="detail-description-block"><h3>Mô tả sản phẩm</h3><p>{description}</p></div>}
      {sections.map(section => <details className="detail-disclosure" key={section.title}>
        <summary>{section.title}</summary>
        <p>{section.content}</p>
      </details>)}
    </div>
  </section>;
}
