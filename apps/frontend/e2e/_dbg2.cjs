const { chromium } = require('@playwright/test');
(async () => {
  const token = process.argv[2];
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const page = await context.newPage();
  const h = { 'Accept':'application/json','Content-Type':'application/json','Authorization':`Bearer ${token}` };
  const api = async (m,p,b) => { const r = await page.request.fetch(`http://127.0.0.1:8000${p}`,{method:m,headers:h,data:b}); const t=await r.text(); let j=null; try{j=t?JSON.parse(t):null}catch{} return {s:r.status(),j,t}; };
  const suffix = Date.now();
  const unit = await api('POST','/api/v1/units',{name:`Kg${suffix}`,symbol:'kg',is_active:true});
  const prod = await api('POST','/api/v1/products',{name:`P${suffix}`,sku:`SKU${suffix}`,base_unit_id:unit.j.data.id,is_active:true, variants:[{name:'1kg',sku:`V${suffix}`,stock_unit_id:unit.j.data.id,pack_size:1,is_active:true}]});
  const variantId = prod.j.data.variants[0].id;
  const price = await api('POST','/api/v1/product-prices',{variant_id:variantId,cost_price:80,minimum_selling_price:100,standard_selling_price:150,effective_from:new Date().toISOString().slice(0,10)});
  console.log('price', price.s, JSON.stringify(price.j).slice(0,400));
  await browser.close();
})().catch(e=>{ console.error(e.message); process.exit(1); });
