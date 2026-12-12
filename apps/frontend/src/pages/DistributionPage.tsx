import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Alert } from '../components/ui/Alert'
import { AsyncSelect } from '../components/ui/AsyncSelect'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../components/ui/Card'
import { Input } from '../components/ui/Input'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'
import { useAuth } from '../features/auth/useAuth'

type LoadItem = { variant_id: string; quantity: string; unit_cost: string; batch_no: string; expiry_date: string }
const emptyLoadItem = (): LoadItem => ({ variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' })
type ReturnLine = { variant_id: string; batch_no: string; expiry_date: string; loaded_qty: string; sold_qty: string; sellable_returned_qty: string; damaged_returned_qty: string; expired_returned_qty: string; missing_qty: string }
const emptyReturnLine = (): ReturnLine => ({ variant_id: '', batch_no: '', expiry_date: '', loaded_qty: '0', sold_qty: '0', sellable_returned_qty: '0', damaged_returned_qty: '0', expired_returned_qty: '0', missing_qty: '' })

export function DistributionPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManageDist = hasPermission('distribution.manage')
  const canEmp = hasPermission('employees.manage')
  const canTrip = hasPermission('trips.create')
  const canLoad = hasPermission('trips.load')
  const canApprove = hasPermission('trips.approve')
  const canSettle = hasPermission('trips.settle')

  const [emp, setEmp] = useState({ name: '', phone: '', role: '', salary_type: 'monthly', base_salary: '0' })
  const [editingEmpId, setEditingEmpId] = useState<number | null>(null)
  const [veh, setVeh] = useState({ name: '', registration_no: '', capacity: '', type: '', notes: '' })
  const [editingVehId, setEditingVehId] = useState<number | null>(null)
  const [editingTripId, setEditingTripId] = useState<number | null>(null)
  const [tripEdit, setTripEdit] = useState({ status: 'planned', distance_km: '', fuel_liters: '', destinations: '', notes: '' })
  const [tripExpense, setTripExpense] = useState({ trip_id: '', category: '', amount: '', description: '' })
  const [trip, setTrip] = useState(() => ({ warehouse_id: '', vehicle_id: '', trip_date: new Date().toISOString().slice(0, 10), destinations: '', employee_id: '' }))
  const [load, setLoad] = useState({ trip_id: '', warehouse_id: '', from_location_id: '' })
  const [loadItems, setLoadItems] = useState<LoadItem[]>([emptyLoadItem()])
  const [settle, setSettle] = useState({ trip_id: '' })
  const [reconTripId, setReconTripId] = useState('')
  const [returnLines, setReturnLines] = useState<ReturnLine[]>([emptyReturnLine()])
  const [returnLocations, setReturnLocations] = useState({ sellable_location_id: '', non_sellable_location_id: '' })

  const employees = useQuery<any>({ queryKey: ['employees'], queryFn: () => apiClient.get<any>('/api/v1/employees') })
  const vehicles = useQuery<any>({ queryKey: ['vehicles'], queryFn: () => apiClient.get<any>('/api/v1/vehicles') })
  const trips = useQuery<any>({ queryKey: ['trips'], queryFn: () => apiClient.get<any>('/api/v1/trips') })
  const loadingSheets = useQuery<any>({ queryKey: ['loading-sheets'], queryFn: () => apiClient.get<any>('/api/v1/loading-sheets') })
  const tripReport = useQuery<any>({ queryKey: ['reports-trips'], queryFn: () => apiClient.get<any>('/api/v1/reports/trips') })
  const reconTrip = useQuery<any>({ queryKey: ['trip-recon', reconTripId], queryFn: () => apiClient.get<any>(`/api/v1/trips/${reconTripId}`), enabled: !!reconTripId })
  const reconFull = useQuery<any>({ queryKey: ['trip-recon-full', reconTripId], queryFn: () => apiClient.get<any>(`/api/v1/trips/${reconTripId}/reconciliation`), enabled: !!reconTripId })
  const returnVerifications = useQuery<any>({ queryKey: ['trip-return-verifications', reconTripId], queryFn: () => apiClient.get<any>(`/api/v1/trips/${reconTripId}/return-verifications`), enabled: !!reconTripId })
  const tripExpensesQ = useQuery<any>({ queryKey: ['trip-expenses', reconTripId], queryFn: () => apiClient.get<any>(`/api/v1/trip-expenses${reconTripId ? `?trip_id=${reconTripId}` : ''}`), enabled: !!reconTripId })

  const empRows: any[] = employees.data?.data ?? []
  const vehRows: any[] = vehicles.data?.data ?? []
  const tripRows: any[] = trips.data?.data ?? []
  const sheetRows: any[] = loadingSheets.data?.data ?? []
  const tripReportRows: any[] = tripReport.data?.data ?? []

  const createEmp = useMutation({ mutationFn: () => editingEmpId ? apiClient.patch(`/api/v1/employees/${editingEmpId}`, { ...emp, base_salary: Number(emp.base_salary || 0) }) : apiClient.post('/api/v1/employees', { ...emp, base_salary: Number(emp.base_salary || 0) }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['employees'] }); setEmp({ name: '', phone: '', role: '', salary_type: 'monthly', base_salary: '0' }); setEditingEmpId(null) } })
  const toggleEmp = useMutation({ mutationFn: (e: any) => apiClient.patch(`/api/v1/employees/${e.id}`, { is_active: !e.is_active }), onSuccess: () => qc.invalidateQueries({ queryKey: ['employees'] }) })
  const createVeh = useMutation({ mutationFn: () => { const payload: any = { ...veh, capacity: veh.capacity ? Number(veh.capacity) : undefined }; return editingVehId ? apiClient.patch(`/api/v1/vehicles/${editingVehId}`, payload) : apiClient.post('/api/v1/vehicles', payload) }, onSuccess: () => { qc.invalidateQueries({ queryKey: ['vehicles'] }); setVeh({ name: '', registration_no: '', capacity: '', type: '', notes: '' }); setEditingVehId(null) } })
  const toggleVeh = useMutation({ mutationFn: (v: any) => apiClient.patch(`/api/v1/vehicles/${v.id}`, { is_active: !v.is_active }), onSuccess: () => qc.invalidateQueries({ queryKey: ['vehicles'] }) })
  const updateTrip = useMutation({ mutationFn: () => apiClient.patch(`/api/v1/trips/${editingTripId}`, { status: tripEdit.status, distance_km: tripEdit.distance_km === '' ? undefined : Number(tripEdit.distance_km), fuel_liters: tripEdit.fuel_liters === '' ? undefined : Number(tripEdit.fuel_liters), destinations: tripEdit.destinations || undefined, notes: tripEdit.notes || undefined }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }); setEditingTripId(null) } })
  const saveTripExpense = useMutation({ mutationFn: () => apiClient.post('/api/v1/trip-expenses', { trip_id: Number(tripExpense.trip_id || reconTripId), category: tripExpense.category || undefined, amount: Number(tripExpense.amount || 0), description: tripExpense.description || undefined }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trip-expenses'] }); setTripExpense({ trip_id: '', category: '', amount: '', description: '' }) } })
  const verifyTripExpense = useMutation({ mutationFn: (id: number) => apiClient.post(`/api/v1/trip-expenses/${id}/verify`, {}), onSuccess: () => qc.invalidateQueries({ queryKey: ['trip-expenses'] }) })
  const createTrip = useMutation({ mutationFn: () => apiClient.post('/api/v1/trips', { warehouse_id: Number(trip.warehouse_id), vehicle_id: trip.vehicle_id ? Number(trip.vehicle_id) : undefined, trip_date: trip.trip_date, destinations: trip.destinations || undefined, salesmen: [{ employee_id: Number(trip.employee_id) }] }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); setTrip({ ...trip, destinations: '', employee_id: '' }) } })
  const createLoad = useMutation({
    mutationFn: () => apiClient.post('/api/v1/loading-sheets', {
      trip_id: Number(load.trip_id), warehouse_id: Number(load.warehouse_id),
      items: loadItems.filter(i => i.variant_id && Number(i.quantity) > 0).map(i => ({ variant_id: Number(i.variant_id), quantity: Number(i.quantity), unit_cost: Number(i.unit_cost || 0), batch_no: i.batch_no || undefined, expiry_date: i.expiry_date || undefined })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['loading-sheets'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); setLoadItems([emptyLoadItem()]) },
  })
  const approveLoad = useMutation({ mutationFn: (id: number) => apiClient.post(`/api/v1/loading-sheets/${id}/approve`, { from_location_id: Number(load.from_location_id) }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['loading-sheets'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }) } })
  const settleTrip = useMutation({ mutationFn: () => apiClient.post(`/api/v1/trips/${settle.trip_id}/settle`, {}), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }); qc.invalidateQueries({ queryKey: ['trip-recon-full'] }) } })
  const approveSettlement = useMutation({ mutationFn: ({ id, override_reason }: { id: number; override_reason?: string }) => apiClient.post(`/api/v1/trips/${id}/settlement/approve`, override_reason ? { override_reason } : {}), onSuccess: () => { qc.invalidateQueries({ queryKey: ['trips'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }) } })
  const saveReturns = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/trips/${reconTripId}/return-verifications`, {
      items: returnLines.filter(l => l.variant_id).map(l => ({
        variant_id: Number(l.variant_id),
        batch_no: l.batch_no || undefined,
        expiry_date: l.expiry_date || undefined,
        loaded_qty: l.loaded_qty === '' ? undefined : Number(l.loaded_qty),
        sold_qty: Number(l.sold_qty || 0),
        sellable_returned_qty: Number(l.sellable_returned_qty || 0),
        damaged_returned_qty: Number(l.damaged_returned_qty || 0),
        expired_returned_qty: Number(l.expired_returned_qty || 0),
        missing_qty: l.missing_qty === '' ? undefined : Number(l.missing_qty),
        sellable_location_id: returnLocations.sellable_location_id ? Number(returnLocations.sellable_location_id) : undefined,
        non_sellable_location_id: returnLocations.non_sellable_location_id ? Number(returnLocations.non_sellable_location_id) : undefined,
      })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['trip-return-verifications'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }) },
  })
  const verifyReturns = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/trips/${reconTripId}/return-verifications/verify`, {
      sellable_location_id: returnLocations.sellable_location_id ? Number(returnLocations.sellable_location_id) : undefined,
      non_sellable_location_id: returnLocations.non_sellable_location_id ? Number(returnLocations.non_sellable_location_id) : undefined,
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['trip-return-verifications'] }); qc.invalidateQueries({ queryKey: ['trip-recon'] }); qc.invalidateQueries({ queryKey: ['reports-trips'] }); qc.invalidateQueries({ queryKey: ['inventory-balances'] }); qc.invalidateQueries({ queryKey: ['inventory-movements'] }) },
  })

  const recon = reconTrip.data?.data
  const reconReport = tripReportRows.find((t: any) => String(t.trip_id) === String(reconTripId))
  const verificationRows: any[] = returnVerifications.data?.data ?? []
  const verificationSummary = returnVerifications.data?.summary

  const prefillFromLoaded = () => {
    const rows: ReturnLine[] = []
    for (const sheet of (recon?.loading_sheets || [])) {
      for (const item of (sheet.items || [])) {
        rows.push({
          variant_id: String(item.variant_id),
          batch_no: item.batch_no || '',
          expiry_date: item.expiry_date ? String(item.expiry_date).slice(0, 10) : '',
          loaded_qty: String(item.quantity ?? 0),
          sold_qty: '0',
          sellable_returned_qty: '0',
          damaged_returned_qty: '0',
          expired_returned_qty: '0',
          missing_qty: '',
        })
      }
    }
    if (rows.length) setReturnLines(rows)
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Distribution" title="Distribution & trips" description="Manage employees, vehicles, trips, multi-item loading, and settlement reconciliation. BD-007 reservation policy remains guarded." />
        <div className="grid gap-6 lg:grid-cols-2">
          <Card><CardHeader><CardTitle>Employees</CardTitle></CardHeader><CardContent className="space-y-3">
            {canEmp && <div className="grid gap-2 sm:grid-cols-2"><Input label="Name" value={emp.name} onChange={e => setEmp({ ...emp, name: e.target.value })} /><Input label="Phone" value={emp.phone} onChange={e => setEmp({ ...emp, phone: e.target.value })} /><Input label="Role" value={emp.role} onChange={e => setEmp({ ...emp, role: e.target.value })} /><Input label="Base salary" type="number" value={emp.base_salary} onChange={e => setEmp({ ...emp, base_salary: e.target.value })} /><div className="sm:col-span-2 flex gap-2"><Button onClick={() => createEmp.mutate()} disabled={!emp.name} isLoading={createEmp.isPending}>{editingEmpId ? 'Update employee' : 'Add employee'}</Button>{editingEmpId && <Button variant="secondary" onClick={() => { setEditingEmpId(null); setEmp({ name: '', phone: '', role: '', salary_type: 'monthly', base_salary: '0' }) }}>Cancel</Button>}</div></div>}
            {createEmp.error && <p className="text-xs text-danger">{(createEmp.error as Error).message}</p>}
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Role</th><th className="px-2 py-2">Phone</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>{empRows.map((e: any) => <tr key={e.id} className="border-b border-line/60"><td className="px-2 py-2">{e.name}</td><td className="px-2 py-2">{e.role || '-'}</td><td className="px-2 py-2">{e.phone || '-'}</td><td className="px-2 py-2"><Badge variant={e.is_active === false ? 'secondary' : 'success'}>{e.is_active === false ? 'inactive' : 'active'}</Badge></td><td className="px-2 py-2"><div className="flex gap-1 flex-wrap">{canEmp && <Button size="sm" variant="secondary" onClick={() => { setEditingEmpId(e.id); setEmp({ name: e.name || '', phone: e.phone || '', role: e.role || '', salary_type: e.salary_type || 'monthly', base_salary: String(e.base_salary ?? 0) }) }}>Edit</Button>}{canEmp && <Button size="sm" variant="ghost" onClick={() => toggleEmp.mutate(e)}>{e.is_active === false ? 'Activate' : 'Deactivate'}</Button>}</div></td></tr>)}{!empRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No employees.</td></tr>}</tbody></table></div>
          </CardContent></Card>
          <Card><CardHeader><CardTitle>Vehicles</CardTitle></CardHeader><CardContent className="space-y-3">
            {canManageDist && <div className="grid gap-2 sm:grid-cols-2"><Input label="Name" value={veh.name} onChange={e => setVeh({ ...veh, name: e.target.value })} /><Input label="Registration no" value={veh.registration_no} onChange={e => setVeh({ ...veh, registration_no: e.target.value })} /><Input label="Type" value={veh.type} onChange={e => setVeh({ ...veh, type: e.target.value })} /><Input label="Capacity" type="number" value={veh.capacity} onChange={e => setVeh({ ...veh, capacity: e.target.value })} /><Input label="Notes" value={veh.notes} onChange={e => setVeh({ ...veh, notes: e.target.value })} /><div className="flex items-end gap-2"><Button onClick={() => createVeh.mutate()} disabled={!veh.name || !veh.registration_no} isLoading={createVeh.isPending}>{editingVehId ? 'Update vehicle' : 'Add vehicle'}</Button>{editingVehId && <Button variant="secondary" onClick={() => { setEditingVehId(null); setVeh({ name: '', registration_no: '', capacity: '', type: '', notes: '' }) }}>Cancel</Button>}</div></div>}
            {createVeh.error && <p className="text-xs text-danger">{(createVeh.error as Error).message}</p>}
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Reg</th><th className="px-2 py-2">Type</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>{vehRows.map((v: any) => <tr key={v.id} className="border-b border-line/60"><td className="px-2 py-2">{v.name}</td><td className="px-2 py-2">{v.registration_no}</td><td className="px-2 py-2">{v.type || '-'}</td><td className="px-2 py-2"><Badge variant={v.is_active === false ? 'secondary' : 'success'}>{v.is_active === false ? 'inactive' : 'active'}</Badge></td><td className="px-2 py-2"><div className="flex gap-1 flex-wrap">{canManageDist && <Button size="sm" variant="secondary" onClick={() => { setEditingVehId(v.id); setVeh({ name: v.name || '', registration_no: v.registration_no || '', capacity: v.capacity ?? '', type: v.type || '', notes: v.notes || '' }) }}>Edit</Button>}{canManageDist && <Button size="sm" variant="ghost" onClick={() => toggleVeh.mutate(v)}>{v.is_active === false ? 'Activate' : 'Deactivate'}</Button>}</div></td></tr>)}{!vehRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No vehicles.</td></tr>}</tbody></table></div>
          </CardContent></Card>
        </div>

        <Card><CardHeader><CardTitle>Create trip</CardTitle></CardHeader><CardContent className="grid gap-3 sm:grid-cols-5">
          <AsyncSelect label="Warehouse" value={trip.warehouse_id} onChange={v => setTrip({ ...trip, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name })} />
          <AsyncSelect label="Vehicle" value={trip.vehicle_id} onChange={v => setTrip({ ...trip, vehicle_id: v })} endpoint="/api/v1/vehicles" mapOption={(v: any) => ({ id: v.id, label: v.name, sublabel: v.registration_no })} />
          <AsyncSelect label="Salesman" value={trip.employee_id} onChange={v => setTrip({ ...trip, employee_id: v })} endpoint="/api/v1/employees" mapOption={(e: any) => ({ id: e.id, label: e.name })} />
          <Input label="Trip date" type="date" value={trip.trip_date} onChange={e => setTrip({ ...trip, trip_date: e.target.value })} />
          <Input label="Destinations" value={trip.destinations} onChange={e => setTrip({ ...trip, destinations: e.target.value })} />
          <div className="sm:col-span-5">{canTrip && <Button onClick={() => createTrip.mutate()} disabled={!trip.warehouse_id || !trip.employee_id} isLoading={createTrip.isPending}>Create trip</Button>} {createTrip.error && <span className="text-xs text-danger">{(createTrip.error as Error).message}</span>}</div>
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Multi-item loading sheet</CardTitle></CardHeader><CardContent className="space-y-3">
          <div className="grid gap-3 sm:grid-cols-4">
            <AsyncSelect label="Trip" value={load.trip_id} onChange={v => { setLoad({ ...load, trip_id: v }); setSettle({ ...settle, trip_id: v }); setReconTripId(v) }} endpoint="/api/v1/trips" mapOption={(t: any) => ({ id: t.id, label: t.trip_no || `Trip #${t.id}`, sublabel: t.status })} />
            <AsyncSelect label="Warehouse" value={load.warehouse_id} onChange={v => setLoad({ ...load, warehouse_id: v })} endpoint="/api/v1/warehouses" mapOption={(w: any) => ({ id: w.id, label: w.name })} />
            <AsyncSelect label="From stock location (for approve)" value={load.from_location_id} onChange={v => setLoad({ ...load, from_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} />
            <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setLoadItems([...loadItems, emptyLoadItem()])}>Add item</Button></div>
          </div>
          {loadItems.map((it, idx) => (
            <div key={idx} className="grid gap-2 rounded border border-line p-3 sm:grid-cols-6">
              <AsyncSelect label="Variant" value={it.variant_id} onChange={v => { const n=[...loadItems]; n[idx]={...it,variant_id:v}; setLoadItems(n) }} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim() })} />
              <Input label="Qty" type="number" value={it.quantity} onChange={e => { const n=[...loadItems]; n[idx]={...it,quantity:e.target.value}; setLoadItems(n) }} />
              <Input label="Unit cost" type="number" value={it.unit_cost} onChange={e => { const n=[...loadItems]; n[idx]={...it,unit_cost:e.target.value}; setLoadItems(n) }} />
              <Input label="Batch" value={it.batch_no} onChange={e => { const n=[...loadItems]; n[idx]={...it,batch_no:e.target.value}; setLoadItems(n) }} />
              <Input label="Expiry" type="date" value={it.expiry_date} onChange={e => { const n=[...loadItems]; n[idx]={...it,expiry_date:e.target.value}; setLoadItems(n) }} />
              <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setLoadItems(loadItems.filter((_, i) => i !== idx))} disabled={loadItems.length === 1}>Remove</Button></div>
            </div>
          ))}
          <div className="flex flex-wrap gap-2">{canLoad && <Button size="sm" onClick={() => createLoad.mutate()} disabled={!load.trip_id || !load.warehouse_id || !loadItems.some(i => i.variant_id)} isLoading={createLoad.isPending}>Create loading sheet</Button>}</div>
          {createLoad.error && <p className="text-xs text-danger">{(createLoad.error as Error).message}</p>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Settlement (auto-calculated)</CardTitle><CardDescription>Totals are computed from approved loading, verified returns, confirmed trip invoices/payments, trip expenses, and commission records. Manual cash/variance entry is not used.</CardDescription></CardHeader><CardContent className="space-y-3">
          <div className="max-w-sm"><AsyncSelect label="Trip" value={settle.trip_id} onChange={v => { setSettle({ trip_id: v }); setReconTripId(v) }} endpoint="/api/v1/trips" mapOption={(t: any) => ({ id: t.id, label: t.trip_no || `Trip #${t.id}`, sublabel: t.status })} /></div>
          {reconFull.data?.data?.financial && <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 text-sm">
            <div><span className="text-muted">Total sales:</span> {Number(reconFull.data.data.financial.total_sales).toFixed(2)}</div>
            <div><span className="text-muted">Cash collected:</span> {Number(reconFull.data.data.financial.cash_collected).toFixed(2)}</div>
            <div><span className="text-muted">Credit/outstanding:</span> {Number(reconFull.data.data.financial.credit_sales).toFixed(2)}</div>
            <div><span className="text-muted">Expenses:</span> {Number(reconFull.data.data.financial.expenses_total).toFixed(2)}</div>
            <div><span className="text-muted">COGS:</span> {Number(reconFull.data.data.financial.cost_of_goods_sold).toFixed(2)}</div>
            <div><span className="text-muted">Gross profit:</span> {Number(reconFull.data.data.financial.gross_profit).toFixed(2)}</div>
            <div><span className="text-muted">Trip contribution:</span> {Number(reconFull.data.data.financial.trip_contribution).toFixed(2)}</div>
            <div><span className="text-muted">Commission payable:</span> {Number(reconFull.data.data.financial.commission_payable).toFixed(2)}</div>
          </div>}
          {reconFull.data?.data?.summary?.issues?.length > 0 && <Alert variant="destructive" title="Reconciliation issues">{reconFull.data.data.summary.issues.join(' ')}</Alert>}
          <div className="flex flex-wrap gap-2">
            {canSettle && <Button size="sm" variant="secondary" onClick={() => settleTrip.mutate()} disabled={!settle.trip_id} isLoading={settleTrip.isPending}>Save settlement snapshot</Button>}
            {canSettle && <Button size="sm" variant="ghost" onClick={() => void apiClient.openPrint(`/api/v1/print/trip-settlements/${settle.trip_id}`)} disabled={!settle.trip_id}>Print settlement</Button>}
          </div>
          {settleTrip.error && <p className="text-xs text-danger">{(settleTrip.error as Error).message}</p>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Loading sheets</CardTitle></CardHeader><CardContent>
          {loadingSheets.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">No</th><th className="px-2 py-2">Trip</th><th className="px-2 py-2">Warehouse</th><th className="px-2 py-2">Items</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {sheetRows.map((s: any) => <tr key={s.id} className="border-b border-line/60"><td className="px-2 py-2">{s.loading_no || `#${s.id}`}</td><td className="px-2 py-2">{s.trip?.trip_no || s.trip_id}</td><td className="px-2 py-2">{s.warehouse?.name || s.warehouse_id}</td><td className="px-2 py-2">{(s.items || []).length}</td><td className="px-2 py-2"><Badge variant={s.status === 'approved' ? 'success' : 'secondary'}>{s.status}</Badge></td><td className="px-2 py-2 flex gap-1">{canApprove && s.status === 'draft' && <Button size="sm" onClick={() => approveLoad.mutate(s.id)} disabled={!load.from_location_id} isLoading={approveLoad.isPending}>Approve</Button>}<Button size="sm" variant="ghost" onClick={() => void apiClient.openPrint(`/api/v1/print/loading-sheets/${s.id}`)}>Print</Button></td></tr>)}
              {!sheetRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No loading sheets found.</td></tr>}
            </tbody></table></div>
          )}
          {approveLoad.error && <p className="mt-2 text-xs text-danger">{(approveLoad.error as Error).message}</p>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Trip reconciliation</CardTitle></CardHeader><CardContent className="space-y-3">
          <div className="max-w-sm"><AsyncSelect label="Trip" value={reconTripId} onChange={setReconTripId} endpoint="/api/v1/trips" mapOption={(t: any) => ({ id: t.id, label: t.trip_no || `Trip #${t.id}`, sublabel: t.status })} /></div>
          {reconTrip.isLoading && <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div>}
          {recon && <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 text-sm">
            <div><span className="text-muted">Trip:</span> {recon.trip_no || recon.id}</div>
            <div><span className="text-muted">Status:</span> {recon.status}</div>
            <div><span className="text-muted">Loaded qty:</span> {Number(reconReport?.loaded_quantity ?? 0).toFixed(3)}</div>
            <div><span className="text-muted">Sales total:</span> {Number(reconReport?.sales_total ?? 0).toFixed(2)}</div>
            <div><span className="text-muted">Collected:</span> {Number(reconReport?.collected_amount ?? 0).toFixed(2)}</div>
            <div><span className="text-muted">Expenses:</span> {Number(reconReport?.expenses_total ?? 0).toFixed(2)}</div>
            <div><span className="text-muted">Settlement:</span> {reconReport?.settlement_status || recon.settlement?.status || 'â€”'}</div>
            <div><span className="text-muted">Variance:</span> {reconReport?.settlement_variance ?? recon.settlement?.variance ?? 'â€”'}</div>
          </div>}
          {recon?.loading_sheets?.length ? <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Sheet</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Items</th></tr></thead><tbody>{recon.loading_sheets.map((s: any) => <tr key={s.id} className="border-b border-line/60"><td className="px-2 py-2">{s.loading_no || s.id}</td><td className="px-2 py-2">{s.status}</td><td className="px-2 py-2">{(s.items || []).map((i: any) => <div key={i.id}>{i.variant?.product?.name || ''} {i.variant?.name || i.variant_id}: {Number(i.quantity).toFixed(3)}</div>)}</td></tr>)}</tbody></table></div> : reconTripId && !reconTrip.isLoading ? <p className="text-xs text-muted">No loading sheets for selected trip.</p> : null}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Return verification (F-010)</CardTitle></CardHeader><CardContent className="space-y-3">
          <p className="text-xs text-muted">Reconcile loaded quantities by recording sold, sellable returned, damaged, expired, and missing quantities. Verifying applies inventory movements: sellable returns go to selected sellable location; damaged/expired go to selected non-sellable location.</p>
          <div className="grid gap-2 sm:grid-cols-3">
            <AsyncSelect label="Sellable return location" value={returnLocations.sellable_location_id} onChange={v => setReturnLocations({ ...returnLocations, sellable_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} />
            <AsyncSelect label="Damaged/expired location" value={returnLocations.non_sellable_location_id} onChange={v => setReturnLocations({ ...returnLocations, non_sellable_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} />
            <div className="flex items-end gap-2"><Button size="sm" variant="secondary" onClick={prefillFromLoaded} disabled={!reconTripId}>Prefill from loaded</Button><Button size="sm" variant="secondary" onClick={() => setReturnLines([...returnLines, emptyReturnLine()])}>Add row</Button></div>
          </div>
          {returnLines.map((l, idx) => (
            <div key={idx} className="grid gap-2 rounded border border-line p-2 sm:grid-cols-9">
              <AsyncSelect label="Variant" value={l.variant_id} onChange={v => { const n=[...returnLines]; n[idx]={...l,variant_id:v}; setReturnLines(n) }} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim() })} />
              <Input label="Batch" value={l.batch_no} onChange={e => { const n=[...returnLines]; n[idx]={...l,batch_no:e.target.value}; setReturnLines(n) }} />
              <Input label="Loaded" type="number" value={l.loaded_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,loaded_qty:e.target.value}; setReturnLines(n) }} />
              <Input label="Sold" type="number" value={l.sold_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,sold_qty:e.target.value}; setReturnLines(n) }} />
              <Input label="Sellable ret." type="number" value={l.sellable_returned_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,sellable_returned_qty:e.target.value}; setReturnLines(n) }} />
              <Input label="Damaged" type="number" value={l.damaged_returned_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,damaged_returned_qty:e.target.value}; setReturnLines(n) }} />
              <Input label="Expired" type="number" value={l.expired_returned_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,expired_returned_qty:e.target.value}; setReturnLines(n) }} />
              <Input label="Missing" type="number" value={l.missing_qty} onChange={e => { const n=[...returnLines]; n[idx]={...l,missing_qty:e.target.value}; setReturnLines(n) }} placeholder="auto" />
              <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setReturnLines(returnLines.filter((_, i) => i !== idx))} disabled={returnLines.length===1}>Remove</Button></div>
            </div>
          ))}
          <div className="flex flex-wrap gap-2">{canSettle && <Button size="sm" onClick={() => saveReturns.mutate()} disabled={!reconTripId || !returnLines.some(l=>l.variant_id)} isLoading={saveReturns.isPending}>Save verification</Button>}{canSettle && <Button size="sm" variant="secondary" onClick={() => verifyReturns.mutate()} disabled={!reconTripId} isLoading={verifyReturns.isPending}>Verify & apply stock moves</Button>}</div>
          {saveReturns.error && <p className="text-xs text-danger">{(saveReturns.error as Error).message}</p>}
          {verifyReturns.error && <p className="text-xs text-danger">{(verifyReturns.error as Error).message}</p>}

          {verificationSummary && <div className="grid gap-2 sm:grid-cols-4 text-sm border border-line rounded p-3">
            <div><span className="text-muted">Loaded:</span> {Number(verificationSummary.loaded_qty).toFixed(3)}</div>
            <div><span className="text-muted">Sold:</span> {Number(verificationSummary.sold_qty).toFixed(3)}</div>
            <div><span className="text-muted">Sellable returned:</span> {Number(verificationSummary.sellable_returned_qty).toFixed(3)}</div>
            <div><span className="text-muted">Damaged:</span> {Number(verificationSummary.damaged_returned_qty).toFixed(3)}</div>
            <div><span className="text-muted">Expired:</span> {Number(verificationSummary.expired_returned_qty).toFixed(3)}</div>
            <div><span className="text-muted">Missing:</span> {Number(verificationSummary.missing_qty).toFixed(3)}</div>
            <div><span className="text-muted">Accounted:</span> {Number(verificationSummary.accounted_qty).toFixed(3)}</div>
            <div><span className="text-muted">Difference:</span> {Number(verificationSummary.difference_qty).toFixed(3)} <Badge variant={verificationSummary.status === 'reconciled' ? 'success' : 'secondary'}>{verificationSummary.status}</Badge></div>
          </div>}

          {verificationRows.length > 0 && <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Loaded</th><th className="px-2 py-2">Sold</th><th className="px-2 py-2">Sellable</th><th className="px-2 py-2">Damaged</th><th className="px-2 py-2">Expired</th><th className="px-2 py-2">Missing</th><th className="px-2 py-2">Status</th></tr></thead><tbody>{verificationRows.map((r: any) => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.variant?.product?.name || ''} {r.variant?.name || r.variant_id}</td><td className="px-2 py-2">{Number(r.loaded_qty).toFixed(3)}</td><td className="px-2 py-2">{Number(r.sold_qty).toFixed(3)}</td><td className="px-2 py-2">{Number(r.sellable_returned_qty).toFixed(3)}</td><td className="px-2 py-2">{Number(r.damaged_returned_qty).toFixed(3)}</td><td className="px-2 py-2">{Number(r.expired_returned_qty).toFixed(3)}</td><td className="px-2 py-2">{Number(r.missing_qty).toFixed(3)}</td><td className="px-2 py-2"><Badge variant={r.status==='verified'?'success':'secondary'}>{r.status}</Badge></td></tr>)}</tbody></table></div>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Trips</CardTitle></CardHeader><CardContent className="space-y-3">
          {trips.error && <Alert variant="destructive" title="Failed to load">{(trips.error as Error).message}</Alert>}
          {editingTripId && canTrip && (
            <div className="grid gap-2 sm:grid-cols-5 border border-line rounded p-3">
              <div><label className="block text-xs font-medium text-muted mb-1">Status</label><select className="w-full rounded-md border border-line bg-white px-3 py-2 text-sm" value={tripEdit.status} onChange={e => setTripEdit({ ...tripEdit, status: e.target.value })}><option value="planned">planned</option><option value="active">active</option><option value="returned">returned</option><option value="cancelled">cancelled</option></select></div>
              <Input label="Distance (km)" type="number" value={tripEdit.distance_km} onChange={e => setTripEdit({ ...tripEdit, distance_km: e.target.value })} />
              <Input label="Fuel (liters)" type="number" value={tripEdit.fuel_liters} onChange={e => setTripEdit({ ...tripEdit, fuel_liters: e.target.value })} />
              <Input label="Destinations" value={tripEdit.destinations} onChange={e => setTripEdit({ ...tripEdit, destinations: e.target.value })} />
              <Input label="Notes" value={tripEdit.notes} onChange={e => setTripEdit({ ...tripEdit, notes: e.target.value })} />
              <div className="sm:col-span-5 flex gap-2"><Button size="sm" onClick={() => updateTrip.mutate()} isLoading={updateTrip.isPending}>Save trip</Button><Button size="sm" variant="secondary" onClick={() => setEditingTripId(null)}>Cancel</Button>{updateTrip.error && <span className="text-xs text-danger self-center">{(updateTrip.error as Error).message}</span>}</div>
            </div>
          )}
          {trips.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Trip</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Vehicle</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {tripRows.map((t: any) => <tr key={t.id} className="border-b border-line/60"><td className="px-2 py-2">{t.trip_no || `#${t.id}`}</td><td className="px-2 py-2">{t.trip_date}</td><td className="px-2 py-2">{t.vehicle?.name || '-'}</td><td className="px-2 py-2"><Badge variant={t.status === 'settled' ? 'success' : 'secondary'}>{t.status}</Badge></td><td className="px-2 py-2"><div className="flex flex-wrap gap-1">{canTrip && t.status !== 'settled' && <Button size="sm" variant="secondary" onClick={() => { setEditingTripId(t.id); setTripEdit({ status: t.status || 'planned', distance_km: t.distance_km ?? '', fuel_liters: t.fuel_liters ?? '', destinations: t.destinations ?? '', notes: t.notes ?? '' }) }}>Edit</Button>}{canSettle && t.status !== 'settled' && <Button size="sm" variant="secondary" onClick={() => { const reason = window.prompt('Override reason (only if there is an unresolved discrepancy; leave blank for normal approval):') ?? ''; approveSettlement.mutate({ id: t.id, ...(reason.trim() ? { override_reason: reason.trim() } : {}) }) }}>Approve settlement</Button>}{canSettle && <Button size="sm" variant="ghost" onClick={() => void apiClient.openPrint(`/api/v1/print/trip-settlements/${t.id}`)}>Print</Button>}</div></td></tr>)}
              {!tripRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No trips found.</td></tr>}
            </tbody></table></div>
          )}
          {approveSettlement.error && <p className="mt-2 text-xs text-danger">{(approveSettlement.error as Error).message}</p>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Trip expenses</CardTitle><CardDescription>Record and verify trip-linked expenses for settlement (PRD trip expense tracking).</CardDescription></CardHeader><CardContent className="space-y-3">
          <div className="grid gap-2 sm:grid-cols-4">
            <AsyncSelect label="Trip" value={tripExpense.trip_id || reconTripId} onChange={v => setTripExpense({ ...tripExpense, trip_id: v })} endpoint="/api/v1/trips" mapOption={(tr: any) => ({ id: tr.id, label: tr.trip_no || `Trip #${tr.id}`, sublabel: tr.status })} />
            <Input label="Category" value={tripExpense.category} onChange={e => setTripExpense({ ...tripExpense, category: e.target.value })} />
            <Input label="Amount" type="number" value={tripExpense.amount} onChange={e => setTripExpense({ ...tripExpense, amount: e.target.value })} />
            <Input label="Description" value={tripExpense.description} onChange={e => setTripExpense({ ...tripExpense, description: e.target.value })} />
          </div>
          <div className="flex gap-2">{canTrip && <Button size="sm" onClick={() => saveTripExpense.mutate()} disabled={!(tripExpense.trip_id || reconTripId) || !tripExpense.amount} isLoading={saveTripExpense.isPending}>Add trip expense</Button>}{saveTripExpense.error && <span className="text-xs text-danger self-center">{(saveTripExpense.error as Error).message}</span>}</div>
          {tripExpensesQ.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Trip</th><th className="px-2 py-2">Category</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Description</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {(tripExpensesQ.data?.data ?? []).map((x: any) => <tr key={x.id} className="border-b border-line/60"><td className="px-2 py-2">{x.trip?.trip_no || x.trip_id}</td><td className="px-2 py-2">{x.category || '-'}</td><td className="px-2 py-2">{Number(x.amount||0).toFixed(2)}</td><td className="px-2 py-2">{x.description || '-'}</td><td className="px-2 py-2"><Badge variant={x.status === 'verified' ? 'success' : 'secondary'}>{x.status}</Badge></td><td className="px-2 py-2">{canSettle && x.status !== 'verified' && <Button size="sm" variant="secondary" onClick={() => verifyTripExpense.mutate(x.id)} isLoading={verifyTripExpense.isPending}>Verify</Button>}</td></tr>)}
              {!(tripExpensesQ.data?.data ?? []).length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No trip expenses for selected trip.</td></tr>}
            </tbody></table></div>
          )}
          {verifyTripExpense.error && <p className="text-xs text-danger">{(verifyTripExpense.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}


