import Link from 'next/link';
export default function NotFound() { return <main className="container health-page"><p className="eyebrow">MYA / SẢN PHẨM</p><h1>Chưa tìm thấy sản phẩm.</h1><p className="catalog-page-summary">Sản phẩm này không tồn tại hoặc đang được ẩn.</p><Link className="button" href="/products">Khám phá sản phẩm</Link></main>; }
