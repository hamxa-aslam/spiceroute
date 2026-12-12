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

type Payment = { id: number; payment_no: string; amount: string; status: string; received_at: string; reference?: string; customer?: { name: string }; invoice?: { invoice_no: string } }

export function PaymentsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('payments.create')
  const canVerify = hasPermission('payments.verify')
  const canReverse = hasPermission('payments.reverse')
  const [form, setForm] = useState(() => ({ customer_id: '', invoice_id: '', payment_method_id: '', amount: '', reference: '', received_at: new Date().toISOString().slice(0, 16), status: 'confirmed' }))
  const [reason, setReason] = useState('')
  const [alloc, setAlloc] = useState({ payment_id: '', invoice_id: '', amount: '' })
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['payments'], queryFn: () => apiClient.get<any>('/api/v1/payments') })
  const rows: Payment[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/payments', {
      customer_id: Number(form.customer_id),
      invoice_id: form.invoice_id ? Number(form.invoice_id) : undefined,
      payment_method_id: Number(form.payment_method_id),
      amount: Number(form.amount),
      reference: form.reference || undefined,
      received_at: new Date(form.received_at).toISOString(),
      status: form.status,
    }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['payments'] }),
  })
  const act = useMutation({
    mutationFn: ({ id, path, body }: { id: number; path: string; body?: unknown }) => apiClient.post(`/api/v1/payments/${id}/${path}`, body),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['payments'] }); qc.invalidateQueries({ queryKey: ['sales-invoices'] }) },
  })
  const allocate = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/payments/${alloc.payment_id}/allocate`, { invoice_id: Number(alloc.invoice_id), amount: Number(alloc.amount) }),
    onSuccess: () => { setAlloc({ payment_id: '', invoice_id: '', amount: '' }); qc.invalidateQueries({ queryKey: ['payments'] }); qc.invalidateQueries({ queryKey: ['sales-invoices'] }) },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Payments" description="Record, verify, and reverse customer payments. Reversals are auditable and non-destructive." />
        {error && <Alert variant="destructive" title="Failed to load payments">{(error as Error).message}</Alert>}
        {canCreate && (
          <Card><CardHeader><CardTitle>Record payment</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-3">
            <AsyncSelect label="Customer" value={form.customer_id} onChange={(v) => setForm({ ...form, customer_id: v })} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.phone || undefined })} />
            <AsyncSelect label="Invoice (optional)" value={form.invoice_id} onChange={(v) => setForm({ ...form, invoice_id: v })} endpoint="/api/v1/sales-invoices" mapOption={(i: any) => ({ id: i.id, label: i.invoice_no, sublabel: `${i.customer?.name ?? ''} · ${i.payment_status ?? ''}` })} />
            <AsyncSelect label="Payment method" value={form.payment_method_id} onChange={(v) => setForm({ ...form, payment_method_id: v })} endpoint="/api/v1/payment-methods" mapOption={(m: any) => ({ id: m.id, label: m.name })} />
            <Input label="Amount" type="number" value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} />
            <Input label="Received at" type="datetime-local" value={form.received_at} onChange={e => setForm({ ...form, received_at: e.target.value })} />
            <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Status</span>
              <select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={form.status} onChange={e => setForm({ ...form, status: e.target.value })}><option value="confirmed">confirmed</option><option value="pending">pending</option></select>
            </label>
            <Input label="Reference" value={form.reference} onChange={e => setForm({ ...form, reference: e.target.value })} />
            <div className="sm:col-span-3"><Button onClick={() => create.mutate()} isLoading={create.isPending}>Record payment</Button> {create.error && <span className="ml-2 text-xs text-danger">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        {canCreate && (
          <Card><CardHeader><CardTitle>Apply customer advance / unallocated payment</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-4">
            <AsyncSelect label="Payment (unallocated/advance)" value={alloc.payment_id} onChange={(v) => setAlloc({ ...alloc, payment_id: v })} endpoint="/api/v1/payments" mapOption={(p: any) => ({ id: p.id, label: `${p.payment_no} - ${p.customer?.name ?? ''}`, sublabel: `Amt ${p.amount} / Inv ${p.invoice?.invoice_no ?? 'unallocated'}` })} />
            <AsyncSelect label="Invoice to apply" value={alloc.invoice_id} onChange={(v) => setAlloc({ ...alloc, invoice_id: v })} endpoint="/api/v1/sales-invoices" mapOption={(i: any) => ({ id: i.id, label: i.invoice_no, sublabel: `${i.customer?.name ?? ''} bal ${i.balance ?? ''}` })} />
            <Input label="Amount to apply" type="number" value={alloc.amount} onChange={e => setAlloc({ ...alloc, amount: e.target.value })} />
            <div className="flex items-end"><Button onClick={() => allocate.mutate()} disabled={!alloc.payment_id || !alloc.invoice_id || !alloc.amount} isLoading={allocate.isPending}>Apply advance</Button></div>
            {allocate.error && <p className="sm:col-span-4 text-xs text-danger">{(allocate.error as Error).message}</p>}
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Payment list</CardTitle><div className="max-w-sm mt-2"><Input label="Reversal reason (required for reverse)" value={reason} onChange={e => setReason(e.target.value)} /></div></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">No</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Invoice</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Received</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(p => (
                <tr key={p.id} className="border-b border-line/60"><td className="px-2 py-2">{p.payment_no}</td><td className="px-2 py-2">{p.customer?.name ?? '—'}</td><td className="px-2 py-2">{p.invoice?.invoice_no ?? '—'}</td><td className="px-2 py-2">{p.amount}</td><td className="px-2 py-2"><Badge variant={p.status === 'confirmed' ? 'success' : p.status === 'reversed' ? 'destructive' : 'secondary'}>{p.status}</Badge></td><td className="px-2 py-2">{String(p.received_at).slice(0, 10)}</td><td className="px-2 py-2 flex flex-wrap gap-1">
                  {canVerify && p.status === 'pending' && <Button size="sm" onClick={() => act.mutate({ id: p.id, path: 'verify' })}>Verify</Button>}
                  {canReverse && p.status !== 'reversed' && <Button size="sm" variant="destructive" onClick={() => reason.trim() && act.mutate({ id: p.id, path: 'reverse', body: { reason } })}>Reverse</Button>}
                  <Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/payment-receipts/${p.id}`)}>Receipt</Button>
                </td></tr>
              ))}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No payments found.</td></tr>}
            </tbody></table></div>
          )}
          {act.error && <p className="mt-2 text-xs text-danger">{(act.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
