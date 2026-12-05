'use client';
import { createContext, lazy, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import type { Product } from '@/types/catalog';
import { usePathname } from 'next/navigation';
import type { CartEntry } from '@/lib/cart';
import { api, ApiError } from '@/lib/api';
import { adaptProduct, type PublicProduct } from '@/lib/live-catalog';
type State = { entries: CartEntry[]; ready: boolean; message: string; add: (id: string, quantity: number) => boolean | Promise<boolean>; update: (id: string, quantity: number) => void; remove: (id: string) => void; complete: (reviewed: CartEntry[]) => void; products: Product[]; live?: boolean; refresh?: () => Promise<void>;busy?:boolean };
export const CartContext = createContext<State | null>(null);
const Context=CartContext;
// Keep preview SSR without the script preload hints emitted by next/dynamic.
const PreviewCartProvider = lazy(() => import('./cart-demo-provider'));
export function CartProvider({ products, children, live=true }: { products: Product[]; children: ReactNode; live?:boolean }) {
  return live ? <LiveCartProvider products={products}>{children}</LiveCartProvider> : <PreviewCartProvider products={products}>{children}</PreviewCartProvider>;
}
type CartData={entries:CartEntry[];products:PublicProduct[];detailed:boolean};
function LiveCartProvider({products:initial,children}:{products:Product[];children:ReactNode}) {
  const [entries,setEntries]=useState<CartEntry[]>([]);const [products,setProducts]=useState(initial);const [ready,setReady]=useState(false);const [message,setMessage]=useState('');
  const current=useRef<CartEntry[]>([]);const sequence=useRef(Promise.resolve());
  const generation=useRef(0);const [busy,setBusy]=useState(false);
  const blocked=useRef(false);const lastRefresh=useRef(0);
  const path=usePathname();const needsProducts=path==='/gio-hang' || path==='/dat-hang';const [hasDetails,setHasDetails]=useState(false);
  const needsDetails=useRef(needsProducts);needsDetails.current=needsProducts;
  const accept=useCallback((data:CartData)=>{current.current=data.entries;setEntries(data.entries);setProducts(data.products.map(adaptProduct));setHasDetails(data.detailed);setReady(true);},[]);
  const refresh=useCallback(async(automatic=false)=>{if(automatic && blocked.current)return;if(!automatic)blocked.current=false;lastRefresh.current=Date.now();let pending;do{pending=sequence.current;await pending;}while(pending!==sequence.current);const version=++generation.current;try{const {data}=await api<{data:CartData}>(needsDetails.current ? 'cart':'cart?summary=1');if(version!==generation.current)return;accept(data);setMessage('');}catch(e){if(version!==generation.current)return;if(e instanceof ApiError && (e.status===401 || e.status===403))blocked.current=true;setMessage(e instanceof Error ? e.message : 'Không thể tải giỏ.');setReady(false);}},[accept]);
  useEffect(()=>{void refresh(true);},[refresh,needsProducts]);
  useEffect(()=>{const sync=()=>{if(Date.now()-lastRefresh.current>=15000)void refresh(true);};const session=()=>{++generation.current;blocked.current=false;current.current=[];setEntries([]);setProducts([]);setReady(false);void refresh();};window.addEventListener('mya:session',session);window.addEventListener('focus',sync);return()=>{window.removeEventListener('mya:session',session);window.removeEventListener('focus',sync);};},[refresh]);
  function mutate(id:string,quantity?:number,increment=false):Promise<boolean>{
    let result=false;let reloadDetails=false;
    setBusy(true);
    const task=sequence.current.then(async()=>{const version=++generation.current;const target=increment ? (current.current.find(r=>r.variantId===id)?.quantity ?? 0)+(quantity ?? 0):quantity;try{const reply=await api<{data:CartData}>(`cart/items/${id}${needsDetails.current ? '' : '?summary=1'}`,{method:target===undefined ? 'DELETE':'PUT',...(target===undefined ? {}:{body:JSON.stringify({quantity:target})})});if(version!==generation.current)return;accept(reply.data);reloadDetails=needsDetails.current && !reply.data.detailed;setMessage('Đã cập nhật giỏ hàng.');result=true;}catch(e){if(version===generation.current)setMessage(e instanceof Error ? e.message : 'Không thể cập nhật giỏ.');}finally{setBusy(false);}});
    sequence.current=task;return task.then(()=>{if(reloadDetails)void refresh();return result;});
  }
  return <Context.Provider value={{entries,products,ready:ready && (!needsProducts || hasDetails),message,live:true,refresh,busy,
    add:(id,q)=>mutate(id,q,true),
    update:(id,q)=>{void mutate(id,q);},remove:id=>{void mutate(id);},complete:()=>{void refresh();},
  }}>{children}{!ready && message && <div className="container cart-warning" role="alert">{message} <button className="text-link" onClick={()=>void refresh()}>Thử tải lại giỏ</button></div>}</Context.Provider>;
}
export function useCart() { const state = useContext(Context); if (!state) throw new Error('Missing CartProvider'); return state; }
