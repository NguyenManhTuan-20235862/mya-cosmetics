// HTTP measurements for scripts/verify-performance.ps1's disposable production stack.
import { performance } from 'node:perf_hooks';
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
const samples=Number(process.env.PERFORMANCE_SAMPLES || 10);
assert(Number.isInteger(samples) && samples>=3 && samples<=10);
const api='http://nginx/api/v1';
const frontend='http://127.0.0.1:3000';
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function read(url,options={}){
  for(let attempt=0;attempt<3;attempt++){
    const start=performance.now();const response=await fetch(url,{...options,signal:AbortSignal.timeout(45000)});
    const first=performance.now();const body=await response.text();
    if(response.status===429){const seconds=Math.max(1,Math.min(60,Number(response.headers.get('retry-after')) || 60));console.log(JSON.stringify({rate_limit_wait_seconds:seconds}));await pause(seconds*1000);continue;}
    assert.equal(response.status,200,`HTTP ${response.status} at ${new URL(url).pathname}`);
    return {response,body,ttfb_ms:first-start,total_ms:performance.now()-start};
  }
  throw new Error('Benchmark remained rate limited; do not disable application limits.');
}
function summary(values){const sorted=[...values].sort((a,b)=>a-b);const median=(sorted[Math.floor((sorted.length-1)/2)]+sorted[Math.ceil((sorted.length-1)/2)])/2;return {median_ms:Math.round(median),min_ms:Math.round(sorted[0]),max_ms:Math.round(sorted.at(-1))};}
async function nextCatalogWindow(){console.log('Respecting catalog rate limits: starting the next phase after 60 seconds.');await pause(60000);}
for(const path of ['/health','/products?per_page=12','/products/performance-public']){
  await read(api+path);const rows=[];
  for(let i=0;i<samples;i++)rows.push(await read(api+path));
  console.log(JSON.stringify({api:path,samples,ttfb:summary(rows.map(row=>row.ttfb_ms)),complete:summary(rows.map(row=>row.total_ms))}));
}
await nextCatalogWindow();
for(const path of ['/','/products','/products/performance-public','/categories/performance-makeup','/search?q=benchmark','/gio-hang','/dat-hang','/tai-khoan']){
  await read(frontend+path);const count=['/','/products','/products/performance-public'].includes(path) ? samples : 3;const rows=[];
  for(let i=0;i<count;i++)rows.push(await read(frontend+path));
  console.log(JSON.stringify({page:path,samples:count,ttfb:summary(rows.map(row=>row.ttfb_ms)),complete:summary(rows.map(row=>row.total_ms)),html_bytes:Buffer.byteLength(rows[0].body)}));
}
const publicResponse=await read(api+'/products?per_page=12',{headers:{'Accept-Encoding':'gzip'}});
assert.equal(publicResponse.response.headers.get('content-encoding'),'gzip','Public JSON is not compressed.');
assert.match(publicResponse.response.headers.get('vary') || '',/Accept-Encoding/i);
const privateResponse=await read(api+'/cart?summary=1',{headers:{Origin:'http://localhost:3000','Accept-Encoding':'gzip'}});
assert.equal(privateResponse.response.headers.get('content-encoding'),null,'Cart response was compressed by the public rule.');
assert.match(privateResponse.response.headers.get('cache-control') || '',/no-store/);
// A second standalone server uses a proxy only for this regression, never the live API.
let mode='slow';let relatedReplyAt=0;let relatedSeen=false;let productReads=0;
const proxy=http.createServer((request,response)=>{
  const url=new URL(request.url,'http://proxy');
  if(url.pathname==='/api/v1/products/performance-public')productReads++;
  const related=url.pathname==='/api/v1/products' && url.searchParams.get('per_page')==='5';
  if(related){relatedSeen=true;setTimeout(()=>{relatedReplyAt=performance.now();if(mode==='error'){response.writeHead(503,{'Content-Type':'application/json'});response.end('{"message":"Fixture unavailable"}');}else forward();},3000);}else forward();
  function forward(){const upstream=http.request('http://nginx'+request.url,{method:request.method,headers:{...request.headers,host:'nginx'}},result=>{response.writeHead(result.statusCode,result.headers);result.pipe(response);});upstream.on('error',()=>{response.writeHead(502);response.end();});request.pipe(upstream);}
});
await new Promise(resolve=>proxy.listen(0,'127.0.0.1',resolve));
const child=spawn(process.execPath,['server.js'],{env:{...process.env,PORT:'3100',HOSTNAME:'127.0.0.1',API_URL:`http://127.0.0.1:${proxy.address().port}/api/v1`},stdio:['ignore','pipe','pipe']});
try{
  await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(new Error('Isolated SSR server did not start.')),20000);child.stdout.on('data',data=>{if(String(data).includes('Ready in')){clearTimeout(timer);resolve();}});child.on('error',reject);child.on('exit',()=>{clearTimeout(timer);reject(new Error('Isolated SSR server exited.'));});});
  for(mode of ['slow','error']){
    relatedSeen=false;relatedReplyAt=0;productReads=0;let productAt=0;let html='';const decoder=new TextDecoder();
    const response=await fetch('http://127.0.0.1:3100/products/performance-public',{signal:AbortSignal.timeout(20000)});
    assert.equal(response.status,200);
    for await(const chunk of response.body){html+=decoder.decode(chunk,{stream:true});if(!productAt && html.includes('class="product-detail-main"'))productAt=performance.now();}
    html+=decoder.decode();
    assert(relatedSeen && relatedReplyAt && productAt && productAt<relatedReplyAt,'Main product waited for related products.');
    assert.equal(productReads,1,'Metadata and page fetched product detail twice.');
    assert(html.includes(mode==='error' ? 'Bạn có thể xem thêm sản phẩm' : 'Son benchmark'),'Related result/fallback missing.');
    console.log(JSON.stringify({ssr_related:mode,main_before_related_ms:Math.round(relatedReplyAt-productAt)}));
  }
}finally{
  if(child.exitCode===null){const exited=new Promise(resolve=>child.once('exit',resolve));child.kill('SIGTERM');await exited;}
  proxy.closeAllConnections();await new Promise(resolve=>proxy.close(resolve));
}
// A brief, bounded read burst. Respect throttling and report errors, not a production capacity claim.
await nextCatalogWindow();
for(const concurrency of [1,5,10]){
  const rows=await Promise.all(Array.from({length:concurrency},()=>read(api+'/products?per_page=12')));
  console.log(JSON.stringify({concurrent_readers:concurrency,complete:summary(rows.map(row=>row.total_ms))}));
}
console.log('PASS: HTTP public compression, private no-store, production pages, bounded concurrent reads.');
