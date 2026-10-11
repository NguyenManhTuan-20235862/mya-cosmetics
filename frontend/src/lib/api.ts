export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const base = typeof window === 'undefined' ? process.env.API_URL : process.env.NEXT_PUBLIC_API_URL;
  if (!base) throw new Error('Missing API URL');
  const headers = new Headers(init.headers);
  if (!headers.has('Accept')) headers.set('Accept', 'application/json');
  const response = await fetch(`${base.replace(/\/$/, '')}/${path.replace(/^\//, '')}`, { ...init, cache: 'no-store', signal: init.signal ?? AbortSignal.timeout(30000), headers });
  if (!response.ok) throw new Error(`API returned ${response.status}`);
  return response.json() as Promise<T>;
}
