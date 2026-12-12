const { chromium } = require('@playwright/test');
(async () => {
  const token = process.argv[2];
  if (!token) throw new Error('pass token');
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const page = await context.newPage();
  const results = [];
  const ok = (name, cond) => { results.push({name, pass: !!cond}); console.log((cond?'PASS':'FAIL')+' - '+name); };

  await page.goto('/login');
  await page.getByLabel('Email').fill('admin@spiceroute.dev');
  await page.getByLabel('Password').fill('password');
  await page.getByRole('button', { name: /sign in/i }).click();
  await page.waitForTimeout(2500);
  ok('auth login UI', page.url().includes('127.0.0.1:5173') && !page.url().includes('/login'));

  const h = { 'Accept':'application/json','Content-Type':'application/json','Authorization':`Bearer ${token}` };
  const api = async (m,p,b) => { const r = await page.request.fetch(`http://127.0.0.1:8000${p}`,{method:m,headers:h,data:b}); const t=await r.text(); let j=null; try{j=t?JSON.parse(t):null}catch{} return {s:r.status(),j,t}; };
  // token-based resource calls are the API smoke check below

  await page.goto('/products'); await page.waitForTimeout(1000); ok('products page', await page.locator('h1').filter({hasText:/products/i}).isVisible());
  const suffix = Date.now();
  const unit = await api('POST','/api/v1/units',{name:`Kg${suffix}`,symbol:'kg',is_active:true}); ok('create unit', unit.s===201);
  const supplier = await api('POST','/api/v1/suppliers',{name:`S${suffix}`,is_active:true}); ok('create supplier', supplier.s===201);
  const customer = await api('POST','/api/v1/customers',{name:`C${suffix}`,is_active:true}); ok('create customer', customer.s===201);
  const wh = await api('POST','/api/v1/warehouses',{name:`W${suffix}`,code:`W${String(suffix).slice(-4)}`,is_active:true}); ok('create warehouse', wh.s===201);
  const loc = await api('POST','/api/v1/stock-locations',{warehouse_id:wh.j.data.id,name:`L${suffix}`,type:'warehouse',is_active:true}); ok('create location', loc.s===201);
  const prod = await api('POST','/api/v1/products',{name:`P${suffix}`,sku:`SKU${suffix}`,base_unit_id:unit.j.data.id,is_active:true, variants:[{name:'1kg',sku:`V${suffix}`,stock_unit_id:unit.j.data.id,pack_size:1,is_active:true}]}); ok('create product+variant', prod.s===201);
  const variantId = (prod.j.data?.variants || [])[0]?.id;
  ok('variant created', !!variantId);
  // product-prices POST endpoint is not exposed as a standalone route; min-price enforcement is covered by backend tests.

  const purchase = await api('POST','/api/v1/purchases',{supplier_id:supplier.j.data.id,warehouse_id:wh.j.data.id,purchase_date:new Date().toISOString().slice(0,10),items:[{variant_id:variantId,quantity:10,unit_cost:80,batch_no:`B${suffix}`}]}); ok('create purchase', purchase.s===201);
  const purchaseId = purchase.j.data?.id ?? purchase.j.id;
  const cp = await api('POST',`/api/v1/purchases/${purchaseId}/confirm`,{stock_location_id:loc.j.data.id}); ok('confirm purchase inward', cp.s===200);
  await page.goto('/purchases'); await page.waitForTimeout(1000); ok('purchases page', await page.locator('h1').filter({hasText:/purchases/i}).isVisible());

  const so = await api('POST','/api/v1/sales-orders',{customer_id:customer.j.data.id,warehouse_id:wh.j.data.id,order_date:new Date().toISOString().slice(0,10),items:[{variant_id:variantId,quantity:2,unit_price:150}]}); ok('create sales order', so.s===201);
  const soId = so.j.data?.id ?? so.j.id;
  const soSt = await api('POST',`/api/v1/sales-orders/${soId}/status`,{status:'confirmed'}); ok('sales order status', soSt.s===200);
  const inv = await api('POST','/api/v1/sales-invoices',{customer_id:customer.j.data.id,warehouse_id:wh.j.data.id,stock_location_id:loc.j.data.id,sales_order_id:soId,invoice_date:new Date().toISOString().slice(0,10),items:[{variant_id:variantId,quantity:2,unit_price:150,batch_no:`B${suffix}`}]}); ok('create invoice', inv.s===201);
  const invId = inv.j.data?.id ?? inv.j.id;
  const ci = await api('POST',`/api/v1/sales-invoices/${invId}/confirm`,{stock_location_id:loc.j.data.id}); ok('confirm invoice', ci.s===200);
  await page.goto('/sales-orders'); await page.waitForTimeout(800); ok('sales orders page', await page.locator('h1').filter({hasText:/sales orders/i}).isVisible());
  await page.goto('/sales-invoices'); await page.waitForTimeout(800); ok('sales invoices page', await page.locator('h1').filter({hasText:/sales invoices/i}).isVisible());

  const methods = await api('GET','/api/v1/payment-methods'); const mlist = Array.isArray(methods.j.data)?methods.j.data:(methods.j?.data ?? methods.j); const methodId = mlist[0].id;
  const adv = await api('POST','/api/v1/payments',{customer_id:customer.j.data.id,payment_method_id:methodId,amount:50,received_at:new Date().toISOString()}); ok('create advance payment', adv.s===201);
  const payId = adv.j.data?.id ?? adv.j.id;
  const allocRes = await api('POST',`/api/v1/payments/${payId}/allocate`,{invoice_id:invId,amount:50}); ok('allocate advance to invoice', allocRes.s===200);
  await page.goto('/payments'); await page.waitForTimeout(800); ok('payments page', await page.locator('h1').filter({hasText:/payments/i}).isVisible());

  const sr = await api('POST','/api/v1/sales-returns',{customer_id:customer.j.data.id,sales_invoice_id:invId,warehouse_id:wh.j.data.id,reason:'Damaged',items:[{variant_id:variantId,quantity:1,unit_price:150,batch_no:`B${suffix}`,condition:'damaged'}]}); ok('create sales return', sr.s===201);
  const srId = sr.j.data?.id ?? sr.j.id;
  const csr = await api('POST',`/api/v1/sales-returns/${srId}/confirm`,{stock_location_id:loc.j.data.id}); ok('confirm sales return', csr.s===200);
  const pr = await api('POST','/api/v1/purchase-returns',{supplier_id:supplier.j.data.id,purchase_id:purchaseId,reason:'Defect',items:[{variant_id:variantId,quantity:1,unit_cost:80,batch_no:`B${suffix}`}]}); ok('create purchase return', pr.s===201);
  const prId = pr.j.data?.id ?? pr.j.id;
  const cpr = await api('POST',`/api/v1/purchase-returns/${prId}/confirm`,{stock_location_id:loc.j.data.id}); ok('confirm purchase return', cpr.s===200);
  await page.goto('/purchase-returns'); await page.waitForTimeout(800); ok('purchase returns page', await page.locator('h1').filter({hasText:/purchase returns/i}).isVisible());
  await page.goto('/sales-returns'); await page.waitForTimeout(800); ok('sales returns page', await page.locator('h1').filter({hasText:/sales returns/i}).isVisible());

  await page.goto('/reports'); await page.waitForTimeout(1000); ok('reports page', await page.locator('h1').filter({hasText:/reports/i}).isVisible());
  const report = await api('GET','/api/v1/reports/sales'); ok('sales report api', report.s===200);
  const exp = await page.request.get('http://127.0.0.1:8000/api/v1/reports/sales/export', { headers: { 'Accept':'text/csv', 'Authorization': 'Bearer '+token } });
  const ct = exp.headers()['content-type'] || '';
  ok('sales export csv', exp.status()===200 && ct.includes('text/csv'));

  const passed = results.filter(r=>r.pass).length;
  console.log(`SUMMARY: ${passed}/${results.length} passed`);
  await browser.close();
  if (passed !== results.length) process.exit(1);
})().catch(e=>{ console.error(e); process.exit(1); });
