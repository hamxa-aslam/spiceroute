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

export function SuppliersPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('suppliers.create')
  const canUpdate = hasPermission('suppliers.update')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<any | null>(null)
  const [form, setForm] = useState({ name: '', contact_person: '', phone: '', address: '', opening_balance: '0', is_active: true })

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['suppliers', search],
    queryFn: () => apiClient.get<any>(`/api/v1/suppliers?search=${encodeURIComponent(search)}&per_page=50`),
  })
  const rows: any[] = Array.isArray(data?.data) ? data.data : data?.data?.data ?? []

  const reset = () => { setEditing(null); setForm({ name: '', contact_person: '', phone: '', address: '', opening_balance: '0', is_active: true }) }
  const save = useMutation({
    mutationFn: () => editing
      ? apiClient.patch(`/api/v1/suppliers/${editing.id}`, { ...form, opening_balance: Number(form.opening_balance) })
      : apiClient.post('/api/v1/suppliers', { ...form, opening_balance: Number(form.opening_balance) }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['suppliers'] }); reset() },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Purchasing" title="Suppliers" description="Manage supplier records. Outstanding balance is ledger-derived (BD-011)." />
        {(canCreate || (canUpdate && editing)) && (
          <Card>
            <CardHeader><CardTitle>{editing ? `Edit supplier #${editing.id}` : 'Create supplier'}</CardTitle></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-3">
              <Input label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
              <Input label="Contact person" value={form.contact_person} onChange={e => setForm({ ...form, contact_person: e.target.value })} />
              <Input label="Phone" value={form.phone} onChange={e => setForm({ ...form, phone: e.target.value })} />
              <Input label="Address" value={form.address} onChange={e => setForm({ ...form, address: e.target.value })} />
              <Input label="Opening balance" type="number" value={form.opening_balance} onChange={e => setForm({ ...form, opening_balance: e.target.value })} />
              <label className="flex items-center gap-2 text-sm pt-6"><input type="checkbox" checked={form.is_active} onChange={e => setForm({ ...form, is_active: e.target.checked })} /> Active</label>
              <div className="sm:col-span-3 flex gap-2">
                <Button onClick={() => save.mutate()} disabled={!form.name} isLoading={save.isPending}>{editing ? 'Update' : 'Create'}</Button>
                {editing && <Button variant="secondary" onClick={reset}>Cancel</Button>}
                {save.error && <span className="text-xs text-danger self-center">{(save.error as Error).message}</span>}
              </div>
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader><CardTitle>Supplier list</CardTitle><div className="max-w-sm mt-2"><Input label="Search" value={search} onChange={e => setSearch(e.target.value)} placeholder="Name, contact, phone" /></div></CardHeader>
          <CardContent>
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Contact</th><th className="px-2 py-2">Phone</th><th className="px-2 py-2">Outstanding</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {rows.map(s => (
                  <tr key={s.id} className="border-b border-line/60">
                    <td className="px-2 py-2 font-medium">{s.name}</td><td className="px-2 py-2">{s.contact_person || '—'}</td><td className="px-2 py-2">{s.phone || '—'}</td>
                    <td className="px-2 py-2">{Number(s.outstanding_balance ?? 0).toFixed(2)}</td>
                    <td className="px-2 py-2"><Badge variant={s.is_active ? 'success' : 'secondary'}>{s.is_active ? 'active' : 'inactive'}</Badge></td>
                    <td className="px-2 py-2"><div className="flex gap-1 flex-wrap">
                      {canUpdate && <Button size="sm" variant="secondary" onClick={() => { setEditing(s); setForm({ name: s.name || '', contact_person: s.contact_person || '', phone: s.phone || '', address: s.address || '', opening_balance: String(s.opening_balance ?? 0), is_active: !!s.is_active }) }}>Edit</Button>}
                      <Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/supplier-statement/${s.id}`)}>Statement</Button>
                    </div></td>
                  </tr>
                ))}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No suppliers found.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
