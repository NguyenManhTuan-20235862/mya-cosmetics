'use client';

import { useTransition } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';

export default function ErrorPage({ reset }: { reset: () => void }) {
  const router = useRouter();
  const [isPending, startTransition] = useTransition();

  function retry() {
    startTransition(() => {
      router.refresh();
      reset();
    });
  }

  return (
    <main className="container health-page" aria-busy={isPending}>
      <p className="eyebrow">MYA / THỬ LẠI</p>
      <h1>Chưa tải được nội dung.</h1>
      <p className="catalog-page-summary" role="alert">Có lỗi khi tải trang. Bạn có thể thử lại hoặc về trang chủ.</p>
      <button className="button" type="button" onClick={retry} disabled={isPending}>
        {isPending ? 'Đang tải lại…' : 'Thử lại'}
      </button>
      <Link className="text-link" href="/">Về trang chủ</Link>
    </main>
  );
}
