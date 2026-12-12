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

export function WarehousesPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManage = hasPermission('warehouses.manage')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<any | null>(null)
  const [form, setForm] = useState({ name: '', code: '', address: '', is_active: true })
  const [locForm, setLocForm] = useState({ warehouse_id: '', name: '', type: 'storage', is_active: true })

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['warehouses', search],
    queryFn: () => apiClient.get<any>(`/api/v1/warehouses?search=${encodeURIComponent(search)}`),
  })
  const rows: any[] = data?.data ?? []
  const { data: locData } = useQuery<any>({ queryKey: ['stock-locations'], queryFn: () => apiClient.get<any>('/api/v1/stock-locations') })
  const locations: any[] = locData?.data ?? []

  const reset = () => { setEditing(null); setForm({ name: '', code: '', address: '', is_active: true }) }
  const save = useMutation({
    mutationFn: () => editing
      ? apiClient.patch(`/api/v1/warehouses/${editing.id}`, form)
      : apiClient.post('/api/v1/warehouses', form),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['warehouses'] }); reset() },
  })
  const saveLoc = useMutation({
    mutationFn: () => apiClient.post('/api/v1/stock-locations', { ...locForm, warehouse_id: locForm.warehouse_id ? Number(locForm.warehouse_id) : null }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['stock-locations'] }); qc.invalidateQueries({ queryKey: ['warehouses'] }); setLocForm({ warehouse_id: '', name: '', type: 'storage', is_active: true }) },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Inventory" title="Warehouses & locations" description="Manage warehouses and stock locations used by inventory and distribution workflows." />
        {canManage && (
          <Card>
            <CardHeader><CardTitle>{editing ? `Edit warehouse #${editing.id}` : 'Create warehouse'}</CardTitle></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-4">
              <Input label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
              <Input label="Code" value={form.code} onChange={e => setForm({ ...form, code: e.target.value })} />
              <Input label="Address" value={form.address} onChange={e => setForm({ ...form, address: e.target.value })} />
              <label className="flex items-center gap-2 text-sm pt-6"><input type="checkbox" checked={form.is_active} onChange={e => setForm({ ...form, is_active: e.target.checked })} /> Active</label>
              <div className="sm:col-span-4 flex gap-2">
                <Button onClick={() => save.mutate()} disabled={!form.name || !form.code} isLoading={save.isPending}>{editing ? 'Update' : 'Create'}</Button>
                {editing && <Button variant="secondary" onClick={reset}>Cancel</Button>}
                {save.error && <span className="text-xs text-danger self-center">{(save.error as Error).message}</span>}
              </div>
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader><CardTitle>Warehouses</CardTitle><div className="max-w-sm mt-2"><Input label="Search" value={search} onChange={e => setSearch(e.target.value)} /></div></CardHeader>
          <CardContent>
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Code</th><th className="px-2 py-2">Locations</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {rows.map(w => (
                  <tr key={w.id} className="border-b border-line/60">
                    <td className="px-2 py-2 font-medium">{w.name}</td><td className="px-2 py-2">{w.code}</td><td className="px-2 py-2">{w.stock_locations?.length ?? 0}</td>
                    <td className="px-2 py-2"><Badge variant={w.is_active ? 'success' : 'secondary'}>{w.is_active ? 'active' : 'inactive'}</Badge></td>
                    <td className="px-2 py-2">{canManage && <Button size="sm" variant="secondary" onClick={() => { setEditing(w); setForm({ name: w.name || '', code: w.code || '', address: w.address || '', is_active: !!w.is_active }) }}>Edit</Button>}</td>
                  </tr>
                ))}
                {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No warehouses found.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>

        {canManage && (
          <Card>
            <CardHeader><CardTitle>Create stock location</CardTitle></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-4">
              <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Warehouse</span>
                <select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={locForm.warehouse_id} onChange={e => setLocForm({ ...locForm, warehouse_id: e.target.value })}><option value="">None</option>{rows.map(w => <option key={w.id} value={w.id}>{w.name}</option>)}</select>
              </label>
              <Input label="Name" value={locForm.name} onChange={e => setLocForm({ ...locForm, name: e.target.value })} />
              <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Type</span>
                <select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={locForm.type} onChange={e => setLocForm({ ...locForm, type: e.target.value })}>{['storage','display','damaged','quarantine','vehicle','virtual'].map(t => <option key={t} value={t}>{t}</option>)}</select>
              </label>
              <label className="flex items-center gap-2 text-sm pt-6"><input type="checkbox" checked={locForm.is_active} onChange={e => setLocForm({ ...locForm, is_active: e.target.checked })} /> Active</label>
              <div className="sm:col-span-4 flex gap-2"><Button onClick={() => saveLoc.mutate()} disabled={!locForm.name} isLoading={saveLoc.isPending}>Create location</Button>{saveLoc.error && <span className="text-xs text-danger self-center">{(saveLoc.error as Error).message}</span>}</div>
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader><CardTitle>Stock locations</CardTitle></CardHeader>
          <CardContent>
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Type</th><th className="px-2 py-2">Warehouse</th><th className="px-2 py-2">Status</th></tr></thead><tbody>
              {locations.map(l => <tr key={l.id} className="border-b border-line/60"><td className="px-2 py-2">{l.name}</td><td className="px-2 py-2">{l.type}</td><td className="px-2 py-2">{l.warehouse?.name || '—'}</td><td className="px-2 py-2"><Badge variant={l.is_active ? 'success' : 'secondary'}>{l.is_active ? 'active' : 'inactive'}</Badge></td></tr>)}
              {!locations.length && <tr><td className="px-2 py-3 text-muted" colSpan={4}>No stock locations found.</td></tr>}
            </tbody></table></div>
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
