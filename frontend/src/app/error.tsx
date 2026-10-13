'use client';
import Link from 'next/link';
export default function ErrorPage({ reset }: { reset: () => void }) { return <main className="container health-page"><p className="eyebrow">MYA / THỬ LẠI</p><h1>Chưa tải được nội dung.</h1><p className="catalog-page-summary" role="alert">Có lỗi khi tải trang. Bạn có thể thử lại hoặc về trang chủ.</p><button className="button" onClick={reset}>Thử lại</button><Link className="text-link" href="/">Về trang chủ</Link></main>; }
