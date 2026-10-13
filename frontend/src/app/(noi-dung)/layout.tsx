import type { ReactNode } from 'react';
import '@/styles/content.css';
import { CheckoutShell } from '@/components/features/checkout/checkout-shell';
export default function ContentLayout({ children }: { children: ReactNode }) {
  return <CheckoutShell notice="Bản xem trước / Nội dung minh họa · Chính sách & thông tin cửa hàng cần xác nhận">{children}</CheckoutShell>;
}
