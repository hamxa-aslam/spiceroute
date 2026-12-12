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

export function ExpensesPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('expenses.create')
  const canApprove = hasPermission('expenses.approve')
  const [form, setForm] = useState(() => ({ account_id: '', paid_from_account_id: '', category: '', amount: '', expense_date: new Date().toISOString().slice(0, 10), description: '', attachment_path: '' }))
  const [uploadError, setUploadError] = useState<string | null>(null)

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['expenses'], queryFn: () => apiClient.get<any>('/api/v1/expenses') })
  const rows: any[] = data?.data ?? []

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/expenses', { ...form, account_id: Number(form.account_id), paid_from_account_id: Number(form.paid_from_account_id), amount: Number(form.amount), attachment_path: form.attachment_path || undefined }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['expenses'] }); setForm({ account_id: '', paid_from_account_id: '', category: '', amount: '', expense_date: new Date().toISOString().slice(0, 10), description: '', attachment_path: '' }) },
  })
  const act = useMutation({ mutationFn: ({ id, action }: { id: number; action: 'approve' | 'pay' }) => apiClient.post(`/api/v1/expenses/${id}/${action}`), onSuccess: () => qc.invalidateQueries({ queryKey: ['expenses'] }) })

  const uploadAttachment = async (file: File | null) => {
    if (!file) return
    setUploadError(null)
    const fd = new FormData()
    fd.append('file', file)
    try {
      const res = await apiClient.post<any>('/api/v1/expenses/upload', fd)
      setForm((f) => ({ ...f, attachment_path: res?.data?.path ?? '' }))
    } catch (e: any) {
      setUploadError(e?.message || 'Upload failed')
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Expenses" description="Create, approve, and pay expenses. Payment posts balanced journal entries." />
        {canCreate && (
          <Card><CardHeader><CardTitle>Create expense</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">
            <AsyncSelect label="Expense account" value={form.account_id} onChange={v => setForm({ ...form, account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} />
            <AsyncSelect label="Paid from account" value={form.paid_from_account_id} onChange={v => setForm({ ...form, paid_from_account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} />
            <Input label="Category" value={form.category} onChange={e => setForm({ ...form, category: e.target.value })} />
            <Input label="Amount" type="number" value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} />
            <Input label="Expense date" type="date" value={form.expense_date} onChange={e => setForm({ ...form, expense_date: e.target.value })} />
            <Input label="Description" value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} />
            <div>
              <label className="mb-1 block text-xs font-medium text-muted">Attachment (jpg/png/pdf/webp)</label>
              <input className="block w-full text-xs" type="file" accept=".jpg,.jpeg,.png,.pdf,.webp" onChange={e => void uploadAttachment(e.target.files?.[0] ?? null)} />
              {form.attachment_path && <p className="mt-1 text-[11px] text-muted">Attached: {form.attachment_path}</p>}
              {uploadError && <p className="mt-1 text-[11px] text-danger">{uploadError}</p>}
            </div>
            <div className="sm:col-span-3 flex gap-2"><Button onClick={() => create.mutate()} disabled={!form.account_id || !form.paid_from_account_id || !form.amount} isLoading={create.isPending}>Create expense</Button>{create.error && <span className="text-xs text-danger self-center">{(create.error as Error).message}</span>}</div>
          </CardContent></Card>
        )}
        <Card><CardHeader><CardTitle>Expenses</CardTitle></CardHeader><CardContent>
          {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">No</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Category</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Attachment</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {rows.map(e => <tr key={e.id} className="border-b border-line/60"><td className="px-2 py-2">{e.expense_no || `#${e.id}`}</td><td className="px-2 py-2">{e.expense_date}</td><td className="px-2 py-2">{e.category || '—'}</td><td className="px-2 py-2">{Number(e.amount).toFixed(2)}</td><td className="px-2 py-2"><Badge variant={e.status === 'paid' ? 'success' : e.status === 'approved' ? 'info' : 'secondary'}>{e.status}</Badge></td><td className="px-2 py-2">{e.attachment_path ? <a className="text-primary underline" href={`/storage/${e.attachment_path}`} target="_blank" rel="noreferrer">View</a> : '—'}</td><td className="px-2 py-2 flex gap-1">{canApprove && e.status === 'draft' && <Button size="sm" variant="secondary" onClick={() => act.mutate({ id: e.id, action: 'approve' })}>Approve</Button>}{canApprove && ['draft','approved'].includes(e.status) && <Button size="sm" onClick={() => act.mutate({ id: e.id, action: 'pay' })}>Pay</Button>}</td></tr>)}
              {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No expenses found.</td></tr>}
            </tbody></table></div>
          )}
          {act.error && <p className="mt-2 text-xs text-danger">{(act.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
