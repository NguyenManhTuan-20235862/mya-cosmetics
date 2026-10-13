'use client';
import dynamic from 'next/dynamic';
import { useStorefront } from '../storefront/storefront-context';
const QuickView=dynamic(()=>import('./quick-view').then(m=>m.QuickView),{ssr:false});
export function LazyQuickView(){const {selectedProduct}=useStorefront();return selectedProduct ? <QuickView/>:null;}
