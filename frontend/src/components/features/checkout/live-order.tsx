'use client';
import '@/styles/checkout.css';
import Link from 'next/link';
import { useEffect,useState } from 'react';
import { api } from '@/lib/api';
import { formatPrice } from '@/lib/catalog';
import { displayLines,orderStatus,type StoreOrder } from '@/types/storefront';
import { OrderItems } from './order-items';
import { useAccountPreview } from '../account/account-context';
export function LiveOrder({id,success=false}:{id:string;success?:boolean}){
  const [order,setOrder]=useState<StoreOrder|null>(null);const [error,setError]=useState('');const [reload,setReload]=useState(0);
  const {user}=useAccountPreview();
  useEffect(()=>{let active=true;setError('');api<{data:StoreOrder}>(`orders/${encodeURIComponent(id)}`).then(r=>{if(active)setOrder(r.data);}).catch(e=>{if(active)setError(e.message);});return()=>{active=false;};},[id,reload]);
  if(error)return <section className="container checkout-page"><h2>Chưa thể xem đơn</h2><p role="alert">{error}</p><p>Đơn khách vãng lai chỉ xem được trong trình duyệt đã đặt, trong 30 ngày. Đăng nhập không tự nhận đơn guest.</p><button className="button" onClick={()=>setReload(r=>r+1)}>Thử lại</button></section>;
  if(!order)return <p className="container" role="status">Đang tải đơn hàng…</p>;
  return <div className="container checkout-page"><section className="success-heading"><p className="eyebrow">MYA / {orderStatus[order.status] ?? order.status}</p><h1>{success ? 'Đã nhận yêu cầu đặt hàng' : 'Chi tiết đơn hàng'}</h1>{order.status === 'new' && <p>{order.shipping_fee === null
    ? 'Shop sẽ liên hệ qua số điện thoại bạn cung cấp để báo phí giao và xác nhận đơn.'
    : 'Shop sẽ liên hệ qua số điện thoại bạn cung cấp để xác nhận đơn.'}</p>}<div className="success-code"><span>MÃ ĐƠN</span><strong>{order.order_code}</strong></div><p>{new Date(order.created_at).toLocaleString('vi-VN')}</p></section><div className="checkout-layout"><section className="receiver-section"><h2>Thông tin nhận hàng</h2><p>{order.receiver_name}<br/>{order.receiver_phone}<br/>{order.shipping_address.street}, {order.shipping_address.ward}, {order.shipping_address.province}</p>{order.customer_note && <p>Ghi chú: {order.customer_note}</p>}<h3>Lịch sử trạng thái</h3>{order.history.map((h,i)=><p key={i}>{orderStatus[h.status] ?? h.status} · {new Date(h.created_at).toLocaleString('vi-VN')}</p>)}{order.status==='delivered' && user && <ReviewForm order={order}/>}<div className="success-actions">{success && user && <Link className="button" href={`/tai-khoan/don-hang/${order.id}`}>Theo dõi đơn hàng</Link>}<Link className={success && user ? "text-link" : "button"} href="/products">Tiếp tục mua sắm ↗</Link></div></section><section className="checkout-summary" aria-label="Tóm tắt đơn hàng"><h2>Tóm tắt đơn hàng</h2><OrderItems items={displayLines(order.items)}/><dl className="checkout-totals"><div><dt>Tạm tính</dt><dd>{formatPrice(order.subtotal)}</dd></div><div><dt>Giảm giá</dt><dd>{formatPrice(order.discount_amount)}</dd></div><div><dt>Phí giao hàng</dt><dd>{order.shipping_fee===null ? 'Chờ shop chốt' : formatPrice(order.shipping_fee)}</dd></div><div className="checkout-total"><dt>{order.shipping_fee===null ? 'Tiền hàng, chưa gồm phí giao' : 'Tổng tiền'}</dt><dd>{formatPrice(order.total)}</dd></div></dl></section></div></div>;
}
function ReviewForm({order}:{order:StoreOrder}){
  const [notice,setNotice]=useState('');const [busy,setBusy]=useState(false);
  return <form onSubmit={async e=>{e.preventDefault();setBusy(true);const f=new FormData(e.currentTarget);try{const r=await api<{message:string}>(`customer/orders/${order.id}/reviews`,{method:'POST',body:JSON.stringify({product_id:f.get('product_id'),rating:Number(f.get('rating')),content:f.get('content')})});setNotice(r.message);}catch(e){setNotice(e instanceof Error ? e.message : 'Không thể gửi đánh giá.');}finally{setBusy(false);}}}><h3>Đánh giá sản phẩm đã mua</h3><div className="checkout-field"><select name="product_id">{Array.from(new Map(order.items.map(i=>[i.product_id,i])).values()).map(i=><option key={i.product_id} value={i.product_id}>{i.product_name}</option>)}</select><select name="rating" defaultValue="5">{[5,4,3,2,1].map(n=><option key={n} value={n}>{n} sao</option>)}</select><textarea name="content" maxLength={2000} placeholder="Chia sẻ trải nghiệm"/></div><button className="button" disabled={busy}>Gửi đánh giá</button><p role="status">{notice}</p></form>;
}
