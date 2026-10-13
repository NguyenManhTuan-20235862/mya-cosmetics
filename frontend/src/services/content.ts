import 'server-only';
import { cache } from 'react';
import type { Article } from '@/data/content-preview';
import { mediaUrl } from '@/lib/media';
import { serverApi as api,ApiError } from '@/lib/server-api';
type Post={slug:string;title:string;excerpt:string;thumbnail:{url:string;alt_text:string};content?:string};
const adapt=(p:Post):Article=>({slug:p.slug,title:p.title,excerpt:p.excerpt,image:mediaUrl(p.thumbnail.url),imageAlt:p.thumbnail.alt_text,sections:(p.content ?? '').split(/\n\s*\n/).filter(Boolean).map(text=>({heading:'',text}))});
export const getArticlePage=cache(async(page=1)=>{if(process.env.STOREFRONT_MODE==='preview'){const {articles}=await import('@/data/content-preview');return {data:articles.slice((page-1)*3,page*3),meta:{page,last_page:Math.ceil(articles.length/3),total:articles.length}};}const result=await api<{data:Post[];meta:{page:number;last_page:number;total:number}}>(`posts?page=${page}`);return {...result,data:result.data.map(adapt)};});
export async function getArticles() { return (await getArticlePage()).data; }
export const getArticle=cache(async(slug: string)=>{if(process.env.STOREFRONT_MODE==='preview')return (await import('@/data/content-preview')).articles.find(article=>article.slug===slug) ?? null;try{return adapt((await api<{data:Post}>(`posts/${encodeURIComponent(slug)}`)).data);}catch(e){if(e instanceof ApiError && e.status===404)return null;throw e;} });
