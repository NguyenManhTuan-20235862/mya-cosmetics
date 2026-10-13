import { ProductImage } from '../products/product-image';
import { formatPrice } from '@/lib/catalog';
import type { OrderPreview } from '@/lib/checkout';
export function OrderItems({ items }: { items: OrderPreview['items'] }) {
  return <div className="checkout-items">{items.map((item, index) => <article className="checkout-item" key={item.variantId}><ProductImage image={item.image} priority={index === 0} sizes="80px" /><div><h3>{item.productName}</h3><p>{item.variantName}</p><p>{formatPrice(item.unitPrice)} × {item.quantity}</p><strong>{formatPrice(item.lineTotal)}</strong></div></article>)}</div>;
}
