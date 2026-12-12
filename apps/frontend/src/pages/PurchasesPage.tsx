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

type Item = { variant_id: string; quantity: string; unit_cost: string; batch_no: string; expiry_date: string }

export function PurchasesPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canReceive = hasPermission('purchases.receive')
  const [form, setForm] = useState(() => ({ supplier_id: '', warehouse_id: '', purchase_date: new Date().toISOString().slice(0, 10), supplier_invoice_no: '', notes: '', attachment_path: '' }))
  const [items, setItems] = useState<Item[]>([{ variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' }])
  const [confirmLocationById, setConfirmLocationById] = useState<Record<number, string>>({})
  const [uploadError, setUploadError] = useState<string | null>(null)

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['purchases'], queryFn: () => apiClient.get<any>('/api/v1/purchases?per_page=50') })
  const rows: any[] = data?.data ?? []

  const uploadAttachment = async (file: File | null) => {
    if (!file) return
    setUploadError(null)
    const fd = new FormData()
    fd.append('file', file)
    try {
      const res = await apiClient.post<any>('/api/v1/purchases/upload', fd)
      setForm((f) => ({ ...f, attachment_path: res?.data?.path ?? '' }))
    } catch (e: any) {
      setUploadError(e?.message || 'Upload failed')
    }
  }

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/purchases', {
      supplier_id: Number(form.supplier_id), warehouse_id: Number(form.warehouse_id), purchase_date: form.purchase_date,
      supplier_invoice_no: form.supplier_invoice_no || undefined, notes: form.notes || undefined, attachment_path: form.attachment_path || undefined,
      items: items.map(i => ({ variant_id: Number(i.variant_id), quantity: Number(i.quantity), unit_cost: Number(i.unit_cost), batch_no: i.batch_no || undefined, expiry_date: i.expiry_date || undefined })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['purchases'] }); setForm({ supplier_id: '', warehouse_id: '', purchase_date: new Date().toISOString().slice(0, 10), supplier_invoice_no: '', notes: '', attachment_path: '' }); setItems([{ variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' }]) },
  })
  const confirm = useMutation({
    mutationFn: ({ id, stock_location_id }: { id: number; stock_location_id: number }) => apiClient.post(`/api/v1/purchases/${id}/confirm`, { stock_location_id }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['purchases'] }); qc.invalidateQueries({ queryKey: ['inventory-balances'] }) },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Purchasing" title="Purchases / stock inward" description="Create and confirm purchase receipts. Confirmation posts stock inward and accounting effects." />
        {canReceive && (
          <Card><CardHeader><CardTitle>Create purchase</CardTitle></CardHeader><CardContent className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-3">
              <AsyncSelect label="Supplier" value={form.supplier_id} onChange={v => setForm({ ...form, supplier_id: v })} endpoint="/api/v1/suppliers" mapOption={(s: any) => ({ id: s.id, label: s.name })} />
              <AsyncSelect label="Warehouse" value={form.warehouse_id} onChange={v => setForm({ ...form, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name })} />
              <Input label="Purchase date" type="date" value={form.purchase_date} onChange={e => setForm({ ...form, purchase_date: e.target.value })} />
              <Input label="Supplier invoice no" value={form.supplier_invoice_no} onChange={e => setForm({ ...form, supplier_invoice_no: e.target.value })} />
              <Input label="Notes" value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} />
              <div>
                <label className="mb-1 block text-xs font-medium text-muted">Attachment (jpg/png/pdf/webp)</label>
                <input className="block w-full text-xs" type="file" accept=".jpg,.jpeg,.png,.pdf,.webp" onChange={e => void uploadAttachment(e.target.files?.[0] ?? null)} />
                {form.attachment_path && <p className="mt-1 text-[11px] text-muted">Attached: {form.attachment_path}</p>}
                {uploadError && <p className="mt-1 text-[11px] text-danger">{uploadError}</p>}
              </div>
            </div>
            <div className="space-y-2"><div className="text-xs font-semibold uppercase tracking-wide text-muted">Items</div>
              {items.map((it, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-6 border border-line rounded p-2">
                  <AsyncSelect label="Variant" value={it.variant_id} onChange={v => { const n=[...items]; n[idx]={...it,variant_id:v}; setItems(n) }} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim(), sublabel: v.sku })} />
                  <Input label="Qty" type="number" value={it.quantity} onChange={e => { const n=[...items]; n[idx]={...it,quantity:e.target.value}; setItems(n) }} />
                  <Input label="Unit cost" type="number" value={it.unit_cost} onChange={e => { const n=[...items]; n[idx]={...it,unit_cost:e.target.value}; setItems(n) }} />
                  <Input label="Batch no" value={it.batch_no} onChange={e => { const n=[...items]; n[idx]={...it,batch_no:e.target.value}; setItems(n) }} />
                  <Input label="Expiry date" type="date" value={it.expiry_date} onChange={e => { const n=[...items]; n[idx]={...it,expiry_date:e.target.value}; setItems(n) }} />
                  <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setItems(items.filter((_,i)=>i!==idx))} disabled={items.length===1}>Remove</Button></div>
                </div>
              ))}
              <Button size="sm" variant="secondary" onClick={() => setItems([...items, { variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' }])}>Add item</Button>
            </div>
            <div className="flex gap-2"><Button onClick={() => create.mutate()} disabled={!form.supplier_id || !form.warehouse_id || items.some(i => !i.variant_id)} isLoading={create.isPending}>Create purchase</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Purchases</CardTitle></CardHeader><CardContent>
          {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Ref</th><th className="px-2 py-2">Supplier</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Attachment</th><th className="px-2 py-2">Confirm location</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {rows.map(p => <tr key={p.id} className="border-b border-line/60"><td className="px-2 py-2">{p.reference_no || `#${p.id}`}</td><td className="px-2 py-2">{p.supplier?.name || p.supplier_id}</td><td className="px-2 py-2">{p.purchase_date}</td><td className="px-2 py-2">{Number(p.total ?? p.grand_total ?? 0).toFixed(2)}</td><td className="px-2 py-2"><Badge variant={p.status === 'confirmed' ? 'success' : 'secondary'}>{p.status}</Badge></td><td className="px-2 py-2">{p.attachment_path ? <a className="text-primary underline" href={`/storage/${p.attachment_path}`} target="_blank" rel="noreferrer">View</a> : '—'}</td><td className="px-2 py-2 min-w-[180px]">{canReceive && p.status === 'draft' ? <AsyncSelect label="" value={confirmLocationById[p.id] || ''} onChange={v => setConfirmLocationById(s => ({ ...s, [p.id]: v }))} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} /> : <span className="text-muted">—</span>}</td><td className="px-2 py-2">{canReceive && p.status === 'draft' && <Button size="sm" onClick={() => { const loc = Number(confirmLocationById[p.id]); if (loc) confirm.mutate({ id: p.id, stock_location_id: loc }) }} disabled={!confirmLocationById[p.id]} isLoading={confirm.isPending}>Confirm</Button>}</td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={8}>No purchases found.</td></tr>}
            </tbody></table></div>
          )}
          {confirm.error && <p className="mt-2 text-xs text-danger">{(confirm.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
