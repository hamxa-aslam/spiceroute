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

type Item = { product_id: string; variant_id: string; product_name: string; variant_name: string; requested_unit: string; quantity: string; requested_price: string; notes: string }
const emptyItem = (): Item => ({ product_id: '', variant_id: '', product_name: '', variant_name: '', requested_unit: '', quantity: '1', requested_price: '', notes: '' })

const today = () => new Date().toISOString().slice(0, 10)

export function CustomProductRequestsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('sales.create')
  const canReview = hasPermission('mobile.custom_requests.review')
  const [form, setForm] = useState({
    customer_id: '', requester_name: '', requester_phone: '',
    requested_date: today(), required_by_date: '', notes: '',
  })
  const [items, setItems] = useState<Item[]>([emptyItem()])
  const [editingId, setEditingId] = useState<number | null>(null)

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['custom-product-requests'], queryFn: () => apiClient.get<any>('/api/v1/custom-product-requests') })
  const rows: any[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  const reset = () => {
    setEditingId(null)
    setForm({ customer_id: '', requester_name: '', requester_phone: '', requested_date: today(), required_by_date: '', notes: '' })
    setItems([emptyItem()])
  }

  const save = useMutation({
    mutationFn: () => {
      const payload = {
        customer_id: form.customer_id ? Number(form.customer_id) : undefined,
        requester_name: form.requester_name || undefined,
        requester_phone: form.requester_phone || undefined,
        requested_date: form.requested_date,
        required_by_date: form.required_by_date || undefined,
        notes: form.notes || undefined,
        items: items.filter(i => i.product_name && Number(i.quantity) > 0).map(i => ({
          product_id: i.product_id ? Number(i.product_id) : undefined,
          variant_id: i.variant_id ? Number(i.variant_id) : undefined,
          product_name: i.product_name,
          variant_name: i.variant_name || undefined,
          requested_unit: i.requested_unit || undefined,
          quantity: Number(i.quantity),
          requested_price: i.requested_price === '' ? undefined : Number(i.requested_price),
          notes: i.notes || undefined,
        })),
      }
      return editingId
        ? apiClient.patch(`/api/v1/custom-product-requests/${editingId}`, payload)
        : apiClient.post('/api/v1/custom-product-requests', payload)
    },
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['custom-product-requests'] }); reset() },
  })

  const review = useMutation({
    mutationFn: ({ id, status, review_notes }: { id: number; status: string; review_notes?: string }) =>
      apiClient.post(`/api/v1/custom-product-requests/${id}/review`, { status, review_notes }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['custom-product-requests'] }),
  })

  const convert = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/custom-product-requests/${id}/convert-to-order`, {}),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['custom-product-requests'] }); qc.invalidateQueries({ queryKey: ['sales-orders'] }) },
  })

  const startEdit = (r: any) => {
    setEditingId(r.id)
    setForm({
      customer_id: r.customer_id ? String(r.customer_id) : '',
      requester_name: r.requester_name || '',
      requester_phone: r.requester_phone || '',
      requested_date: String(r.requested_date || '').slice(0, 10),
      required_by_date: r.required_by_date ? String(r.required_by_date).slice(0, 10) : '',
      notes: r.notes || '',
    })
    setItems((r.items || []).map((i: any) => ({
      product_id: i.product_id ? String(i.product_id) : '',
      variant_id: i.variant_id ? String(i.variant_id) : '',
      product_name: i.product_name || '',
      variant_name: i.variant_name || '',
      requested_unit: i.requested_unit || '',
      quantity: String(i.quantity ?? '1'),
      requested_price: i.requested_price ?? '',
      notes: i.notes || '',
    })) || [emptyItem()])
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Custom product requests" description="Capture customer requests for unavailable products, review them, and convert approved requests into draft sales orders (PRD §12.11 / §24.5)." />
        {error && <Alert variant="destructive" title="Failed to load requests">{(error as Error).message}</Alert>}

        {canCreate && (
          <Card>
            <CardHeader><CardTitle>{editingId ? `Edit request #${editingId}` : 'New custom product request'}</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <div className="grid gap-2 sm:grid-cols-3">
                <AsyncSelect label="Customer (optional)" value={form.customer_id} onChange={(v) => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.phone || undefined })} />
                <Input label="Requester name" value={form.requester_name} onChange={e => setForm({ ...form, requester_name: e.target.value })} />
                <Input label="Requester phone" value={form.requester_phone} onChange={e => setForm({ ...form, requester_phone: e.target.value })} />
                <Input label="Requested date" type="date" value={form.requested_date} onChange={e => setForm({ ...form, requested_date: e.target.value })} />
                <Input label="Required by (optional)" type="date" value={form.required_by_date} onChange={e => setForm({ ...form, required_by_date: e.target.value })} />
                <Input label="Notes" value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} />
              </div>
              <div className="space-y-2">
                <div className="flex items-center justify-between"><div className="text-sm font-medium">Requested items</div><Button size="sm" variant="secondary" onClick={() => setItems([...items, emptyItem()])}>Add item</Button></div>
                {items.map((item, idx) => (
                  <div key={idx} className="grid gap-2 rounded border border-line/60 p-2 sm:grid-cols-4">
                    <AsyncSelect label="Existing variant (optional)" value={item.variant_id} onChange={(v) => setItems(items.map((it, i) => i === idx ? { ...it, variant_id: v } : it))} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} — ${v.name}`, sublabel: v.sku })} />
                    <Input label="Product name" value={item.product_name} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, product_name: e.target.value } : it))} />
                    <Input label="Variant/spec" value={item.variant_name} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, variant_name: e.target.value } : it))} />
                    <Input label="Unit" value={item.requested_unit} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, requested_unit: e.target.value } : it))} />
                    <Input label="Qty" value={item.quantity} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, quantity: e.target.value } : it))} />
                    <Input label="Requested price (optional)" value={item.requested_price} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, requested_price: e.target.value } : it))} />
                    <Input label="Item notes" value={item.notes} onChange={e => setItems(items.map((it, i) => i === idx ? { ...it, notes: e.target.value } : it))} />
                    <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setItems(items.filter((_, i) => i !== idx))} disabled={items.length === 1}>Remove</Button></div>
                  </div>
                ))}
              </div>
              <div className="flex gap-2">
                <Button onClick={() => save.mutate()} isLoading={save.isPending}>{editingId ? 'Update request' : 'Create request'}</Button>
                {editingId && <Button variant="secondary" onClick={reset}>Cancel edit</Button>}
              </div>
              {save.error && <div className="text-xs text-danger">{(save.error as Error).message}</div>}
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader><CardTitle>Requests</CardTitle></CardHeader>
          <CardContent>
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Request</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Requested</th><th className="px-2 py-2">Items</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
                {rows.map((r: any) => (
                  <tr key={r.id} className="border-b border-line/60 align-top">
                    <td className="px-2 py-2">{r.request_no}<div className="text-muted">{r.requester_name || r.requester?.name || '—'}</div></td>
                    <td className="px-2 py-2">{r.customer?.name ?? '—'}</td>
                    <td className="px-2 py-2">{String(r.requested_date || '').slice(0, 10)}{r.required_by_date ? <div className="text-muted">Need by {String(r.required_by_date).slice(0,10)}</div> : null}</td>
                    <td className="px-2 py-2">{(r.items || []).map((i: any) => <div key={i.id}>{i.product_name} {i.variant_name ? `(${i.variant_name})` : ''} × {i.quantity}</div>)}</td>
                    <td className="px-2 py-2"><Badge variant="secondary">{r.status}</Badge>{r.review_notes ? <div className="text-muted mt-1">{r.review_notes}</div> : null}</td>
                    <td className="px-2 py-2 flex flex-wrap gap-1">
                      {canCreate && !['converted', 'cancelled'].includes(r.status) && <Button size="sm" variant="secondary" onClick={() => startEdit(r)}>Edit</Button>}
                      {canReview && r.status !== 'converted' && <Button size="sm" variant="secondary" onClick={() => review.mutate({ id: r.id, status: 'approved' })}>Approve</Button>}
                      {canReview && r.status !== 'converted' && <Button size="sm" variant="secondary" onClick={() => review.mutate({ id: r.id, status: 'rejected' })}>Reject</Button>}
                      {canReview && ['pending','approved'].includes(r.status) && <Button size="sm" onClick={() => convert.mutate(r.id)}>Convert to order</Button>}
                    </td>
                  </tr>
                ))}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No custom product requests found.</td></tr>}
              </tbody></table></div>
            )}
            {(review.error || convert.error) && <div className="mt-2 text-xs text-danger">{((review.error || convert.error) as Error).message}</div>}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
