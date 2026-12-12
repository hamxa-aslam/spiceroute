import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Alert } from '../components/ui/Alert'
import { AsyncSelect } from '../components/ui/AsyncSelect'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Input } from '../components/ui/Input'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'
import { useAuth } from '../features/auth/useAuth'

type Order = { id: number; order_no: string; status: string; delivery_status: string; total: string; customer?: { name: string } }
type Line = { variant_id: string; quantity: string; unit_price: string; price_override_reason: string }
const emptyLine = (): Line => ({ variant_id: '', quantity: '1', unit_price: '0', price_override_reason: '' })

export function SalesOrdersPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('sales.create')
  const [form, setForm] = useState({ customer_id: '', warehouse_id: '' })
  const [items, setItems] = useState<Line[]>([emptyLine()])
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['sales-orders'], queryFn: () => apiClient.get<any>('/api/v1/sales-orders') })
  const rows: Order[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  useEffect(() => {
    const customerId = form.customer_id
    items.forEach((it, idx) => {
      if (!customerId || !it.variant_id) return
      apiClient.get<any>(`/api/v1/pricing/resolve?customer_id=${customerId}&variant_id=${it.variant_id}`)
        .then((res) => { const p = res?.data?.resolved_price; if (p !== undefined && p !== null) setItems((prev) => prev.map((row, i) => i === idx && row.unit_price === '0' ? { ...row, unit_price: String(p) } : row)) })
        .catch(() => {})
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [form.customer_id, items.map(i => i.variant_id).join(',')])

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/sales-orders', {
      customer_id: Number(form.customer_id), warehouse_id: Number(form.warehouse_id),
      items: items.filter(i => i.variant_id).map(i => ({ variant_id: Number(i.variant_id), quantity: Number(i.quantity), unit_price: Number(i.unit_price), price_override_reason: i.price_override_reason || undefined })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['sales-orders'] }); setItems([emptyLine()]) },
  })
  const action = useMutation({
    mutationFn: ({ id, path, body }: { id: number; path: string; body?: unknown }) => apiClient.post(`/api/v1/sales-orders/${id}/${path}`, body),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['sales-orders'] }); qc.invalidateQueries({ queryKey: ['sales-invoices'] }) },
  })
  const updateItem = (idx: number, patch: Partial<Line>) => setItems(prev => prev.map((r, i) => i === idx ? { ...r, ...patch } : r))

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Sales orders" description="Manage sales orders and delivery workflow. Order confirmation does not reserve stock (BD-007 pending)." />
        {error && <Alert variant="destructive" title="Failed to load sales orders">{(error as Error).message}</Alert>}
        {canCreate && (
          <Card><CardHeader><CardTitle>Create sales order</CardTitle></CardHeader><CardContent className="space-y-3">
            <div className="grid gap-2 sm:grid-cols-2">
              <AsyncSelect label="Customer" value={form.customer_id} onChange={(v) => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.business_name || c.phone || undefined })} />
              <AsyncSelect label="Warehouse" value={form.warehouse_id} onChange={(v) => setForm({ ...form, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name, sublabel: w.code })} />
            </div>
            <div className="space-y-2">
              {items.map((it, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-5 items-end border border-line/60 rounded-md p-2">
                  <div className="sm:col-span-2"><AsyncSelect label={`Variant ${idx + 1}`} value={it.variant_id} onChange={(v) => updateItem(idx, { variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} - ${v.name}`, sublabel: v.sku })} /></div>
                  <Input label="Qty" value={it.quantity} onChange={e => updateItem(idx, { quantity: e.target.value })} />
                  <Input label="Unit price" value={it.unit_price} onChange={e => updateItem(idx, { unit_price: e.target.value })} />
                  <Input label="Override reason" value={it.price_override_reason} onChange={e => updateItem(idx, { price_override_reason: e.target.value })} />
                  <div className="sm:col-span-5 flex justify-end">{items.length > 1 && <Button size="sm" variant="ghost" onClick={() => setItems(prev => prev.filter((_, i) => i !== idx))}>Remove line</Button>}</div>
                </div>
              ))}
            </div>
            <div className="flex gap-2"><Button variant="secondary" onClick={() => setItems(prev => [...prev, emptyLine()])}>Add line</Button><Button onClick={() => create.mutate()} isLoading={create.isPending} disabled={!form.customer_id || !form.warehouse_id || !items.some(i => i.variant_id)}>Create</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Orders</CardTitle></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Order</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Delivery</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(o => (
                <tr key={o.id} className="border-b border-line/60"><td className="px-2 py-2">{o.order_no}</td><td className="px-2 py-2">{o.customer?.name ?? '-'}</td><td className="px-2 py-2">{o.total}</td><td className="px-2 py-2"><Badge variant="secondary">{o.status}</Badge></td><td className="px-2 py-2"><Badge variant="info">{o.delivery_status}</Badge></td><td className="px-2 py-2 flex flex-wrap gap-1">
                  {canCreate && o.status === 'draft' && <Button size="sm" onClick={() => action.mutate({ id: o.id, path: 'confirm' })}>Confirm</Button>}
                  {canCreate && o.status === 'confirmed' && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: o.id, path: 'status', body: { status: 'processing' } })}>Processing</Button>}
                  {canCreate && (o.status === 'confirmed' || o.status === 'processing') && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: o.id, path: 'status', body: { status: 'ready_for_delivery' } })}>Ready</Button>}
                  {canCreate && ['confirmed', 'processing', 'ready_for_delivery'].includes(o.status) && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: o.id, path: 'status', body: { status: 'dispatched' } })}>Dispatch</Button>}
                  {canCreate && ['confirmed', 'processing', 'ready_for_delivery', 'dispatched'].includes(o.status) && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: o.id, path: 'status', body: { status: 'delivered' } })}>Delivered</Button>}
                  {canCreate && ['draft', 'confirmed', 'processing', 'ready_for_delivery'].includes(o.status) && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: o.id, path: 'convert-to-invoice' })}>To invoice</Button>}
                  {canCreate && !['cancelled', 'delivered'].includes(o.status) && <Button size="sm" variant="destructive" onClick={() => action.mutate({ id: o.id, path: 'cancel' })}>Cancel</Button>}
                </td></tr>
              ))}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No sales orders found.</td></tr>}
            </tbody></table></div>
          )}
          {action.error && <p className="mt-2 text-xs text-danger">{(action.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}