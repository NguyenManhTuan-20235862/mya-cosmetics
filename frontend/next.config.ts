import type { NextConfig } from 'next';
const storage = new URL(process.env.NEXT_PUBLIC_STORAGE_URL || 'http://localhost:9000/mya');
const config: NextConfig = {
  output: 'standalone',
  images: { unoptimized: storage.hostname === 'localhost', remotePatterns: [{ protocol: storage.protocol.slice(0, -1) as 'http' | 'https', hostname: storage.hostname, port: storage.port, pathname: `${storage.pathname.replace(/\/$/, '')}/**` }] },
};
export default config;
