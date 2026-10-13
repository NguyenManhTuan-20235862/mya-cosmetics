import Image from 'next/image';
import { notFound } from 'next/navigation';
import { getArticle, getArticles } from '@/services/content';
import { ArticleCard, ContentBreadcrumb } from '@/components/features/content/content-ui';
export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const article = await getArticle((await params).slug);
  return { title: article ? `${article.title} — Mya Cosmetics` : 'Không tìm thấy bài viết — Mya Cosmetics' };
}
export default async function ArticlePage({ params }: { params: Promise<{ slug: string }> }) {
  const article = await getArticle((await params).slug); if (!article) notFound();
  const related = (await getArticles()).filter(row => row.slug !== article.slug).slice(0, 2);
  return <div className="container content-page"><ContentBreadcrumb label={article.title} article /><article className="reading-article"><header><p className="eyebrow">THE MYA EDIT / BÀI VIẾT</p><h1>{article.title}</h1><p className="article-intro">{article.excerpt}</p></header><figure><Image src={article.image} alt={article.imageAlt} width={1200} height={800} sizes="(max-width: 768px) 100vw, 800px" priority /><figcaption>Ảnh bài viết</figcaption></figure><div className="article-prose">{article.sections.map(section => <section key={section.text}>{section.heading && <h2>{section.heading}</h2>}<p>{section.text}</p>{section.tips && <ul>{section.tips.map(tip => <li key={tip}>{tip}</li>)}</ul>}</section>)}</div></article><section className="related-editorial"><p className="eyebrow">ĐỌC TIẾP</p><h2>Thêm một chút cảm hứng.</h2><div className="editorial-grid">{related.map((row, index) => <ArticleCard key={row.slug} article={row} number={index + 1} />)}</div></section></div>;
}
