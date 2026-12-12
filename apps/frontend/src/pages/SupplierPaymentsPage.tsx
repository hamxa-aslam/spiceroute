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

export function SupplierPaymentsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('payments.create')
  const canReverse = hasPermission('payments.reverse')
  const [form, setForm] = useState(() => ({ supplier_id: '', purchase_id: '', purchase_return_id: '', payment_method_id: '', amount: '', reference: '', paid_at: new Date().toISOString().slice(0, 10), status: 'confirmed' }))
  const [refundForm, setRefundForm] = useState(() => ({ supplier_id: '', purchase_id: '', purchase_return_id: '', payment_method_id: '', amount: '', reference: '', received_at: new Date().toISOString().slice(0, 10), status: 'confirmed', notes: '' }))

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['supplier-payments'], queryFn: () => apiClient.get<any>('/api/v1/supplier-payments') })
  const rows: any[] = data?.data ?? []
  const refundsQ = useQuery<any>({ queryKey: ['supplier-refunds'], queryFn: () => apiClient.get<any>('/api/v1/supplier-refunds') })
  const refunds: any[] = refundsQ.data?.data ?? []

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/supplier-payments', {
      supplier_id: Number(form.supplier_id),
      purchase_id: form.purchase_id ? Number(form.purchase_id) : undefined,
      purchase_return_id: form.purchase_return_id ? Number(form.purchase_return_id) : undefined,
      payment_method_id: Number(form.payment_method_id), amount: Number(form.amount), reference: form.reference || undefined,
      paid_at: form.paid_at, status: form.status,
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['supplier-payments'] }); setForm({ supplier_id: '', purchase_id: '', purchase_return_id: '', payment_method_id: '', amount: '', reference: '', paid_at: new Date().toISOString().slice(0, 10), status: 'confirmed' }) },
  })

  const createRefund = useMutation({
    mutationFn: () => apiClient.post('/api/v1/supplier-refunds', {
      supplier_id: Number(refundForm.supplier_id),
      purchase_id: refundForm.purchase_id ? Number(refundForm.purchase_id) : undefined,
      purchase_return_id: refundForm.purchase_return_id ? Number(refundForm.purchase_return_id) : undefined,
      payment_method_id: Number(refundForm.payment_method_id), amount: Number(refundForm.amount), reference: refundForm.reference || undefined,
      received_at: refundForm.received_at, status: refundForm.status, notes: refundForm.notes || undefined,
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['supplier-refunds'] }); setRefundForm({ supplier_id: '', purchase_id: '', purchase_return_id: '', payment_method_id: '', amount: '', reference: '', received_at: new Date().toISOString().slice(0, 10), status: 'confirmed', notes: '' }) },
  })

  const reverseRefund = useMutation({
    mutationFn: (id: number) => {
      const reason = window.prompt('Reason for reversing this supplier refund?')
      if (!reason) throw new Error('Reverse reason is required')
      return apiClient.post(`/api/v1/supplier-refunds/${id}/reverse`, { reason })
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['supplier-refunds'] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Supplier payments & refunds" description="Record money paid to suppliers. Record actual cash/bank refunds received from suppliers separately (not as supplier payment-out). Purchase return confirmation creates AP credit; refund received is a separate receipt transaction." />
        {canCreate && (
          <Card><CardHeader><CardTitle>Record supplier payment (money paid out)</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">
            <AsyncSelect label="Supplier" value={form.supplier_id} onChange={v => setForm({ ...form, supplier_id: v })} endpoint="/api/v1/suppliers" mapOption={(s: any) => ({ id: s.id, label: s.name })} />
            <AsyncSelect label="Purchase (optional)" value={form.purchase_id} onChange={v => setForm({ ...form, purchase_id: v })} endpoint="/api/v1/purchases" mapOption={(p: any) => ({ id: p.id, label: p.reference_no || `Purchase #${p.id}`, sublabel: p.supplier?.name })} />
            <AsyncSelect label="Purchase return (optional)" value={form.purchase_return_id} onChange={v => setForm({ ...form, purchase_return_id: v })} endpoint="/api/v1/purchase-returns" mapOption={(r: any) => ({ id: r.id, label: r.return_no || `Return #${r.id}`, sublabel: r.supplier?.name })} />
            <AsyncSelect label="Payment method" value={form.payment_method_id} onChange={v => setForm({ ...form, payment_method_id: v })} endpoint="/api/v1/payment-methods" mapOption={(m: any) => ({ id: m.id, label: m.name })} />
            <Input label="Amount" type="number" value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} />
            <Input label="Reference" value={form.reference} onChange={e => setForm({ ...form, reference: e.target.value })} />
            <Input label="Paid at" type="date" value={form.paid_at} onChange={e => setForm({ ...form, paid_at: e.target.value })} />
            <div className="sm:col-span-3 flex gap-2"><Button onClick={() => create.mutate()} disabled={!form.supplier_id || !form.payment_method_id || !form.amount} isLoading={create.isPending}>Record payment</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Supplier payments (money out)</CardTitle></CardHeader><CardContent>
          {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">No</th><th className="px-2 py-2">Supplier</th><th className="px-2 py-2">Purchase</th><th className="px-2 py-2">Return</th><th className="px-2 py-2">Method</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(p => <tr key={p.id} className="border-b border-line/60"><td className="px-2 py-2">{p.payment_no || `#${p.id}`}</td><td className="px-2 py-2">{p.supplier?.name || p.supplier_id}</td><td className="px-2 py-2">{p.purchase?.reference_no || p.purchase_id || '-'}</td><td className="px-2 py-2">{p.purchase_return_id || '-'}</td><td className="px-2 py-2">{p.payment_method?.name || p.payment_method_id}</td><td className="px-2 py-2">{Number(p.amount).toFixed(2)}</td><td className="px-2 py-2">{p.paid_at}</td><td className="px-2 py-2"><Badge variant={p.status === 'confirmed' ? 'success' : 'secondary'}>{p.status}</Badge></td><td className="px-2 py-2"><div className="flex gap-1 flex-wrap"><Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/supplier-payment-receipts/${p.id}`)}>Print</Button><Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/supplier-statement/${p.supplier_id}`)}>Statement</Button></div></td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={9}>No supplier payments found.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        {canCreate && (
          <Card><CardHeader><CardTitle>Record supplier refund received (cash/bank in)</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">
            <AsyncSelect label="Supplier" value={refundForm.supplier_id} onChange={v => setRefundForm({ ...refundForm, supplier_id: v })} endpoint="/api/v1/suppliers" mapOption={(s: any) => ({ id: s.id, label: s.name })} />
            <AsyncSelect label="Purchase return (optional, for partial refund tracking)" value={refundForm.purchase_return_id} onChange={v => setRefundForm({ ...refundForm, purchase_return_id: v })} endpoint="/api/v1/purchase-returns" mapOption={(r: any) => ({ id: r.id, label: r.return_no || `Return #${r.id}`, sublabel: `${r.supplier?.name || ''} total ${Number(r.total || 0).toFixed(2)}` })} />
            <AsyncSelect label="Purchase (optional)" value={refundForm.purchase_id} onChange={v => setRefundForm({ ...refundForm, purchase_id: v })} endpoint="/api/v1/purchases" mapOption={(p: any) => ({ id: p.id, label: p.reference_no || `Purchase #${p.id}`, sublabel: p.supplier?.name })} />
            <AsyncSelect label="Payment method (cash/bank received)" value={refundForm.payment_method_id} onChange={v => setRefundForm({ ...refundForm, payment_method_id: v })} endpoint="/api/v1/payment-methods" mapOption={(m: any) => ({ id: m.id, label: m.name })} />
            <Input label="Amount received" type="number" value={refundForm.amount} onChange={e => setRefundForm({ ...refundForm, amount: e.target.value })} />
            <Input label="Reference" value={refundForm.reference} onChange={e => setRefundForm({ ...refundForm, reference: e.target.value })} />
            <Input label="Received at" type="date" value={refundForm.received_at} onChange={e => setRefundForm({ ...refundForm, received_at: e.target.value })} />
            <Input label="Notes" value={refundForm.notes} onChange={e => setRefundForm({ ...refundForm, notes: e.target.value })} />
            <div className="sm:col-span-3 text-xs text-muted">Separate transaction: Dr Cash/Bank, Cr AP. Does not create a supplier payment-out. Partial refunds supported; remaining balance stays as supplier credit.</div>
            <div className="sm:col-span-3 flex gap-2"><Button onClick={() => createRefund.mutate()} disabled={!refundForm.supplier_id || !refundForm.payment_method_id || !refundForm.amount} isLoading={createRefund.isPending}>Record refund received</Button>{createRefund.error && <span className="text-xs text-danger self-center">{(createRefund.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}

        <Card><CardHeader><CardTitle>Supplier refunds received (money in)</CardTitle></CardHeader><CardContent>
          {refundsQ.error && <Alert variant="destructive" title="Failed to load refunds">{(refundsQ.error as Error).message}</Alert>}
          {refundsQ.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">No</th><th className="px-2 py-2">Supplier</th><th className="px-2 py-2">Return</th><th className="px-2 py-2">Method</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {refunds.map((r: any) => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.refund_no || `#${r.id}`}</td><td className="px-2 py-2">{r.supplier?.name || r.supplier_id}</td><td className="px-2 py-2">{r.purchase_return?.return_no || r.purchase_return_id || '-'}</td><td className="px-2 py-2">{r.payment_method?.name || r.payment_method_id}</td><td className="px-2 py-2">{Number(r.amount).toFixed(2)}</td><td className="px-2 py-2">{r.received_at}</td><td className="px-2 py-2"><Badge variant={r.status === 'confirmed' ? 'success' : r.status === 'reversed' ? 'destructive' : 'secondary'}>{r.status}</Badge></td><td className="px-2 py-2"><div className="flex gap-1 flex-wrap"><Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/supplier-refund-receipts/${r.id}`)}>Print</Button><Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/supplier-statement/${r.supplier_id}`)}>Statement</Button>{canReverse && r.status === 'confirmed' && <Button size="sm" variant="ghost" onClick={() => reverseRefund.mutate(r.id)}>Reverse</Button>}</div></td></tr>)}
              {!refunds.length && <tr><td className="px-2 py-3 text-muted" colSpan={8}>No supplier refunds received found.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}

