import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { AsyncSelect } from '../components/ui/AsyncSelect'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Input } from '../components/ui/Input'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'
import { useAuth } from '../features/auth/useAuth'

export function InventoryPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canTransfer = hasPermission('inventory.transfer')
  const canApproveAdjustments = hasPermission('inventory.adjust.approve')
  const canAdjust = hasPermission('inventory.adjust')
  const [locFilter, setLocFilter] = useState('')
  const [transfer, setTransfer] = useState({ from_location_id: '', to_location_id: '', variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' })
  const [adjust, setAdjust] = useState({ location_id: '', variant_id: '', quantity: '0', unit_cost: '0', reason: '', batch_no: '', expiry_date: '' })

  const balances = useQuery<any>({ queryKey: ['inventory-balances', locFilter], queryFn: () => apiClient.get<any>(`/api/v1/inventory/balances${locFilter ? `?stock_location_id=${locFilter}` : ''}`) })
  const movements = useQuery<any>({ queryKey: ['inventory-movements', locFilter], queryFn: () => apiClient.get<any>(`/api/v1/inventory/movements${locFilter ? `?stock_location_id=${locFilter}` : ''}`) })
  const transfers = useQuery<any>({ queryKey: ['stock-transfers'], queryFn: () => apiClient.get<any>('/api/v1/stock-transfers') })
  const adjustments = useQuery<any>({ queryKey: ['stock-adjustments'], queryFn: () => apiClient.get<any>('/api/v1/stock-adjustments') })
  const valuation = useQuery<any>({ queryKey: ['inventory-valuation'], queryFn: () => apiClient.get<any>('/api/v1/reports/inventory-valuation') })
  const batchLedger = useQuery<any>({ queryKey: ['inventory-batch-balances', locFilter], queryFn: () => apiClient.get<any>(`/api/v1/inventory/batch-balances${locFilter ? `?stock_location_id=${locFilter}` : ''}`) })
  const lowStock = useQuery<any>({ queryKey: ['inventory-low-stock', locFilter], queryFn: () => apiClient.get<any>(`/api/v1/inventory/low-stock${locFilter ? `?stock_location_id=${locFilter}` : ''}`) })

  const doTransfer = useMutation({
    mutationFn: () => apiClient.post('/api/v1/stock-transfers', { from_location_id: Number(transfer.from_location_id), to_location_id: Number(transfer.to_location_id), items: [{ variant_id: Number(transfer.variant_id), quantity: Number(transfer.quantity), unit_cost: Number(transfer.unit_cost || 0), batch_no: transfer.batch_no || undefined, expiry_date: transfer.expiry_date || undefined }] }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['inventory-balances'] }); qc.invalidateQueries({ queryKey: ['inventory-movements'] }); qc.invalidateQueries({ queryKey: ['stock-transfers'] }); qc.invalidateQueries({ queryKey: ['inventory-valuation'] }); qc.invalidateQueries({ queryKey: ['inventory-batch-balances'] }); setTransfer({ ...transfer, variant_id: '', quantity: '1', unit_cost: '0', batch_no: '', expiry_date: '' }) },
  })
  const receiveTransfer = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/stock-transfers/${id}/receive`, {}),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['inventory-balances'] }); qc.invalidateQueries({ queryKey: ['inventory-movements'] }); qc.invalidateQueries({ queryKey: ['stock-transfers'] }); qc.invalidateQueries({ queryKey: ['inventory-valuation'] }); qc.invalidateQueries({ queryKey: ['inventory-batch-balances'] }) },
  })

  const approveAdjustment = useMutation({
    mutationFn: (id: number) => apiClient.post(`/api/v1/stock-adjustments/${id}/approve`),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['stock-adjustments'] }); qc.invalidateQueries({ queryKey: ['inventory-valuation'] }) },
  })
  const doAdjust = useMutation({
    mutationFn: () => apiClient.post('/api/v1/stock-adjustments', { location_id: Number(adjust.location_id), reason: adjust.reason || 'Manual adjustment', items: [{ variant_id: Number(adjust.variant_id), quantity: Number(adjust.quantity), unit_cost: Number(adjust.unit_cost || 0), reason: adjust.reason || undefined, batch_no: adjust.batch_no || undefined, expiry_date: adjust.expiry_date || undefined }] }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['inventory-balances'] }); qc.invalidateQueries({ queryKey: ['inventory-movements'] }); qc.invalidateQueries({ queryKey: ['stock-adjustments'] }); qc.invalidateQueries({ queryKey: ['inventory-valuation'] }); qc.invalidateQueries({ queryKey: ['inventory-batch-balances'] }); setAdjust({ ...adjust, variant_id: '', quantity: '0', unit_cost: '0', reason: '', batch_no: '', expiry_date: '' }) },
  })

  const balRows: any[] = balances.data?.data ?? []
  const movRows: any[] = movements.data?.data ?? []
  const trRows: any[] = transfers.data?.data ?? []
  const adjRows: any[] = adjustments.data?.data ?? []
  const batchRows: any[] = batchLedger.data?.data ?? []
  const lowStockRows: any[] = lowStock.data?.data ?? []

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Inventory" title="Inventory" description="Stock balances, movements, transfers, and adjustments. Stock counts have a dedicated page." />
        <Card><CardHeader><CardTitle>Filter</CardTitle></CardHeader><CardContent className="max-w-sm"><AsyncSelect label="Stock location" value={locFilter} onChange={setLocFilter} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name, sublabel: l.type })} /></CardContent></Card>

        <div className="grid gap-6 lg:grid-cols-2">
          <Card><CardHeader><CardTitle>Create transfer</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-2">
            <AsyncSelect label="From location" value={transfer.from_location_id} onChange={v => setTransfer({ ...transfer, from_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name })} />
            <AsyncSelect label="To location" value={transfer.to_location_id} onChange={v => setTransfer({ ...transfer, to_location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name })} />
            <AsyncSelect label="Variant" value={transfer.variant_id} onChange={v => setTransfer({ ...transfer, variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim() })} />
            <Input label="Quantity" type="number" value={transfer.quantity} onChange={e => setTransfer({ ...transfer, quantity: e.target.value })} />
            <Input label="Batch no (optional)" value={transfer.batch_no} onChange={e => setTransfer({ ...transfer, batch_no: e.target.value })} />
            <Input label="Expiry date (optional)" type="date" value={transfer.expiry_date} onChange={e => setTransfer({ ...transfer, expiry_date: e.target.value })} />
            <div className="sm:col-span-2 flex gap-2">{canTransfer && <Button onClick={() => doTransfer.mutate()} disabled={!transfer.from_location_id || !transfer.to_location_id || !transfer.variant_id} isLoading={doTransfer.isPending}>Transfer</Button>}{doTransfer.error && <span className="text-xs text-danger self-center">{(doTransfer.error as Error).message}</span>}</div>
          </CardContent></Card>
          <Card><CardHeader><CardTitle>Create adjustment</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-2">
            <AsyncSelect label="Location" value={adjust.location_id} onChange={v => setAdjust({ ...adjust, location_id: v })} endpoint="/api/v1/stock-locations" mapOption={(l: any) => ({ id: l.id, label: l.name })} />
            <AsyncSelect label="Variant" value={adjust.variant_id} onChange={v => setAdjust({ ...adjust, variant_id: v })} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name || ''} - ${v.name}`.trim() })} />
            <Input label="Qty (+/-)" type="number" value={adjust.quantity} onChange={e => setAdjust({ ...adjust, quantity: e.target.value })} />
            <Input label="Reason" value={adjust.reason} onChange={e => setAdjust({ ...adjust, reason: e.target.value })} />
            <Input label="Batch no (optional)" value={adjust.batch_no} onChange={e => setAdjust({ ...adjust, batch_no: e.target.value })} />
            <Input label="Expiry date (optional)" type="date" value={adjust.expiry_date} onChange={e => setAdjust({ ...adjust, expiry_date: e.target.value })} />
            <div className="sm:col-span-2 flex gap-2">{canAdjust && <Button onClick={() => doAdjust.mutate()} disabled={!adjust.location_id || !adjust.variant_id || !adjust.quantity} isLoading={doAdjust.isPending}>Adjust</Button>}{doAdjust.error && <span className="text-xs text-danger self-center">{(doAdjust.error as Error).message}</span>}</div>
          </CardContent></Card>
        </div>

        <Card><CardHeader><CardTitle>Low stock (configurable reorder levels)</CardTitle></CardHeader><CardContent className="space-y-2">
          <p className="text-xs text-muted">A variant is flagged when its on-hand quantity at a location is at or below its configured reorder level. Variants without a reorder level are not flagged. Configure reorder levels on the product variant (Products → open product → Edit variant).</p>
          {lowStock.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Location</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Qty</th><th className="px-2 py-2">Reorder level</th><th className="px-2 py-2">Shortfall</th><th className="px-2 py-2">Status</th></tr></thead><tbody>
              {lowStockRows.map((r: any) => <tr key={r.id} className="border-b border-line/60"><td className="px-2 py-2">{r.location}</td><td className="px-2 py-2">{r.product}</td><td className="px-2 py-2">{r.variant}{r.sku ? ` (${r.sku})` : ''}</td><td className="px-2 py-2">{Number(r.quantity).toFixed(3)}</td><td className="px-2 py-2">{Number(r.reorder_level).toFixed(3)}</td><td className="px-2 py-2">{Number(r.shortfall).toFixed(3)}</td><td className="px-2 py-2"><Badge variant={r.is_out_of_stock ? 'destructive' : 'warning'}>{r.is_out_of_stock ? 'Out of stock' : 'Low stock'}</Badge></td></tr>)}
              {!lowStockRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No low-stock items with a configured reorder level.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Balances</CardTitle></CardHeader><CardContent>
          {balances.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Location</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Qty</th><th className="px-2 py-2">Avg cost</th></tr></thead><tbody>
              {balRows.map((b: any) => <tr key={b.id} className="border-b border-line/60"><td className="px-2 py-2">{b.stock_location?.name || b.stock_location_id}</td><td className="px-2 py-2">{b.variant?.product?.name || '—'}</td><td className="px-2 py-2">{b.variant?.name || b.variant_id}</td><td className="px-2 py-2">{Number(b.quantity).toFixed(3)}</td><td className="px-2 py-2">{Number(b.average_cost ?? 0).toFixed(2)}</td></tr>)}
              {!balRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No balances found.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Batch / expiry ledger (FEFO advisory)</CardTitle></CardHeader><CardContent className="space-y-2">
          <p className="text-xs text-muted">Derived from append-only movements. FEFO advisory orders earliest-expiry batches first. Outgoing movements enforce batch availability only when a batch is explicitly specified (BD-002 proposed; no automatic batch allocation).</p>
          {batchLedger.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Location</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Batch</th><th className="px-2 py-2">Expiry</th><th className="px-2 py-2">Days left</th><th className="px-2 py-2">Qty</th><th className="px-2 py-2">Value</th></tr></thead><tbody>
              {batchRows.map((r: any, i: number) => <tr key={i} className="border-b border-line/60"><td className="px-2 py-2">{r.location}</td><td className="px-2 py-2">{r.product} - {r.variant}</td><td className="px-2 py-2">{r.batch_no || '—'}</td><td className="px-2 py-2">{r.expiry_date || '—'}</td><td className="px-2 py-2">{r.days_to_expiry === null ? '—' : <span className={Number(r.days_to_expiry) < 0 ? 'text-danger' : Number(r.days_to_expiry) <= 30 ? 'text-amber-700' : ''}>{r.days_to_expiry}</span>}</td><td className="px-2 py-2">{Number(r.quantity).toFixed(3)}</td><td className="px-2 py-2">{Number(r.value).toFixed(2)}</td></tr>)}
              {!batchRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No batch ledger rows.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Recent movements</CardTitle></CardHeader><CardContent>
          {movements.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Time</th><th className="px-2 py-2">Type</th><th className="px-2 py-2">Location</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Qty</th><th className="px-2 py-2">Batch</th><th className="px-2 py-2">Expiry</th></tr></thead><tbody>
              {movRows.map((m: any) => <tr key={m.id} className="border-b border-line/60"><td className="px-2 py-2">{m.occurred_at || m.created_at}</td><td className="px-2 py-2"><Badge variant="secondary">{m.movement_type}</Badge></td><td className="px-2 py-2">{m.stock_location?.name || m.stock_location_id}</td><td className="px-2 py-2">{m.variant?.name || m.variant_id}</td><td className="px-2 py-2">{Number(m.quantity).toFixed(3)}</td><td className="px-2 py-2">{m.batch_no || '—'}</td><td className="px-2 py-2">{m.expiry_date ? String(m.expiry_date).slice(0, 10) : '—'}</td></tr>)}
              {!movRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No movements found.</td></tr>}
            </tbody></table></div>
          )}
        </CardContent></Card>

        <div className="grid gap-6 lg:grid-cols-2">
          <Card><CardHeader><CardTitle>Transfers</CardTitle></CardHeader><CardContent className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Ref</th><th className="px-2 py-2">From</th><th className="px-2 py-2">To</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>{trRows.map((t: any) => <tr key={t.id} className="border-b border-line/60"><td className="px-2 py-2">{t.reference_no}</td><td className="px-2 py-2">{t.from_location?.name}</td><td className="px-2 py-2">{t.to_location?.name}</td><td className="px-2 py-2"><Badge variant={t.status === 'received' ? 'success' : t.status === 'in_transit' ? 'warning' : 'secondary'}>{t.status}</Badge></td><td className="px-2 py-2">{canTransfer && t.status === 'in_transit' && <Button size="sm" variant="secondary" onClick={() => receiveTransfer.mutate(t.id)} disabled={receiveTransfer.isPending}>Receive</Button>}</td></tr>)}{!trRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No transfers.</td></tr>}</tbody></table></CardContent></Card>
          <Card><CardHeader><CardTitle>Adjustments</CardTitle></CardHeader><CardContent className="overflow-x-auto">{approveAdjustment.error && <p className="mb-2 text-xs text-danger">{(approveAdjustment.error as Error).message}</p>}<table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Ref</th><th className="px-2 py-2">Location</th><th className="px-2 py-2">Reason</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>{adjRows.map((a: any) => <tr key={a.id} className="border-b border-line/60"><td className="px-2 py-2">{a.reference_no}</td><td className="px-2 py-2">{a.location?.name}</td><td className="px-2 py-2">{a.reason}</td><td className="px-2 py-2"><Badge variant="success">{a.status}</Badge></td><td className="px-2 py-2">{canApproveAdjustments && a.status === 'confirmed' && <Button size="sm" variant="secondary" onClick={() => approveAdjustment.mutate(a.id)} disabled={approveAdjustment.isPending}>Approve</Button>}</td></tr>)}{!adjRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No adjustments.</td></tr>}</tbody></table></CardContent></Card>
        </div>

        <Card><CardHeader><CardTitle>Inventory valuation & expiry</CardTitle></CardHeader><CardContent className="space-y-3">
          {valuation.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (<>
            <p className="text-sm"><span className="text-muted">Total value:</span> <span className="font-medium">{Number(valuation.data?.data?.total_value ?? 0).toFixed(2)}</span></p>
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Location</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Qty</th><th className="px-2 py-2">Avg cost</th><th className="px-2 py-2">Value</th></tr></thead><tbody>
              {(valuation.data?.data?.rows ?? []).map((r: any, i: number) => <tr key={i} className="border-b border-line/60"><td className="px-2 py-2">{r.location}</td><td className="px-2 py-2">{r.product}</td><td className="px-2 py-2">{r.variant}</td><td className="px-2 py-2">{Number(r.quantity).toFixed(3)}</td><td className="px-2 py-2">{Number(r.average_cost).toFixed(2)}</td><td className="px-2 py-2">{Number(r.value).toFixed(2)}</td></tr>)}
              {!(valuation.data?.data?.rows ?? []).length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No valuation rows.</td></tr>}
            </tbody></table></div>
            <p className="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Expiring / recent batches (next 30 days, net qty)</p>
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Location</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Batch</th><th className="px-2 py-2">Expiry</th><th className="px-2 py-2">Qty</th></tr></thead><tbody>
              {(valuation.data?.data?.expiring_or_recent_batches ?? []).map((r: any, i: number) => <tr key={i} className="border-b border-line/60"><td className="px-2 py-2">{r.location}</td><td className="px-2 py-2">{r.product} - {r.variant}</td><td className="px-2 py-2">{r.batch_no || '—'}</td><td className="px-2 py-2">{r.expiry_date || '—'}</td><td className="px-2 py-2">{Number(r.quantity).toFixed(3)}</td></tr>)}
              {!(valuation.data?.data?.expiring_or_recent_batches ?? []).length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No expiring batches found.</td></tr>}
            </tbody></table></div>
          </>)}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
