import { Fragment, useState } from 'react'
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

type AdvanceRow = {
  id: number
  advance_no: string
  employee_id: number
  advance_date: string
  amount: string
  recovered_amount: string
  balance: string
  status: string
  reference?: string
  notes?: string
  employee?: { id: number; name: string; employee_no?: string }
  deductions?: Array<{ id: number; deduction_date: string; amount: string; type: string; reference?: string; notes?: string; created_by?: { name: string } }>
}

const statusVariant = (status: string) => {
  if (status === 'settled') return 'success' as const
  if (status === 'cancelled') return 'destructive' as const
  if (status === 'partially_settled') return 'warning' as const
  return 'secondary' as const
}

export function EmployeeAdvancesPage() {
  const qc = useQueryClient()

  const [filters, setFilters] = useState({ employee_id: '', status: '', from: '', to: '' })
  const [form, setForm] = useState({
    employee_id: '', advance_date: today(), amount: '', payment_method_id: '',
    reference: '', notes: '',
  })
  const [recovery, setRecovery] = useState<{ id: number; recovery_date: string; amount: string; type: string; reference: string; notes: string } | null>(null)
  const [cancel, setCancel] = useState<{ id: number; reason: string } | null>(null)
  const [expanded, setExpanded] = useState<number | null>(null)

  const queryString = new URLSearchParams(
    Object.entries(filters).filter(([, v]) => v !== '') as [string, string][],
  ).toString()

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['employee-advances', queryString],
    queryFn: () => apiClient.get<any>(`/api/v1/employee-advances${queryString ? `?${queryString}` : ''}`),
  })
  const summaryQuery = useQuery<any>({
    queryKey: ['employee-advances-summary'],
    queryFn: () => apiClient.get<any>('/api/v1/employee-advances/summary'),
  })
  const methods = useQuery<any>({
    queryKey: ['payment-methods'],
    queryFn: () => apiClient.get<any>('/api/v1/payment-methods?per_page=100'),
  })

  const rows: AdvanceRow[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []
  const summaryRows: any[] = summaryQuery.data?.data ?? []
  const methodRows: any[] = Array.isArray(methods.data?.data) ? methods.data.data : methods.data?.data?.data ?? []
  const totalOutstanding = Number(summaryQuery.data?.total_outstanding ?? 0)

  const invalidate = () => {
    qc.invalidateQueries({ queryKey: ['employee-advances'] })
    qc.invalidateQueries({ queryKey: ['employee-advances-summary'] })
  }

  const createAdvance = useMutation({
    mutationFn: () => apiClient.post('/api/v1/employee-advances', {
      employee_id: Number(form.employee_id),
      advance_date: form.advance_date,
      amount: Number(form.amount),
      payment_method_id: form.payment_method_id ? Number(form.payment_method_id) : undefined,
      reference: form.reference || undefined,
      notes: form.notes || undefined,
    }),
    onSuccess: () => {
      setForm({ employee_id: '', advance_date: today(), amount: '', payment_method_id: '', reference: '', notes: '' })
      invalidate()
    },
  })

  const recordRecovery = useMutation({
    mutationFn: () => {
      if (!recovery) throw new Error('No advance selected')
      return apiClient.post(`/api/v1/employee-advances/${recovery.id}/recoveries`, {
        recovery_date: recovery.recovery_date,
        amount: Number(recovery.amount),
        type: recovery.type,
        reference: recovery.reference || undefined,
        notes: recovery.notes || undefined,
      })
    },
    onSuccess: () => { setRecovery(null); invalidate() },
  })

  const cancelAdvance = useMutation({
    mutationFn: () => {
      if (!cancel) throw new Error('No advance selected')
      return apiClient.post(`/api/v1/employee-advances/${cancel.id}/cancel`, { reason: cancel.reason })
    },
    onSuccess: () => { setCancel(null); invalidate() },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Distribution"
          title="Employee advances"
          description="Track advances paid to employees as an independently maintained employee receivable. Record salary/settlement deductions or cash repayments; the outstanding balance stays visible and every recovery is traceable (PRD §14.11 / §20.3)."
        />

        <div className="grid gap-3 sm:grid-cols-3">
          <Card><CardContent><div className="text-xs text-muted">Employees with outstanding advances</div><div className="text-2xl font-semibold">{summaryRows.length}</div></CardContent></Card>
          <Card><CardContent><div className="text-xs text-muted">Total outstanding (employee receivable)</div><div className="text-2xl font-semibold">{totalOutstanding.toFixed(2)}</div></CardContent></Card>
          <Card><CardContent><div className="text-xs text-muted">Advances in view</div><div className="text-2xl font-semibold">{rows.length}</div></CardContent></Card>
        </div>

        <Card>
          <CardHeader><CardTitle>Issue advance</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <div className="grid gap-2 sm:grid-cols-3">
              <AsyncSelect label="Employee" value={form.employee_id} onChange={(v) => setForm({ ...form, employee_id: v })} endpoint="/api/v1/employees" mapOption={(e: any) => ({ id: e.id, label: e.name, sublabel: e.employee_no || e.role })} />
              <Input label="Advance date" type="date" value={form.advance_date} onChange={(e) => setForm({ ...form, advance_date: e.target.value })} />
              <Input label="Amount" type="number" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} />
              <label className="text-xs text-muted">Payment method (optional)
                <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={form.payment_method_id} onChange={(e) => setForm({ ...form, payment_method_id: e.target.value })}>
                  <option value="">—</option>
                  {methodRows.map((m: any) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
              </label>
              <Input label="Reference (optional)" value={form.reference} onChange={(e) => setForm({ ...form, reference: e.target.value })} />
              <Input label="Notes (optional)" value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
            </div>
            <div className="flex items-center gap-2">
              <Button onClick={() => createAdvance.mutate()} disabled={!form.employee_id || !form.amount || Number(form.amount) <= 0} isLoading={createAdvance.isPending}>Record advance</Button>
              {createAdvance.error && <span className="text-xs text-danger">{(createAdvance.error as Error).message}</span>}
            </div>
            <p className="text-xs text-muted">Note: journal posting for employee advances is intentionally not automated because the approved chart of accounts has no employee-advance receivable mapping (documented BLOCKED decision). The advance subledger is fully tracked here.</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Outstanding by employee</CardTitle></CardHeader>
          <CardContent>
            {summaryQuery.isLoading ? <Spinner size="sm" /> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Employee</th><th className="px-2 py-2">Open advances</th><th className="px-2 py-2">Advanced</th><th className="px-2 py-2">Recovered</th><th className="px-2 py-2">Outstanding</th></tr></thead><tbody>
                {summaryRows.map((r: any) => (
                  <tr key={r.employee_id} className="border-b border-line/60">
                    <td className="px-2 py-2">{r.employee?.name ?? r.employee_id}<div className="text-muted">{r.employee?.employee_no}</div></td>
                    <td className="px-2 py-2">{r.advance_count}</td>
                    <td className="px-2 py-2">{Number(r.advanced_total).toFixed(2)}</td>
                    <td className="px-2 py-2">{Number(r.recovered_total).toFixed(2)}</td>
                    <td className="px-2 py-2 font-medium">{Number(r.outstanding_balance).toFixed(2)}</td>
                  </tr>
                ))}
                {!summaryRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No outstanding employee advances.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Advances</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            {error && <Alert variant="destructive" title="Failed to load advances">{(error as Error).message}</Alert>}
            <div className="grid gap-2 sm:grid-cols-4">
              <AsyncSelect label="Filter employee" value={filters.employee_id} onChange={(v) => setFilters({ ...filters, employee_id: v })} endpoint="/api/v1/employees" mapOption={(e: any) => ({ id: e.id, label: e.name, sublabel: e.employee_no })} />
              <label className="text-xs text-muted">Status
                <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                  <option value="">All</option><option value="open">Open</option><option value="partially_settled">Partially settled</option><option value="settled">Settled</option><option value="cancelled">Cancelled</option>
                </select>
              </label>
              <Input label="From" type="date" value={filters.from} onChange={(e) => setFilters({ ...filters, from: e.target.value })} />
              <Input label="To" type="date" value={filters.to} onChange={(e) => setFilters({ ...filters, to: e.target.value })} />
            </div>

            {recovery && (
              <div className="rounded border border-line/70 bg-surface-muted/40 p-3">
                <div className="mb-2 text-sm font-medium">Record recovery for advance #{recovery.id}</div>
                <div className="grid gap-2 sm:grid-cols-5">
                  <Input label="Date" type="date" value={recovery.recovery_date} onChange={(e) => setRecovery({ ...recovery, recovery_date: e.target.value })} />
                  <Input label="Amount" type="number" value={recovery.amount} onChange={(e) => setRecovery({ ...recovery, amount: e.target.value })} />
                  <label className="text-xs text-muted">Type
                    <select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={recovery.type} onChange={(e) => setRecovery({ ...recovery, type: e.target.value })}>
                      <option value="deduction">Salary/settlement deduction</option>
                      <option value="repayment">Cash repayment</option>
                      <option value="adjustment">Adjustment</option>
                    </select>
                  </label>
                  <Input label="Reference" value={recovery.reference} onChange={(e) => setRecovery({ ...recovery, reference: e.target.value })} />
                  <Input label="Notes" value={recovery.notes} onChange={(e) => setRecovery({ ...recovery, notes: e.target.value })} />
                </div>
                <div className="mt-2 flex items-center gap-2">
                  <Button size="sm" onClick={() => recordRecovery.mutate()} disabled={!recovery.amount || Number(recovery.amount) <= 0} isLoading={recordRecovery.isPending}>Save recovery</Button>
                  <Button size="sm" variant="secondary" onClick={() => setRecovery(null)}>Cancel</Button>
                  {recordRecovery.error && <span className="text-xs text-danger">{(recordRecovery.error as Error).message}</span>}
                </div>
              </div>
            )}

            {cancel && (
              <div className="rounded border border-line/70 bg-surface-muted/40 p-3">
                <div className="mb-2 text-sm font-medium">Cancel advance #{cancel.id}</div>
                <div className="flex flex-wrap items-end gap-2">
                  <Input label="Reason (required)" value={cancel.reason} onChange={(e) => setCancel({ ...cancel, reason: e.target.value })} />
                  <Button size="sm" variant="destructive" onClick={() => cancelAdvance.mutate()} disabled={!cancel.reason.trim()} isLoading={cancelAdvance.isPending}>Confirm cancel</Button>
                  <Button size="sm" variant="secondary" onClick={() => setCancel(null)}>Cancel</Button>
                  {cancelAdvance.error && <span className="text-xs text-danger">{(cancelAdvance.error as Error).message}</span>}
                </div>
              </div>
            )}

            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Advance</th><th className="px-2 py-2">Employee</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Recovered</th><th className="px-2 py-2">Balance</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
                {rows.map((r) => {
                  const open = r.status !== 'settled' && r.status !== 'cancelled' && Number(r.balance) > 0
                  const isExpanded = expanded === r.id
                  return (
                    <Fragment key={r.id}>
                      <tr className="border-b border-line/60 align-top">
                        <td className="px-2 py-2">{r.advance_no}{r.reference ? <div className="text-muted">Ref: {r.reference}</div> : null}</td>
                        <td className="px-2 py-2">{r.employee?.name ?? r.employee_id}<div className="text-muted">{r.employee?.employee_no}</div></td>
                        <td className="px-2 py-2">{String(r.advance_date).slice(0, 10)}</td>
                        <td className="px-2 py-2">{Number(r.amount).toFixed(2)}</td>
                        <td className="px-2 py-2">{Number(r.recovered_amount).toFixed(2)}</td>
                        <td className="px-2 py-2 font-medium">{Number(r.balance).toFixed(2)}</td>
                        <td className="px-2 py-2"><Badge variant={statusVariant(r.status)}>{r.status}</Badge></td>
                        <td className="px-2 py-2">
                          <div className="flex flex-wrap gap-1">
                            <Button size="sm" variant="secondary" onClick={() => setExpanded(isExpanded ? null : r.id)}>{isExpanded ? 'Hide' : 'History'}</Button>
                            {open && <Button size="sm" onClick={() => setRecovery({ id: r.id, recovery_date: today(), amount: '', type: 'deduction', reference: '', notes: '' })}>Recover</Button>}
                            {r.status === 'open' && Number(r.recovered_amount) === 0 && <Button size="sm" variant="destructive" onClick={() => setCancel({ id: r.id, reason: '' })}>Cancel</Button>}
                          </div>
                        </td>
                      </tr>
                      {isExpanded && (
                        <tr className="border-b border-line/60 bg-surface-muted/30">
                          <td colSpan={8} className="px-2 py-2">
                            <div className="text-xs font-medium">Recovery history</div>
                            {(r.deductions ?? []).length ? (
                              <ul className="mt-1 space-y-1">
                                {(r.deductions ?? []).map((d) => (
                                  <li key={d.id} className="text-xs">
                                    {String(d.deduction_date).slice(0, 10)} · {d.type} · {Number(d.amount).toFixed(2)}
                                    {d.reference ? ` · ref ${d.reference}` : ''}
                                    {d.created_by?.name ? ` · by ${d.created_by.name}` : ''}
                                    {d.notes ? ` · ${d.notes}` : ''}
                                  </li>
                                ))}
                              </ul>
                            ) : <div className="mt-1 text-xs text-muted">No recoveries recorded yet.</div>}
                          </td>
                        </tr>
                      )}
                    </Fragment>
                  )
                })}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={8}>No employee advances found.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
