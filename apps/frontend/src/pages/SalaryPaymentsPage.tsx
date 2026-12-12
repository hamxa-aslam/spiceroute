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

const today = () => new Date().toISOString().slice(0, 10)

export function SalaryPaymentsPage() {
  const qc = useQueryClient()
  const [form, setForm] = useState({
    employee_id: '', type: 'monthly', period_month: today().slice(0,7) + '-01', work_date: today(),
    days_worked: '1', rate: '', gross_amount: '', advance_deduction: '0', advance_id: '',
    payment_method: 'cash', reference: '', notes: '', paid_at: today(),
  })

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['salary-payments'],
    queryFn: () => apiClient.get<any>('/api/v1/employee-salary-payments?per_page=100'),
  })
  const advances = useQuery<any>({
    queryKey: ['employee-advances-for-salary', form.employee_id],
    queryFn: () => apiClient.get<any>(`/api/v1/employee-advances?employee_id=${form.employee_id}&status=open&per_page=100`),
    enabled: !!form.employee_id,
  })

  const rows: any[] = data?.data?.data ?? data?.data ?? []
  const advanceRows: any[] = advances.data?.data?.data ?? advances.data?.data ?? []

  const gross = form.gross_amount ? Number(form.gross_amount) : (Number(form.rate || 0) * (form.type === 'daily' ? Number(form.days_worked || 0) : 1))
  const net = Math.max(0, gross - Number(form.advance_deduction || 0))

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/employee-salary-payments', {
      employee_id: Number(form.employee_id),
      type: form.type,
      period_month: form.type === 'monthly' ? form.period_month : undefined,
      work_date: form.type === 'daily' ? form.work_date : undefined,
      days_worked: form.type === 'daily' ? Number(form.days_worked || 0) : undefined,
      rate: Number(form.rate || 0),
      gross_amount: gross,
      advance_deduction: Number(form.advance_deduction || 0),
      advance_id: form.advance_id ? Number(form.advance_id) : undefined,
      payment_method: form.payment_method || undefined,
      reference: form.reference || undefined,
      notes: form.notes || undefined,
      paid_at: form.paid_at,
    }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['salary-payments'] })
      qc.invalidateQueries({ queryKey: ['employee-advances'] })
      qc.invalidateQueries({ queryKey: ['employee-advances-summary'] })
      setForm(f => ({ ...f, rate: '', gross_amount: '', advance_deduction: '0', advance_id: '', reference: '', notes: '' }))
    },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="HR / Finance" title="Salaries & wages" description="Record monthly salaries and daily wage payments (BD-013). Link/deduct employee advances manually and record salary/wage payouts. Net payout posts DR Salaries & Wages Expense / CR Cash or Bank; advance deduction posts DR Salaries & Wages Expense / CR Employee Advances." />

        <Card>
          <CardHeader><CardTitle>Record salary / wage payment</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <div className="grid gap-2 sm:grid-cols-3">
              <AsyncSelect label="Employee" value={form.employee_id} onChange={(v) => setForm({ ...form, employee_id: v, advance_id: '' })} endpoint="/api/v1/employees" mapOption={(e: any) => ({ id: e.id, label: e.name, sublabel: e.employee_no || e.role })} />
              <label className="text-xs text-muted">Type
                <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={form.type} onChange={e => setForm({ ...form, type: e.target.value })}>
                  <option value="monthly">Monthly salary</option>
                  <option value="daily">Daily wage</option>
                </select>
              </label>
              {form.type === 'monthly'
                ? <Input label="Salary month" type="date" value={form.period_month} onChange={e => setForm({ ...form, period_month: e.target.value })} />
                : <Input label="Work date" type="date" value={form.work_date} onChange={e => setForm({ ...form, work_date: e.target.value })} />}
              {form.type === 'daily' && <Input label="Days worked" type="number" value={form.days_worked} onChange={e => setForm({ ...form, days_worked: e.target.value })} />}
              <Input label={form.type === 'daily' ? 'Rate per day' : 'Monthly rate / gross'} type="number" value={form.rate} onChange={e => setForm({ ...form, rate: e.target.value })} />
              <Input label="Gross amount (optional override)" type="number" value={form.gross_amount} onChange={e => setForm({ ...form, gross_amount: e.target.value })} placeholder={String(gross || '')} />
              <Input label="Advance deduction (manual)" type="number" value={form.advance_deduction} onChange={e => setForm({ ...form, advance_deduction: e.target.value })} />
              <label className="text-xs text-muted">Deduct from advance (manual link)
                <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={form.advance_id} onChange={e => setForm({ ...form, advance_id: e.target.value })} disabled={!form.employee_id}>
                  <option value="">{form.employee_id ? 'Select open advance (optional unless deducting)' : 'Select employee first'}</option>
                  {advanceRows.map((a: any) => <option key={a.id} value={a.id}>{a.advance_no || `#${a.id}`} - bal {Number(a.balance).toFixed(2)}</option>)}
                </select>
              </label>
              <label className="text-xs text-muted">Payment method
                <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={form.payment_method} onChange={e => setForm({ ...form, payment_method: e.target.value })}>
                  <option value="cash">Cash</option>
                  <option value="bank">Bank</option>
                </select>
              </label>
              <Input label="Paid at" type="date" value={form.paid_at} onChange={e => setForm({ ...form, paid_at: e.target.value })} />
              <Input label="Reference (optional)" value={form.reference} onChange={e => setForm({ ...form, reference: e.target.value })} />
              <Input label="Notes (optional)" value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} />
            </div>
            <div className="flex items-center gap-3 text-sm">
              <span className="text-muted">Gross: <span className="font-medium text-ink">{gross.toFixed(2)}</span></span>
              <span className="text-muted">Deduction: <span className="font-medium text-ink">{Number(form.advance_deduction || 0).toFixed(2)}</span></span>
              <span className="text-muted">Net payable: <span className="font-semibold text-ink">{net.toFixed(2)}</span></span>
            </div>
            <div className="flex gap-2">
              <Button onClick={() => create.mutate()} disabled={!form.employee_id || !form.rate || !form.paid_at || create.isPending} isLoading={create.isPending}>Record payment</Button>
              {create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Salary / wage payments</CardTitle></CardHeader>
          <CardContent>
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Employee</th><th className="px-2 py-2">Type</th><th className="px-2 py-2">Period/Date</th><th className="px-2 py-2">Gross</th><th className="px-2 py-2">Advance deduction</th><th className="px-2 py-2">Net paid</th><th className="px-2 py-2">Paid at</th><th className="px-2 py-2">Method</th></tr></thead><tbody>
                {rows.map((r: any) => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.employee?.name || r.employee_id}</td><td className="px-2 py-2"><Badge variant={r.type === 'monthly' ? 'secondary' : 'default'}>{r.type}</Badge></td><td className="px-2 py-2">{r.type === 'monthly' ? (r.period_month || '-') : (r.work_date || '-')}{r.type === 'daily' && r.days_worked ? ` (${r.days_worked}d)` : ''}</td><td className="px-2 py-2">{Number(r.gross_amount).toFixed(2)}</td><td className="px-2 py-2">{Number(r.advance_deduction).toFixed(2)}</td><td className="px-2 py-2 font-medium">{Number(r.net_amount).toFixed(2)}</td><td className="px-2 py-2">{r.paid_at || '-'}</td><td className="px-2 py-2">{r.payment_method || '-'}</td></tr>)}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={8}>No salary/wage payments recorded yet.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
