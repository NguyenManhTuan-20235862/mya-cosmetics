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

// Exercise the real checkout component and service with hook/storage/HTTP doubles.
// No browser requests, DB writes, personal data or extra test packages.
function loadCheckout(file, dependencies, globals={}) {
  const code=ts.transpileModule(readFileSync(file,'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX,esModuleInterop:true}}).outputText;
  const exports={};
  vm.runInNewContext(code,{exports,require:name=>{
    if(!(name in dependencies))throw new Error(`Unexpected checkout dependency: ${name}`);
    return dependencies[name];
  },...globals});
  return exports;
}
function memoryStorage(initial=null) {
  let value=initial;
  return {getItem:()=>value,setItem:(_key,next)=>{value=next;},removeItem:()=>{value=null;}};
}
const pendingKey='mya.checkout.pending.v1';
const originalKey='a0000000-0000-4000-8000-000000000001';
const nextKey='a0000000-0000-4000-8000-000000000002';
const savedOrder={id:'original-order'};
const ApiFailure=context.exports.ApiError;
let checkoutApi;
let generatedKeys=0;
const checkoutStorage=memoryStorage();
const checkoutService=loadCheckout('src/services/checkout.ts',{'@/lib/api':{api:(...args)=>checkoutApi(...args),ApiError:ApiFailure}},{crypto:{randomUUID:()=>{generatedKeys++;return generatedKeys===1 ? originalKey : nextKey;}}});
assert.equal(checkoutService.pendingCheckoutKey(checkoutStorage),null);
const checkoutPosts=[];
let committed=false;
checkoutApi=async(path,init)=>{
  if(path.startsWith('checkout/requests/')){
    if(!committed)throw new ApiFailure(404,'Not found yet');
    return {data:savedOrder};
  }
  const body=JSON.parse(init.body);checkoutPosts.push(body);
  assert.equal(JSON.parse(checkoutStorage.getItem(pendingKey)).key,body.request_key,'Persist key before POST');
  if(checkoutPosts.length===1)throw new Error('Request timed out before result became visible');
  committed=true;
  throw new ApiFailure(409,'Original request committed with another receiver');
};
await assert.rejects(checkoutService.sendCheckout({street:'Synthetic street A'},'quote-a',checkoutStorage));
const pendingBeforeEdit=checkoutStorage.getItem(pendingKey);
assert.equal(await checkoutService.findCheckoutResult(originalKey),null);
assert.equal(checkoutStorage.getItem(pendingKey),pendingBeforeEdit,'404 must retain uncertain state');
assert.equal((await checkoutService.sendCheckout({street:'Synthetic street B'},'quote-b',checkoutStorage)).id,savedOrder.id);
assert.equal(generatedKeys,1,'Changing receiver/quote must not generate a new pending key');
assert(checkoutPosts.every(body=>body.request_key===originalKey));
assert.equal(checkoutStorage.getItem(pendingKey),pendingBeforeEdit,'Pending record is only removed after confirmed success');
checkoutApi=async(path,init)=>{
  if(path.startsWith('checkout/requests/'))throw new ApiFailure(404,'No order saved');
  const body=JSON.parse(init.body);
  assert.equal(body.request_key,originalKey);
  assert.equal(body.street,'Synthetic street B');
  return {data:{id:'first-successful-attempt'}};
};
assert.equal((await checkoutService.sendCheckout({street:'Synthetic street B'},'quote-c',checkoutStorage)).id,'first-successful-attempt');
assert.equal(generatedKeys,1);

// Legacy fingerprints must not cause key rotation; storage/network failures fail closed.
const legacyStorage=memoryStorage(JSON.stringify({key:originalKey,fingerprint:'old-input-hash'}));
checkoutApi=async()=>{throw new ApiFailure(503,'Unavailable');};
await assert.rejects(checkoutService.findCheckoutResult(originalKey),error=>error.status===503);
await assert.rejects(checkoutService.sendCheckout({street:'Synthetic replacement'},'new-quote',legacyStorage));
assert.equal(checkoutService.pendingCheckoutKey(legacyStorage),originalKey);
let unsafeRequests=0;checkoutApi=async()=>{unsafeRequests++;};
await assert.rejects(checkoutService.sendCheckout({},'quote',memoryStorage('{broken')));
await assert.rejects(checkoutService.sendCheckout({},'quote',{getItem:()=>null,setItem:()=>{throw new Error('Storage full');}}));
assert.equal(unsafeRequests,0,'Never POST without preserving a valid recovery key');

const cartModule=loadCheckout('src/lib/cart.ts',{});
const checkoutModule=loadCheckout('src/lib/checkout.ts',{'./cart':cartModule});
const {homepagePreview}=loadCheckout('src/data/homepage-preview.ts',{});
const product=homepagePreview.products[0];
const variant=product.variants.find(row=>row.is_active && ['in','low'].includes(row.stock_status));
assert(variant);
const jsx=(type,props)=>({type,props});
function checkoutHarness(storage,request,{emptyCart=false,refreshFails=false}={}) {
  const slots=[];let cursor=0;let effects=[];let dirty=false;let tree;
  const same=(a,b)=>a && b && a.length===b.length && a.every((value,index)=>Object.is(value,b[index]));
  const hooks={
    useState(initial){const index=cursor++;if(!(index in slots))slots[index]=initial;return [slots[index],value=>{slots[index]=typeof value==='function' ? value(slots[index]) : value;dirty=true;}];},
    useRef(initial){const index=cursor++;return slots[index] ??= {current:initial};},
    useCallback(callback,deps){const index=cursor++;if(!same(slots[index]?.deps,deps))slots[index]={callback,deps};return slots[index].callback;},
    useEffect(effect,deps){const index=cursor++;if(!same(slots[index]?.deps,deps)){const old=slots[index];slots[index]={deps};effects.push(()=>{old?.cleanup?.();slots[index].cleanup=effect();});}},
  };
  const redirects=[];const router={replace:url=>redirects.push(url)};
  const cart={entries:emptyCart ? [] : [{variantId:variant.id,quantity:1}],products:[product],ready:true,live:true,refresh:async()=>{if(refreshFails)throw new Error('Refresh unavailable');}};
  const service=loadCheckout('src/services/checkout.ts',{'@/lib/api':{api:request,ApiError:ApiFailure}},{crypto:{randomUUID:()=>originalKey}});
  const {CheckoutForm}=loadCheckout('src/components/features/checkout/checkout-form.tsx',{
    'react':hooks,'react/jsx-runtime':{jsx,jsxs:jsx},'@/styles/checkout.css':{},'@/data/vietnam-provinces':loadCheckout('src/data/vietnam-provinces.ts',{}),'next/link':{default:'link',__esModule:true},
    'next/navigation':{useRouter:()=>router},'../cart/cart-context':{useCart:()=>cart},'../account/account-context':{useAccountPreview:()=>({demo:false,addresses:[]})},
    '@/lib/cart':cartModule,'@/lib/checkout':checkoutModule,'@/lib/catalog':{formatPrice:value=>String(value)},'./order-items':{OrderItems:'order-items'},
    '@/lib/api':{api:request,ApiError:ApiFailure},'@/types/storefront':{displayLines:()=>[]},'@/services/checkout':service,
  },{sessionStorage:storage});
  function render(){let rounds=0;do{dirty=false;cursor=0;tree=CheckoutForm();const pending=effects;effects=[];pending.forEach(effect=>effect());assert(++rounds<10,'Unstable checkout render');}while(dirty);return tree;}
  function find(predicate,node){if(arguments.length===1)node=tree;if(!node || typeof node!=='object')return null;if(Array.isArray(node))return node.map(item=>find(predicate,item)).find(Boolean);if(predicate(node))return node;return find(predicate,node.props?.children);}
  return {render,find,redirects,async settle(){await new Promise(resolve=>setImmediate(resolve));render();},async submit(){await find(node=>node.type==='form').props.onSubmit({preventDefault(){}});render();},field(name,value){find(node=>node.props?.name===name).props.onChange({target:{value}});render();}};
}

// Regression: timeout, edit address, re-quote, POST races old commit => original order.
const uiStorage=memoryStorage();const uiCalls=[];let uiPosts=0;let uiCommitted=false;
const ui=checkoutHarness(uiStorage,async(path,init)=>{
  uiCalls.push({path,body:init?.body && JSON.parse(init.body)});
  if(path.startsWith('checkout/requests/')){if(uiCommitted)return {data:savedOrder};throw new ApiFailure(404,'Still processing');}
  if(path==='checkout/quote')return {data:{quote_id:'quote-'+uiCalls.length,items:[],subtotal:100000,total:100000,discount_amount:0}};
  if(path==='checkout'){
    if(++uiPosts===1)throw new Error('Timeout');
    uiCommitted=true;throw new ApiFailure(409,'Original order exists');
  }
  throw new Error('Unexpected request');
},{refreshFails:true});
ui.render();
for(const [name,value] of Object.entries({receiver_name:'Synthetic receiver',receiver_phone:'0900000001',province:'Test',ward:'Test',street:'Synthetic street A'}))ui.field(name,value);
assert.equal(ui.find(node=>node.props?.name==='province').type,'select');
ui.field('province','Hà Nội');
assert.equal(ui.find(node=>node.props?.name==='ward').props.value,'');
ui.field('ward','Test');
await ui.submit();await ui.submit();
const uiPending=uiStorage.getItem(pendingKey);
assert.equal(uiPosts,1);assert(uiPending);
ui.field('street','Synthetic street B');
const beforeRequote=uiCalls.length;
await ui.submit();
assert(uiCalls[beforeRequote].path.startsWith('checkout/requests/'),'Check prior result before re-quoting');
assert.equal(uiStorage.getItem(pendingKey),uiPending);
await ui.submit();await ui.settle();
assert.equal(uiPosts,2);
assert(uiCalls.filter(call=>call.path==='checkout').every(call=>call.body.request_key===originalKey));
assert.equal(ui.redirects.at(-1),'/dat-hang-thanh-cong?order=original-order');
assert.equal(uiStorage.getItem(pendingKey),null);
assert.equal(ui.find(node=>node.type==='form').props['aria-busy'],true,'Keep checkout locked during successful navigation');

// Reload with empty cart/receiver must still recover the order. A temporary 404
// keeps the recovery action available even when there is no form to submit.
let reloadReady=false;
const reloadStorage=memoryStorage(JSON.stringify({key:originalKey,fingerprint:'legacy'}));
const reloadUi=checkoutHarness(reloadStorage,async()=>{if(!reloadReady)throw new ApiFailure(404,'Not committed yet');return {data:savedOrder};},{emptyCart:true});
reloadUi.render();await reloadUi.settle();
assert.equal(checkoutService.pendingCheckoutKey(reloadStorage),originalKey);
const recoveryButton=reloadUi.find(node=>node.type==='button' && node.props.children==='Kiểm tra kết quả đơn trước');
assert(recoveryButton && !recoveryButton.props.disabled);
reloadReady=true;await recoveryButton.props.onClick();await reloadUi.settle();
assert.equal(reloadUi.redirects.at(-1),'/dat-hang-thanh-cong?order=original-order');
assert.equal(reloadStorage.getItem(pendingKey),null);
console.log('PASS: checkout timeout + receiver edit preserves key; delayed 404/409 recovers original order; reload/empty cart, legacy key, storage/network and cart-refresh failures are safe');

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
