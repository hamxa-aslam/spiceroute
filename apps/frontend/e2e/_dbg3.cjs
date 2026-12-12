const { chromium } = require('@playwright/test');
(async () => {
  const token = process.argv[2];
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const page = await context.newPage();
  const h = { 'Accept':'application/json','Content-Type':'application/json','Authorization':'Bearer '+token };
  const api = async (m,p,b) => { const r = await page.request.fetch('http://127.0.0.1:8000'+p,{method:m,headers:h,data:b}); const t=await r.text(); let j=null; try{j=t?JSON.parse(t):null}catch{} return {s:r.status(),j,t}; };
  const invs = await api('GET','/api/v1/sales-invoices?per_page=1');
  const inv = (invs.j.data||[])[0] || (invs.j.data && invs.j.data.data && invs.j.data.data[0]);
  console.log('inv', inv && inv.id, inv && inv.status, inv && inv.customer_id, inv && inv.warehouse_id);
  const detail = await api('GET', `/api/v1/sales-invoices/${inv.id}`);
  const items = detail.j.data?.items || [];
  console.log('items', JSON.stringify(items[0]).slice(0,400));
  const sr = await api('POST','/api/v1/sales-returns',{customer_id:inv.customer_id,sales_invoice_id:inv.id,warehouse_id:inv.warehouse_id,reason:'Damaged',items:[{variant_id:items[0].variant_id,quantity:1,unit_price:items[0].unit_price,batch_no:items[0].batch_no||undefined}]});
  console.log('sr', sr.s, JSON.stringify(sr.j).slice(0,600));
  await browser.close();
})().catch(e=>{ console.error(e.message); process.exit(1); });
