import { Suspense } from 'react';
import { OrderSuccess } from '@/components/features/checkout/order-success';
import { CheckoutShell } from '@/components/features/checkout/checkout-shell';
export const metadata = { title: 'Kết quả đặt hàng — Mya Cosmetics' };
export default function Page() { return <CheckoutShell><Suspense fallback={<p>Đang tải đơn…</p>}><OrderSuccess /></Suspense></CheckoutShell>; }
