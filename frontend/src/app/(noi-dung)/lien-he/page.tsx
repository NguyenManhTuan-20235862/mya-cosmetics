import Link from 'next/link';
import { ContentBreadcrumb, ContentHeading } from '@/components/features/content/content-ui';
import { ContactForm } from '@/components/features/content/contact-form';
export const metadata = { title: 'Tư vấn & liên hệ — Mya Cosmetics' };
export default function ContactPage() {
  return <div className="container content-page"><ContentBreadcrumb label="Tư vấn & liên hệ" /><ContentHeading title="Một câu hỏi nhỏ. Một lựa chọn rõ hơn." description="Không gian dành cho câu hỏi về trang điểm và sản phẩm. Gửi yêu cầu để shop hỗ trợ bạn." eyebrow="LET’S TALK / MYA" /><div className="contact-layout"><aside><p className="eyebrow">THÔNG TIN CỬA HÀNG</p><h2>Mình có thể giúp bạn tìm hiểu.</h2><p>Số điện thoại, email, địa chỉ và giờ hỗ trợ chính thức chưa được cung cấp. Các thông tin này sẽ được cập nhật sau khi xác nhận.</p><div className="contact-support-links"><Link href="/chinh-sach-giao-hang">Thông tin giao hàng ↗</Link><Link href="/chinh-sach-doi-tra">Thông tin đổi trả ↗</Link><Link href="/bai-viet">Cẩm nang trang điểm ↗</Link></div></aside><ContactForm /></div></div>;
}
