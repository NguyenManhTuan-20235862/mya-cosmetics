'use client';
import dynamic from 'next/dynamic';
import { useEffect,useRef,useState } from 'react';
const Reviews=dynamic(()=>import('./product-reviews').then(m=>m.ProductReviews),{ssr:false,loading:()=> <p role="status">Đang tải đánh giá…</p>});
export function LazyProductReviews({slug}:{slug:string}){
  const anchor=useRef<HTMLElement>(null);const [visible,setVisible]=useState(false);
  useEffect(()=>{const observer=new IntersectionObserver(([entry])=>{if(entry.isIntersecting){setVisible(true);observer.disconnect();}},{rootMargin:'250px'});if(anchor.current)observer.observe(anchor.current);return()=>observer.disconnect();},[]);
  return <section id="product-reviews" ref={anchor} className="detail-content-section" tabIndex={-1} aria-labelledby="product-reviews-title" style={{minHeight:160}}>
    <h2 id="product-reviews-title">Đánh giá sản phẩm</h2>
    {visible ? <Reviews slug={slug} /> : <button type="button" className="text-link" onClick={()=>setVisible(true)}>Xem đánh giá ↓</button>}
  </section>;
}
