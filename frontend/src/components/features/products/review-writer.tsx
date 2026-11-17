'use client';
import '@/styles/reviews.css';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import dynamic from 'next/dynamic';
import { useRouter } from 'next/navigation';
import { accountAuthHref } from '@/lib/account-navigation';
import { WRITE_REVIEW_EVENT } from '@/lib/reviews';
import { useAccountPreview } from '../account/account-context';

const ReviewDialog = dynamic(() => import('./review-dialog'), { ssr: false });

/** "Viết đánh giá" entry point. Guests are sent to sign in and come back to this product. */
export function ReviewWriter({ slug, productId, productName }: { slug: string; productId: string; productName: string }) {
  const { user, ready } = useAccountPreview();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const loginHref = accountAuthHref('login', `/products/${slug}`);

  useEffect(() => {
    const request = () => { if (user) setOpen(true); else if (ready) router.push(loginHref); };
    window.addEventListener(WRITE_REVIEW_EVENT, request);
    return () => window.removeEventListener(WRITE_REVIEW_EVENT, request);
  }, [user, ready, router, loginHref]);

  return <>
    {ready && !user
      ? <Link className="button review-write-button" href={loginHref}>Đăng nhập để viết đánh giá</Link>
      : <button type="button" className="button review-write-button" disabled={!ready} onClick={() => setOpen(true)}>Viết đánh giá</button>}
    {open && <ReviewDialog productId={productId} productName={productName} onClose={() => setOpen(false)} />}
  </>;
}
