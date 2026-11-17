'use client';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import type { ReactNode } from 'react';
import { Icon } from '@/components/ui/icon';
import { accountAuthHref, accountSection, accountSections } from '@/lib/account-navigation';
import { useAccountPreview } from './account-context';

const accountHome = '/tai-khoan';
const authPages = new Set(['/tai-khoan/dang-nhap', '/tai-khoan/dang-ky', '/tai-khoan/quen-mat-khau', '/tai-khoan/dat-lai-mat-khau', '/tai-khoan/xac-minh-email']);
const navigation = [[accountHome, 'Tổng quan'], ...accountSections.map(([href, section]) => [href, section.label])];

export function AccountFrame({ children }: { children: ReactNode }) {
  const path = usePathname();
  const { demo, ready, enterDemo, exitDemo, message, live, user } = useAccountPreview();
  const canViewAccount = live ? Boolean(user) : demo;
  const overview = path === accountHome;
  const authPage = authPages.has(path);
  const section = accountSection(path);
  const guestDestination = section ? path : null;
  const showNavigation = ready && canViewAccount && (!overview || !live);

  return <div className={`container account-page${authPage ? ' account-page--auth' : ''}`}>
    <nav className="breadcrumb" aria-label="Đường dẫn tài khoản">
      <Link href="/">Trang chủ</Link>
      <span aria-hidden="true">/</span>
      {overview ? <span aria-current="page">Tài khoản</span> : <Link href={accountHome}>Tài khoản</Link>}
    </nav>
    {!authPage && <div className="account-heading">
      <h1>{section && !canViewAccount && ready ? section[1].label : 'Tài khoản'}</h1>
    </div>}
    {message && <p className="account-status" role="status">{message}</p>}
    {authPage ? children : <div className={showNavigation ? 'account-layout' : 'account-layout account-layout--single'}>
      {showNavigation && <aside className="account-nav">
        <nav aria-label="Điều hướng tài khoản">
          {navigation.map(([href, label]) => <Link key={href} href={href} aria-current={(section?.[0] ?? path) === href ? 'page' : undefined}>
            {label}<Icon name="chevron" />
          </Link>)}
        </nav>
        <button type="button" className="text-link account-signout" onClick={exitDemo}>Đăng xuất</button>
      </aside>}
      <div className="account-content">
        {!ready ? <p role="status">Đang tải tài khoản…</p> : canViewAccount ? children : <section className="account-welcome" aria-label="Truy cập tài khoản">
          <p>{section?.[1].prompt ?? 'Đăng nhập để theo dõi đơn hàng, lưu địa chỉ và sản phẩm yêu thích.'}</p>
          <div className="guest-account-actions">
            <Link className="button" href={accountAuthHref('login', guestDestination)}>Đăng nhập</Link>
            <Link className="button guest-account-secondary" href={accountAuthHref('register', guestDestination)}>Tạo tài khoản</Link>
          </div>
          <p>Bạn vẫn có thể đặt hàng mà không cần đăng nhập.</p>
          {!live && <button type="button" className="text-link account-signout" onClick={enterDemo}>Xem tài khoản minh họa</button>}
        </section>}
      </div>
    </div>}
  </div>;
}
