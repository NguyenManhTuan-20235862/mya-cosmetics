import { CheckoutForm } from '@/components/features/checkout/checkout-form';
import { CheckoutShell } from '@/components/features/checkout/checkout-shell';
export const metadata = { title: 'Đặt hàng minh họa — Mya Cosmetics' };
export default function Page() { return <CheckoutShell><CheckoutForm /></CheckoutShell>; }
