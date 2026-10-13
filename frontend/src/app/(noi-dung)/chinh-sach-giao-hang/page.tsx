import { PolicyPage } from '@/components/features/content/content-ui';
import { shippingSections } from '@/data/content-preview';
export const metadata = { title: 'Chính sách giao hàng — Mya Cosmetics' };
export default function ShippingPage() { return <PolicyPage type="shipping" sections={shippingSections} />; }
