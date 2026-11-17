import { NextRequest, NextResponse } from 'next/server';

export function middleware(request: NextRequest) {
  const nonce = btoa(String.fromCharCode(...crypto.getRandomValues(new Uint8Array(18))));
  const development = process.env.NODE_ENV !== 'production';
  const origin = (value: string | undefined) => {
    try { const url = new URL(value ?? ''); return ['http:', 'https:'].includes(url.protocol) ? url.origin : ''; } catch { return ''; }
  };
  const api = origin(process.env.NEXT_PUBLIC_API_URL);
  const storage = origin(process.env.NEXT_PUBLIC_STORAGE_URL);
  const csp = [
    "default-src 'self'", "base-uri 'self'", "object-src 'none'", "frame-ancestors 'none'", "form-action 'self'",
    `script-src 'self' 'nonce-${nonce}' 'strict-dynamic'${development ? " 'unsafe-eval'" : ''}`,
    "style-src 'self' 'unsafe-inline'", `img-src 'self' data: blob: ${storage} ${api}`,
    "font-src 'self'", `connect-src 'self' ${api} ${storage}${development ? ' ws://localhost:3000 ws://127.0.0.1:3000' : ''}`,
    `media-src 'self' ${storage}`, "frame-src 'none'",
  ].join('; ');
  const headers = new Headers(request.headers);
  headers.set('x-nonce', nonce);
  headers.set('Content-Security-Policy', csp);
  const response = NextResponse.next({ request: { headers } });
  response.headers.set('Content-Security-Policy', csp);
  response.headers.set('X-Content-Type-Options', 'nosniff');
  response.headers.set('X-Frame-Options', 'DENY');
  response.headers.set('Referrer-Policy', 'strict-origin-when-cross-origin');
  response.headers.set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
  // A nonce must never be reused by a shared HTML/RSC cache.
  response.headers.set('Cache-Control', 'private, no-store');
  return response;
}

export const config = { matcher: ['/((?!_next/static|_next/image|media/|images/|favicon.ico).*)'] };
