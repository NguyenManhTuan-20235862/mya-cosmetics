'use client';

import '@/styles/cart.css';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Icon } from '@/components/ui/icon';
import { cartQuantityLimit, cartRow } from '@/lib/cart';
import { formatPrice } from '@/lib/catalog';
import { productUrl } from '@/lib/product-detail';
import { ProductImage } from '../products/product-image';
import { useCart } from './cart-context';

export function CartPage() {
  const { entries, products, ready, message, update, remove, busy, live } = useCart();
  const router = useRouter();
  const rows = entries.map(entry => cartRow(entry, products));
  const quantity = entries.reduce((total, entry) => total + entry.quantity, 0);
  const subtotal = rows.reduce((total, row) => total + row.amount, 0);
  const blocked = rows.some(row => row.reason !== null);

  return <div className="container cart-page">
    <nav className="breadcrumb" aria-label="Đường dẫn giỏ hàng">
      <Link href="/">Trang chủ</Link>
      <span aria-hidden="true">/</span>
      <span aria-current="page">Giỏ hàng</span>
    </nav>
    <div className="cart-heading">
      <h1>Giỏ hàng</h1>
      {ready && rows.length > 0 && <p>{quantity} sản phẩm · {rows.length} phiên bản</p>}
    </div>
    <p className="cart-status" role="status">{message}</p>

    {!ready ? <p role="status">Đang tải giỏ hàng…</p> : rows.length === 0 ? (
      <section className="cart-empty">
        <Icon name="bag" />
        <h2>Giỏ hàng của bạn đang trống</h2>
        <Link className="button" href="/products">Khám phá sản phẩm</Link>
      </section>
    ) : (
      <div className="cart-layout">
        <aside className="cart-summary" aria-labelledby="summary-title">
          <h2 id="summary-title">Tóm tắt đơn</h2>
          <dl>
            <div className="cart-total">
              <dt>Tạm tính</dt>
              <dd aria-live="polite">{formatPrice(subtotal)}</dd>
            </div>
            {live && <div className="cart-shipping">
              <dt>Phương thức giao hàng</dt>
              <dd>Chọn ở bước đặt hàng</dd>
            </div>}
            <div className="cart-shipping">
              <dt>Phí giao hàng</dt>
              <dd>Shop sẽ liên hệ xác nhận phí giao</dd>
            </div>
          </dl>
          {blocked && <p className="cart-warning">Vui lòng chỉnh sửa các sản phẩm không khả dụng trước khi đặt hàng.</p>}
          <button type="button" className="button" disabled={busy || blocked} onClick={() => router.push('/dat-hang')}>
            Tiếp tục đặt hàng <Icon name="arrow" />
          </button>
          <Link href="/products" className="text-link">Tiếp tục mua sắm</Link>
        </aside>

        <section aria-labelledby="cart-items-title">
          <h2 id="cart-items-title" className="cart-list-heading">Sản phẩm trong giỏ</h2>
          {rows.map((row, index) => {
            const { product, variant } = row;
            const sku = variant?.sku ?? row.variantId;
            return <article className="cart-row" key={row.variantId}>
              {variant ? <ProductImage image={variant.image} fit="contain" priority={index === 0}
                sizes="(max-width: 768px) 78px, 108px" /> : <div className="cart-image-missing">Ảnh đang cập nhật</div>}
              <div className="cart-item-copy">
                {product?.brand.id && <p className="cart-item-brand">{product.brand.name}</p>}
                <h3>{product && variant ? <Link href={productUrl(product, variant)}>{product.name}</Link> : 'Sản phẩm không còn khả dụng'}</h3>
                <p className="cart-item-variant">{variant?.name ?? 'Phiên bản không còn trong catalog'}</p>
                {variant && <p className="cart-unit-price">{formatPrice(variant.price)} <span>/ sản phẩm</span></p>}
                {row.reason && <p className="cart-warning">{row.reason}</p>}
                <div className="cart-row-actions">
                  <div className="quantity-control" role="group" aria-label="Số lượng">
                    <button type="button" aria-label={`Giảm số lượng ${sku}`}
                      disabled={busy || row.quantity <= 1} onClick={() => update(row.variantId, row.quantity - 1)}>−</button>
                    <output aria-label={`Số lượng ${sku}`}>{row.quantity}</output>
                    <button type="button" aria-label={`Tăng số lượng ${sku}`}
                      disabled={busy || !!row.reason || row.quantity >= cartQuantityLimit(variant)}
                      onClick={() => update(row.variantId, row.quantity + 1)}>+</button>
                  </div>
                  <button type="button" className="cart-remove" disabled={busy}
                    aria-label={`Xóa ${product?.name ?? 'sản phẩm'} ${variant?.name ?? ''}`}
                    onClick={() => remove(row.variantId)}>Xóa</button>
                </div>
              </div>
              <p className="cart-line-total">
                <span>Thành tiền</span>
                <strong>{row.amount > 0 ? formatPrice(row.amount) : 'Không tính tiền'}</strong>
              </p>
            </article>;
          })}
          <p className="cart-help">Thêm vào giỏ chưa giữ hàng. Shop sẽ kiểm tra giá và tồn kho khi xác nhận đơn.</p>
        </section>
      </div>
    )}
  </div>;
}
