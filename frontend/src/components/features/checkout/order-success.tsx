'use client';
import '@/styles/checkout.css';
import Link from 'next/link';
import { useEffect, useState } from 'react';
import { ORDER_PREVIEW_KEY, readOrderPreview, type OrderPreview } from '@/lib/checkout';
import { formatPrice } from '@/lib/catalog';
import { OrderItems } from './order-items';
import { useSearchParams } from 'next/navigation';
import { useCart } from '../cart/cart-context';
import { LiveOrder } from './live-order';
import { Icon } from '@/components/ui/icon';
export function OrderSuccess() { const {live}=useCart();const params=useSearchParams(); return live ? <LiveOrder id={params.get('order') ?? ''} success/> : <PreviewOrderSuccess/>; }
function PreviewOrderSuccess() {
  const [order, setOrder] = useState<OrderPreview | null>(null);
  const [ready, setReady] = useState(false);
  const [notice, setNotice] = useState('');
  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;
    try {
      const saved = readOrderPreview(sessionStorage.getItem(ORDER_PREVIEW_KEY), Date.now());
      setOrder(saved);
      if (!saved) sessionStorage.removeItem(ORDER_PREVIEW_KEY);
      else timer = setTimeout(() => { try { sessionStorage.removeItem(ORDER_PREVIEW_KEY); } catch { /* Expired data must still disappear from the UI. */ } setOrder(null); setNotice('Bản minh họa đã hết thời hạn lưu.'); }, Math.max(0, saved.expiresAt - Date.now()));
    } catch { setNotice('Không thể đọc bản minh họa đã lưu trong tab này.'); }
    setReady(true);
    return () => { if (timer) clearTimeout(timer); };
  }, []);
  if (!ready) return <div className="container checkout-page"><p role="status">Đang tải bản minh họa…</p></div>;
  if (!order) return <div className="container checkout-page"><section className="cart-empty"><h1>Chưa có đơn minh họa để xem</h1><p>{notice || 'Bản ghi không tồn tại, không hợp lệ hoặc đã hết hạn. Trang này không tạo đơn khi mở hoặc tải lại.'}</p><Link className="button" href="/products">Tiếp tục mua sắm ↗</Link><Link className="text-link" href="/gio-hang">Xem giỏ hàng</Link></section></div>;
  return <div className="container checkout-page"><section className="success-heading"><span className="success-icon"><Icon name="check" width="34" height="34" /></span><p className="eyebrow">YOUR EVERYDAY EDIT / DEMO</p><h1>Đặt hàng minh họa <em>thành công.</em></h1><p>Cảm ơn bạn đã trải nghiệm Mya. Bản minh họa đã được lưu trong tab này.</p><p className="success-disclosure">Chưa gửi đến shop, chưa tạo đơn trong admin và chưa giữ hàng.</p><div className="success-code"><span>MÃ ĐƠN MINH HỌA</span><strong>{order.code}</strong></div><p className="checkout-help">Trạng thái mô phỏng: Mới · Chưa xác nhận<br />{new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(order.createdAt)} (theo đồng hồ trình duyệt)</p></section><div className="checkout-layout success-layout"><section className="receiver-section"><p className="eyebrow">THÔNG TIN BẠN ĐÃ NHẬP</p><h2>Thông tin nhận hàng</h2><dl className="success-contact"><div><dt>Người nhận</dt><dd>{order.receiver.receiver_name}</dd></div><div><dt>Số điện thoại</dt><dd>{order.receiver.receiver_phone}</dd></div><div><dt>Địa chỉ</dt><dd>{order.receiver.street}, {order.receiver.ward}, {order.receiver.province}</dd></div>{order.receiver.customer_note && <div><dt>Ghi chú</dt><dd>{order.receiver.customer_note}</dd></div>}</dl><p className="checkout-help">Bản ghi này hết hạn sau 30 phút kể từ khi tạo. Khi nối hệ thống thật, shop mới có thể tiếp nhận và xử lý đơn.</p><div className="success-actions"><Link className="button" href="/products">Tiếp tục mua sắm ↗</Link><button className="text-link" onClick={() => { try { sessionStorage.removeItem(ORDER_PREVIEW_KEY); setOrder(null); setNotice('Đã xóa bản minh họa trong tab này.'); } catch { setNotice('Không thể xóa bản minh họa.'); } }}>Xóa bản minh họa đã lưu</button></div>{notice && <p role="status">{notice}</p>}</section><section className="checkout-summary"><p className="eyebrow">LỰA CHỌN ĐÃ LƯU</p><h2>Tóm tắt bản minh họa</h2><OrderItems items={order.items} /><dl className="checkout-totals"><div><dt>Tạm tính</dt><dd>{formatPrice(order.subtotal)}</dd></div><div><dt>Phí vận chuyển</dt><dd>Chưa xác định</dd></div><div className="checkout-total"><dt>Tổng tiền dự kiến</dt><dd>{formatPrice(order.total)}</dd></div></dl><p className="checkout-help">Giá, tên và số lượng là snapshot tại thời điểm tạo bản minh họa. Tổng dự kiến chưa bao gồm phí giao hàng.</p></section></div></div>;
}
