'use client';
import Link from 'next/link';
import { Icon } from '@/components/ui/icon';
import { usePathname } from 'next/navigation';
import type { ReactNode } from 'react';
import { useAccountPreview } from './account-context';
const links = [['/tai-khoan', 'Tổng quan'], ['/tai-khoan/don-hang', 'Đơn hàng của tôi'], ['/tai-khoan/dia-chi', 'Sổ địa chỉ'], ['/tai-khoan/yeu-thich', 'Yêu thích']];
export function AccountFrame({ children }: { children: ReactNode }) {
  const path = usePathname();
  const { demo, ready, enterDemo, exitDemo, message, live, user } = useAccountPreview();
  const canViewAccount = live ? Boolean(user) : demo;
  const authPage = ['/tai-khoan/dang-nhap','/tai-khoan/dang-ky','/tai-khoan/quen-mat-khau','/tai-khoan/dat-lai-mat-khau','/tai-khoan/xac-minh-email'].includes(path);
  return <div className={`container account-page${authPage ? ' account-page--auth' : ''}`}><nav className="breadcrumb" aria-label="Breadcrumb"><Link href="/">Trang chủ</Link><span>/</span><Link href="/tai-khoan">Tài khoản</Link></nav>{!authPage && <div className="account-heading"><p className="eyebrow">TÀI KHOẢN CỦA BẠN</p><h1>Góc riêng <em>của bạn.</em></h1><p>Hồ sơ, đơn hàng và những lựa chọn của bạn.</p></div>}{message && <p className="account-status" role="status">{message}</p>}{authPage ? children : <div className={`account-layout${ready && !canViewAccount ? ' account-layout--guest' : ''}`}><aside className="account-nav"><p className="eyebrow">MYA / TÀI KHOẢN</p><nav aria-label="Điều hướng tài khoản">{links.map(([href, label]) => <Link key={href} href={href} aria-current={path === href || (href !== '/tai-khoan' && path.startsWith(`${href}/`)) ? 'page' : undefined}>{label}<Icon name="chevron" /></Link>)}</nav>{ready && canViewAccount ? <button className="text-link" onClick={exitDemo}>Đăng xuất</button> : <Link className="text-link" href="/tai-khoan/dang-nhap">Đăng nhập / Đăng ký</Link>}<p className="cart-help">Đơn đặt khi chưa đăng nhập sẽ không xuất hiện trong lịch sử tài khoản.</p></aside><div className="account-content">{!ready ? <p role="status">Đang tải tài khoản…</p> : !canViewAccount ? <section className="account-welcome"><h2>Đăng nhập để quản lý tài khoản</h2><p>Đăng nhập để xem đơn của bạn, lưu địa chỉ và yêu thích.</p>{!live && <button className="button" onClick={enterDemo}>Xem tài khoản minh họa ↗</button>}<div className="guest-account-actions"><Link className="button" href="/tai-khoan/dang-nhap">Đăng nhập</Link><Link className="text-link" href="/tai-khoan/dang-ky">Tạo tài khoản</Link></div><p className="cart-help">Bạn vẫn có thể đặt hàng mà không cần đăng nhập.</p></section> : children}</div></div>}</div>;
}
