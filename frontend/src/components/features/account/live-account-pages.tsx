'use client';
import Link from 'next/link';
import { useEffect,useState } from 'react';
import { useParams } from 'next/navigation';
import { api } from '@/lib/api';
import { formatPrice } from '@/lib/catalog';
import { type StoreOrder,orderStatus } from '@/types/storefront';
import { LiveOrder } from '../checkout/live-order';
import { useAccountPreview } from './account-context';
import { adaptProduct,type PublicProduct } from '@/lib/live-catalog';
import { WishlistProduct } from './wishlist-product';
import { FavoriteButton } from './favorite-button';
import type { Product } from '@/types/catalog';
export function LiveWishlist(){
  const {wishlist}=useAccountPreview();const signature=wishlist.join(',');const [products,setProducts]=useState<Product[]>([]);const [unavailable,setUnavailable]=useState<string[]>([]);const [page,setPage]=useState(1);const [last,setLast]=useState(1);const [ready,setReady]=useState(false);const [error,setError]=useState('');const [reload,setReload]=useState(0);
  useEffect(()=>{let active=true;setReady(false);setError('');api<{data:{products:PublicProduct[];unavailable_ids?:string[]};meta:{last_page:number}}>(`customer/wishlist?page=${page}`).then(r=>{if(active){setProducts(r.data.products.map(adaptProduct));setUnavailable(r.data.unavailable_ids??[]);setLast(r.meta.last_page);if(page>r.meta.last_page)setPage(r.meta.last_page);}}).catch(e=>{if(active)setError(e.message);}).finally(()=>{if(active)setReady(true);});return()=>{active=false;};},[page,signature,reload]);
  return <section><h2>Sản phẩm yêu thích</h2>{error ? <p role="alert">{error}<button onClick={()=>setReload(n=>n+1)}>Thử lại</button></p>:!ready ? <p role="status">Đang tải…</p>:!products.length ? <div className="account-empty"><p>Chưa có sản phẩm yêu thích đang bán.</p><Link className="button" href="/products">Khám phá sản phẩm ↗</Link></div>:<div className="wishlist-grid">{products.map(p=><WishlistProduct product={p} key={p.id}/>)}</div>}{ready&&!error&&page===1&&unavailable.length>0&&<div className="wishlist-grid">{unavailable.map(id=><div key={id} className="account-empty"><p>Sản phẩm đã lưu không còn khả dụng.</p><FavoriteButton id={id} name="sản phẩm không còn khả dụng" /></div>)}</div>}{page>1 && <button onClick={()=>setPage(n=>n-1)}>Trang trước</button>}{page<last && <button onClick={()=>setPage(n=>n+1)}>Trang sau</button>}</section>;
}
export { LiveOverview } from './account-overview';
export function LiveOrders({detail=false}:{detail?:boolean}){const params=useParams<{id?:string}>();return detail ? <LiveOrder id={params.id ?? ''}/> : <OrderList/>;}
function OrderList(){const [orders,setOrders]=useState<StoreOrder[]>([]);const [page,setPage]=useState(1);const [last,setLast]=useState(1);const [ready,setReady]=useState(false);const [error,setError]=useState('');const [reload,setReload]=useState(0);useEffect(()=>{let active=true;setReady(false);setError('');api<{data:StoreOrder[];meta:{last_page:number}}>(`customer/orders?page=${page}`).then(r=>{if(active){setOrders(r.data);setLast(r.meta.last_page);}}).catch(e=>{if(active)setError(e.message);}).finally(()=>{if(active)setReady(true);});return()=>{active=false;};},[page,reload]);return <section><h2>Đơn hàng của tôi</h2>{error ? <p role="alert">{error}<button onClick={()=>setReload(n=>n+1)}>Thử lại</button></p>:!ready ? <p role="status">Đang tải đơn…</p>:!orders.length ? <div className="account-empty"><h3>Chưa có đơn hàng</h3><Link className="button" href="/products">Khám phá sản phẩm ↗</Link></div>:orders.map(o=><article className="address-card account-order-card" key={o.id}><h3><Link href={`/tai-khoan/don-hang/${o.id}`}>{o.order_code} ↗</Link></h3><p>{orderStatus[o.status]} · {new Date(o.created_at).toLocaleDateString('vi-VN')}</p><p className="account-order-total">{formatPrice(o.total)}{o.shipping_fee===null ? ' · Chưa gồm phí giao hàng':''}</p><Link className="text-link" href={`/tai-khoan/don-hang/${o.id}`} aria-label={`Xem chi tiết đơn ${o.order_code}`}>Xem chi tiết đơn hàng ↗</Link></article>)}{page>1 && <button onClick={()=>setPage(p=>p-1)}>Trang trước</button>}{page<last && <button onClick={()=>setPage(p=>p+1)}>Trang sau</button>}</section>;}
