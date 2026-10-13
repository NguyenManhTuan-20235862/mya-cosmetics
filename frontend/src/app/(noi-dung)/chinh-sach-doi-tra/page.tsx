import { PolicyPage } from '@/components/features/content/content-ui';
import { returnSections } from '@/data/content-preview';
export const metadata = { title: 'Chính sách đổi trả — Mya Cosmetics' };
export default function ReturnsPage() { return <PolicyPage type="returns" sections={returnSections} />; }
