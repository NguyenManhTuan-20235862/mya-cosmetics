'use client';
import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import type { AccountPreview, PreviewAddress } from '@/lib/account-preview';
import { api, ApiError } from '@/lib/api';
import { adaptProduct, type PublicProduct } from '@/lib/live-catalog';
import type { Product } from '@/types/catalog';
import dynamic from 'next/dynamic';
import { usePathname } from 'next/navigation';
export type Customer={id:string;name:string;email:string;phone:string|null;email_verified?:boolean;password_status?:'set'|'unset'|'unknown';login_methods?:string[];google_setup_enabled?:boolean;google_setup_verified?:boolean;orders_count?:number;addresses_count?:number;wishlist_count?:number};
type State = AccountPreview & { ready: boolean; message: string; enterDemo: () => void; exitDemo: () => void; toggleWishlist: (id: string) => void; saveAddress: (address: PreviewAddress) => boolean | Promise<boolean>; removeAddress: (id: string) => void; setDefault: (id: string) => void; live?:boolean;user?:Customer|null;wishlistProducts?:Product[];refresh?:()=>Promise<void> };
export const AccountContext = createContext<State | null>(null);
const Context=AccountContext;
const DemoAccountProvider=dynamic(()=>import('./account-demo-provider'));
export function AccountPreviewProvider({ children,live=true }: { children: ReactNode;live?:boolean }) {return live ? <LiveAccountProvider>{children}</LiveAccountProvider> : <DemoAccountProvider>{children}</DemoAccountProvider>;}
function LiveAccountProvider({children}:{children:ReactNode}){
  const [user,setUser]=useState<Customer|null>(null);const [ready,setReady]=useState(false);const [message,setMessage]=useState('');const [addresses,setAddresses]=useState<PreviewAddress[]>([]);const [wishlist,setWishlist]=useState<string[]>([]);const [products,setProducts]=useState<Product[]>([]);
  const generation=useRef(0);
  const anonymous=useRef(false);const blocked=useRef(false);
  const path=usePathname();const needsAddresses=path==='/dat-hang' || path.startsWith('/tai-khoan/dia-chi');
  const needsWishlist=path==='/' || /^\/(products|categories|search)(\/|$)/.test(path) || path.startsWith('/tai-khoan/yeu-thich');
  const invalidate=useCallback(()=>{++generation.current;},[]);
  const clear=useCallback(()=>{setUser(null);setAddresses([]);setWishlist([]);setProducts([]);},[]);
  const details=useCallback(async()=>{const [a,w]=await Promise.all([needsAddresses ? api<{data:PreviewAddress[]}>('customer/addresses'):{data:[]},needsWishlist ? api<{data:{ids:string[];products:PublicProduct[]}}>('customer/wishlist?summary=1'):{data:{ids:[],products:[]}}]);return {a,w};},[needsAddresses,needsWishlist]);
  const refresh=useCallback(async(automatic=false)=>{if(automatic && (anonymous.current || blocked.current))return;if(!automatic){anonymous.current=false;blocked.current=false;}const version=++generation.current;try{const {data}=await api<{data:Customer|null}>('customer/me');if(version!==generation.current)return;if(!data){anonymous.current=true;clear();setMessage('');return;}const {a,w}=await details();if(version!==generation.current)return;setUser(data);setAddresses(a.data.map(r=>({...r,customer_note:''})));setWishlist(w.data.ids);setProducts(w.data.products.map(adaptProduct));setMessage('');}catch(e){if(version!==generation.current)return;if(e instanceof ApiError && (e.status===401 || e.status===403)){blocked.current=true;clear();setMessage(e.status===403 ? 'Tài khoản không có quyền dùng khu vực khách hàng.':'');}else setMessage(e instanceof Error ? e.message : 'Không thể tải tài khoản.');}finally{if(version===generation.current)setReady(true);}},[details,clear]);
  useEffect(()=>{void refresh(true);const changed=()=>{clear();setReady(false);void refresh();};window.addEventListener('mya:session',changed);return()=>{invalidate();window.removeEventListener('mya:session',changed);};},[refresh,clear,invalidate]);
  async function action(path:string,method:string,body?:unknown){try{await api(path,{method,...(body===undefined ? {}:{body:JSON.stringify(body)})});await refresh();setMessage('Đã lưu thay đổi.');return true;}catch(e){setMessage(e instanceof Error ? e.message : 'Không thể lưu.');return false;}}
  return <Context.Provider value={{version:1,demo:false,live:true,user,ready,message,addresses,wishlist,wishlistProducts:products,refresh,
    enterDemo:()=>{},exitDemo:()=>{void api('customer/logout',{method:'POST'}).then(()=>{setUser(null);setAddresses([]);setWishlist([]);setProducts([]);window.dispatchEvent(new Event('mya:session'));}).catch(e=>setMessage(e.message));},
    toggleWishlist:id=>{if(!user){setMessage('Vui lòng đăng nhập để lưu yêu thích.');window.location.assign('/tai-khoan/dang-nhap');return;}const version=generation.current;void api<{data:{ids:string[]}}>(`customer/wishlist/${id}?summary=1`,{method:wishlist.includes(id)?'DELETE':'PUT'}).then(({data})=>{if(version!==generation.current)return;setWishlist(data.ids);setUser(u=>u ? {...u,wishlist_count:data.ids.length}:u);setMessage('Đã cập nhật yêu thích.');}).catch(e=>{if(version===generation.current)setMessage(e.message);});},
    saveAddress:a=>action(`customer/addresses${a.id ? '/'+a.id:''}`,a.id?'PUT':'POST',a),removeAddress:id=>{void action(`customer/addresses/${id}`,'DELETE');},setDefault:id=>{void action(`customer/addresses/${id}/default`,'PUT');},
  }}>{children}</Context.Provider>;
}
export function useAccountPreview() { const value = useContext(Context); if (!value) throw new Error('Missing AccountPreviewProvider'); return value; }
