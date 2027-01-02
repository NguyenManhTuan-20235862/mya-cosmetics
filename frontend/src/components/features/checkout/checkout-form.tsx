'use client';
import '@/styles/checkout.css';
import { vietnamProvinces } from '@/data/vietnam-provinces';
import { useCallback, useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useCart } from '../cart/cart-context';
import { useAccountPreview } from '../account/account-context';
import { cartRow } from '@/lib/cart';
import {
  createOrderPreview,
  persistOrderPreview,
  validateReceiver,
  type Receiver,
  type ReceiverErrors,
} from '@/lib/checkout';
import { formatPrice } from '@/lib/catalog';
import { clearSavedCoupon, readSavedCoupon } from '@/lib/saved-coupon';
import { OrderItems } from './order-items';
import { api, ApiError } from '@/lib/api';
import {
  displayLines,
  type CheckoutQuote,
  type StoreOrder,
} from '@/types/storefront';
import {
  CHECKOUT_PENDING_KEY,
  findCheckoutResult,
  pendingCheckoutKey,
  sendCheckout,
} from '@/services/checkout';
const shippingMethods = [
  { value: 'express', label: 'Giao hỏa tốc' },
  { value: 'inner_city', label: 'Giao nội thành' },
  { value: 'province', label: 'Giao tỉnh' },
] as const;
type CheckoutErrors = ReceiverErrors & { shipping_method?: string };

