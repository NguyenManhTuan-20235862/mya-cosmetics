// Optional development utility. Runtime seeding needs PHP and the committed JSON/JPEG files only.
const fs = require('node:fs');
const path = require('node:path');
const sharp = require('../frontend/node_modules/sharp');
const root = path.resolve(__dirname, '../backend/database/seeders/Demo');
const write = (name, data) => fs.writeFileSync(path.join(root, 'data', name + '.json'), JSON.stringify(data, null, 2) + '\n');
async function main() {
  fs.mkdirSync(path.join(root, 'data'), {recursive:true});
  fs.mkdirSync(path.join(root, 'assets'), {recursive:true});
  const sprite=path.resolve(__dirname,'../frontend/public/images/makeup-products.webp');
  for(let i=0;i<6;i++)await sharp(sprite).extract({left:(i%3)*512,top:Math.floor(i/3)*512,width:512,height:512}).jpeg({quality:85}).toFile(path.join(root,'assets',`makeup-${i}.jpg`));
  await sharp(path.resolve(__dirname,'../frontend/public/images/makeup-hero.webp')).jpeg({quality:85}).toFile(path.join(root,'assets','hero.jpg'));
  const brands=['Mây Studio','Daily Muse Demo','Éclat Demo','Form Demo','Rosy Edit','Nắng Beauty','Mộc Palette','Thương hiệu ngừng bán'].map((name,i)=>({key:`brand-${i+1}`,name:`[DEMO] ${name}`,slug:`demo-brand-${i+1}`,country:'VN',description:'Thương hiệu hư cấu dùng thử giao diện, không phải cam kết sản phẩm thật.',is_active:i!==7,image:`makeup-${i%6}.jpg`}));
  write('brands',brands);
  const categories=[['son-moi','Son môi'],['nen-mat','Nền & che khuyết điểm'],['ma-phan','Má & phấn'],['mat','Trang điểm mắt'],['dung-cu','Dụng cụ']].map(([key,name],i)=>({key,slug:`demo-${key}`,name,parent:null,sort_order:i,is_active:true}));
  [['son-li','Son lì','son-moi'],['son-tint','Son tint','son-moi'],['kem-nen','Kem nền','nen-mat'],['cushion','Cushion','nen-mat'],['phan-ma','Phấn má','ma-phan'],['phan-phu','Phấn phủ','ma-phan'],['eyeliner','Eyeliner ngừng bán','mat']].forEach(([key,name,parent],i)=>categories.push({key,slug:`demo-${key}`,name,parent,sort_order:i,is_active:key!=='eyeliner'}));
  write('categories',categories);
  const types=[['Son lì','son-li',0,189000],['Son tint','son-tint',0,169000],['Kem nền','kem-nen',1,329000],['Cushion','cushion',1,359000],['Phấn má','phan-ma',2,219000],['Phấn phủ','phan-phu',3,259000],['Mascara','mat',4,179000],['Bộ cọ','dung-cu',5,249000],['Che khuyết điểm','nen-mat',1,199000]];
  const names=['Velvet Everyday','Rose Mood','Soft Finish','Color Diary'];
  const shades=[['Hồng đất','#AC6270'],['Đỏ gạch','#9F483B'],['Cam đào','#D18469']];
  let skuIndex=0;const skus=[];
  const products=Array.from({length:36},(_,i)=>{
    const [kind,category,image,base]=types[i%types.length];
    const variants=Array.from({length:i<18?3:2},(_,v)=>{
      const index=skuIndex++;const sku=`DEMO-P${String(i+1).padStart(2,'0')}-V${v+1}`;skus.push(sku);
      return {sku,name:`${v+1} · ${image===1?['Light','Natural','Warm'][v]:image===4?'Black':image===5?['Bộ 3 cọ','Bộ 5 cọ','Cọ lẻ'][v]:shades[v][0]}`,price:base+v*10000,compare_price:i%3===0?base+v*10000+40000:null,cost_price:Math.floor(base*0.45),weight_gram:100,option_values:{shade:image===1?['Light','Natural','Warm'][v]:shades[v][0],color:image===1?['#E6C4A6','#CBA487','#B99170'][v]:shades[v][1],size:image===5?'Bộ cọ':'Quy cách mẫu'},is_active:![5,20,40,86,89].includes(index)};
    });
    return {key:`product-${i+1}`,slug:`demo-product-${String(i+1).padStart(2,'0')}`,name:`[DEMO] ${kind} ${names[Math.floor(i/9)]}`,brand:`brand-${i===33?8:i%7+1}`,category:i===35?'eyeliner':category,image:`makeup-${image}.jpg`,missing_images:[30,31,32].includes(i),short_desc:'Sản phẩm minh họa thuộc phân khúc tầm trung. Chọn phiên bản để thử đặt hàng.',description:'Dữ liệu demo dùng để kiểm tra giao diện và nghiệp vụ của Mya Cosmetics.\n\nThông tin này không mô tả sản phẩm thương mại thật.',how_to_use:'Hướng dẫn minh họa: thử màu, chọn phiên bản phù hợp. Đọc hướng dẫn thực của nhà sản xuất trước khi sử dụng.',ingredients_raw:'Thông tin thành phần đang minh họa; không dùng làm tư vấn y tế hoặc công bố mỹ phẩm.',attributes:{finish:i%2?'Tự nhiên':'Lì',collection:names[Math.floor(i/9)]},skin_types:i%2?['normal']:['dry','combination'],origin_country:'VN',is_active:i!==34,is_featured:i<12,variants};
  });
  write('products',products);
  const images=[];for(const p of products){if(p.missing_images)continue;for(let j=0;j<2;j++)images.push({key:`image-${p.key}-${j}`,product:p.key,sku:null,asset:p.image,sort_order:j,alt_text:`${p.name} — ảnh minh họa ${j+1}`});}
  for(let i=0;i<34;i++){const p=products.find(p=>p.variants.some(v=>v.sku===skus[i]));images.push({key:`image-variant-${i}`,product:p.key,sku:skus[i],asset:p.image,sort_order:0,alt_text:`${skus[i]} — ảnh minh họa`});}write('images',images);
  const users=[];for(let i=0;i<3;i++)users.push({key:`staff-${i+1}`,name:`Nhân viên Demo ${i+1}`,email:`demo.staff${String(i+1).padStart(2,'0')}@example.test`,role:'staff',is_active:i<2,phone:`09000000${String(i+1).padStart(2,'0')}`});
  for(let i=0;i<20;i++)users.push({key:`customer-${i+1}`,name:`Khách Demo ${String(i+1).padStart(2,'0')}`,email:`demo.customer${String(i+1).padStart(2,'0')}@example.test`,role:'customer',is_active:true,phone:`09100000${String(i+1).padStart(2,'0')}`,gender:i%2?'male':'female'});write('users',users);
  const addresses=[];for(let i=0;i<20;i++)addresses.push({key:`address-primary-${i+1}`,user:`customer-${i+1}`,label:'Nhà mẫu',receiver_name:`Khách Demo ${i+1}`,phone:`09100000${String(i+1).padStart(2,'0')}`,province:i%2?'Hà Nội':'TP. Hồ Chí Minh',district:null,ward:'Phường minh họa',street:`${i+1} Đường Demo (địa chỉ hư cấu)`,is_default:true});
  for(let i=0;i<10;i++)addresses.push({key:`address-other-${i+1}`,user:`customer-${i+1}`,label:'Văn phòng mẫu',receiver_name:`Khách Demo ${i+1}`,phone:`09100000${String(i+1).padStart(2,'0')}`,province:'Đà Nẵng',district:null,ward:'Phường minh họa',street:`${i+1} Đường Văn Phòng Demo`,is_default:false});write('addresses',addresses);
  const inventory=[];skus.forEach((sku,i)=>{
    const scenario=i>=70&&i<75?'low':i>=75&&i<80?'out':i>=80&&i<85?'expired':i>=85||i===68||i===69?'expiring':'normal';
    inventory.push({key:`batch-${i+1}-a`,sku,batch_code:`DEMO-B${String(i+1).padStart(3,'0')}-A`,quantity:scenario==='out'?0:scenario==='low'?3:40,expiry_days:scenario==='expired'?-7:scenario==='expiring'?10:180,received_days_ago:120,import_price:60000,operation_key:`demo:v1:receive:${i+1}:a`,movements:scenario==='normal'&&i<25?[{key:`demo:v1:adjust:${i+1}`,change:2,reason:'adjust',note:'Điều chỉnh đối soát lô demo'},{key:`demo:v1:export:${i+1}`,change:-1,reason:'export',note:'Xuất thử lô demo'},{key:`demo:v1:damage:${i+1}`,change:-1,reason:'damaged',note:'Hàng demo hư hỏng'}]:[]});
    if(i<30)inventory.push({key:`batch-${i+1}-b`,sku,batch_code:`DEMO-B${String(i+1).padStart(3,'0')}-B`,quantity:60,expiry_days:365,received_days_ago:119,import_price:60000,operation_key:`demo:v1:receive:${i+1}:b`,movements:[]});
  });
  // First FEFO lot is deliberately small; order 1 will span two lots on confirmation.
  inventory[0].quantity=2;write('inventory',inventory);
  write('settings',{low_stock_threshold:5,expiry_warning_days:30});
  const coupons=[
    {code:'DEMO10',type:'percent',value:10,min_order:0,max_discount:100000,usage_limit:100,per_user_limit:10,start_days:-150,end_days:90,is_active:true},
    {code:'DEMO30K',type:'fixed',value:30000,min_order:200000,max_discount:null,usage_limit:100,per_user_limit:10,start_days:-150,end_days:90,is_active:true},
    {code:'DEMO-VIP',type:'percent',value:15,min_order:800000,max_discount:120000,usage_limit:20,per_user_limit:1,start_days:-150,end_days:60,is_active:true},
    {code:'DEMO-EXPIRED',type:'fixed',value:20000,min_order:0,max_discount:null,usage_limit:20,per_user_limit:1,start_days:-150,end_days:-2,is_active:true},
    {code:'DEMO-FUTURE',type:'percent',value:5,min_order:0,max_discount:50000,usage_limit:20,per_user_limit:1,start_days:10,end_days:40,is_active:true},
    {code:'DEMO-OFF',type:'fixed',value:15000,min_order:0,max_discount:null,usage_limit:20,per_user_limit:1,start_days:-150,end_days:90,is_active:false},
    {code:'DEMO-LIMIT',type:'percent',value:5,min_order:0,max_discount:50000,usage_limit:3,per_user_limit:1,start_days:-150,end_days:90,is_active:true},
    {code:'DEMO-ONE',type:'fixed',value:10000,min_order:0,max_discount:null,usage_limit:100,per_user_limit:1,start_days:-150,end_days:90,is_active:true},
  ];write('coupons',coupons);
  const statuses=[...Array(12).fill('new'),...Array(8).fill('confirmed'),...Array(6).fill('packing'),...Array(6).fill('shipping'),...Array(20).fill('delivered'),...Array(5).fill('cancelled'),...Array(3).fill('returned')];
  const guestIndexes=new Set([0,1,2,3,4,5,12,13,14,20,21,22,26,27,28,40,41,52,53,57]);
  const orders=statuses.map((status,i)=>{
    const customer=guestIndexes.has(i)?null:`customer-${i%16+1}`;
    const coupon=customer&&((i>=15&&i<=19)||(i>=29&&i<=35))?'DEMO10':customer&&i>=23&&i<=25?'DEMO-LIMIT':customer&&i===36?'DEMO-ONE':customer&&i===8?'DEMO30K':null;
    const first=i>=15&&i<=17?skus[0]:skus[(i*3)%60];
    return {key:`order-${i+1}`,customer,status,days_ago:status==='new'?i:7+(i*7)%80,shipping_fee:i%3?30000:0,shipping_pending:status==='new'&&i<8,coupon,receiver_name:`Người nhận Demo ${i+1}`,receiver_phone:`09200000${String(i+1).padStart(2,'0')}`,receiver_email:`demo.order${i+1}@example.test`,province:i%2?'Hà Nội':'TP. Hồ Chí Minh',district:null,ward:'Phường minh họa',street:`${i+1} Đường Đơn Hàng Demo`,customer_note:'Đơn hư cấu dùng thử hệ thống, không giao hàng thực tế.',cancel_after_confirm:status==='cancelled'&&i>=54,items:[{sku:first,quantity:i>=15&&i<=17?3:i%2+1},{sku:skus[((i*3)%60+6)%60],quantity:1},...(i%3===0?[{sku:skus[((i*3)%60+12)%60],quantity:1}]:[])]};
  });
  // A separate bulk fixture exceeds the first lot (max 41), proving saved FEFO split without changing prior demo orders.
  orders.push({key:'order-fefo',customer:'customer-17',status:'confirmed',days_ago:1,shipping_fee:30000,shipping_pending:false,coupon:null,receiver_name:'Người nhận Demo FEFO',receiver_phone:'0920000099',receiver_email:'demo.fefo@example.test',province:'TP. Hồ Chí Minh',district:null,ward:'Phường minh họa',street:'99 Đường FEFO Demo',customer_note:'Đơn mua lô minh họa để nhìn thấy phân bổ hai lô; không giao hàng thực.',cancel_after_confirm:false,items:[{sku:skus[3],quantity:42}]});
  write('orders',orders);
  const reviews=[];const delivered=orders.filter(o=>o.status==='delivered'&&o.customer);for(const o of delivered)for(const item of o.items){if(reviews.length===24)break;const p=products.find(p=>p.variants.some(v=>v.sku===item.sku));if(reviews.some(r=>r.order===o.key&&r.product===p.key))continue;reviews.push({key:`review-${reviews.length+1}`,order:o.key,product:p.key,rating:reviews.length%5+1,content:['Màu đẹp, đóng gói gọn. Đây là đánh giá demo.','Sản phẩm mẫu phù hợp để thử luồng đánh giá.','Đánh giá minh họa: mong cải thiện thời gian giao.'][reviews.length%3],is_approved:reviews.length<18,admin_reply:reviews.length%3===0?'Cảm ơn bạn. Phản hồi này thuộc bộ demo.':null});}write('reviews',reviews);
  const carts=[];for(let i=0;i<10;i++)carts.push({key:`cart-${i+1}`,customer:i<8?`customer-${i+1}`:null,items:[{sku:skus[i*3],quantity:i%3+1},...(i===1?[{sku:skus[75],quantity:20}]:i===2?[{sku:skus[85],quantity:1}]:[{sku:skus[i*3+1],quantity:1}])]});write('carts',carts);
  const wishlist=[];for(let i=0;i<15;i++)wishlist.push({customer:'customer-1',product:`product-${i+1}`});for(let i=0;i<35;i++)wishlist.push({customer:`customer-${Math.floor(i/5)+2}`,product:`product-${i%30+1}`});write('wishlist',wishlist);
  write('banners',Array.from({length:4},(_,i)=>({key:`banner-${i+1}`,title:`[DEMO] ${['Sắc màu mỗi ngày','Banner tắt','Bộ sưu tập dự phòng','Ưu đãi dự phòng'][i]}`,image:'hero.jpg',link_url:'/products',position:'home_hero',is_active:i===0})));
  const articleTitles=['Chọn son theo sắc độ','Lớp nền cho mỗi ngày','Cách chọn phấn má','Cọ trang điểm cơ bản','Phối màu mắt nhẹ nhàng','Làm sạch dụng cụ','Hiểu về phấn phủ','Chọn màu cushion','Mascara và eyeliner','Trang điểm đi làm','Bảo quản mỹ phẩm','Đọc hạn sử dụng','Bản nháp bộ sưu tập','Bản nháp hướng dẫn','Bài viết hẹn lịch'];
  write('posts',articleTitles.map((title,i)=>({key:`post-${i+1}`,slug:`demo-article-${i+1}`,title:`[DEMO] ${title}`,excerpt:'Bài viết minh họa để thử danh sách, chi tiết và quản trị nội dung.',content:'Đây là nội dung demo của Mya Cosmetics, không phải tư vấn chuyên môn.\n\nBạn có thể chỉnh bài và ảnh trong trang quản trị.\n\nKhi có sản phẩm thật, thay nội dung bằng hướng dẫn và thông tin đã kiểm chứng.',image:`makeup-${i%6}.jpg`,is_published:i<12||i===14,publish_days:i===14?7:-i-1,author:i%2?'staff-1':null})));
  write('consultations',Array.from({length:20},(_,i)=>({key:`contact-${i+1}`,name:`Khách tư vấn Demo ${i+1}`,phone:`09300000${String(i+1).padStart(2,'0')}`,email:`demo.contact${i+1}@example.test`,user:i<10?`customer-${i+1}`:null,product:i%2?null:`product-${i%30+1}`,message:'Yêu cầu minh họa: tôi muốn được tư vấn chọn màu trang điểm phù hợp.',status:['new','in_progress','resolved','closed'][Math.floor(i/5)],assignee:i<5?null:`staff-${i%2+1}`,days_ago:i+1,internal_note:i<5?null:'Đã xử lý yêu cầu demo, không gọi hoặc gửi email thực.'})));
  console.log(JSON.stringify({products:products.length,skus:skus.length,images:images.length,inventory:inventory.length,orders:orders.length,reviews:reviews.length,addresses:addresses.length,wishlist:wishlist.length}));
}
main().catch(e=>{console.error(e);process.exit(1);});
