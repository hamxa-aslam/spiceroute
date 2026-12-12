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

export function SettingsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManage = hasPermission('settings.manage')
  const { data, isLoading, error } = useQuery<any>({ queryKey: ['settings'], queryFn: () => apiClient.get<any>('/api/v1/settings') })
  const settings = data?.settings ?? {}
  const sequences: any[] = data?.document_sequences ?? []
  const { data: pmData } = useQuery<any>({ queryKey: ['payment-methods'], queryFn: () => apiClient.get<any>('/api/v1/payment-methods') })
  const methods: any[] = pmData?.data ?? []
  const { data: unitData } = useQuery<any>({ queryKey: ['units'], queryFn: () => apiClient.get<any>('/api/v1/units') })
  const units: any[] = unitData?.data ?? []

  const [biz, setBiz] = useState<any | null>(null)
  const [newMethod, setNewMethod] = useState({ name: '', sort_order: '0', is_active: true })
  const [newUnit, setNewUnit] = useState({ name: '', symbol: '', allow_decimal: false, is_active: true })

  const currentBiz = biz ?? { name: settings?.business?.name ?? '', currency: settings?.business?.currency ?? 'PKR', timezone: settings?.business?.timezone ?? 'Asia/Karachi' }

  const saveSettings = useMutation({
    mutationFn: () => apiClient.put('/api/v1/settings', { settings: { business: { name: currentBiz.name, currency: currentBiz.currency, timezone: currentBiz.timezone } } }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['settings'] }); setBiz(null) },
  })
  const createMethod = useMutation({
    mutationFn: () => apiClient.post('/api/v1/payment-methods', { name: newMethod.name, sort_order: Number(newMethod.sort_order || 0), is_active: newMethod.is_active }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['payment-methods'] }); setNewMethod({ name: '', sort_order: '0', is_active: true }) },
  })
  const toggleMethod = useMutation({
    mutationFn: (m: any) => apiClient.patch(`/api/v1/payment-methods/${m.id}`, { is_active: !m.is_active }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['payment-methods'] }),
  })
  const createUnit = useMutation({
    mutationFn: () => apiClient.post('/api/v1/units', newUnit),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['units'] }); setNewUnit({ name: '', symbol: '', allow_decimal: false, is_active: true }) },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Administration" title="Settings" description="Business settings, document sequences, and payment methods (BD-012)." />
        {error && <Alert variant="destructive" title="Failed to load settings">{(error as Error).message}</Alert>}
        {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
          <>
            <Card><CardHeader><CardTitle>Business settings</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">
              <Input label="Business name" value={currentBiz.name} disabled={!canManage} onChange={e => setBiz({ ...currentBiz, name: e.target.value })} />
              <Input label="Currency" value={currentBiz.currency} disabled={!canManage} onChange={e => setBiz({ ...currentBiz, currency: e.target.value })} />
              <Input label="Timezone" value={currentBiz.timezone} disabled={!canManage} onChange={e => setBiz({ ...currentBiz, timezone: e.target.value })} />
              {canManage && <div className="sm:col-span-3 flex gap-2"><Button onClick={() => saveSettings.mutate()} isLoading={saveSettings.isPending}>Save settings</Button>{saveSettings.error && <span className="text-xs text-danger self-center">{(saveSettings.error as Error).message}</span>}</div>}
            </CardContent></Card>

            <Card><CardHeader><CardTitle>Document sequences</CardTitle></CardHeader><CardContent>
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Type</th><th className="px-2 py-2">Prefix</th><th className="px-2 py-2">Next number</th><th className="px-2 py-2">Padding</th></tr></thead><tbody>
                {sequences.map((s: any) => <tr key={s.id} className="border-b border-line/60"><td className="px-2 py-2">{s.document_type}</td><td className="px-2 py-2">{s.prefix}</td><td className="px-2 py-2">{s.next_number}</td><td className="px-2 py-2">{s.padding}</td></tr>)}
                {!sequences.length && <tr><td className="px-2 py-3 text-muted" colSpan={4}>No document sequences found.</td></tr>}
              </tbody></table></div>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>Payment methods</CardTitle></CardHeader><CardContent className="space-y-3">
              {canManage && <div className="grid gap-3 sm:grid-cols-4 items-end"><Input label="Name" value={newMethod.name} onChange={e => setNewMethod({ ...newMethod, name: e.target.value })} /><Input label="Sort order" type="number" value={newMethod.sort_order} onChange={e => setNewMethod({ ...newMethod, sort_order: e.target.value })} /><label className="flex items-center gap-2 text-sm pb-2"><input type="checkbox" checked={newMethod.is_active} onChange={e => setNewMethod({ ...newMethod, is_active: e.target.checked })} /> Active</label><div><Button onClick={() => createMethod.mutate()} disabled={!newMethod.name} isLoading={createMethod.isPending}>Add method</Button></div></div>}
              {createMethod.error && <p className="text-xs text-danger">{(createMethod.error as Error).message}</p>}
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Slug</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {methods.map(m => <tr key={m.id} className="border-b border-line/60"><td className="px-2 py-2">{m.name}</td><td className="px-2 py-2">{m.slug}</td><td className="px-2 py-2"><Badge variant={m.is_active ? 'success' : 'secondary'}>{m.is_active ? 'active' : 'inactive'}</Badge></td><td className="px-2 py-2">{canManage && <Button size="sm" variant="secondary" onClick={() => toggleMethod.mutate(m)}>{m.is_active ? 'Deactivate' : 'Activate'}</Button>}</td></tr>)}
                {!methods.length && <tr><td className="px-2 py-3 text-muted" colSpan={4}>No payment methods found.</td></tr>}
              </tbody></table></div>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>Units</CardTitle></CardHeader><CardContent className="space-y-3">
              {canManage && <div className="grid gap-3 sm:grid-cols-4 items-end"><Input label="Name" value={newUnit.name} onChange={e => setNewUnit({ ...newUnit, name: e.target.value })} /><Input label="Symbol" value={newUnit.symbol} onChange={e => setNewUnit({ ...newUnit, symbol: e.target.value })} /><label className="flex items-center gap-2 text-sm pb-2"><input type="checkbox" checked={newUnit.allow_decimal} onChange={e => setNewUnit({ ...newUnit, allow_decimal: e.target.checked })} /> Allow decimal</label><div><Button onClick={() => createUnit.mutate()} disabled={!newUnit.name || !newUnit.symbol} isLoading={createUnit.isPending}>Add unit</Button></div></div>}
              {createUnit.error && <p className="text-xs text-danger">{(createUnit.error as Error).message}</p>}
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Symbol</th><th className="px-2 py-2">Decimal</th><th className="px-2 py-2">Status</th></tr></thead><tbody>
                {units.map(u => <tr key={u.id} className="border-b border-line/60"><td className="px-2 py-2">{u.name}</td><td className="px-2 py-2">{u.symbol}</td><td className="px-2 py-2">{u.allow_decimal ? 'yes' : 'no'}</td><td className="px-2 py-2"><Badge variant={u.is_active ? 'success' : 'secondary'}>{u.is_active ? 'active' : 'inactive'}</Badge></td></tr>)}
                {!units.length && <tr><td className="px-2 py-3 text-muted" colSpan={4}>No units found.</td></tr>}
              </tbody></table></div>
            </CardContent></Card>
          </>
        )}
      </div>
    </AppShell>
  )
}
