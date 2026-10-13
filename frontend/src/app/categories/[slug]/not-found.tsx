import Link from 'next/link';
export default function NotFound() { return <main className="container health-page"><p className="eyebrow">MYA / DANH MỤC</p><h1>Danh mục chưa có.</h1><p className="catalog-page-summary">Danh mục này không tồn tại hoặc đang được ẩn.</p><Link href="/products" className="button">Khám phá sản phẩm</Link></main>; }
