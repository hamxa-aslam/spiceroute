const { chromium } = require('@playwright/test');
(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const page = await context.newPage();
  await page.goto('/login');
  await page.getByLabel('Email').fill('admin@spiceroute.dev');
  await page.getByLabel('Password').fill('password');
  await page.getByRole('button', { name: /sign in/i }).click();
  await page.waitForTimeout(3000);
  console.log('url:', page.url());
  const body = await page.locator('body').innerText();
  console.log(body.slice(0, 500));
  await browser.close();
})().catch(e=>{ console.error(e.message); process.exit(1); });