const emptyReceiver: Receiver = {
  receiver_name: '',
  receiver_phone: '',
  province: '',
  ward: '',
  street: '',
  customer_note: '',
};
const fields: {
  key: keyof Receiver;
  label: string;
  placeholder: string;
  max: number;
  autocomplete?: string;
}[] = [
  {
    key: 'receiver_name',
    label: 'Họ và tên người nhận',
    placeholder: 'Tên người nhận hàng',
    max: 150,
    autocomplete: 'shipping name',
  },
  {
    key: 'receiver_phone',
    label: 'Số điện thoại',
    placeholder: '090 123 4567',
    max: 30,
    autocomplete: 'shipping tel',
  },
  {
    key: 'province',
    label: 'Tỉnh / thành phố',
    placeholder: 'Nhập tỉnh hoặc thành phố',
    max: 100,
    autocomplete: 'shipping address-level1',
  },
  {
    key: 'ward',
    label: 'Phường / xã',
    placeholder: 'Nhập phường hoặc xã',
    max: 100,
    autocomplete: 'shipping address-level2',
  },
  {
    key: 'street',
    label: 'Số nhà, tên đường',
    placeholder: 'Số nhà, tên đường, tòa nhà…',
    max: 255,
    autocomplete: 'shipping street-address',
  },
];
export function CheckoutForm() {
  const { entries, products, ready, complete, live, refresh } = useCart();
  const { demo, addresses, ready: accountReady, user } = useAccountPreview();
  const canUseSavedAddresses = live ? Boolean(user) : demo;
  const router = useRouter();
  const [storeAreas, setStoreAreas] = useState<{enabled:boolean;provinces?:[string,string][];wards?:[string,string,string][]}>();
  useEffect(()=>{if(!live)return;let active=true;api<{data:{enabled:boolean;provinces?:[string,string][];wards?:[string,string,string][]}}>('checkout/areas').then(r=>{if(active)setStoreAreas(r.data);}).catch(()=>{if(active)setError('Chưa đọc được danh mục địa chỉ. Vui lòng tải lại.');});return()=>{active=false;};},[live]);
  const provinceNames=storeAreas?.enabled?(storeAreas.provinces??[]).map(row=>row[1]):vietnamProvinces;
  const [receiver, setReceiver] = useState<Receiver>(emptyReceiver);
  const [errors, setErrors] = useState<CheckoutErrors>({});
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [hasPending, setHasPending] = useState(false);
  const [quote, setQuote] = useState<CheckoutQuote | null>(null);
  const quoteInput = useRef('');
  const [shippingMethod, setShippingMethod] = useState('');
  const [coupon, setCoupon] = useState('');
  const customerId = user?.id;
  useEffect(() => {
    if (!live || !accountReady || !customerId) return;
    const savedCoupon = readSavedCoupon();
    if (savedCoupon) setCoupon(current => current || savedCoupon);
  }, [live, accountReady, customerId]);
  const cartSignature = JSON.stringify(entries);
  const receiverSignature = JSON.stringify(receiver);
  useEffect(() => {
    setQuote(null);
  }, [cartSignature, receiverSignature, shippingMethod, coupon, user?.id]);
  const locked = useRef(false);
  const requestKey = useRef<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const [focusError, setFocusError] = useState<string | null>(null);
  useEffect(() => {
    if (busy || !focusError) return;
    const field = formRef.current?.elements.namedItem(focusError);
    if (field instanceof HTMLElement) field.focus();
    setFocusError(null);
  }, [busy, focusError]);
  const finishCheckout = useCallback(
    (order: StoreOrder) => {
      locked.current = true;
      setBusy(true);
      try {
        sessionStorage.removeItem(CHECKOUT_PENDING_KEY);
      } catch {
        /* Keep recovery available if storage is unavailable. */
      }
      clearSavedCoupon();
      router.replace(
        `/dat-hang-thanh-cong?order=${encodeURIComponent(order.id)}`,
      );
      // A cart refresh failure must not turn a saved order into a failed checkout.
      void refresh?.().catch(() => {});
    },
    [router, refresh],
  );
  useEffect(() => {
    if (!live) return;
    let active = true;
    let recovered = false;
    try {
      const key = pendingCheckoutKey(sessionStorage);
      if (key) {
        setHasPending(true);
        locked.current = true;
        setBusy(true);
        findCheckoutResult(key)
          .then((order) => {
            if (active && order) {
              recovered = true;
              finishCheckout(order);
            }
          })
          .catch((failure:unknown) => {
            if(active&&failure instanceof ApiError&&failure.code==='STORE_CHECKOUT_REJECTED'){sessionStorage.removeItem(CHECKOUT_PENDING_KEY);setHasPending(false);setQuote(null);setError(failure.message);}
            /* Preserve the key unless Store explicitly rejected the durable intent. */
          })
          .finally(() => {
            if (active && !recovered) {
              locked.current = false;
              setBusy(false);
            }
          });
      }
    } catch {
      setHasPending(true);
      setError(
        'Không đọc được yêu cầu đặt hàng trước. Vui lòng kiểm tra lại trước khi gửi đơn.',
      );
    }
    return () => {
      active = false;
    };
  }, [live, finishCheckout]);
  async function checkPendingOrder() {
    if (locked.current) return;
    locked.current = true;
    setBusy(true);
    setError('');
    let found = false;
    try {
      const key = pendingCheckoutKey(sessionStorage);
      const order = key ? await findCheckoutResult(key) : null;
      if (order) {
        found = true;
        finishCheckout(order);
      } else
        setError(
          'Chưa tìm thấy kết quả đơn trước; yêu cầu có thể vẫn đang xử lý. Khóa khôi phục vẫn được giữ.',
        );
    } catch (failure) {
      if(failure instanceof ApiError&&failure.code==='STORE_CHECKOUT_REJECTED'){sessionStorage.removeItem(CHECKOUT_PENDING_KEY);setHasPending(false);setQuote(null);setError(failure.message);return;}
      setError(
        'Chưa kiểm tra được đơn trước. Vui lòng thử lại; không đặt lại ở tab hoặc thiết bị khác.',
      );
    } finally {
      if (!found) {
        locked.current = false;
        setBusy(false);
      }
    }
  }
  const rows = entries.map((entry) => cartRow(entry, products));
  const blocked = rows.some((row) => row.reason !== null);
  const items = rows.flatMap((row) =>
    row.product && row.variant
      ? [
          {
            variantId: row.variantId,
            productName: row.product.name,
            variantName: row.variant.name,
            sku: row.variant.sku,
            quantity: row.quantity,
            unitPrice: row.variant.price,
            lineTotal: row.amount,
            image: row.variant.image,
          },
        ]
      : [],
  );
  const total = rows.reduce((sum, row) => sum + row.amount, 0);
  const discount = quote?.discount_amount ?? 0;
  const priceLabel = quote?.shipping_fee_status==='final'?'Tổng tiền đã gồm phí giao hàng':discount > 0 ? 'Sau giảm giá, chưa gồm phí giao hàng' : 'Tạm tính chưa gồm phí giao hàng';
  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (locked.current) return;
    setError('');
    locked.current = true;
    setBusy(true);
    const reviewed = entries.map((row) => ({ ...row }));
    try {
      if (live) {
        const key = pendingCheckoutKey(sessionStorage);
        if (key) {
          setHasPending(true);
          const order = await findCheckoutResult(key);
          if (order) {
            finishCheckout(order);
            return;
          }
        }
      }
      const validated = validateReceiver(receiver);
      const nextErrors: CheckoutErrors = { ...validated.errors };
      if (live && !shippingMethod) nextErrors.shipping_method = 'Vui lòng chọn phương thức giao hàng.';
      setErrors(nextErrors);
      if (Object.keys(nextErrors).length) {
        setFocusError(Object.keys(nextErrors)[0]);
        locked.current = false;
        setBusy(false);
        return;
      }
      if (!ready) throw new Error('Giỏ hàng chưa tải xong.');
      if (live) {
        const body = {
          ...validated.value,
          shipping_method: shippingMethod,
          items: reviewed.map((i) => ({
            variant_id: i.variantId,
            quantity: i.quantity,
          })),
          coupon_code: user ? coupon.trim() || null : null,
        };
        const serialized = JSON.stringify(body);
        if (!quote || quoteInput.current !== serialized) {
          const result = await api<{ data: CheckoutQuote }>('checkout/quote', {
            method: 'POST',
            body: serialized,
          });
          setQuote(result.data);
          quoteInput.current = serialized;
          locked.current = false;
          setBusy(false);
          return;
        }
        setHasPending(true);
        const order = await sendCheckout(body, quote.quote_id, sessionStorage);
        finishCheckout(order);
        return;
      }
      requestKey.current ??= crypto.randomUUID();
      const order = createOrderPreview(
        reviewed,
        products,
        validated.value,
        requestKey.current,
        Date.now(),
      );
      persistOrderPreview(order, sessionStorage, () => complete(reviewed));
      router.replace('/dat-hang-thanh-cong');
    } catch (failure) {
      if (failure instanceof ApiError) {
        if(failure.code==='STORE_CHECKOUT_REJECTED'){sessionStorage.removeItem(CHECKOUT_PENDING_KEY);setHasPending(false);setQuote(null);}
        setErrors(
          Object.fromEntries(
            Object.entries(failure.errors).map(([k, v]) => [k, v[0]]),
          ),
        );
        if (failure.status === 409) setQuote(null);
      }
      setError(
        failure instanceof Error &&
          failure.name !== 'SecurityError' &&
          failure.name !== 'QuotaExceededError'
          ? failure.message
          : 'Không thể lưu đơn minh họa trong trình duyệt. Giỏ và thông tin nhập vẫn được giữ.',
      );
      if (live && (!(failure instanceof ApiError) || failure.status >= 500))
        setError(
          'Chưa rõ đơn đã được lưu hay chưa. Giữ trang này và bấm lại để kiểm tra bằng cùng khóa; không tạo đơn khác.',
        );
      locked.current = false;
      setBusy(false);
    }
  }
  return (
    <div className="container checkout-page">
      <nav className="breadcrumb" aria-label="Breadcrumb">
        <Link href="/">Trang chủ</Link>
        <span>/</span>
        <Link href="/gio-hang">Giỏ hàng</Link>
        <span>/</span>
        <span aria-current="page">Đặt hàng</span>
      </nav>
      <div className="checkout-heading">
        <h1>Đặt hàng</h1>
      </div>
      {live && hasPending && (
        <section
          className="checkout-preview"
          aria-label="Khôi phục đơn đặt hàng"
        >
          <p>
            Yêu cầu đặt hàng đang được theo dõi để tránh tạo trùng. Bạn có thể
            kiểm tra kết quả trước khi gửi lại.
          </p>
          <button
            type="button"
            className="text-link"
            disabled={busy}
            onClick={() => void checkPendingOrder()}
          >
            {busy ? 'Đang kiểm tra…' : 'Kiểm tra kết quả đơn trước'}
          </button>
          {error && <p role="alert">{error}</p>}
        </section>
      )}
      {!ready ? (
        <p role="status">Đang tải giỏ hàng…</p>
      ) : !entries.length ? (
        <section className="cart-empty">
          <h2>Chưa có sản phẩm để đặt</h2>
          <p>
            Hãy thêm lựa chọn yêu thích vào giỏ trước khi nhập thông tin nhận
            hàng.
          </p>
          <Link className="button" href="/products">
            Khám phá sản phẩm ↗
          </Link>
        </section>
      ) : (
        <form
          ref={formRef}
          noValidate
          onSubmit={submit}
          className="checkout-layout"
          aria-busy={busy}
        >
          <div className="checkout-summary-jump">
            <span>{priceLabel} <strong>{formatPrice(quote?.total ?? total)}</strong></span>
            <a className="text-link" href="#checkout-summary">Xem đơn hàng <span aria-hidden="true">↓</span></a>
          </div>
          <section
            className="receiver-section"
            aria-labelledby="receiver-title"
          >
            <h2 id="receiver-title">Thông tin nhận hàng</h2>
            <p className="checkout-help">
              {user ? '' : 'Không cần tài khoản. '}Các trường có dấu * là bắt buộc.
            </p>
            <div>
              {canUseSavedAddresses && addresses.length > 0 && (
                <div className="checkout-field saved-address-picker">
                  <label htmlFor="saved-address">Điền từ địa chỉ đã lưu</label>
                  <select
                    id="saved-address"
                    defaultValue=""
                    disabled={busy}
                    onChange={(event) => {
                      const address = addresses.find(
                        (row) => row.id === event.target.value,
                      );
                      if (address) {
                        setReceiver({
                          receiver_name: address.receiver_name,
                          receiver_phone: address.receiver_phone,
                          province: address.province,
                          ward: address.ward,
                          street: address.street,
                          customer_note: receiver.customer_note,
                        });
                        setErrors({});
                      }
                    }}
                  >
                    <option value="">Chọn địa chỉ đã lưu</option>
                    {addresses.map((address) => (
                      <option key={address.id} value={address.id}>
                        {address.label || address.receiver_name}
                        {address.isDefault ? ' · Mặc định' : ''}
                      </option>
                    ))}
                  </select>
                </div>
              )}
            </div>
            <div className="receiver-fields">
              {fields.map((field) => (
                <div
                  className={`checkout-field field-${field.key}`}
                  key={field.key}
                >
                  <label htmlFor={field.key}>
                    {field.label} <span aria-hidden="true">*</span>
                  </label>
                  {field.key === 'province' ? (
                    <select
                      id={field.key}
                      name={field.key}
                      required
                      autoComplete={field.autocomplete}
                      value={receiver.province}
                      disabled={busy}
                      aria-invalid={!!errors.province}
                      aria-describedby={errors.province ? 'province-error' : undefined}
                      onChange={(event) => {
                        const province = event.target.value;
                        setReceiver({ ...receiver, province, ward: '' });
                        setErrors({ ...errors, province: undefined, ward: undefined });
                      }}
                    >
                      <option value="">Chọn tỉnh hoặc thành phố</option>
                      {receiver.province && !provinceNames.includes(receiver.province) && (
                        <option value={receiver.province}>{receiver.province} (địa chỉ đã lưu)</option>
                      )}
                      {provinceNames.map((province) => (
                        <option key={province} value={province}>{province}</option>
                      ))}
                    </select>
                  ) : field.key==='ward' && storeAreas?.enabled ? (
                    <select id={field.key} name={field.key} required value={receiver.ward} disabled={busy||!receiver.province} aria-invalid={!!errors.ward} onChange={e=>{setReceiver({...receiver,ward:e.target.value});setErrors({...errors,ward:undefined});}}>
                      <option value="">Chọn phường/xã</option>
                      {(storeAreas.wards??[]).filter(w=>w[1]===storeAreas.provinces?.find(p=>p[1]===receiver.province)?.[0]).map(w=><option key={w[0]} value={w[2]}>{w[2]}</option>)}
                    </select>
                  ) : (
                  <input
                    id={field.key}
                    name={field.key}
                    required
                    type={field.key === 'receiver_phone' ? 'tel' : 'text'}
                    inputMode={field.key === 'receiver_phone' ? 'tel' : 'text'}
                    autoComplete={field.autocomplete}
                    maxLength={field.max}
                    placeholder={field.placeholder}
                    value={receiver[field.key]}
                    disabled={busy}
                    aria-invalid={!!errors[field.key]}
                    aria-describedby={
                      errors[field.key] ? `${field.key}-error` : undefined
                    }
                    onChange={(event) => {
                      setReceiver({
                        ...receiver,
                        [field.key]: event.target.value,
                      });
                      setErrors({ ...errors, [field.key]: undefined });
                    }}
                  />
                  )}
                  {errors[field.key] && (
                    <p className="field-error" id={`${field.key}-error`}>
                      {errors[field.key]}
                    </p>
                  )}
                </div>
              ))}
              {live && (
                <div className="checkout-field field-shipping_method">
                  <label htmlFor="shipping_method">
                    Phương thức giao hàng <span aria-hidden="true">*</span>
                  </label>
                  <select
                    id="shipping_method"
                    name="shipping_method"
                    value={shippingMethod}
                    required
                    disabled={busy}
                    aria-invalid={!!errors.shipping_method}
                    aria-describedby={errors.shipping_method ? 'shipping-method-error' : undefined}
                    onChange={(event) => {
                      setShippingMethod(event.target.value);
                      setErrors((current) => ({ ...current, shipping_method: undefined }));
                    }}
                  >
                    <option value="">Chọn phương thức giao hàng</option>
                    {shippingMethods.map((method) => (
                      <option key={method.value} value={method.value}>{method.label}</option>
                    ))}
                  </select>
                  {errors.shipping_method && (
                    <p className="field-error" id="shipping-method-error">{errors.shipping_method}</p>
                  )}
                </div>
              )}
              <div className="checkout-field field-customer_note">
                <label htmlFor="customer_note">
                  Ghi chú <span>(không bắt buộc)</span>
                </label>
                <textarea
                  id="customer_note"
                  name="customer_note"
                  maxLength={2000}
                  rows={4}
                  placeholder="Lưu ý về địa chỉ hoặc thời gian nhận hàng…"
                  value={receiver.customer_note}
                  disabled={busy}
                  aria-invalid={!!errors.customer_note}
                  aria-describedby={
                    errors.customer_note ? 'customer_note-error' : undefined
                  }
                  onChange={(event) => {
                    setReceiver({
                      ...receiver,
                      customer_note: event.target.value,
                    });
                    setErrors({ ...errors, customer_note: undefined });
                  }}
                />
                {errors.customer_note && (
                  <p className="field-error" id="customer_note-error">
                    {errors.customer_note}
                  </p>
                )}
              </div>
            </div>
            <p className="checkout-help">
              Chọn tỉnh hoặc thành phố rồi nhập phường, xã và địa chỉ.
            </p>
          </section>
          <aside
            id="checkout-summary"
            tabIndex={-1}
            className="checkout-summary"
            aria-labelledby="checkout-summary-title"
          >
            <h2 id="checkout-summary-title">Đơn hàng của bạn</h2>
            <OrderItems items={quote ? displayLines(quote.items) : items} />
            <Link className="text-link" href="/gio-hang">
              ← Chỉnh sửa giỏ hàng
            </Link>
            {blocked && (
              <p className="cart-warning" role="alert">
                {rows
                  .filter((row) => row.reason)
                  .map(
                    (row) =>
                      `${row.product?.name ?? 'Sản phẩm'}: ${row.reason}`,
                  )
                  .join('. ')}
                . Vui lòng chỉnh sửa giỏ trước khi đặt.
              </p>
            )}
            <dl className="checkout-totals">
              {discount > 0 && <div>
                <dt>Tạm tính</dt>
                <dd>{formatPrice(quote?.subtotal ?? total)}</dd>
              </div>}
              {live && <div>
                <dt>Phương thức giao hàng</dt>
                <dd>{quote?.shipping_method_label
                  ?? shippingMethods.find((method) => method.value === shippingMethod)?.label
                  ?? 'Chưa chọn'}</dd>
              </div>}
              <div>
                <dt>Phí giao hàng</dt>
                <dd>{quote?.shipping_fee_status==='final'&&quote.shipping_fee!==null?formatPrice(quote.shipping_fee):storeAreas?.enabled?'Chờ kiểm tra phí giao':'Shop sẽ liên hệ chốt phí giao'}</dd>
              </div>
              {discount > 0 && <div>
                <dt>Giảm giá</dt>
                <dd>−{formatPrice(discount)}</dd>
              </div>}
              <div className="checkout-total">
                <dt>{priceLabel}</dt>
                <dd>{formatPrice(quote?.total ?? total)}</dd>
              </div>
            </dl>
            <p className="checkout-help">
              Đơn mới chưa giữ hàng. Shop sẽ kiểm tra tồn kho khi xác nhận.
            </p>
            {live ? (
              <div className="checkout-field">
                {accountReady && (user ? (
                  <>
                    <label htmlFor="coupon">Mã ưu đãi</label>
                    <input
                  id="coupon"
                  value={coupon}
                  maxLength={50}
                  disabled={busy}
                  onChange={(e) => {
                    setCoupon(e.target.value);
                    setQuote(null);
                  }}
                    />
                    {user.email_verified === false && (
                      <p className="checkout-help">
                        Cần <Link className="text-link" href="/tai-khoan">xác minh email</Link> trước khi dùng mã ưu đãi.
                      </p>
                    )}
                  </>
                ) : (
                  <Link className="text-link" href="/tai-khoan/dang-nhap?from=checkout">
                    Đăng nhập để dùng mã ưu đãi
                  </Link>
                ))}
                {quote && (
                  <p role="status">
                    Kiểm tra thông tin rồi xác nhận đặt hàng. Nếu sửa thông tin, bạn cần kiểm tra đơn lại.
                  </p>
                )}
              </div>
            ) : (
              <div className="checkout-preview">
                Đây là đơn minh họa, chưa gửi đến shop.
              </div>
            )}
            {error && !hasPending && (
              <p className="field-error checkout-error" role="alert">
                {error}
              </p>
            )}
            <button
              className="button checkout-submit"
              type="submit"
              disabled={busy || blocked || (live&&!storeAreas)}
            >
              {busy
                ? 'Đang xử lý…'
                : live
                  ? quote
                    ? 'Xác nhận đặt hàng'
                    : 'Kiểm tra đơn hàng'
                  : 'Đặt hàng minh họa'}
            </button>
          </aside>
        </form>
      )}
    </div>
  );
}
