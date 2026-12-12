import { useState } from 'react'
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

type Item = { variant_id: string; quantity: string; unit_price: string; condition: 'sellable' | 'damaged' | 'expired' }

export function SalesReturnsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canReturn = hasPermission('sales.return')
  const [confirmLocation, setConfirmLocation] = useState('')
  const [form, setForm] = useState({ customer_id: '', invoice_id: '', reason: '' })
  const [items, setItems] = useState<Item[]>([{ variant_id: '', quantity: '1', unit_price: '0', condition: 'sellable' }])

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['sales-returns'], queryFn: () => apiClient.get<any>('/api/v1/sales-returns') })
  const rows: any[] = data?.data ?? []

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/sales-returns', {
      customer_id: Number(form.customer_id),
      invoice_id: form.invoice_id ? Number(form.invoice_id) : undefined,
      reason: form.reason || undefined,
      items: items.map(i => ({ variant_id: Number(i.variant_id), quantity: Number(i.quantity), unit_price: Number(i.unit_price || 0), condition: i.condition })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['sales-returns'] }); setForm({ customer_id: '', invoice_id: '', reason: '' }); setItems([{ variant_id: '', quantity: '1', unit_price: '0', condition: 'sellable' }]) },
  })
  const confirm = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/sales-returns/${id}/confirm`, { stock_location_id: Number(confirmLocation) }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['sales-returns'] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Sales returns" description="Create and confirm customer returns. Sellable items are restocked on confirmation; accounting is posted." />
        {canReturn && (
          <Card><CardHeader><CardTitle>Create sales return</CardTitle></CardHeader><CardContent className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-3">
              <AsyncSelect label="Customer" value={form.customer_id} onChange={v => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name })} />
              <AsyncSelect label="Invoice (optional)" value={form.invoice_id} onChange={v => setForm({ ...form, invoice_id: v })} endpoint="/api/v1/sales-invoices" mapOption={(i: any) => ({ id: i.id, label: i.invoice_no, sublabel: i.customer?.name })} />
              <Input label="Reason" value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} />
            </div>
            <div className="space-y-2">
              {items.map((it, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-5 border border-line rounded p-2">
                  <AsyncSelect label="Variant" value={it.variant_id} onChange={v => { const n=[...items]; n[idx]={...it,variant_id:v}; setItems(n) }} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim() })} />
                  <Input label="Qty" type="number" value={it.quantity} onChange={e => { const n=[...items]; n[idx]={...it,quantity:e.target.value}; setItems(n) }} />
                  <Input label="Unit price" type="number" value={it.unit_price} onChange={e => { const n=[...items]; n[idx]={...it,unit_price:e.target.value}; setItems(n) }} />
                  <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Condition</span><select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={it.condition} onChange={e => { const n=[...items]; n[idx]={...it,condition:e.target.value as Item['condition']}; setItems(n) }}><option value="sellable">sellable</option><option value="damaged">damaged</option><option value="expired">expired</option></select></label>
                  <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setItems(items.filter((_,i)=>i!==idx))} disabled={items.length===1}>Remove</Button></div>
                </div>
              ))}
              <Button size="sm" variant="secondary" onClick={() => setItems([...items, { variant_id: '', quantity: '1', unit_price: '0', condition: 'sellable' }])}>Add item</Button>
            </div>
            <div className="flex gap-2"><Button onClick={() => create.mutate()} disabled={!form.customer_id || items.some(i => !i.variant_id)} isLoading={create.isPending}>Create return</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Returns</CardTitle><div className="max-w-xs mt-2"><AsyncSelect label="Stock location for confirm" value={confirmLocation} onChange={setConfirmLocation} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} /></div></CardHeader><CardContent>
          {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Return</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Invoice</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {rows.map(r => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.return_no || `#${r.id}`}</td><td className="px-2 py-2">{r.customer?.name || r.customer_id}</td><td className="px-2 py-2">{r.invoice?.invoice_no || r.invoice_id || '—'}</td><td className="px-2 py-2">{Number(r.total || 0).toFixed(2)}</td><td className="px-2 py-2"><Badge variant={r.status === 'confirmed' ? 'success' : 'secondary'}>{r.status}</Badge></td><td className="px-2 py-2 flex gap-1">{canReturn && r.status === 'draft' && <Button size="sm" onClick={() => confirm.mutate(r.id)} disabled={!confirmLocation} isLoading={confirm.isPending}>Confirm</Button>}<Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/sales-returns/${r.id}`)}>Print</Button></td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No sales returns found.</td></tr>}
            </tbody></table></div>
          )}
          {confirm.error && <p className="mt-2 text-xs text-danger">{(confirm.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
