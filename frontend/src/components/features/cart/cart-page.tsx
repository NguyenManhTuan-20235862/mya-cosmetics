'use client';
import '@/styles/cart.css';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useCart } from './cart-context';
import { cartRow, cartQuantityLimit } from '@/lib/cart';
import { formatPrice } from '@/lib/catalog';
import { productUrl } from '@/lib/product-detail';
import { ProductImage } from '../products/product-image';
import { Icon } from '@/components/ui/icon';
export function CartPage() {
  const { entries, products, ready, message, update, remove, busy } = useCart();
  const router = useRouter();
  const rows = entries.map(r => cartRow(r, products));
  const quantity = entries.reduce((n, r) => n + r.quantity, 0);
  const subtotal = rows.reduce((n, r) => n + r.amount, 0);
  const blocked = rows.some(r => r.reason !== null);
  return <div className="container cart-page">
    <nav className="breadcrumb" aria-label="Breadcrumb"><Link href="/">Trang chủ</Link><span aria-hidden="true">/</span><span aria-current="page">Giỏ hàng</span></nav>
    <div className="cart-heading">
      <h1>Giỏ hàng</h1>
      {ready && rows.length > 0 && <p>{quantity} sản phẩm · {rows.length} phiên bản</p>}
    </div>
    <p className="cart-status" role="status">{message}</p>
    {!ready ? <p role="status">Đang tải giỏ hàng…</p> : rows.length === 0 ? (
      <section className="cart-empty">
        <Icon name="bag" width="54" height="54" />
        <h2>Giỏ hàng của bạn đang trống</h2>
        <Link className="button" href="/products">Khám phá sản phẩm</Link>
      </section>
    ) : (
      <div className="cart-layout">
        <aside className="cart-summary" aria-labelledby="summary-title">
          <h2 id="summary-title" className="sr-only">Tổng kết giỏ hàng</h2>
          <dl>
            <div className="cart-total"><dt>Tạm tính chưa gồm phí giao hàng</dt><dd>{formatPrice(subtotal)}</dd></div>
            <div className="cart-shipping"><dt>Phí giao hàng</dt><dd>Shop sẽ liên hệ chốt phí giao</dd></div>
          </dl>
          {blocked && <p className="cart-warning">Vui lòng chỉnh sửa các sản phẩm không khả dụng trước khi đặt hàng.</p>}
          <button className="button" disabled={busy || blocked} onClick={() => router.push('/dat-hang')}>
            Tiếp tục đặt hàng <Icon name="arrow" />
          </button>
          <Link href="/products" className="text-link">Tiếp tục mua sắm</Link>
        </aside>
        <section aria-label="Sản phẩm trong giỏ">
          <div className="cart-list-label"><span>SẢN PHẨM & PHIÊN BẢN</span><span>THÀNH TIỀN</span></div>
          {rows.map((row, index) => {
            const { product, variant } = row;
            const sku = variant?.sku ?? row.variantId;
            return <article className="cart-row" key={row.variantId}>
              {variant ? <ProductImage image={variant.image} priority={index === 0} sizes="120px" /> : <div className="cart-image-missing">Ảnh đang cập nhật</div>}
              <div className="cart-item-copy">
                <p className="eyebrow">{product?.brand.name ?? 'MYA COSMETICS'}</p>
                <h2>{product && variant ? <Link href={productUrl(product, variant)}>{product.name}</Link> : 'Sản phẩm không còn khả dụng'}</h2>
                <p>{variant?.name ?? 'Phiên bản không còn trong catalog'}</p>
                {variant && <p className="cart-unit-price">{formatPrice(variant.price)} <span>/ sản phẩm</span></p>}
                {row.reason && <p className="cart-warning">{row.reason}</p>}
                <div className="cart-row-actions">
                  <div className="quantity-control" role="group" aria-label="Số lượng">
                    <button type="button" aria-label={`Giảm số lượng ${sku}`} disabled={busy || row.quantity <= 1} onClick={() => update(row.variantId, row.quantity - 1)}>−</button>
                    <output aria-label={`Số lượng ${sku}`}>{row.quantity}</output>
                    <button type="button" aria-label={`Tăng số lượng ${sku}`} disabled={busy || !!row.reason || row.quantity >= cartQuantityLimit(variant)} onClick={() => update(row.variantId, row.quantity + 1)}>+</button>
                  </div>
                  <button type="button" disabled={busy} className="cart-remove" aria-label={`Xóa ${product?.name ?? 'sản phẩm'} ${variant?.name ?? ''}`} onClick={() => remove(row.variantId)}>Xóa</button>
                </div>
              </div>
              <strong className="cart-line-total">{row.amount > 0 ? formatPrice(row.amount) : 'Không tính tiền'}</strong>
            </article>;
          })}
          <p className="cart-help">Thêm vào giỏ chưa giữ hàng. Shop sẽ kiểm tra giá và tồn kho khi xác nhận đơn.</p>
        </section>
      </div>
    )}
  </div>;
}
