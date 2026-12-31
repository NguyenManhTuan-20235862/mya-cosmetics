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
  const values = new Map();
  if (initial !== null) values.set(pendingKey, initial);
  return {
    getItem: key => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: key => values.delete(key),
  };
}
const pendingKey='mya.checkout.pending.v1';
const loadSavedCoupon = sessionStorage => loadCheckout('src/lib/saved-coupon.ts', {}, { sessionStorage });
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
function checkoutHarness(storage,request,{emptyCart=false,refreshFails=false,account={}}={}) {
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
    'next/navigation':{useRouter:()=>router},'../cart/cart-context':{useCart:()=>cart},'../account/account-context':{useAccountPreview:()=>({demo:false,addresses:[],...account})},
    '@/lib/cart':cartModule,'@/lib/checkout':checkoutModule,'@/lib/catalog':{formatPrice:value=>String(value)},'./order-items':{OrderItems:'order-items'},
    '@/lib/api':{api:request,ApiError:ApiFailure},'@/types/storefront':{displayLines:()=>[]},'@/services/checkout':service,
    '@/lib/saved-coupon':loadSavedCoupon(storage),
  },{sessionStorage:storage});
  function render(){let rounds=0;do{dirty=false;cursor=0;tree=CheckoutForm();const pending=effects;effects=[];pending.forEach(effect=>effect());assert(++rounds<10,'Unstable checkout render');}while(dirty);return tree;}
  function find(predicate,node){if(arguments.length===1)node=tree;if(!node || typeof node!=='object')return null;if(Array.isArray(node))return node.map(item=>find(predicate,item)).find(Boolean);if(predicate(node))return node;return find(predicate,node.props?.children);}
  return {render,find,redirects,async settle(){await new Promise(resolve=>setImmediate(resolve));render();},async submit(){await find(node=>node.type==='form').props.onSubmit({preventDefault(){}});render();},field(name,value){find(node=>node.props?.name===name).props.onChange({target:{value}});render();}};
}

// Coupon persistence and checkout wait for the authenticated account without requesting a quote.
const couponStorage = memoryStorage();
const coupons = loadSavedCoupon(couponStorage);
assert.equal(coupons.readSavedCoupon(), null);
assert.equal(coupons.saveCoupon('TEST10'), true);
assert.equal(coupons.saveCoupon('TEST15'), true);
const unavailableCoupons = loadCheckout('src/lib/saved-coupon.ts', {});
assert.equal(unavailableCoupons.readSavedCoupon(), null);
assert.equal(unavailableCoupons.saveCoupon('TEST10'), false);
assert.doesNotThrow(() => unavailableCoupons.clearSavedCoupon());

const couponAccount = { ready: false, user: null };
const couponRequests = [];
const couponUi = checkoutHarness(couponStorage, async path => {
  couponRequests.push(path);
  return { data: { enabled: false } };
}, { account: couponAccount });
const couponInput = () => couponUi.find(node => node.props?.id === 'coupon');
couponUi.render();
assert.ok(!couponInput());
couponAccount.ready = true;
couponUi.render();
assert.ok(!couponInput());
couponAccount.user = { id: 'test-customer' };
couponUi.render();
assert.equal(couponInput().props.value, 'TEST15');
couponInput().props.onChange({ target: { value: 'MANUAL' } });
couponAccount.ready = false;
couponUi.render();
couponAccount.ready = true;
couponUi.render();
assert.equal(couponInput().props.value, 'MANUAL');
couponInput().props.onChange({ target: { value: '' } });
await couponUi.settle();
assert.equal(couponInput().props.value, '');
assert.deepEqual(couponRequests, ['checkout/areas']);

const offerRequests = [];
const offerEnv = { STOREFRONT_MODE: 'preview' };
const { getPublicOffers } = loadCheckout('src/services/offers.ts', {
  'server-only': {},
  react: { cache: fn => fn },
  '@/lib/server-api': { serverApi: async path => {
    offerRequests.push(path);
    return { data: [], meta: { requires_account: true, requires_verified_email: false } };
  } },
}, { process: { env: offerEnv } });
assert.equal(await getPublicOffers(), null);
assert.deepEqual(offerRequests, []);
offerEnv.STOREFRONT_MODE = 'live';
assert.equal((await getPublicOffers()).data.length, 0);
assert.deepEqual(offerRequests, ['offers']);
console.log('Đạt kiểm tra lưu một mã, lỗi storage, điền mã sau đăng nhập, giữ mã nhập tay và API ưu đãi theo chế độ.');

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
ui.field('shipping_method','express');
await ui.submit();await ui.submit();
const uiPending=uiStorage.getItem(pendingKey);
assert.equal(uiPosts,1);assert(uiPending);
ui.field('street','Synthetic street B');
ui.field('shipping_method','province');
const beforeRequote=uiCalls.length;
await ui.submit();
assert(uiCalls[beforeRequote].path.startsWith('checkout/requests/'),'Check prior result before re-quoting');
assert.equal(uiStorage.getItem(pendingKey),uiPending);
await ui.submit();await ui.settle();
assert.equal(uiPosts,2);
assert(uiCalls.filter(call=>call.path==='checkout').every(call=>call.body.request_key===originalKey));
assert.deepEqual(uiCalls.filter(call=>call.path==='checkout').map(call=>call.body.shipping_method),['express','province']);
assert.equal(ui.redirects.at(-1),'/dat-hang-thanh-cong?order=original-order');
assert.equal(uiStorage.getItem(pendingKey),null);
assert.equal(ui.find(node=>node.type==='form').props['aria-busy'],true,'Keep checkout locked during successful navigation');

