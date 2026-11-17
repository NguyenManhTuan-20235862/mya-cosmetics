import type { ReactNode } from 'react';
import '@/styles/account.css';
import { CheckoutShell } from '@/components/features/checkout/checkout-shell';
import { AccountFrame } from '@/components/features/account/account-frame';
export const metadata = { title: 'Tài khoản — Mya Cosmetics', robots: { index: false, follow: false } };
export default function Layout({ children }: { children: ReactNode }) { return <CheckoutShell notice="Bản xem trước / Tài khoản minh họa · Chưa xác thực hoặc đồng bộ dữ liệu thật"><AccountFrame>{children}</AccountFrame></CheckoutShell>; }
