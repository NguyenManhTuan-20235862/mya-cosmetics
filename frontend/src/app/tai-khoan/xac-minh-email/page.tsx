import { Suspense } from 'react';
import { VerifyEmail } from '@/components/features/account/email-verification';
export const metadata = { title: 'Xác minh email — Mya Cosmetics', robots: { index: false } };
export default function Page(){return <Suspense fallback={<p>Đang tải…</p>}><VerifyEmail/></Suspense>;}
