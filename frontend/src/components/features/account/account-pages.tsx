'use client';
import Link from 'next/link';
import { useState } from 'react';
import { useAccountPreview } from './account-context';
import { useCart } from '../cart/cart-context';
import { ProductCard } from '../products/product-card';
import { AddToCart } from '../cart/add-to-cart';
import { FavoriteButton } from './favorite-button';
import type { Product } from '@/types/catalog';
import { LiveOverview,LiveOrders,LiveWishlist } from './live-account-pages';
export function AccountOverview() {
  const {live}=useAccountPreview();return live ? <LiveOverview/> : <PreviewOverview/>;
}
function PreviewOverview() {
  const { addresses, wishlist } = useAccountPreview();
  return <section><p className="eyebrow">HELLO / DEMO</p><h2>Chào khách trải nghiệm.</h2><p className="account-copy">Đây là hồ sơ cố định dùng để duyệt giao diện, chưa phải danh tính đã được xác thực.</p><dl className="success-contact"><div><dt>Tên hiển thị minh họa</dt><dd>Khách trải nghiệm Mya</dd></div><div><dt>Email minh họa</dt><dd>demo@example.test</dd></div></dl><div className="account-shortcuts"><Link href="/tai-khoan/don-hang"><strong>Đơn hàng</strong><span>Chưa kết nối dữ liệu thật ↗</span></Link><Link href="/tai-khoan/dia-chi"><strong>{addresses.length} địa chỉ</strong><span>Lưu trong phiên demo ↗</span></Link><Link href="/tai-khoan/yeu-thich"><strong>{wishlist.length} yêu thích</strong><span>Lựa chọn trong tab ↗</span></Link></div><h3>Đơn gần đây</h3><p className="cart-help">Chưa có lịch sử mua hàng được kết nối. Đơn guest DEMO ở bước đặt hàng không được tự liên kết với hồ sơ này.</p></section>;
}
export function AccountOrders({ detail = false }: { detail?: boolean }) {
  const {live}=useAccountPreview();if(live)return <LiveOrders detail={detail}/>;
  return <section><p className="eyebrow">YOUR ORDERS</p><h2>{detail ? 'Chưa tìm thấy đơn thuộc tài khoản' : 'Đơn hàng của tôi'}</h2><div className="account-empty"><h3>{detail ? 'Chi tiết đơn chưa được kết nối' : 'Chưa có đơn hàng để hiển thị'}</h3><p>API lịch sử đơn khách hàng chưa triển khai. Không hiển thị đơn guest DEMO, đơn quản trị hoặc lịch sử mua giả tại đây.</p><Link className="button" href={detail ? '/tai-khoan/don-hang' : '/products'}>{detail ? 'Quay lại đơn hàng' : 'Khám phá sản phẩm ↗'}</Link></div></section>;
}
function WishlistProduct({ product }: { product: Product }) {
  const variants = product.variants.filter(variant => variant.is_active);
  const [id, setId] = useState('');
  const variant = variants.find(row => row.id === id);
  return <div className="wishlist-product"><ProductCard product={product} /><label htmlFor={`wish-${product.id}`}>Chọn phiên bản để thêm vào giỏ</label><select id={`wish-${product.id}`} value={id} onChange={event => setId(event.target.value)}><option value="">Chọn màu / quy cách</option>{variants.map(row => <option key={row.id} value={row.id}>{row.name}{row.stock_status === 'out' ? ' · Hết hàng' : row.stock_status === null ? ' · Chưa xác định tồn' : ''}</option>)}</select>{variant && <AddToCart key={variant.id} variant={variant} />}</div>;
}
export function AccountWishlist() {
  const {live:liveMode}=useAccountPreview();if(liveMode)return <LiveWishlist/>;return <PreviewWishlist/>;
}
function PreviewWishlist() {
  const { wishlist,wishlistProducts,live } = useAccountPreview(); const cart = useCart();const products=live ? wishlistProducts ?? []:cart.products;
  return <section><p className="eyebrow">SAVED COLOURS</p><h2>Sản phẩm yêu thích</h2><p className="account-copy">Lưu theo sản phẩm. Chọn phiên bản trước khi thêm vào giỏ.</p>{!wishlist.length ? <div className="account-empty"><h3>Chưa có lựa chọn yêu thích</h3><p>Nhấn biểu tượng trái tim trên thẻ hoặc trang chi tiết để lưu một sản phẩm.</p><Link className="button" href="/products">Khám phá sản phẩm ↗</Link></div> : <div className="wishlist-grid">{wishlist.map(id => { const product = products.find(row => row.id === id && row.is_active && row.category.is_active && row.variants.some(variant => variant.is_active)); return product ? <WishlistProduct key={id} product={product} /> : <div className="account-empty" key={id}><p>Sản phẩm không còn khả dụng.</p><FavoriteButton id={id} name="sản phẩm không còn khả dụng" /></div>; })}</div>}</section>;
}
