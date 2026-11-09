import 'server-only';
import { connection } from 'next/server';
import { unstable_cache } from 'next/cache';
import { api } from './api';
export { ApiError } from './api';

/** Runtime API_URL belongs to the container, not to the image build environment. */
function internalApi<T>(path: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers);
  const key = process.env.STOREFRONT_INTERNAL_KEY;
  if (key) headers.set('X-Mya-Storefront-Key', key);
  return api<T>(path, { ...init, headers, redirect: 'error' });
}

export async function serverApi<T>(path: string, init: RequestInit = {}): Promise<T> {
  await connection();
  return internalApi<T>(path, init);
}

const readNavigation = unstable_cache(
  () => internalApi<{ data: import('@/types/catalog').HomepageData }>('navigation'),
  ['public-navigation'],
  { revalidate: 30 },
);

export async function serverNavigation() {
  await connection();
  return (await readNavigation()).data;
}
