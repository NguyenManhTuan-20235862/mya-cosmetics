import ts from 'typescript';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const source=ts.transpileModule(readFileSync('src/lib/api.ts','utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022}}).outputText;
const document={cookie:''};const calls=[];let rejectNext=false;
const context={exports:{},process:{env:{NEXT_PUBLIC_API_URL:'https://api.example.test/api/v1'}},window:{},document,URL,Headers,FormData,AbortSignal,
  fetch:async(url,init)=>{calls.push({url,body:init.body,token:new Headers(init.headers).get('X-XSRF-TOKEN')});if(url.endsWith('/sanctum/csrf-cookie')){document.cookie='MYA-XSRF-TOKEN=valid';return {ok:true,status:204};}if(rejectNext){rejectNext=false;return {ok:false,status:419,json:async()=>({message:'expired'})};}return {ok:true,status:200,json:async()=>({data:true})};}};
vm.runInNewContext(source,context);const {api}=context.exports;
await Promise.all([api('cart/items/1',{method:'PUT',body:'{"quantity":1}'}),api('cart/items/2',{method:'PUT',body:'{"quantity":2}'})]);
assert.equal(calls.filter(c=>c.url.endsWith('/sanctum/csrf-cookie')).length,1);
await api('cart/items/1',{method:'PUT',body:'{"quantity":3}'});assert.equal(calls.filter(c=>c.url.endsWith('/sanctum/csrf-cookie')).length,1);
rejectNext=true;const start=calls.length;const body='{"request_key":"same-key","quote_id":"same-quote"}';await api('checkout',{method:'POST',body});
const posts=calls.slice(start).filter(c=>c.url.endsWith('/checkout'));assert.equal(posts.length,2);assert.equal(posts[0].body,posts[1].body);
assert.equal(calls.filter(c=>c.url.endsWith('/sanctum/csrf-cookie')).length,2);
for(const path of ['cart?summary=1','customer/me']){
  const before=calls.length;await Promise.all([api(path),api(path)]);assert.equal(calls.length-before,1);
  await api(path);assert.equal(calls.length-before,2,'Settled private reads must not be cached.');
}
console.log('PASS: CSRF shared handshake/token reuse, 419 retry preserves checkout key/body, concurrent session reads coalesce without caching settled private responses');
