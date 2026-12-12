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

type PR = { id: number; return_no: string; status: string; total: string; supplier?: { name: string } }

export function PurchaseReturnsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('purchases.return')
  const [form, setForm] = useState({ supplier_id: '', purchase_id: '', variant_id: '', quantity: '1', unit_cost: '0', stock_location_id: '' })
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['purchase-returns'], queryFn: () => apiClient.get<any>('/api/v1/purchase-returns') })
  const rows: PR[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []
  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/purchase-returns', {
      supplier_id: Number(form.supplier_id), purchase_id: form.purchase_id ? Number(form.purchase_id) : undefined,
      items: [{ variant_id: Number(form.variant_id), quantity: Number(form.quantity), unit_cost: Number(form.unit_cost) }],
    }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['purchase-returns'] }),
  })
  const confirm = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/purchase-returns/${id}/confirm`, { stock_location_id: Number(form.stock_location_id) }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['purchase-returns'] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Inventory" title="Purchase returns" description="Return goods to suppliers. Confirming deducts stock from the selected location." />
        {error && <Alert variant="destructive" title="Failed to load purchase returns">{(error as Error).message}</Alert>}
        {canCreate && (
          <Card><CardHeader><CardTitle>Create / confirm</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-3">
            <AsyncSelect label="Supplier" value={form.supplier_id} onChange={(v) => setForm({ ...form, supplier_id: v })} endpoint="/api/v1/suppliers" mapOption={(s: any) => ({ id: s.id, label: s.name, sublabel: s.phone || undefined })} />
            <AsyncSelect label="Purchase (optional)" value={form.purchase_id} onChange={(v) => setForm({ ...form, purchase_id: v })} endpoint="/api/v1/purchases" mapOption={(p: any) => ({ id: p.id, label: p.reference_no, sublabel: p.supplier?.name || undefined })} />
            <AsyncSelect label="Stock location (confirm)" value={form.stock_location_id} onChange={(v) => setForm({ ...form, stock_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} />
            <AsyncSelect label="Product variant" value={form.variant_id} onChange={(v) => setForm({ ...form, variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} — ${v.name}`, sublabel: v.sku })} />
            <Input label="Qty" value={form.quantity} onChange={e => setForm({ ...form, quantity: e.target.value })} />
            <Input label="Unit cost" value={form.unit_cost} onChange={e => setForm({ ...form, unit_cost: e.target.value })} />
            <div className="sm:col-span-3"><Button onClick={() => create.mutate()} isLoading={create.isPending}>Create draft</Button> {create.error && <span className="ml-2 text-xs text-danger">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Returns</CardTitle></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Return</th><th className="px-2 py-2">Supplier</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {rows.map(r => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.return_no}</td><td className="px-2 py-2">{r.supplier?.name ?? '—'}</td><td className="px-2 py-2">{r.total}</td><td className="px-2 py-2"><Badge variant="secondary">{r.status}</Badge></td><td className="px-2 py-2">{canCreate && r.status === 'draft' && <Button size="sm" onClick={() => confirm.mutate(r.id)} isLoading={confirm.isPending}>Confirm</Button>}</td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No purchase returns found.</td></tr>}
            </tbody></table></div>
          )}
          {confirm.error && <p className="mt-2 text-xs text-danger">{(confirm.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
