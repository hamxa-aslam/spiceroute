import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Alert } from '../components/ui/Alert'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Input } from '../components/ui/Input'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'
import { useAuth } from '../features/auth/useAuth'

export function CommissionsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManage = hasPermission('settings.manage') || hasPermission('commissions.manage')
  const [ruleForm, setRuleForm] = useState({ scope: 'global', reference_id: '', rate_type: 'percent', rate: '', effective_from: '', is_active: true })

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['commissions'], queryFn: () => apiClient.get<any>('/api/v1/commissions') })
  const summary = useQuery<any>({ queryKey: ['commissions-summary'], queryFn: () => apiClient.get<any>('/api/v1/commissions/summary') })
  const rules = useQuery<any>({ queryKey: ['commission-rules'], queryFn: () => apiClient.get<any>('/api/v1/commissions/rules') })

  const rows: any[] = data?.data ?? []
  const summaryRows: any[] = summary.data?.data ?? []
  const ruleRows: any[] = rules.data?.data ?? []

  const createRule = useMutation({
    mutationFn: () => apiClient.post('/api/v1/commissions/rules', {
      scope: ruleForm.scope,
      reference_id: ruleForm.reference_id ? Number(ruleForm.reference_id) : undefined,
      rate_type: ruleForm.rate_type,
      rate: Number(ruleForm.rate),
      effective_from: ruleForm.effective_from,
      is_active: ruleForm.is_active,
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['commission-rules'] }); setRuleForm({ scope: 'global', reference_id: '', rate_type: 'percent', rate: '', effective_from: '', is_active: true }) },
  })

  const act = useMutation({
    mutationFn: ({ id, path }: { id: number; path: 'approve' | 'pay' }) => apiClient.post(`/api/v1/commissions/${id}/${path}`, path === 'pay' ? { payment_method: 'cash', paid_at: new Date().toISOString().slice(0,10) } : {}),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['commissions'] }); qc.invalidateQueries({ queryKey: ['commissions-summary'] }) },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Commissions" description="BD-004 (approved): commission is proportional to collected customer payments. Partial payments earn proportional commission. Sales returns/cancellations reduce/reverse earned commission. Basis: invoice net total (after discount), minus confirmed returns (PRD basis not explicitly specified; documented narrow sub-decision)." />

        {canManage && (
          <Card><CardHeader><CardTitle>Commission rule</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-4">
            <label className="text-xs text-muted">Scope<select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={ruleForm.scope} onChange={e => setRuleForm({ ...ruleForm, scope: e.target.value })}><option value="global">Global</option><option value="salesman">Salesman</option><option value="category">Category</option><option value="product">Product</option><option value="variant">Variant</option></select></label>
            <Input label="Reference ID (salesman/category/product/variant)" value={ruleForm.reference_id} onChange={e => setRuleForm({ ...ruleForm, reference_id: e.target.value })} />
            <label className="text-xs text-muted">Rate type<select className="mt-1 w-full rounded-md border border-line bg-white px-2 py-2 text-sm" value={ruleForm.rate_type} onChange={e => setRuleForm({ ...ruleForm, rate_type: e.target.value })}><option value="percent">Percent</option><option value="fixed">Fixed (prorated)</option></select></label>
            <Input label="Rate" type="number" value={ruleForm.rate} onChange={e => setRuleForm({ ...ruleForm, rate: e.target.value })} />
            <Input label="Effective from" type="date" value={ruleForm.effective_from} onChange={e => setRuleForm({ ...ruleForm, effective_from: e.target.value })} />
            <div className="sm:col-span-4 flex gap-2"><Button onClick={() => createRule.mutate()} disabled={!ruleForm.rate || !ruleForm.effective_from} isLoading={createRule.isPending}>Save rule</Button>{createRule.error && <span className="text-xs text-danger self-center">{(createRule.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}

        <Card><CardHeader><CardTitle>Rules</CardTitle></CardHeader><CardContent>
          {rules.isLoading ? <Spinner size="sm" /> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Scope</th><th className="px-2 py-2">Ref ID</th><th className="px-2 py-2">Type</th><th className="px-2 py-2">Rate</th><th className="px-2 py-2">Effective</th><th className="px-2 py-2">Active</th></tr></thead><tbody>
              {ruleRows.map((r: any) => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.scope}</td><td className="px-2 py-2">{r.reference_id ?? '-'}</td><td className="px-2 py-2">{r.rate_type}</td><td className="px-2 py-2">{r.rate}</td><td className="px-2 py-2">{r.effective_from || '-'}</td><td className="px-2 py-2"><Badge variant={r.is_active ? 'success' : 'secondary'}>{r.is_active ? 'yes' : 'no'}</Badge></td></tr>)}
              {!ruleRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No commission rules. Add a rule to enable commission calculation.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Summary by salesman</CardTitle></CardHeader><CardContent>
          {summary.isLoading ? <Spinner size="sm" /> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Employee</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Count</th><th className="px-2 py-2">Amount</th></tr></thead><tbody>
              {summaryRows.map((r: any, i: number) => <tr key={i} className="border-b border-line/60"><td className="px-2 py-2">{r.employee?.name || r.employee_id}</td><td className="px-2 py-2"><Badge variant={r.status === 'earned' ? 'success' : 'secondary'}>{r.status}</Badge></td><td className="px-2 py-2">{r.count}</td><td className="px-2 py-2">{Number(r.total_amount).toFixed(2)}</td></tr>)}
              {!summaryRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={4}>No commission records yet.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Commission records</CardTitle></CardHeader><CardContent>
          {act.error && <Alert variant="destructive" title="Action failed">{(act.error as Error).message}</Alert>}
          {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Employee</th><th className="px-2 py-2">Invoice</th><th className="px-2 py-2">Base (collected)</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Earned at</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map((c: any) => <tr key={c.id} className="border-b border-line/60"><td className="px-2 py-2">{c.employee?.name || c.employee_id}</td><td className="px-2 py-2">{c.invoice?.invoice_no || c.sales_invoice_id}</td><td className="px-2 py-2">{Number(c.base_amount).toFixed(2)}</td><td className="px-2 py-2">{Number(c.commission_amount).toFixed(2)}</td><td className="px-2 py-2"><Badge variant={c.status === 'paid' ? 'success' : c.status === 'approved' ? 'secondary' : c.status === 'earned' ? 'warning' : c.status === 'reversed' ? 'destructive' : 'secondary'}>{c.status}</Badge></td><td className="px-2 py-2">{c.earned_at || '-'}</td><td className="px-2 py-2"><div className="flex gap-1">{canManage && ['pending','earned'].includes(c.status) && <Button size="sm" variant="secondary" onClick={() => act.mutate({ id: c.id, path: 'approve' })} disabled={act.isPending}>Approve</Button>}{canManage && ['pending','earned','approved'].includes(c.status) && <Button size="sm" onClick={() => act.mutate({ id: c.id, path: 'pay' })} disabled={act.isPending}>Pay</Button>}</div></td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No commissions found. Commissions are created when confirmed payments are collected for invoices with a salesman.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}


