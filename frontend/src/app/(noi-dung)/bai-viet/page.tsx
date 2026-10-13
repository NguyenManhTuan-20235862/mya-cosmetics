import Link from 'next/link';
import { getArticlePage } from '@/services/content';
import { ArticleCard, ContentBreadcrumb, ContentHeading } from '@/components/features/content/content-ui';
export const metadata = { title: 'Cẩm nang trang điểm — Mya Cosmetics' };
export default async function ArticlesPage({ searchParams }: { searchParams: Promise<{ page?: string | string[] }> }) {
  const query = await searchParams;

  const raw = typeof query.page === 'string' && /^\d{1,6}$/.test(query.page) ? Number(query.page) : 1;
  const result=await getArticlePage(Math.max(1,raw)); const articles=result.data;const page=result.meta.page;const totalPages=result.meta.last_page;
  return <div className="container content-page"><ContentBreadcrumb label="Bài viết" /><ContentHeading title="Một chút cảm hứng. Một cách là bạn." description="Gợi ý nhỏ về sắc son, lớp nền và những lựa chọn trang điểm mỗi ngày." /><div className="editorial-index"><p className="eyebrow">CẨM NANG TRANG ĐIỂM / {result.meta.total} BÀI VIẾT</p><span>Trang {page} / {totalPages}</span></div>{!articles.length && <p>Chưa có bài viết được xuất bản.</p>}<div className="editorial-grid">{articles.map((article, index) => <ArticleCard key={article.slug} article={article} number={(page - 1) * 3 + index + 1} priority={index === 0} />)}</div><nav className="editorial-pagination" aria-label="Phân trang bài viết">{page > 1 && <Link href={`/bai-viet?page=${page - 1}`}>← Trang trước</Link>}{Array.from({ length: totalPages }, (_, index) => <Link key={index} href={`/bai-viet?page=${index + 1}`} aria-current={page === index + 1 ? 'page' : undefined}>{index + 1}</Link>)}{page < totalPages && <Link href={`/bai-viet?page=${page + 1}`}>Trang sau →</Link>}</nav></div>;
}
