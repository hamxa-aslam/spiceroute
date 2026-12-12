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

type Quote = { id: number; quote_no: string; status: string; quote_date: string; total: string; customer?: { name: string } }

export function QuotationsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('sales.create')
  const [form, setForm] = useState(() => ({ customer_id: '', warehouse_id: '', quote_date: new Date().toISOString().slice(0, 10), variant_id: '', quantity: '1', unit_price: '0', price_override_reason: '' }))
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['quotations'], queryFn: () => apiClient.get<any>('/api/v1/quotations') })
  const rows: Quote[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  useEffect(() => {
    if (!form.customer_id || !form.variant_id) return
    apiClient.get<any>(`/api/v1/pricing/resolve?customer_id=${form.customer_id}&variant_id=${form.variant_id}`)
      .then((res) => {
        const p = res?.data?.resolved_price
        if (p !== undefined && p !== null) setForm((f) => ({ ...f, unit_price: String(p) }))
      })
      .catch(() => {})
  }, [form.customer_id, form.variant_id])

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/quotations', {
      customer_id: Number(form.customer_id), warehouse_id: form.warehouse_id ? Number(form.warehouse_id) : undefined,
      quote_date: form.quote_date,
      items: [{ variant_id: Number(form.variant_id), quantity: Number(form.quantity), unit_price: Number(form.unit_price), price_override_reason: form.price_override_reason || undefined }],
    }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['quotations'] }),
  })
  const action = useMutation({
    mutationFn: ({ id, path, body }: { id: number; path: string; body?: unknown }) => apiClient.post(`/api/v1/quotations/${id}/${path}`, body),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['quotations'] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Quotations" description="Draft, send, accept, or convert quotations to sales orders. No stock reservation (BD-007 pending)." />
        {error && <Alert variant="destructive" title="Failed to load quotations">{(error as Error).message}</Alert>}
        {canCreate && (
          <Card><CardHeader><CardTitle>Create quotation</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-3">
            <AsyncSelect label="Customer" value={form.customer_id} onChange={(v) => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.business_name || c.phone || undefined })} />
            <AsyncSelect label="Warehouse" value={form.warehouse_id} onChange={(v) => setForm({ ...form, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name, sublabel: w.code })} />
            <Input label="Quote date" type="date" value={form.quote_date} onChange={e => setForm({ ...form, quote_date: e.target.value })} />
            <AsyncSelect label="Product variant" value={form.variant_id} onChange={(v) => setForm({ ...form, variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} — ${v.name}`, sublabel: v.sku })} />
            <Input label="Qty" value={form.quantity} onChange={e => setForm({ ...form, quantity: e.target.value })} />
            <Input label="Unit price" value={form.unit_price} onChange={e => setForm({ ...form, unit_price: e.target.value })} />
            <Input label="Override reason (if below min price)" value={form.price_override_reason} onChange={e => setForm({ ...form, price_override_reason: e.target.value })} />
            <div className="sm:col-span-3"><Button onClick={() => create.mutate()} isLoading={create.isPending}>Create</Button></div>
            {create.error && <div className="sm:col-span-3 text-xs text-danger">{(create.error as Error).message}</div>}
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Quotation list</CardTitle></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Quote</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(q => (
                <tr key={q.id} className="border-b border-line/60"><td className="px-2 py-2">{q.quote_no}</td><td className="px-2 py-2">{q.customer?.name ?? '—'}</td><td className="px-2 py-2">{q.quote_date}</td><td className="px-2 py-2">{q.total}</td><td className="px-2 py-2"><Badge variant="secondary">{q.status}</Badge></td><td className="px-2 py-2 flex flex-wrap gap-1">
                  {canCreate && q.status !== 'converted' && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: q.id, path: 'status', body: { status: 'sent' } })}>Send</Button>}
                  {canCreate && q.status !== 'converted' && <Button size="sm" variant="secondary" onClick={() => action.mutate({ id: q.id, path: 'status', body: { status: 'accepted' } })}>Accept</Button>}
                  {canCreate && q.status !== 'converted' && <Button size="sm" onClick={() => action.mutate({ id: q.id, path: 'convert-to-order' })}>Convert</Button>}
                  <Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/quotations/${q.id}`)}>Print</Button>
                </td></tr>
              ))}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No quotations found.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
