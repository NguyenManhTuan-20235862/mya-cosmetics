import Link from 'next/link';
import { api } from '@/lib/api';
import type { Health } from '@/types/health';
export const dynamic = 'force-dynamic';
export default async function HealthPage() {
  let health: Health | null = null;
  try { health = await api<Health>('/health'); } catch { /* Show a readable failure without exposing internal endpoints. */ }
  return <main className="container health-page"><p className="eyebrow">MYA / HẠ TẦNG</p><h1>Kết nối hệ thống</h1><section>{health ? <ul><li>API: {health.status}</li>{health.database && <li>PostgreSQL: {health.database}</li>}{health.redis && <li>Redis: {health.redis}</li>}</ul> : <p role="alert">Chưa kết nối được API. Kiểm tra dịch vụ backend và cấu hình API_URL.</p>}</section><Link className="button" href="/">Về trang chủ</Link></main>;
}
