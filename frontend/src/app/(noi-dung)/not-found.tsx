import Link from 'next/link';
import { ContentBreadcrumb, ContentHeading } from '@/components/features/content/content-ui';
export default function ContentNotFound() {
  return <div className="container content-page"><ContentBreadcrumb label="Không tìm thấy bài viết" /><ContentHeading title="Bài viết này chưa có ở đây." description="Đường dẫn không tồn tại trong bản xem trước. Bạn có thể quay lại cẩm nang để khám phá các bài mẫu." eyebrow="MYA / 404" /><Link className="button" href="/bai-viet">Quay lại bài viết ↗</Link></div>;
}
