export class ApiError extends Error {
  constructor(public status: number, message: string, public errors: Record<string,string[]> = {}, public code?: string) { super(message); }
}
let csrfFlight:Promise<void>|null=null;
const csrfToken=()=>document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='))?.slice(11);
async function ensureCsrf(base:string,force=false){
  if(!force && csrfToken())return;
  csrfFlight ??=fetch(`${new URL(base).origin}/sanctum/csrf-cookie`,{credentials:'include',headers:{Accept:'application/json'},signal:AbortSignal.timeout(30000)})
    .then(response=>{if(!response.ok)throw new ApiError(response.status,'Không thể khởi tạo phiên. Vui lòng thử lại.');})
    .finally(()=>{csrfFlight=null;});
  await csrfFlight;
}
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const browser=typeof window !== 'undefined'; const base=browser ? process.env.NEXT_PUBLIC_API_URL : process.env.API_URL;
  if(!base) throw new Error('Missing API URL');
  const headers=new Headers(init.headers); headers.set('Accept','application/json');
  if(init.body && !headers.has('Content-Type') && !(init.body instanceof FormData)) headers.set('Content-Type','application/json');
  const mutation=browser && !['GET','HEAD'].includes((init.method ?? 'GET').toUpperCase());
  async function send(){
    if(mutation){await ensureCsrf(base!);const token=csrfToken();if(token)headers.set('X-XSRF-TOKEN',decodeURIComponent(token));}
    return fetch(`${base!.replace(/\/$/,'')}/${path.replace(/^\//,'')}`,{...init,headers,credentials:browser ? 'include' : 'omit',cache:'no-store',signal:init.signal ?? AbortSignal.timeout(30000)});
  }
  let response=await send();
  // 419 is rejected before the controller. Retry once with the same body/idempotency key.
  if(mutation && response.status===419){await ensureCsrf(base,true);response=await send();}
  if(!response.ok){const data=await response.json().catch(()=>({}));throw new ApiError(response.status,data.message || 'Không thể kết nối hệ thống. Vui lòng thử lại.',data.errors ?? {},data.code);}
  return response.status===204 ? undefined as T : response.json() as Promise<T>;
}
