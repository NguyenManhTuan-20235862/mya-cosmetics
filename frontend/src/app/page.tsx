import { api } from '@/lib/api';
import type { Health } from '@/types/health';
export const dynamic = 'force-dynamic';
export default async function Home() {
  let health: Health | null = null;
  let error = '';
  try { health = await api<Health>('/health'); } catch (e) { error = e instanceof Error ? e.message : 'API unavailable'; }
  return <main className="mx-auto max-w-2xl p-10"><h1 className="text-3xl font-semibold">Mya Cosmetics</h1><p className="mt-3 text-gray-600">Khung catalog và quản trị đã sẵn sàng.</p><section className="mt-8 rounded-xl border p-6"><h2 className="text-xl font-medium">Kết nối hạ tầng</h2>{health ? <ul className="mt-4 space-y-2"><li>API: {health.status}</li><li>PostgreSQL: {health.database}</li><li>Redis: {health.redis}</li></ul> : <p className="mt-4 text-red-700">{error}</p>}</section></main>;
}
