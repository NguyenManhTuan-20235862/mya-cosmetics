'use client';
import '@/styles/checkout.css';
import Link from 'next/link';
import { useEffect,useState,useRef } from 'react';
import { api } from '@/lib/api';
import { formatPrice } from '@/lib/catalog';
import { displayLines,orderStatus,type StoreOrder } from '@/types/storefront';
import { OrderItems } from './order-items';
import { useAccountPreview } from '../account/account-context';
import { ReviewForm as ReviewFormFields } from '../products/review-form';
export function LiveOrder({id,success=false}:{id:string;success?:boolean}){
  const [order,setOrder]=useState<StoreOrder|null>(null);const [error,setError]=useState('');const [reload,setReload]=useState(0);
  const {user}=useAccountPreview();const [cancelling,setCancelling]=useState(false),[cancelError,setCancelError]=useState('');const cancelKey=useRef<string|null>(null);
  async function cancel(){if(!order?.version||!order.can_cancel||cancelling)return;setCancelling(true);setCancelError('');try{const key='mya.cancel.'+order.id;cancelKey.current??=sessionStorage.getItem(key)||crypto.randomUUID();sessionStorage.setItem(key,cancelKey.current);const r=await api<{data:StoreOrder}>(`orders/${encodeURIComponent(order.id)}/cancel`,{method:'POST',body:JSON.stringify({request_key:cancelKey.current,expected_version:order.version})});setOrder(r.data);if(!r.data.can_cancel)sessionStorage.removeItem(key);}catch(e){setCancelError(e instanceof Error?e.message:'Chưa xác minh được kết quả hủy.');}finally{setCancelling(false);}}
  useEffect(()=>{let active=true;setError('');api<{data:StoreOrder}>(`orders/${encodeURIComponent(id)}`).then(r=>{if(active)setOrder(r.data);}).catch(e=>{if(active)setError(e.message);});return()=>{active=false;};},[id,reload]);
  if(error)return <section className="container checkout-page"><h2>Chưa thể xem đơn</h2><p role="alert">{error}</p><p>Đơn khách vãng lai chỉ xem được trong trình duyệt đã đặt, trong 7 ngày. Đăng nhập không tự nhận đơn guest.</p><button className="button" onClick={()=>setReload(r=>r+1)}>Thử lại</button></section>;
  if(!order)return <p className="container" role="status">Đang tải đơn hàng…</p>;
  return <div className="container checkout-page"><section className="success-heading"><p className="eyebrow">MYA / {orderStatus[order.status] ?? order.status}</p><h1>{success ? 'Đã nhận yêu cầu đặt hàng' : 'Chi tiết đơn hàng'}</h1>{(order.status === 'new'||order.status==='PENDING_CONFIRMATION') && <p>{order.shipping_fee === null
    ? 'Shop sẽ liên hệ qua số điện thoại bạn cung cấp để báo phí giao và xác nhận đơn.'
    : 'Shop sẽ liên hệ qua số điện thoại bạn cung cấp để xác nhận đơn.'}</p>}<div className="success-code"><span>MÃ ĐƠN</span><strong>{order.order_code}</strong></div><p>{new Date(order.created_at).toLocaleString('vi-VN')}</p></section><div className="checkout-layout"><section className="receiver-section"><h2>Thông tin nhận hàng</h2><p>{order.receiver_name}<br/>{order.receiver_phone}<br/>{order.shipping_address.street}, {order.shipping_address.ward}, {order.shipping_address.province}</p>{order.customer_note && <p>Ghi chú: {order.customer_note}</p>}<h3>Lịch sử trạng thái</h3>{order.history.map((h,i)=><p key={i}>{orderStatus[h.status] ?? h.status} · {new Date(h.created_at).toLocaleString('vi-VN')}</p>)}{order.can_cancel&&<button type="button" className="button" disabled={cancelling} onClick={()=>void cancel()}>{cancelling?'Đang kiểm tra…':'Hủy đơn'}</button>}{cancelError&&<p role="alert">{cancelError}</p>}{order.version&&!order.can_cancel&&order.status!=='CANCELLED'&&<p>Liên hệ shop để hủy đơn.</p>}{(order.status==='delivered'||order.status==='DELIVERED') && user && <ReviewForm order={order}/>}<div className="success-actions">{success && user && <Link className="button" href={`/tai-khoan/don-hang/${order.id}`}>Theo dõi đơn hàng</Link>}<Link className={success && user ? "text-link" : "button"} href="/products">Tiếp tục mua sắm ↗</Link></div></section><section className="checkout-summary" aria-label="Tóm tắt đơn hàng"><h2>Tóm tắt đơn hàng</h2><OrderItems items={displayLines(order.items)}/><dl className="checkout-totals"><div><dt>Tạm tính</dt><dd>{formatPrice(order.subtotal)}</dd></div><div><dt>Giảm giá</dt><dd>{formatPrice(order.discount_amount)}</dd></div>{order.shipping_method_label && <div><dt>Phương thức giao hàng</dt><dd>{order.shipping_method_label}</dd></div>}<div><dt>Phí giao hàng</dt><dd>{order.shipping_fee===null ? 'Chờ shop chốt' : formatPrice(order.shipping_fee)}</dd></div><div className="checkout-total"><dt>{order.shipping_fee===null ? 'Tiền hàng, chưa gồm phí giao' : 'Tổng tiền'}</dt><dd>{formatPrice(order.total)}</dd></div></dl></section></div></div>;
}
function ReviewForm({order}:{order:StoreOrder}){
  const products=Array.from(new Map(order.items.map(i=>[i.product_id,{id:i.product_id,name:i.product_name}])).values());
  return <section className="order-review"><h3>Đánh giá sản phẩm đã mua</h3><ReviewFormFields orderId={order.id} products={products}/></section>;
}
