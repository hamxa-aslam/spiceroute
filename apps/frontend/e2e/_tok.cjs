const { chromium } = require('@playwright/test');
(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const page = await context.newPage();
  const loginRes = await page.request.post('/api/v1/auth/login', { data: { email:'admin@spiceroute.dev', password:'password', device_name:'pw' }, headers: {'Accept':'application/json'} });
  console.log(loginRes.status());
  console.log(await loginRes.text());
  await browser.close();
})().catch(e=>{ console.error(e.message); process.exit(1); });