// Reload with empty cart/receiver must still recover the order. A temporary 404
// keeps the recovery action available even when there is no form to submit.
let reloadReady=false;
const reloadStorage=memoryStorage(JSON.stringify({key:originalKey,fingerprint:'legacy'}));
const reloadedCoupon = loadSavedCoupon(reloadStorage);
assert.equal(reloadedCoupon.saveCoupon('TEST10'), true);
const reloadUi=checkoutHarness(reloadStorage,async()=>{if(!reloadReady)throw new ApiFailure(404,'Not committed yet');return {data:savedOrder};},{emptyCart:true});
reloadUi.render();await reloadUi.settle();
assert.equal(checkoutService.pendingCheckoutKey(reloadStorage),originalKey);
assert.equal(reloadedCoupon.readSavedCoupon(), 'TEST10');
const recoveryButton=reloadUi.find(node=>node.type==='button' && node.props.children==='Kiểm tra kết quả đơn trước');
assert(recoveryButton && !recoveryButton.props.disabled);
reloadReady=true;await recoveryButton.props.onClick();await reloadUi.settle();
assert.equal(reloadUi.redirects.at(-1),'/dat-hang-thanh-cong?order=original-order');
assert.equal(reloadStorage.getItem(pendingKey),null);
assert.equal(reloadedCoupon.readSavedCoupon(), null);
console.log('PASS: checkout timeout + receiver edit preserves key; delayed 404/409 recovers original order; reload/empty cart, legacy key, storage/network and cart-refresh failures are safe');

