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

type SC = { id: number; reference_no: string; status: string; counted_at?: string; location?: { name: string } }

export function StockCountsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCount = hasPermission('inventory.count')
  const canApprove = hasPermission('inventory.adjust.approve')
  const [form, setForm] = useState({ location_id: '', variant_id: '', counted_quantity: '0' })
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['stock-counts'], queryFn: () => apiClient.get<any>('/api/v1/stock-counts') })
  const rows: SC[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []
  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/stock-counts', {
      location_id: Number(form.location_id),
      items: [{ variant_id: Number(form.variant_id), counted_quantity: Number(form.counted_quantity) }],
    }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['stock-counts'] }),
  })
  const confirm = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/stock-counts/${id}/confirm`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['stock-counts'] }),
  })

  const approve = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/stock-counts/${id}/approve`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['stock-counts'] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Inventory" title="Stock counts" description="Capture physical counts and confirm to post adjustment movements for differences." />
        {error && <Alert variant="destructive" title="Failed to load stock counts">{(error as Error).message}</Alert>}
        {canCount && (
          <Card><CardHeader><CardTitle>Create stock count</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-3">
            <AsyncSelect label="Location" value={form.location_id} onChange={(v) => setForm({ ...form, location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} />
            <AsyncSelect label="Product variant" value={form.variant_id} onChange={(v) => setForm({ ...form, variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} — ${v.name}`, sublabel: v.sku })} />
            <Input label="Counted qty" value={form.counted_quantity} onChange={e => setForm({ ...form, counted_quantity: e.target.value })} />
            <div className="sm:col-span-3"><Button onClick={() => create.mutate()} isLoading={create.isPending}>Create draft</Button> {create.error && <span className="ml-2 text-xs text-danger">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Counts</CardTitle></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Reference</th><th className="px-2 py-2">Location</th><th className="px-2 py-2">Counted at</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {rows.map(r => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.reference_no}</td><td className="px-2 py-2">{r.location?.name ?? '—'}</td><td className="px-2 py-2">{r.counted_at ? String(r.counted_at).slice(0, 10) : '—'}</td><td className="px-2 py-2"><Badge variant="secondary">{r.status}</Badge></td><td className="px-2 py-2"><div className="flex gap-1">{canCount && r.status === 'draft' && <Button size="sm" onClick={() => confirm.mutate(r.id)} isLoading={confirm.isPending}>Confirm</Button>}{canApprove && r.status !== 'cancelled' && <Button size="sm" variant="secondary" onClick={() => approve.mutate(r.id)} isLoading={approve.isPending}>Approve</Button>}</div></td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No stock counts found.</td></tr>}
            </tbody></table></div>
          )}
          {confirm.error && <p className="mt-2 text-xs text-danger">{(confirm.error as Error).message}</p>}
          {approve.error && <p className="mt-2 text-xs text-danger">{(approve.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
