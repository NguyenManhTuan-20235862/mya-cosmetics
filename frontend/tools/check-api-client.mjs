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

// Render the real review component with HTTP/hook doubles; React performs text escaping.
const {renderToStaticMarkup}=await import('react-dom/server');
const jsxRuntime=await import('react/jsx-runtime');
function reviewHarness(request) {
  const slots=[];const dependencies=[];const cleanups=[];let cursor=0;let effects=[];let tree;
  const hooks={
    useState(initial){const i=cursor++;if(!(i in slots))slots[i]=initial;return [slots[i],next=>{slots[i]=typeof next==='function' ? next(slots[i]) : next;}];},
    useEffect(effect,deps){const i=cursor++;if(!dependencies[i] || deps.some((value,index)=>value!==dependencies[i][index])){
      cleanups[i]?.();dependencies[i]=deps;effects.push(()=>{cleanups[i]=effect();});
    }},
  };
  const exports={};
  const code=ts.transpileModule(readFileSync('src/components/features/products/product-reviews.tsx','utf8'),{
    compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX},
  }).outputText;
  vm.runInNewContext(code,{exports,require:name=>{
    if(name==='react')return hooks;
    if(name==='react/jsx-runtime')return jsxRuntime;
    if(name==='@/lib/api')return {api:request};
    throw new Error('Unexpected review dependency: '+name);
  }});
  function render(){cursor=0;tree=exports.ProductReviews({slug:'synthetic-review'});return renderToStaticMarkup(tree);}
  async function settle(){const queued=effects;effects=[];queued.forEach(effect=>effect());for(let i=0;i<12;i++)await Promise.resolve();return render();}
  function elements(node,predicate){
    if(Array.isArray(node))return node.flatMap(child=>elements(child,predicate));
    if(!node || typeof node!=='object' || !node.props)return [];
    return [...(predicate(node) ? [node] : []),...elements(node.props.children,predicate)];
  }
  return {render,settle,click(label){const button=elements(tree,node=>node.type==='button' && node.props.children===label)[0];assert(button,'Missing button: '+label);button.props.onClick();render();},dispose(){cleanups.forEach(cleanup=>cleanup?.());}};
}
const review={id:'review-1',rating:5,content:'Customer comment',created_at:'2026-10-18T08:00:00Z',author:'Khách đã mua hàng'};
const reply="Cảm ơn bạn!\n<script>window.syntheticReviewXss=true</script>";
const reviewCalls=[];
const reviews=reviewHarness(async path=>{
  reviewCalls.push(path);
  return path.endsWith('page=1')
    ? {data:[{...review,admin_reply:reply},{...review,id:'no-reply',admin_reply:null},{...review,id:'empty-reply',admin_reply:''},{...review,id:'blank-reply',admin_reply:'  \n '}],meta:{last_page:2}}
    : {data:[{...review,id:'second-page',admin_reply:'Page two reply'}],meta:{last_page:2}};
});
assert(reviews.render().includes('Đang tải…'));
const firstPage=await reviews.settle();
assert.equal((firstPage.match(/class="product-review-reply"/g) || []).length,1,'Only nonblank replies have a shop block');
assert(firstPage.includes('Phản hồi từ shop') && firstPage.includes('Customer comment'));
assert(firstPage.includes('Cảm ơn bạn!\n&lt;script&gt;') && !firstPage.includes('<script>'),'Reply must be escaped text with newlines preserved');
reviews.click('Trang sau');const secondPage=await reviews.settle();
assert(secondPage.includes('Page two reply') && !secondPage.includes('Cảm ơn bạn!'));
assert.deepEqual(reviewCalls,['products/synthetic-review/reviews?page=1','products/synthetic-review/reviews?page=2']);
reviews.click('Trang trước');assert((await reviews.settle()).includes('Cảm ơn bạn!'));reviews.dispose();
let attempts=0;
const retry=reviewHarness(async()=>{if(attempts++===0)throw new Error('Synthetic review failure');return {data:[],meta:{last_page:1}};});
retry.render();assert((await retry.settle()).includes('role="alert"'));retry.click('Thử lại');
assert((await retry.settle()).includes('Chưa có đánh giá được duyệt.'));retry.dispose();
console.log('PASS: real review component renders shop replies, omits blank replies, escapes HTML, preserves line breaks, pagination and error/retry/empty states');