// Render the real review components with HTTP/hook doubles; React performs text escaping.
const {renderToStaticMarkup}=await import('react-dom/server');
const jsxRuntime=await import('react/jsx-runtime');
const realReact=await import('react');
function loadModule(file,requireModule){
  const exports={};
  const code=ts.transpileModule(readFileSync(file,'utf8'),{
    compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX},
  }).outputText;
  vm.runInNewContext(code,{exports,process:{env:{NEXT_PUBLIC_API_URL:'https://api.example.test/api/v1'}},require:requireModule});
  return exports;
}
const reviewLib=loadModule('src/lib/reviews.ts',name=>{throw new Error('Unexpected reviews lib dependency: '+name);});
const stars=loadModule('src/components/features/products/review-stars.tsx',name=>{
  if(name==='react/jsx-runtime')return jsxRuntime;
  throw new Error('Unexpected stars dependency: '+name);
});
function reviewHarness(request,handlers) {
  const slots=[];const dependencies=[];const cleanups=[];let cursor=0;let effects=[];let tree;
  const hooks={
    useState(initial){const i=cursor++;if(!(i in slots))slots[i]=initial;return [slots[i],next=>{slots[i]=typeof next==='function' ? next(slots[i]) : next;}];},
    useRef(initial){const i=cursor++;if(!(i in slots))slots[i]={current:initial};return slots[i];},
    useCallback(callback,deps){const i=cursor++;if(!dependencies[i] || deps.some((value,index)=>value!==dependencies[i][index])){dependencies[i]=deps;slots[i]=callback;}return slots[i];},
    useEffect(effect,deps){const i=cursor++;if(!dependencies[i] || deps.some((value,index)=>value!==dependencies[i][index])){
      cleanups[i]?.();dependencies[i]=deps;effects.push(()=>{cleanups[i]=effect();});
    }},
  };
  const component=loadModule('src/components/features/products/product-reviews.tsx',name=>{
    if(name==='react')return hooks;
    if(name==='react/jsx-runtime')return jsxRuntime;
    if(name==='@/lib/api')return {api:request};
    if(name==='@/lib/reviews')return reviewLib;
    if(name==='./review-stars')return stars;
    if(name==='@/styles/reviews.css')return {};
    throw new Error('Unexpected review dependency: '+name);
  });
  function render(){cursor=0;tree=component.ProductReviews({slug:'synthetic-review',...handlers});return renderToStaticMarkup(tree);}
  async function settle(){const queued=effects;effects=[];queued.forEach(effect=>effect());for(let i=0;i<12;i++)await Promise.resolve();return render();}
  function elements(node,predicate){
    if(Array.isArray(node))return node.flatMap(child=>elements(child,predicate));
    if(!node || typeof node!=='object' || !node.props)return [];
    return [...(predicate(node) ? [node] : []),...elements(node.props.children,predicate)];
  }
  return {render,settle,elements:predicate=>elements(tree,predicate),click(label){const button=elements(tree,node=>node.type==='button' && node.props.children===label)[0];assert(button,'Missing button: '+label);button.props.onClick();render();},dispose(){cleanups.forEach(cleanup=>cleanup?.());}};
}
const imagePath=(id,index)=>`products/synthetic-review/reviews/${id}/images/${index}`;
const review={id:'review-1',rating:5,content:'Customer comment',created_at:'2026-10-18T08:00:00Z',author:'Khách đã mua hàng',images:[]};
const reply="Cảm ơn bạn!\n<script>window.syntheticReviewXss=true</script>";
const reviewCalls=[];const activated=[];const opened=[];const summaries=[];
const syntheticSummary={count:4,average:4.5,distribution:{5:3,4:1,3:0,2:0,1:0}};
const reviews=reviewHarness(async path=>{
  reviewCalls.push(path);
  return path.endsWith('page=1')
    ? {data:[{...review,admin_reply:reply,images:[imagePath('review-1',0),imagePath('review-1',1)]},{...review,id:'no-reply',admin_reply:null},{...review,id:'empty-reply',admin_reply:''},{...review,id:'blank-reply',admin_reply:'  \n ',content:'<b>Injected</b>'}],meta:{last_page:2,summary:syntheticSummary}}
    : {data:[{...review,id:'second-page',admin_reply:'Page two reply',content:'Second page comment'}],meta:{last_page:2}};
},{onActive:row=>activated.push(row?.id ?? null),onOpen:(row,index)=>opened.push([row.id,index]),onSummary:summary=>summaries.push(summary)});
assert(reviews.render().includes('Đang tải đánh giá…'));
const firstPage=await reviews.settle();
assert.equal((firstPage.match(/class="product-review-card"/g) || []).length,4);
assert.equal((firstPage.match(/Shop đã phản hồi/g) || []).length,1,'Only nonblank replies are flagged; the reply text itself belongs to the detail dialog');
assert(firstPage.includes('Customer comment') && firstPage.includes('2 ảnh'));
assert(firstPage.includes('&lt;b&gt;Injected&lt;/b&gt;') && !firstPage.includes('<b>Injected</b>'),'Review text must be escaped');
assert.deepEqual(activated,['review-1'],'The first review with photos is previewed by default');
assert.deepEqual(summaries,[syntheticSummary],'The first page reports its rating summary');
const hovered=reviews.elements(node=>node.type==='article' && node.props.onMouseEnter)[1];hovered.props.onMouseEnter();
assert.equal(activated.at(-1),'no-reply','Pointing at a review previews it');
reviews.click('Xem chi tiết');assert.deepEqual(opened,[['review-1',0]]);
// Scrolling near the end loads the next page once; a second event while loading is ignored.
const scroller=reviews.elements(node=>typeof node.props.onScroll==='function')[0];
scroller.props.onScroll({currentTarget:{scrollHeight:1000,scrollTop:100,clientHeight:300}});await reviews.settle();
assert.deepEqual(reviewCalls,['products/synthetic-review/reviews?page=1'],'Far from the end loads nothing');
scroller.props.onScroll({currentTarget:{scrollHeight:1000,scrollTop:800,clientHeight:300}});
scroller.props.onScroll({currentTarget:{scrollHeight:1000,scrollTop:800,clientHeight:300}});
const secondPage=await reviews.settle();
assert(secondPage.includes('Second page comment') && secondPage.includes('Customer comment'),'The next page is appended, not swapped in');
assert.deepEqual(reviewCalls,['products/synthetic-review/reviews?page=1','products/synthetic-review/reviews?page=2']);
assert.equal(summaries.length,1,'Later pages do not report the summary again');
assert(!secondPage.includes('Xem thêm đánh giá'),'No more-button once every page is loaded');
reviews.dispose();
// A page cached before photos existed has no images field.
const legacy=reviewHarness(async()=>({data:[{id:'legacy',rating:3,content:'Old cached review',created_at:'2026-10-01T08:00:00Z',author:'Khách đã mua hàng',admin_reply:null}],meta:{last_page:1}}),{onActive:()=>{},onOpen:()=>{}});
legacy.render();assert((await legacy.settle()).includes('Old cached review'));legacy.dispose();
let attempts=0;
const retry=reviewHarness(async()=>{if(attempts++===0)throw new Error('Synthetic review failure');return {data:[],meta:{last_page:1}};},{onActive:()=>{},onOpen:()=>{}});
retry.render();assert((await retry.settle()).includes('role="alert"'));retry.click('Thử lại');
assert((await retry.settle()).includes('Chưa có đánh giá được duyệt.'));retry.dispose();
// The detail dialog shows the full text, the shop reply and the photos. The modal frame is a pass-through here.
const detail=loadModule('src/components/features/products/review-detail.tsx',name=>{
  if(name==='react')return realReact;
  if(name==='react/jsx-runtime')return jsxRuntime;
  if(name==='@/components/ui/modal')return {Modal:({children})=>children};
  if(name==='@/lib/reviews')return reviewLib;
  if(name==='./review-stars')return stars;
  if(name==='@/styles/reviews.css')return {};
  throw new Error('Unexpected review detail dependency: '+name);
}).default;
const detailMarkup=renderToStaticMarkup(realReact.createElement(detail,{review:{...review,content:'Line one\nLine two',admin_reply:reply,images:[imagePath('review-1',0),imagePath('review-1',1)]},startIndex:1,onClose(){}}));
assert(detailMarkup.includes('Phản hồi từ shop') && detailMarkup.includes('Cảm ơn bạn!\n&lt;script&gt;') && !detailMarkup.includes('<script>'),'Reply must be escaped text with newlines preserved');
assert(detailMarkup.includes('Line one\nLine two'),'Customer text keeps its line breaks');
assert(detailMarkup.includes('src="https://api.example.test/api/v1/'+imagePath('review-1',1)+'"'),'The photo opens at the requested index from the API base');
const noReplyMarkup=renderToStaticMarkup(realReact.createElement(detail,{review:{...review,admin_reply:' \n'},onClose(){}}));
assert(!noReplyMarkup.includes('Phản hồi từ shop'),'Blank replies create no shop block');
const ratingLib=loadModule('src/lib/rating.ts',name=>{throw new Error('Unexpected rating lib dependency: '+name);});
const ratingParts=loadModule('src/components/features/products/product-rating.tsx',name=>{
  if(name==='react/jsx-runtime')return jsxRuntime;
  if(name==='@/lib/rating')return ratingLib;
  if(name==='@/styles/rating.css')return {};
  throw new Error('Unexpected rating component dependency: '+name);
});
const summaryPart=loadModule('src/components/features/products/review-summary.tsx',name=>{
  if(name==='react/jsx-runtime')return jsxRuntime;
  if(name==='@/lib/rating')return ratingLib;
  if(name==='./product-rating')return ratingParts;
  if(name==='@/styles/rating.css')return {};
  throw new Error('Unexpected review summary dependency: '+name);
});
const cardRating=props=>renderToStaticMarkup(realReact.createElement(ratingParts.ProductRating,props));
assert.equal(cardRating({}),'');
assert.equal(cardRating({average:0,count:0}),'','A product without reviews shows no rating line');
const fewMarkup=cardRating({average:1,count:2});
assert(fewMarkup.includes('Mới có 2 đánh giá') && !fewMarkup.includes('rating-stars') && !fewMarkup.includes('1,0'),'Under three reviews only the count is shown');
const scoreMarkup=cardRating({average:4.5,count:18});
assert(scoreMarkup.includes('4,5') && scoreMarkup.includes('(18)') && scoreMarkup.includes('width:90%') && scoreMarkup.includes('aria-label="4,5 trên 5 sao"'),'Three or more reviews show stars, score and count');
const summaryMarkup=summary=>renderToStaticMarkup(realReact.createElement(summaryPart.ReviewSummary,{summary}));
assert.equal(summaryMarkup({count:0,average:0,distribution:{}}),'');
const fewSummary=summaryMarkup({count:2,average:1.5,distribution:{1:1,2:1}});
assert(fewSummary.includes('Mới có 2 đánh giá') && !fewSummary.includes('<ul'),'Under three reviews there is no score or bars');
const fullSummary=summaryMarkup(syntheticSummary);
assert.equal((fullSummary.match(/<li>/g) || []).length,5,'One bar per star');
assert(fullSummary.includes('4,5') && fullSummary.includes('4 đánh giá') && fullSummary.includes('width:75%') && fullSummary.includes('width:25%') && fullSummary.includes('width:0%'),'Bars are proportional to the review count');
assert(fullSummary.indexOf('5 sao')<fullSummary.indexOf('1 sao'),'Bars run from five stars down to one');
console.log('PASS: real review components render scrolling list with lazy pages, hover preview and open handlers, shop reply flag, detail dialog with escaped reply/photos, legacy payloads and error/retry/empty states, plus the rating line and summary');
