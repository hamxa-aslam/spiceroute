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

type Invoice = { id: number; invoice_no: string; status: string; payment_status: string; delivery_status: string; total: string; balance: string; customer?: { name: string } }
type Line = { variant_id: string; quantity: string; unit_price: string; discount: string; price_override_reason: string }
const emptyLine = (): Line => ({ variant_id: '', quantity: '1', unit_price: '0', discount: '0', price_override_reason: '' })

export function SalesInvoicesPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('sales.create')
  const canCancel = hasPermission('sales.cancel')
  const [confirmLocation, setConfirmLocation] = useState('')
  const [creditOverrideReason, setCreditOverrideReason] = useState('')
  const [form, setForm] = useState({ customer_id: '', warehouse_id: '', discount: '0' })
  const [items, setItems] = useState<Line[]>([emptyLine()])
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['sales-invoices'], queryFn: () => apiClient.get<any>('/api/v1/sales-invoices') })
  const rows: Invoice[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  useEffect(() => {
    const customerId = form.customer_id
    items.forEach((it, idx) => {
      if (!customerId || !it.variant_id) return
      apiClient.get<any>(`/api/v1/pricing/resolve?customer_id=${customerId}&variant_id=${it.variant_id}`)
        .then((res) => {
          const p = res?.data?.resolved_price
          if (p !== undefined && p !== null) {
            setItems((prev) => prev.map((row, i) => i === idx && row.unit_price === '0' ? { ...row, unit_price: String(p) } : row))
          }
        }).catch(() => {})
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [form.customer_id, items.map(i => i.variant_id).join(',')])

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/sales-invoices', {
      customer_id: Number(form.customer_id),
      warehouse_id: form.warehouse_id ? Number(form.warehouse_id) : undefined,
      invoice_date: new Date().toISOString().slice(0, 10),
      discount: Number(form.discount || 0),
      items: items.filter(i => i.variant_id).map(i => ({ variant_id: Number(i.variant_id), quantity: Number(i.quantity), unit_price: Number(i.unit_price), discount: Number(i.discount || 0), price_override_reason: i.price_override_reason || undefined })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['sales-invoices'] }); setItems([emptyLine()]) },
  })
  const act = useMutation({
    mutationFn: ({ id, path, body }: { id: number; path: string; body?: unknown }) => apiClient.post(`/api/v1/sales-invoices/${id}/${path}`, body),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['sales-invoices'] }),
  })

  const updateItem = (idx: number, patch: Partial<Line>) => setItems(prev => prev.map((r, i) => i === idx ? { ...r, ...patch } : r))

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Sales invoices" description="Create, confirm, and manage delivery for sales invoices. Confirmation deducts stock and enforces credit checks." />
        {error && <Alert variant="destructive" title="Failed to load invoices">{(error as Error).message}</Alert>}
        {canCreate && (
          <Card><CardHeader><CardTitle>Create invoice (draft)</CardTitle></CardHeader><CardContent className="space-y-3">
            <div className="grid gap-2 sm:grid-cols-3">
              <AsyncSelect label="Customer" value={form.customer_id} onChange={(v) => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.business_name || undefined })} />
              <AsyncSelect label="Warehouse" value={form.warehouse_id} onChange={(v) => setForm({ ...form, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name, sublabel: w.code })} />
              <Input label="Invoice discount" value={form.discount} onChange={e => setForm({ ...form, discount: e.target.value })} />
            </div>
            <div className="space-y-2">
              {items.map((it, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-6 items-end border border-line/60 rounded-md p-2">
                  <div className="sm:col-span-2"><AsyncSelect label={`Variant ${idx + 1}`} value={it.variant_id} onChange={(v) => updateItem(idx, { variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} - ${v.name}`, sublabel: v.sku })} /></div>
                  <Input label="Qty" value={it.quantity} onChange={e => updateItem(idx, { quantity: e.target.value })} />
                  <Input label="Unit price" value={it.unit_price} onChange={e => updateItem(idx, { unit_price: e.target.value })} />
                  <Input label="Line discount" value={it.discount} onChange={e => updateItem(idx, { discount: e.target.value })} />
                  <div className="flex gap-1">
                    <Input label="Override reason" value={it.price_override_reason} onChange={e => updateItem(idx, { price_override_reason: e.target.value })} />
                  </div>
                  <div className="sm:col-span-6 flex justify-end">{items.length > 1 && <Button size="sm" variant="ghost" onClick={() => setItems(prev => prev.filter((_, i) => i !== idx))}>Remove line</Button>}</div>
                </div>
              ))}
            </div>
            <div className="flex gap-2"><Button variant="secondary" onClick={() => setItems(prev => [...prev, emptyLine()])}>Add line</Button><Button onClick={() => create.mutate()} isLoading={create.isPending} disabled={!form.customer_id || !items.some(i => i.variant_id)}>Create draft</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Invoices</CardTitle><div className="grid gap-2 sm:grid-cols-2 max-w-2xl mt-2"><AsyncSelect label="Stock location for confirm" value={confirmLocation} onChange={setConfirmLocation} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} /><Input label="Credit limit override reason (only if needed)" value={creditOverrideReason} onChange={e => setCreditOverrideReason(e.target.value)} /></div></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Invoice</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Balance</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Delivery</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(inv => (
                <tr key={inv.id} className="border-b border-line/60"><td className="px-2 py-2">{inv.invoice_no}</td><td className="px-2 py-2">{inv.customer?.name ?? '-'}</td><td className="px-2 py-2">{inv.total}</td><td className="px-2 py-2">{inv.balance}</td><td className="px-2 py-2"><div className="flex gap-1 flex-wrap"><Badge variant="secondary">{inv.status}</Badge><Badge variant={inv.payment_status === 'paid' ? 'success' : 'warning'}>{inv.payment_status}</Badge></div></td><td className="px-2 py-2"><Badge variant="info">{inv.delivery_status}</Badge></td><td className="px-2 py-2 flex flex-wrap gap-1">
                  {canCreate && inv.status === 'draft' && <Button size="sm" onClick={() => confirmLocation && act.mutate({ id: inv.id, path: 'confirm', body: { stock_location_id: Number(confirmLocation), ...(creditOverrideReason.trim() ? { credit_limit_override_reason: creditOverrideReason.trim() } : {}) } })} disabled={!confirmLocation}>Confirm</Button>}
                  {canCreate && inv.status === 'confirmed' && inv.delivery_status !== 'delivered' && <Button size="sm" variant="secondary" onClick={() => act.mutate({ id: inv.id, path: 'delivery-status', body: { delivery_status: 'partially_delivered' } })}>Partial</Button>}
                  {canCreate && inv.status === 'confirmed' && inv.delivery_status !== 'delivered' && <Button size="sm" variant="secondary" onClick={() => act.mutate({ id: inv.id, path: 'delivery-status', body: { delivery_status: 'delivered' } })}>Delivered</Button>}
                  {canCreate && inv.status === 'confirmed' && inv.delivery_status !== 'cancelled' && <Button size="sm" variant="ghost" onClick={() => act.mutate({ id: inv.id, path: 'delivery-status', body: { delivery_status: 'cancelled' } })}>Cancel DN</Button>}
                  {canCancel && !['cancelled','void'].includes(inv.status) && <Button size="sm" variant="destructive" onClick={() => { const reason = window.prompt('Reason for cancelling this invoice?'); if (!reason) return; act.mutate({ id: inv.id, path: 'cancel', body: { reason } }) }}>Cancel Invoice</Button>}
                  <Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/invoices/${inv.id}`)}>Print</Button>
                  <Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/delivery-notes/${inv.id}`)}>DN</Button>
                    <Button size="sm" variant="ghost" onClick={() => {
                      const text = `Invoice ${inv.invoice_no || inv.id} - ${inv.customer?.name || 'Customer'} - Total: ${Number(inv.total||0).toFixed(2)} - Balance: ${Number(inv.balance||0).toFixed(2)}`
                      window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer')
                    }}>WhatsApp</Button>
                    <Button size="sm" variant="ghost" onClick={() => {
                      const subject = `Invoice ${inv.invoice_no || inv.id}`
                      const body = `Invoice: ${inv.invoice_no || inv.id}\nCustomer: ${inv.customer?.name || ''}\nTotal: ${Number(inv.total||0).toFixed(2)}\nPaid: ${Number((inv as any).paid_amount||0).toFixed(2)}\nBalance: ${Number(inv.balance||0).toFixed(2)}`
                      window.location.href = `mailto:?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`
                    }}>Email</Button>
                </td></tr>
              ))}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No invoices found.</td></tr>}
            </tbody></table></div>
          )}
          {act.error && <p className="mt-2 text-xs text-danger">{(act.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
