'use client';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import type { ReactNode } from 'react';
import { Icon } from '@/components/ui/icon';
import { accountAuthHref, accountSection, accountSections } from '@/lib/account-navigation';
import { useAccountPreview } from './account-context';

const accountHome = '/tai-khoan';
const authPages = new Set(['/tai-khoan/dang-nhap', '/tai-khoan/dang-ky', '/tai-khoan/quen-mat-khau', '/tai-khoan/dat-lai-mat-khau', '/tai-khoan/xac-minh-email']);
const navigation = [
  [accountHome, 'Tổng quan'],
  ...accountSections.map(([href, section]) => [href, href === '/tai-khoan/don-hang' ? 'Đơn hàng của tôi' : section.label]),
];

export function AccountFrame({ children }: { children: ReactNode }) {
  const path = usePathname();
  const { demo, ready, enterDemo, exitDemo, message, live, user } = useAccountPreview();
  const canViewAccount = live ? Boolean(user) : demo;
  const overview = path === accountHome;
  const authPage = authPages.has(path);
  const section = accountSection(path);
  const guestDestination = section ? path : null;

  return <div className={`container account-page${authPage ? ' account-page--auth' : ''}`}>
    <nav className="breadcrumb" aria-label="Đường dẫn tài khoản">
      <Link href="/">Trang chủ</Link>
      <span aria-hidden="true">/</span>
      {overview ? <span aria-current="page">Tài khoản</span> : <Link href={accountHome}>Tài khoản</Link>}
    </nav>
    {!authPage && <div className="account-heading">
      <p className="eyebrow">TÀI KHOẢN CỦA BẠN</p>
      <h1>Góc riêng <em>của bạn.</em></h1>
      <p>Hồ sơ, đơn hàng và những lựa chọn của bạn.</p>
    </div>}
    {message && <p className="account-status" role="status">{message}</p>}
    {authPage ? children : <div className={`account-layout${ready && !canViewAccount ? ' account-layout--guest' : ''}`}>
      <aside className="account-nav">
        <p className="eyebrow">MYA / TÀI KHOẢN</p>
        <nav aria-label="Điều hướng tài khoản">
          {navigation.map(([href, label]) => <Link key={href} href={href} aria-current={(section?.[0] ?? path) === href ? 'page' : undefined}>
            {label}<Icon name="chevron" />
          </Link>)}
        </nav>
        {ready && (canViewAccount
          ? <button type="button" className="text-link account-signout" onClick={exitDemo}>Đăng xuất</button>
          : <Link className="text-link account-signout" href={accountAuthHref('login', guestDestination)}>Đăng nhập / Đăng ký</Link>)}
        <p className="cart-help">Đơn đặt khi chưa đăng nhập sẽ không xuất hiện trong lịch sử tài khoản.</p>
      </aside>
      <div className="account-content">
        {!ready ? <p role="status">Đang tải tài khoản…</p> : canViewAccount ? children : <section className="account-welcome" aria-label="Truy cập tài khoản">
          <h2>Đăng nhập để quản lý tài khoản</h2>
          <p>{section?.[1].prompt ?? 'Đăng nhập để xem đơn của bạn, lưu địa chỉ và yêu thích.'}</p>
          {!live && <button type="button" className="button" onClick={enterDemo}>Xem tài khoản minh họa</button>}
          <div className="guest-account-actions">
            <Link className="button" href={accountAuthHref('login', guestDestination)}>Đăng nhập</Link>
            <Link className="text-link account-signout" href={accountAuthHref('register', guestDestination)}>Tạo tài khoản</Link>
          </div>
          <p className="cart-help">Bạn vẫn có thể đặt hàng mà không cần đăng nhập.</p>
        </section>}
      </div>
    </div>}
  </div>;
}
