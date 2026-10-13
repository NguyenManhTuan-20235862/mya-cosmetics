import Link from 'next/link';
import Image from 'next/image';
import type { Article } from '@/data/content-preview';

export function ContentBreadcrumb({ label, article = false }: { label: string; article?: boolean }) {
  return <nav className="content-breadcrumb" aria-label="Đường dẫn"><Link href="/">Trang chủ</Link><span aria-hidden="true">/</span>{article && <><Link href="/bai-viet">Bài viết</Link><span aria-hidden="true">/</span></>}<span aria-current="page">{label}</span></nav>;
}
export function ContentHeading({ title, description, eyebrow = 'THE MYA EDIT' }: { title: string; description: string; eyebrow?: string }) {
  return <header className="content-heading"><p className="eyebrow">{eyebrow}</p><h1>{title}</h1><p>{description}</p></header>;
}
export function ArticleCard({ article, number, priority = false }: { article: Article; number: number; priority?: boolean }) {
  return <article className="editorial-card"><Link href={`/bai-viet/${article.slug}`} className="editorial-card-image" aria-label={`Đọc: ${article.title}`}><Image src={article.image} alt={article.imageAlt} width={960} height={640} sizes="(max-width: 768px) 100vw, 45vw" priority={priority} /><span aria-hidden="true">{String(number).padStart(2, '0')}</span></Link><p className="eyebrow">NỘI DUNG MINH HỌA</p><h2><Link href={`/bai-viet/${article.slug}`}>{article.title}</Link></h2><p>{article.excerpt}</p><Link className="text-link" href={`/bai-viet/${article.slug}`}>Đọc bài viết ↗</Link></article>;
}
export function PolicyPage({ type, sections }: { type: 'shipping' | 'returns'; sections: { heading: string; text: string }[] }) {
  const title = type === 'shipping' ? 'Chính sách giao hàng' : 'Chính sách đổi trả';
  return <div className="container content-page"><ContentBreadcrumb label={title} /><ContentHeading title={title} description="Khung nội dung để cửa hàng duyệt trước khi công bố chính sách chính thức." eyebrow="MYA / THÔNG TIN HỖ TRỢ" /><div className="policy-layout"><aside><p className="eyebrow">TRONG TRANG NÀY</p><nav aria-label="Mục lục chính sách">{sections.map((section, index) => <a key={section.heading} href={`#policy-${index}`}>{section.heading}</a>)}</nav><Link className="text-link" href={type === 'shipping' ? '/chinh-sach-doi-tra' : '/chinh-sach-giao-hang'}>{type === 'shipping' ? 'Chính sách đổi trả' : 'Chính sách giao hàng'} ↗</Link></aside><div className="policy-body"><div className="content-disclosure"><strong>Chưa phải chính sách chính thức.</strong><p>Các mục dưới đây cần cửa hàng xác nhận. Không dùng làm cam kết kinh doanh hoặc điều kiện mua hàng.</p></div>{sections.map((section, index) => <section id={`policy-${index}`} key={section.heading}><span className="eyebrow">{String(index + 1).padStart(2, '0')} / CẦN XÁC NHẬN</span><h2>{section.heading}</h2><p>{section.text}</p></section>)}<div className="policy-help"><h2>Cần thêm thông tin?</h2><p>Trang liên hệ hiện cho phép thử biểu mẫu; chưa gửi yêu cầu đến cửa hàng.</p><Link className="text-link" href="/lien-he">Xem trang liên hệ ↗</Link></div></div></div></div>;
}
