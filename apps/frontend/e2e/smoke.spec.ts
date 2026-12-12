import { test, expect, type Page } from '@playwright/test'

const admin = { email: 'admin@spiceroute.dev', password: 'password' }

async function login(page: Page) {
  await page.goto('/login')
  await page.getByLabel('Email').fill(admin.email)
  await page.getByLabel('Password').fill(admin.password)
  await page.getByRole('button', { name: /sign in/i }).click()
  await expect(page).toHaveURL(/\/$/)
  await expect(page.getByText(/dashboard|overview/i).first()).toBeVisible()
}

async function api(page: Page, token: string, method: string, path: string, body?: unknown) {
  const res = await page.request.fetch(path, {
    method,
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'Authorization': `Bearer ${token}` },
    data: body,
  })
  const text = await res.text()
  let json: any = null
  try { json = text ? JSON.parse(text) : null } catch { /* ignore */ }
  return { status: res.status(), json, text }
}

test.describe('SpiceRoute smoke (PRD critical workflows)', () => {
  test('auth, master data, purchase, sales, payments/advance, returns, reports/exports', async ({ page }) => {
    await login(page)

    // Get API token for workflow setup/assertions (session cookie is used by UI; token used for deterministic API calls)
    const loginRes = await page.request.post('/api/v1/auth/login', { data: { ...admin, device_name: 'playwright' }, headers: { 'Accept': 'application/json' } })
    expect(loginRes.status()).toBe(200)
    const loginJson = await loginRes.json()
    const token = loginJson.token as string
    expect(token).toBeTruthy()

    await page.goto('/products')
    await expect(page.getByRole('heading', { name: /products/i })).toBeVisible()

    const suffix = Date.now()
    const unit = await api(page, token, 'POST', '/api/v1/units', { name: `Kg${suffix}`, symbol: 'kg', is_active: true })
    expect(unit.status).toBe(201)
    const unitId = unit.json.data.id

    const supplier = await api(page, token, 'POST', '/api/v1/suppliers', { name: `Supplier ${suffix}`, is_active: true })
    expect(supplier.status).toBe(201)
    const supplierId = supplier.json.data.id

    const customer = await api(page, token, 'POST', '/api/v1/customers', { name: `Customer ${suffix}`, is_active: true })
    expect(customer.status).toBe(201)
    const customerId = customer.json.data.id

    const warehouse = await api(page, token, 'POST', '/api/v1/warehouses', { name: `Main ${suffix}`, code: `M${String(suffix).slice(-5)}`, is_active: true })
    expect(warehouse.status).toBe(201)
    const warehouseId = warehouse.json.data.id

    const location = await api(page, token, 'POST', '/api/v1/stock-locations', { warehouse_id: warehouseId, name: `Loc ${suffix}`, type: 'warehouse', is_active: true })
    expect(location.status).toBe(201)
    const locationId = location.json.data.id

    const product = await api(page, token, 'POST', '/api/v1/products', { name: `Chili ${suffix}`, sku: `SKU-${suffix}`, base_unit_id: unitId, is_active: true, variants: [{ name: '1kg', sku: `V-${suffix}`, stock_unit_id: unitId, pack_size: 1, is_active: true }] })
    expect(product.status).toBe(201)
    const variantId = product.json.data.variants[0].id
    expect(variantId).toBeTruthy()
    // product-prices POST endpoint is not exposed as standalone route; price enforcement is covered by backend tests.

    // Purchase inward + confirm
    const purchase = await api(page, token, 'POST', '/api/v1/purchases', {
      supplier_id: supplierId, warehouse_id: warehouseId, purchase_date: new Date().toISOString().slice(0, 10),
      items: [{ variant_id: variantId, quantity: 10, unit_cost: 80, batch_no: `B-${suffix}` }],
    })
    expect(purchase.status).toBe(201)
    const purchaseId = purchase.json.data?.id ?? purchase.json.id
    const confirmPurchase = await api(page, token, 'POST', `/api/v1/purchases/${purchaseId}/confirm`, { stock_location_id: locationId })
    expect(confirmPurchase.status).toBe(200)

    await page.goto('/purchases')
    await expect(page.getByRole('heading', { name: /purchases/i })).toBeVisible()

    // Sales order + invoice
    const so = await api(page, token, 'POST', '/api/v1/sales-orders', {
      customer_id: customerId, warehouse_id: warehouseId, order_date: new Date().toISOString().slice(0, 10),
      items: [{ variant_id: variantId, quantity: 2, unit_price: 150 }],
    })
    expect(so.status).toBe(201)
    const salesOrderId = so.json.data?.id ?? so.json.id
    const soStatus = await api(page, token, 'POST', `/api/v1/sales-orders/${salesOrderId}/status`, { status: 'confirmed' })
    expect(soStatus.status).toBe(200)

    const invoice = await api(page, token, 'POST', '/api/v1/sales-invoices', {
      customer_id: customerId, warehouse_id: warehouseId, stock_location_id: locationId, sales_order_id: salesOrderId,
      invoice_date: new Date().toISOString().slice(0, 10),
      items: [{ variant_id: variantId, quantity: 2, unit_price: 150, batch_no: `B-${suffix}` }],
    })
    expect(invoice.status).toBe(201)
    const invoiceId = invoice.json.data?.id ?? invoice.json.id
    const confirmInvoice = await api(page, token, 'POST', `/api/v1/sales-invoices/${invoiceId}/confirm`, { stock_location_id: locationId })
    expect(confirmInvoice.status).toBe(200)

    await page.goto('/sales-orders')
    await expect(page.getByRole('heading', { name: /sales orders/i })).toBeVisible()
    await page.goto('/sales-invoices')
    await expect(page.getByRole('heading', { name: /sales invoices/i })).toBeVisible()

    // Customer advance (unallocated) + allocation
    const methods = await api(page, token, 'GET', '/api/v1/payment-methods')
    expect(methods.status).toBe(200)
    const methodList = Array.isArray(methods.json.data) ? methods.json.data : methods.json
    const methodId = methodList[0].id
    const advance = await api(page, token, 'POST', '/api/v1/payments', { customer_id: customerId, payment_method_id: methodId, amount: 50, received_at: new Date().toISOString() })
    expect(advance.status).toBe(201)
    const paymentId = advance.json.data?.id ?? advance.json.id
    const allocate = await api(page, token, 'POST', `/api/v1/payments/${paymentId}/allocate`, { invoice_id: invoiceId, amount: 50 })
    expect(allocate.status).toBe(200)

    await page.goto('/payments')
    await expect(page.getByRole('heading', { name: /payments/i })).toBeVisible()

    // Sales return
    const sr = await api(page, token, 'POST', '/api/v1/sales-returns', {
      customer_id: customerId, sales_invoice_id: invoiceId, warehouse_id: warehouseId, reason: 'Damaged',
      items: [{ variant_id: variantId, quantity: 1, unit_price: 150, batch_no: `B-${suffix}`, condition: 'damaged' }],
    })
    expect(sr.status).toBe(201)
    const srId = sr.json.data?.id ?? sr.json.id
    const srConfirm = await api(page, token, 'POST', `/api/v1/sales-returns/${srId}/confirm`, { stock_location_id: locationId })
    expect(srConfirm.status).toBe(200)

    // Purchase return
    const pr = await api(page, token, 'POST', '/api/v1/purchase-returns', {
      supplier_id: supplierId, purchase_id: purchaseId, reason: 'Defect',
      items: [{ variant_id: variantId, quantity: 1, unit_cost: 80, batch_no: `B-${suffix}` }],
    })
    expect(pr.status).toBe(201)
    const prId = pr.json.data?.id ?? pr.json.id
    const prConfirm = await api(page, token, 'POST', `/api/v1/purchase-returns/${prId}/confirm`, { stock_location_id: locationId })
    expect(prConfirm.status).toBe(200)

    await page.goto('/purchase-returns')
    await expect(page.getByRole('heading', { name: /purchase returns/i })).toBeVisible()
    await page.goto('/sales-returns')
    await expect(page.getByRole('heading', { name: /sales returns/i })).toBeVisible()

    // Reports + exports
    await page.goto('/reports')
    await expect(page.getByRole('heading', { name: /reports/i })).toBeVisible()
    const report = await api(page, token, 'GET', '/api/v1/reports/sales')
    expect(report.status).toBe(200)

    const exportRes = await page.request.get('/api/v1/reports/sales/export', { headers: { 'Authorization': `Bearer ${token}` } })
    expect(exportRes.status()).toBe(200)
    expect((await exportRes.headerValue('content-type')) || '').toContain('text/csv')
  })
})
