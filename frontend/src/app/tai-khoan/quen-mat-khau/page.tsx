import { Suspense } from 'react';
import { LiveAuth } from '@/components/features/account/live-auth';
export default function Page(){return <Suspense fallback={<p>Đang tải…</p>}><LiveAuth mode="forgot"/></Suspense>;}
