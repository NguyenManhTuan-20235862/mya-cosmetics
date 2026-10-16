import type { NextConfig } from 'next';
const storage = new URL(process.env.NEXT_PUBLIC_STORAGE_URL || 'http://localhost:9000/mya');
const config: NextConfig = {
  output: 'standalone',
  poweredByHeader: false,
  async headers(){return [{source:'/:path*',headers:[
    {key:'X-Content-Type-Options',value:'nosniff'},
    {key:'X-Frame-Options',value:'DENY'},
    {key:'Referrer-Policy',value:'strict-origin-when-cross-origin'},
    {key:'Permissions-Policy',value:'camera=(), microphone=(), geolocation=()'},
  ]}];},
  images: { formats:['image/webp'],minimumCacheTTL:60,
    imageSizes:[32,48,64,80,96,128,256,384],
    remotePatterns: [{ protocol: storage.protocol.slice(0, -1) as 'http' | 'https', hostname: storage.hostname, port: storage.port, pathname: `${storage.pathname.replace(/\/$/, '')}/**` }] },
  async rewrites(){
    if(storage.hostname!=='localhost' && storage.hostname!=='127.0.0.1')return [];
    const origin=(process.env.STORAGE_INTERNAL_URL || storage.toString()).replace(/\/$/,'');
    return ['products','banners','posts','categories'].map(prefix=>({source:`/media/${prefix}/:path*`,destination:`${origin}/${prefix}/:path*`}));
  },
};
export default config;
