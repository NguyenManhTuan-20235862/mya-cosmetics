/** Proxy only local, public media prefixes. Private reviews/exports have no rewrite. */
export function mediaUrl(src:string):string {
  try{
    const base=new URL(process.env.NEXT_PUBLIC_STORAGE_URL || 'http://localhost:9000/mya');
    if(base.hostname!=='localhost' && base.hostname!=='127.0.0.1')return src;
    const url=new URL(src);const prefix=base.pathname.replace(/\/$/,'')+'/';
    if(url.origin!==base.origin || !url.pathname.startsWith(prefix))return src;
    const path=url.pathname.slice(prefix.length);
    return /^(products|banners|posts|categories)\//.test(path) && !path.includes('..') ? '/media/'+path : src;
  }catch{return src;}
}
