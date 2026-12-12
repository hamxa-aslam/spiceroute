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
  const prod = await api('POST','/api/v1/products',{name:`P${suffix}`,sku:`SKU${suffix}`,base_unit_id:unit.j.data.id,is_active:true});
  console.log('prod', prod.s, JSON.stringify(prod.j).slice(0,200));
  const variant = await api('POST','/api/v1/product-variants',{product_id:prod.j.data.id,name:'1kg',sku:`V${suffix}`,stock_unit_id:unit.j.data.id,is_active:true});
  console.log('variant', variant.s, JSON.stringify(variant.j).slice(0,500));
  await browser.close();
})().catch(e=>{ console.error(e.message); process.exit(1); });
