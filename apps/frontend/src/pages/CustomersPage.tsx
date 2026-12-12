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

export function CustomersPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('customers.create')
  const canUpdate = hasPermission('customers.update')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<any | null>(null)
  const [form, setForm] = useState({ name: '', business_name: '', phone: '', email: '', address: '', city: '', credit_limit: '', opening_balance: '0', customer_type_id: '', is_distributor: false, is_active: true })
  const [typeForm, setTypeForm] = useState({ name: '', pricing_rule: '' })

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['customers', search],
    queryFn: () => apiClient.get<any>(`/api/v1/customers?search=${encodeURIComponent(search)}&per_page=50`),
  })
  const rows: any[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  const typesQ = useQuery<any>({ queryKey: ['customer-types'], queryFn: () => apiClient.get<any>('/api/v1/customer-types') })
  const types: any[] = Array.isArray(typesQ.data?.data) ? typesQ.data.data : []
  const saveType = useMutation({ mutationFn: () => apiClient.post('/api/v1/customer-types', typeForm), onSuccess: () => { qc.invalidateQueries({ queryKey: ['customer-types'] }); setTypeForm({ name: '', pricing_rule: '' }) } })

  const reset = () => { setEditing(null); setForm({ name: '', business_name: '', phone: '', email: '', address: '', city: '', credit_limit: '', opening_balance: '0', customer_type_id: '', is_distributor: false, is_active: true }) }
  const save = useMutation({
    mutationFn: () => {
      const payload: any = { ...form, opening_balance: Number(form.opening_balance || 0), credit_limit: form.credit_limit === '' ? null : Number(form.credit_limit), customer_type_id: form.customer_type_id ? Number(form.customer_type_id) : null }
      return editing ? apiClient.patch(`/api/v1/customers/${editing.id}`, payload) : apiClient.post('/api/v1/customers', payload)
    },
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['customers'] }); reset() },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Customers" description="Manage customers and distributors. Outstanding balance is ledger-derived; credit limits enforced when configured (BD-006 guarded)." />
        {(canCreate || (canUpdate && editing)) && (
          <Card>
            <CardHeader><CardTitle>{editing ? `Edit customer #${editing.id}` : 'Create customer'}</CardTitle></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-3">
              <Input label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
              <Input label="Business name" value={form.business_name} onChange={e => setForm({ ...form, business_name: e.target.value })} />
              <Input label="Phone" value={form.phone} onChange={e => setForm({ ...form, phone: e.target.value })} />
              <Input label="Email" value={form.email} onChange={e => setForm({ ...form, email: e.target.value })} />
              <Input label="City" value={form.city} onChange={e => setForm({ ...form, city: e.target.value })} />
              <Input label="Address" value={form.address} onChange={e => setForm({ ...form, address: e.target.value })} />
              <Input label="Credit limit (blank = none)" type="number" value={form.credit_limit} onChange={e => setForm({ ...form, credit_limit: e.target.value })} />
              <Input label="Opening balance" type="number" value={form.opening_balance} onChange={e => setForm({ ...form, opening_balance: e.target.value })} />
              <div><label className="block text-xs font-medium text-muted mb-1">Customer type</label><select className="w-full rounded-md border border-line bg-white px-3 py-2 text-sm" value={form.customer_type_id} onChange={e => setForm({ ...form, customer_type_id: e.target.value })}><option value="">None</option>{types.map((tp:any)=><option key={tp.id} value={tp.id}>{tp.name}</option>)}</select></div>
              <div className="flex gap-4 pt-6 text-sm"><label className="flex items-center gap-2"><input type="checkbox" checked={form.is_distributor} onChange={e => setForm({ ...form, is_distributor: e.target.checked })} /> Distributor</label><label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={e => setForm({ ...form, is_active: e.target.checked })} /> Active</label></div>
              <div className="sm:col-span-3 flex gap-2">
                <Button onClick={() => save.mutate()} disabled={!form.name} isLoading={save.isPending}>{editing ? 'Update' : 'Create'}</Button>
                {editing && <Button variant="secondary" onClick={reset}>Cancel</Button>}
                {save.error && <span className="text-xs text-danger self-center">{(save.error as Error).message}</span>}
              </div>
            </CardContent>
          </Card>
        )}
        {canUpdate && (
          <Card><CardHeader><CardTitle>Customer types</CardTitle></CardHeader><CardContent className="space-y-3"><div className="grid gap-2 sm:grid-cols-3"><Input label="Type name" value={typeForm.name} onChange={e => setTypeForm({ ...typeForm, name: e.target.value })} /><Input label="Pricing rule (note)" value={typeForm.pricing_rule} onChange={e => setTypeForm({ ...typeForm, pricing_rule: e.target.value })} /><div className="flex items-end"><Button onClick={() => saveType.mutate()} disabled={!typeForm.name} isLoading={saveType.isPending}>Add type</Button></div></div>{saveType.error && <p className="text-xs text-danger">{(saveType.error as Error).message}</p>}<div className="flex flex-wrap gap-2">{types.map((tp:any)=><Badge key={tp.id} variant="secondary">{tp.name}{tp.pricing_rule ? ` (${tp.pricing_rule})` : ''}</Badge>)}{!types.length && <span className="text-xs text-muted">No customer types.</span>}</div></CardContent></Card>
        )}
        <Card>
          <CardHeader><CardTitle>Customer list</CardTitle><div className="max-w-sm mt-2"><Input label="Search" value={search} onChange={e => setSearch(e.target.value)} placeholder="Name, business, phone, email" /></div></CardHeader>
          <CardContent>
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Business</th><th className="px-2 py-2">Phone</th><th className="px-2 py-2">Outstanding</th><th className="px-2 py-2">Credit limit</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {rows.map(c => (
                  <tr key={c.id} className="border-b border-line/60">
                    <td className="px-2 py-2 font-medium">{c.name}{c.is_distributor ? <Badge variant="info" className="ml-1">Distributor</Badge> : null}</td>
                    <td className="px-2 py-2">{c.business_name || '—'}</td><td className="px-2 py-2">{c.phone || '—'}</td>
                    <td className="px-2 py-2">{Number(c.outstanding_balance ?? 0).toFixed(2)}</td>
                    <td className="px-2 py-2">{c.credit_limit ?? '—'}</td>
                    <td className="px-2 py-2"><Badge variant={c.is_active ? 'success' : 'secondary'}>{c.is_active ? 'active' : 'inactive'}</Badge></td>
                    <td className="px-2 py-2">{canUpdate && <Button size="sm" variant="secondary" onClick={() => { setEditing(c); setForm({ name: c.name || '', business_name: c.business_name || '', phone: c.phone || '', email: c.email || '', address: c.address || '', city: c.city || '', credit_limit: c.credit_limit ?? '', opening_balance: String(c.opening_balance ?? 0), customer_type_id: c.customer_type_id ? String(c.customer_type_id) : '', is_distributor: !!c.is_distributor, is_active: !!c.is_active }) }}>Edit</Button>}</td>
                  </tr>
                ))}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No customers found.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
