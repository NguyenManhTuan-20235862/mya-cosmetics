import {readFileSync,statSync,readdirSync} from 'node:fs';
import {gzipSync} from 'node:zlib';
const root='.next/';const manifest=JSON.parse(readFileSync(root+'app-build-manifest.json','utf8')).pages;
const bytes=files=>files.reduce((sum,f)=>sum+gzipSync(readFileSync(root+f)).length,0);
const pages={};
for(const page of ['/page','/products/page','/products/[slug]/page','/gio-hang/page','/tai-khoan/page']){
  const files=[...new Set([...(manifest['/layout'] ?? []),...(manifest[page] ?? [])])];
  pages[page]={js_gzip:bytes(files.filter(f=>f.endsWith('.js'))),css_gzip:bytes(files.filter(f=>f.endsWith('.css'))),css_raw:files.filter(f=>f.endsWith('.css')).reduce((n,f)=>n+statSync(root+f).size,0)};
}
const fonts=readdirSync(root+'static/media').filter(f=>/\.woff2?$/.test(f));
console.log(JSON.stringify({pages,font_assets:fonts.length,font_asset_bytes:fonts.reduce((n,f)=>n+statSync(root+'static/media/'+f).size,0)},null,2));
