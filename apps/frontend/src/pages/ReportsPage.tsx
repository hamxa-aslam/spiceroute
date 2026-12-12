import { useMemo, useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, Printer } from 'lucide-react'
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

type ReportKey = 'sales' | 'sales-breakdown' | 'discounts' | 'credit-sales' | 'sales-returns' | 'inventory' | 'inventory-by-warehouse' | 'inventory-by-vehicle' | 'damaged-stock' | 'low-stock' | 'inventory-expiry' | 'inventory-discrepancies' | 'stock-movements' | 'receivables' | 'payables' | 'profitability' | 'employees' | 'employee-advances' | 'commissions' | 'trips' | 'trip-profitability' | 'loading-report' | 'trip-returns' | 'settlement-history' | 'expenses' | 'customer-statement' | 'supplier-statement' | 'trial-balance' | 'profit-loss' | 'balance-sheet' | 'cash-bank' | 'general-ledger' | 'cashbook' | 'bankbook' | 'receivables-drilldown' | 'payables-drilldown'

type FilterKind = 'date' | 'customer' | 'salesman' | 'employee' | 'warehouse' | 'trip' | 'vehicle' | 'product' | 'category' | 'dimension' | 'commissionStatus' | 'expenseStatus' | 'expenseGroup'

const reports: Array<{ key: ReportKey; label: string; description: string; permission?: string; exportable?: boolean; needsId?: 'customer' | 'supplier'; filters?: FilterKind[] }> = [
  { key: 'sales', label: 'Sales', description: 'Confirmed invoices and payment status.', exportable: true, filters: ['date', 'customer', 'salesman', 'trip', 'warehouse'] },
  { key: 'sales-breakdown', label: 'Sales breakdown', description: 'Sales grouped by product, category, variant, customer, distributor, salesman, trip, warehouse, day or month.', exportable: true, filters: ['date', 'customer', 'salesman', 'trip', 'warehouse', 'product', 'category', 'dimension'] },
  { key: 'discounts', label: 'Discounts', description: 'Confirmed invoices carrying header discounts.', exportable: true, filters: ['date', 'customer', 'salesman', 'trip', 'warehouse'] },
  { key: 'credit-sales', label: 'Credit sales', description: 'Confirmed invoices with an outstanding balance.', exportable: true, filters: ['date', 'customer', 'salesman', 'trip', 'warehouse'] },
  { key: 'sales-returns', label: 'Sales returns', description: 'Sales return records with customer, invoice and totals.', exportable: true, filters: ['date', 'customer'] },
  { key: 'inventory', label: 'Inventory', description: 'On-hand quantity and value by location/variant.', exportable: true },
  { key: 'inventory-by-warehouse', label: 'Stock by warehouse/variant', description: 'On-hand quantity and value grouped by warehouse and variant.', exportable: true, filters: ['warehouse', 'product'] },
  { key: 'inventory-by-vehicle', label: 'Stock by vehicle', description: 'Stock carried on vehicle locations from the ledger.', exportable: true, filters: ['warehouse', 'product'] },
  { key: 'damaged-stock', label: 'Damaged stock', description: 'Stock held in damaged locations pending write-off.', exportable: true, filters: ['warehouse', 'product'] },
  { key: 'low-stock', label: 'Low stock', description: 'Variants at or below configured reorder level (PRD low-stock report).', exportable: true, filters: ['warehouse', 'product'] },
  { key: 'inventory-expiry', label: 'Expiry', description: 'Expired and near-expiry batches from the movement ledger.', exportable: true, filters: ['warehouse', 'product'] },
  { key: 'inventory-discrepancies', label: 'Discrepancies', description: 'Stock adjustment history and adjusted quantities.', exportable: true, filters: ['date', 'warehouse'] },
  { key: 'stock-movements', label: 'Stock movements', description: 'Inventory movement history by location, product and type.', exportable: true, filters: ['date', 'warehouse', 'product'] },
  { key: 'receivables', label: 'Receivables', description: 'Customer outstanding balances from ledger data.', exportable: true },
  { key: 'payables', label: 'Payables', description: 'Supplier outstanding balances from ledger data.', exportable: true },
  { key: 'profitability', label: 'Profitability', description: 'Revenue, COGS, returns, expenses, and margin.', exportable: true },
  { key: 'employees', label: 'Employees', description: 'Salesman performance; commissions pending BD-004.', exportable: true, filters: ['date'] },
  { key: 'employee-advances', label: 'Employee advances', description: 'Advances issued, recovered and outstanding per employee.', exportable: true, filters: ['date', 'employee'] },
  { key: 'commissions', label: 'Commissions', description: 'Commission earned, paid and pending by salesman.', exportable: true, filters: ['date', 'employee', 'commissionStatus'] },
  { key: 'trips', label: 'Trips', description: 'Trip loads, sales, expenses, and settlement state.', exportable: true, filters: ['date', 'trip', 'vehicle'] },
  { key: 'trip-profitability', label: 'Trip profitability', description: 'Trip sales, COGS, fuel/expenses and gross profit.', exportable: true, filters: ['date', 'trip', 'vehicle', 'salesman'] },
  { key: 'loading-report', label: 'Loading report', description: 'Loading sheet lines by trip/warehouse with quantities and cost value.', exportable: true, filters: ['date', 'trip', 'warehouse'] },
  { key: 'trip-returns', label: 'Trip returns', description: 'Return verification lines: loaded/sold/returned/damaged/expired/missing.', exportable: true, filters: ['date', 'trip'] },
  { key: 'settlement-history', label: 'Settlement history', description: 'Trip settlement snapshots with cash, credit, returns and variance.', exportable: true, filters: ['date', 'trip'] },
  { key: 'expenses', label: 'Expenses', description: 'Approved/paid expenses grouped by category or month.', exportable: true, filters: ['date', 'expenseStatus', 'expenseGroup'] },
  { key: 'customer-statement', label: 'Customer statement', description: 'Opening, invoices, returns, payments, closing balance.', needsId: 'customer' },
  { key: 'supplier-statement', label: 'Supplier statement', description: 'Opening, purchases, returns, payments, closing balance.', needsId: 'supplier' },
  { key: 'trial-balance', label: 'Trial balance', description: 'Posted journal debit/credit totals by account.', permission: 'accounting.view' },
  { key: 'profit-loss', label: 'Profit & loss', description: 'Income and expense from posted journals.', permission: 'accounting.view' },
  { key: 'balance-sheet', label: 'Balance sheet', description: 'Assets, liabilities, equity from posted journals.', permission: 'accounting.view' },
  { key: 'cash-bank', label: 'Cash & bank', description: 'Cash/bank account balances including posted journals.', permission: 'accounting.view' },
  { key: 'general-ledger', label: 'General ledger', description: 'Posted journal lines (GL) with date/account filters.', permission: 'accounting.view', filters: ['date'] },
  { key: 'cashbook', label: 'Cashbook', description: 'Posted cash account movements.', permission: 'accounting.view', filters: ['date'] },
  { key: 'bankbook', label: 'Bankbook', description: 'Posted bank account movements.', permission: 'accounting.view', filters: ['date'] },
  { key: 'receivables-drilldown', label: 'Receivables drilldown', description: 'Customer-level outstanding reconciliation.', exportable: true },
  { key: 'payables-drilldown', label: 'Payables drilldown', description: 'Supplier-level outstanding reconciliation.', exportable: true },
]

const DIMENSIONS = [
  { value: 'product', label: 'Product' },
  { value: 'category', label: 'Category' },
  { value: 'variant', label: 'Variant' },
  { value: 'customer', label: 'Customer' },
  { value: 'distributor', label: 'Distributor / retail' },
  { value: 'salesman', label: 'Salesman' },
  { value: 'trip', label: 'Trip' },
  { value: 'warehouse', label: 'Warehouse' },
  { value: 'day', label: 'Day' },
  { value: 'week', label: 'Week' },
  { value: 'month', label: 'Month' },
]

function fmt(value: unknown): string {
  if (value === null || value === undefined || value === '') return '—'
  if (typeof value === 'number') return Number.isInteger(value) ? String(value) : value.toFixed(2)
  return String(value)
}

async function downloadExport(type: string, query = '') {
  const base = (import.meta.env.VITE_API_URL || '').replace(/\/+$/, '')
  const suffix = query ? `?${query}` : ''
  const url = `${base}/api/v1/reports/${type}/export${suffix}`
  const res = await fetch(url, { credentials: 'include', headers: { Accept: 'text/csv' } })
  if (!res.ok) throw new Error(`Export failed (${res.status})`)
  const blob = await res.blob()
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = `${type}-report.csv`
  document.body.appendChild(a)
  a.click()
  a.remove()
  URL.revokeObjectURL(a.href)
}

function Table({ rows }: { rows: Array<Record<string, unknown>> }) {
  if (!rows.length) return <p className="text-sm text-muted">No data available.</p>
  const cols = Object.keys(rows[0])
  return (
    <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted">{cols.map((c) => <th key={c} className="px-2 py-2 font-semibold uppercase tracking-wide">{c.replaceAll('_', ' ')}</th>)}</tr></thead><tbody>
      {rows.map((row, i) => <tr key={i} className="border-b border-line/60 align-top">{cols.map((c) => <td key={c} className="px-2 py-2 text-body">{fmt(row[c])}</td>)}</tr>)}
    </tbody></table></div>
  )
}

interface FilterOption { id: number; name: string }
interface TripOption { id: number; trip_no: string }
interface FilterOptions {
  customers: FilterOption[]
  salesmen: Array<FilterOption & { employee_no?: string | null }>
  warehouses: FilterOption[]
  products: FilterOption[]
  categories: FilterOption[]
  trips: TripOption[]
  vehicles: FilterOption[]
}

function FilterSelect({
  label,
  value,
  onChange,
  children,
}: {
  label: string
  value: string
  onChange: (value: string) => void
  children: ReactNode
}) {
  return (
    <label className="block space-y-1.5 text-left">
      <span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{label}</span>
      <select
        className="w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm"
        value={value}
        onChange={(e) => onChange(e.target.value)}
      >
        {children}
      </select>
    </label>
  )
}

const emptyFilters = {
  from: '',
  to: '',
  customer_id: '',
  salesman_id: '',
  employee_id: '',
  warehouse_id: '',
  trip_id: '',
  vehicle_id: '',
  product_id: '',
  category_id: '',
  status: '',
}

export function ReportsPage() {
  const { hasPermission } = useAuth()
  const [selected, setSelected] = useState<ReportKey>('sales')
  const [entityId, setEntityId] = useState('')
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState<string | null>(null)
  const [filters, setFilters] = useState({ ...emptyFilters })
  const [dimension, setDimension] = useState('product')
  const [expenseGroup, setExpenseGroup] = useState('category')
  const canExport = hasPermission('reports.export')
  const meta = reports.find((r) => r.key === selected)!
  const allowed = !meta.permission || hasPermission(meta.permission)
  const availableFilters = useMemo<FilterKind[]>(() => meta.filters ?? [], [meta])

  const filterOptions = useQuery<{ data: FilterOptions }>({
    queryKey: ['report-filter-options'],
    queryFn: () => apiClient.get<{ data: FilterOptions }>('/api/v1/reports/filter-options'),
    enabled: allowed && availableFilters.length > 0,
    staleTime: 60_000,
  })

  const queryString = useMemo(() => {
    const p = new URLSearchParams()
    const includes = (kind: FilterKind) => availableFilters.includes(kind)
    if (includes('date')) {
      if (filters.from) p.set('from', filters.from)
      if (filters.to) p.set('to', filters.to)
    }
    if (includes('customer') && filters.customer_id) p.set('customer_id', filters.customer_id)
    if (includes('salesman') && filters.salesman_id) p.set('salesman_id', filters.salesman_id)
    if (includes('employee') && filters.employee_id) p.set('employee_id', filters.employee_id)
    if (includes('warehouse') && filters.warehouse_id) p.set('warehouse_id', filters.warehouse_id)
    if (includes('trip') && filters.trip_id) p.set('trip_id', filters.trip_id)
    if (includes('vehicle') && filters.vehicle_id) p.set('vehicle_id', filters.vehicle_id)
    if (includes('product') && filters.product_id) p.set('product_id', filters.product_id)
    if (includes('category') && filters.category_id) p.set('category_id', filters.category_id)
    if (includes('commissionStatus') && filters.status) p.set('status', filters.status)
    if (includes('expenseStatus') && filters.status) p.set('status', filters.status)
    if (includes('expenseGroup')) p.set('group_by', expenseGroup)
    if (includes('dimension')) p.set('dimension', dimension)
    return p.toString()
  }, [availableFilters, dimension, expenseGroup, filters])

  const endpoint = useMemo(() => {
    if (meta.needsId === 'customer') return entityId ? `/api/v1/reports/customer-statement/${entityId}` : null
    if (meta.needsId === 'supplier') return entityId ? `/api/v1/reports/supplier-statement/${entityId}` : null
    const suffix = queryString ? `?${queryString}` : ''
    return `/api/v1/reports/${selected}${suffix}`
  }, [meta, selected, entityId, queryString])

  const { data, isLoading, error } = useQuery<{ data: unknown }>({
    queryKey: ['reports', selected, entityId, queryString],
    queryFn: () => apiClient.get<{ data: unknown }>(endpoint!),
    enabled: !!endpoint && allowed,
  })

  const rows = useMemo<Array<Record<string, unknown>>>(() => {
    const d = data?.data
    if (!d) return []
    if (Array.isArray(d)) return d as Array<Record<string, unknown>>
    if (typeof d === 'object') {
      const obj = d as Record<string, unknown>
      const listKey = ['invoices', 'balances', 'customers', 'suppliers', 'rows', 'accounts', 'purchase_list', 'payments_list', 'sales_returns', 'purchase_returns'].find((k) => Array.isArray(obj[k]))
      if (listKey) return obj[listKey] as Array<Record<string, unknown>>
      return [obj]
    }
    return []
  }, [data])

  const summary = useMemo<Record<string, unknown> | null>(() => {
    const d = data?.data
    if (!d || Array.isArray(d) || typeof d !== 'object') return null
    const obj = d as Record<string, unknown>
    const entries = Object.entries(obj).filter(([, v]) => !Array.isArray(v) && typeof v !== 'object')
    return entries.length ? Object.fromEntries(entries) : null
  }, [data])

  const onExport = async () => {
    setExportError(null)
    setExporting(true)
    try { await downloadExport(selected, queryString) } catch (e) { setExportError((e as Error).message) } finally { setExporting(false) }
  }

  const qc = useQueryClient()
  const canClosePeriod = hasPermission('accounting.close_period')
  const canPostJournal = hasPermission('accounting.post')
  const [closeDate, setCloseDate] = useState('')
  const [openDate, setOpenDate] = useState('')
  const [openMemo, setOpenMemo] = useState('Opening balances')
  const [openDebitAccount, setOpenDebitAccount] = useState('')
  const [openCreditAccount, setOpenCreditAccount] = useState('')
  const [openAmount, setOpenAmount] = useState('')
  const periodStatus = useQuery<any>({ queryKey: ['period-status'], queryFn: () => apiClient.get<any>('/api/v1/accounting/period-status'), enabled: hasPermission('accounting.view') })
  const closePeriod = useMutation({ mutationFn: () => apiClient.post('/api/v1/accounting/period-close', { closed_through: closeDate }), onSuccess: () => qc.invalidateQueries({ queryKey: ['period-status'] }) })
  const openPeriod = useMutation({ mutationFn: () => apiClient.post('/api/v1/accounting/period-open', { closed_through: openDate || null }), onSuccess: () => qc.invalidateQueries({ queryKey: ['period-status'] }) })
  const postOpening = useMutation({
    mutationFn: () => apiClient.post('/api/v1/accounting/opening-journal', {
      entry_date: openDate || new Date().toISOString().slice(0, 10),
      memo: openMemo,
      lines: [
        { account_id: Number(openDebitAccount), debit: Number(openAmount), credit: 0 },
        { account_id: Number(openCreditAccount), debit: 0, credit: Number(openAmount) },
      ],
    }),
    onSuccess: () => { setOpenAmount('') },
  })

  return (
    <AppShell>
      <div className="space-y-6 print:space-y-4">
        <PageHeader eyebrow="Analytics" title="Reports" description="Real ledger-derived reports, statements, and financial reporting. Export CSV or print the current view."
          actions={<div className="flex gap-2 print:hidden">
            {canExport && meta.exportable && <Button variant="secondary" onClick={onExport} disabled={exporting} isLoading={exporting}><Download className="h-4 w-4" /> Export CSV</Button>}
            <Button variant="secondary" onClick={() => {
              if (meta.needsId && entityId) {
                void apiClient.openPrint(`/api/v1/print/${meta.needsId === 'customer' ? 'customer-statement' : 'supplier-statement'}/${entityId}${queryString ? `?${queryString}` : ''}`)
                return
              }
              void apiClient.openPrint(`/api/v1/print/reports/${selected}${queryString ? `?${queryString}` : ''}`)
            }}><Printer className="h-4 w-4" /> Print / PDF</Button>
          </div>}
        />
        <div className="flex flex-wrap gap-2 print:hidden">
          {reports.map((r) => (
            <button key={r.key} type="button" onClick={() => setSelected(r.key)} className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${selected === r.key ? 'border-chili/30 bg-chili/10 text-chili' : 'border-line bg-surface text-muted hover:text-ink'}`}>
              {r.label}
            </button>
          ))}
        </div>
        {availableFilters.length > 0 && (
          <Card className="print:hidden">
            <CardContent className="space-y-3 p-4">
              <div className="flex flex-wrap items-center gap-3">
                <span className="text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">Filters</span>
                <Button variant="ghost" size="sm" onClick={() => setFilters({ ...emptyFilters })}>Clear</Button>
                {filterOptions.isFetching && <span className="text-xs text-muted">Loading options…</span>}
              </div>
              <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                {availableFilters.includes('date') && (
                  <>
                    <Input label="From date" type="date" value={filters.from} onChange={(e) => setFilters({ ...filters, from: e.target.value })} />
                    <Input label="To date" type="date" value={filters.to} onChange={(e) => setFilters({ ...filters, to: e.target.value })} />
                  </>
                )}
                {availableFilters.includes('dimension') && (
                  <FilterSelect label="Group by" value={dimension} onChange={setDimension}>
                    {DIMENSIONS.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('customer') && (
                  <FilterSelect label="Customer" value={filters.customer_id} onChange={(v) => setFilters({ ...filters, customer_id: v })}>
                    <option value="">All customers</option>
                    {(filterOptions.data?.data.customers ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('salesman') && (
                  <FilterSelect label="Salesman" value={filters.salesman_id} onChange={(v) => setFilters({ ...filters, salesman_id: v })}>
                    <option value="">All salesmen</option>
                    {(filterOptions.data?.data.salesmen ?? []).map((s) => <option key={s.id} value={s.id}>{s.name}{s.employee_no ? ` (${s.employee_no})` : ''}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('employee') && (
                  <FilterSelect label="Employee" value={filters.employee_id} onChange={(v) => setFilters({ ...filters, employee_id: v })}>
                    <option value="">All employees</option>
                    {(filterOptions.data?.data.salesmen ?? []).map((s) => <option key={s.id} value={s.id}>{s.name}{s.employee_no ? ` (${s.employee_no})` : ''}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('warehouse') && (
                  <FilterSelect label="Warehouse" value={filters.warehouse_id} onChange={(v) => setFilters({ ...filters, warehouse_id: v })}>
                    <option value="">All warehouses</option>
                    {(filterOptions.data?.data.warehouses ?? []).map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('trip') && (
                  <FilterSelect label="Trip" value={filters.trip_id} onChange={(v) => setFilters({ ...filters, trip_id: v })}>
                    <option value="">All trips</option>
                    {(filterOptions.data?.data.trips ?? []).map((t) => <option key={t.id} value={t.id}>{t.trip_no}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('vehicle') && (
                  <FilterSelect label="Vehicle" value={filters.vehicle_id} onChange={(v) => setFilters({ ...filters, vehicle_id: v })}>
                    <option value="">All vehicles</option>
                    {(filterOptions.data?.data.vehicles ?? []).map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('product') && (
                  <FilterSelect label="Product" value={filters.product_id} onChange={(v) => setFilters({ ...filters, product_id: v })}>
                    <option value="">All products</option>
                    {(filterOptions.data?.data.products ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('category') && (
                  <FilterSelect label="Category" value={filters.category_id} onChange={(v) => setFilters({ ...filters, category_id: v })}>
                    <option value="">All categories</option>
                    {(filterOptions.data?.data.categories ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                  </FilterSelect>
                )}
                {availableFilters.includes('commissionStatus') && (
                  <FilterSelect label="Status" value={filters.status} onChange={(v) => setFilters({ ...filters, status: v })}>
                    <option value="">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="earned">Earned</option>
                    <option value="approved">Approved</option>
                    <option value="paid">Paid</option>
                  </FilterSelect>
                )}
                {availableFilters.includes('expenseStatus') && (
                  <FilterSelect label="Status" value={filters.status} onChange={(v) => setFilters({ ...filters, status: v })}>
                    <option value="">Approved & paid</option>
                    <option value="approved">Approved</option>
                    <option value="paid">Paid</option>
                    <option value="draft">Draft</option>
                  </FilterSelect>
                )}
                {availableFilters.includes('expenseGroup') && (
                  <FilterSelect label="Group by" value={expenseGroup} onChange={setExpenseGroup}>
                    <option value="category">Category</option>
                    <option value="month">Month</option>
                  </FilterSelect>
                )}
              </div>
              {filterOptions.error && <p className="text-xs text-danger">{(filterOptions.error as Error).message}</p>}
            </CardContent>
          </Card>
        )}
        {meta.needsId && (
          <div className="flex gap-2 items-end print:hidden">
            <div className="max-w-xs flex-1">
              <AsyncSelect
                label={meta.needsId === 'customer' ? 'Customer' : 'Supplier'}
                value={entityId}
                onChange={setEntityId}
                endpoint={meta.needsId === 'customer' ? '/api/v1/customers' : '/api/v1/suppliers'}
                mapOption={(item: any) => ({ id: item.id, label: item.name, sublabel: item.phone || item.business_name || undefined })}
              />
            </div>
            {entityId && <Button variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/${meta.needsId === 'customer' ? 'customer-statement' : 'supplier-statement'}/${entityId}`)}>Print statement</Button>}
          </div>
        )}
        {exportError && <Alert variant="destructive" title="Export failed">{exportError}</Alert>}
        {hasPermission('accounting.view') && (
          <Card className="print:hidden">
            <CardHeader>
              <CardTitle>Period close & opening journal</CardTitle>
              <CardDescription>Conservative accounting controls. Posting on or before the closed-through date is blocked. Opening journals post balanced entries.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <p className="text-sm text-muted">Closed through: <span className="font-semibold text-ink">{periodStatus.data?.data?.period_closed_through ?? 'Not set'}</span></p>
              {canClosePeriod && (
                <div className="grid gap-2 sm:grid-cols-3 items-end">
                  <Input label="Close through date" type="date" value={closeDate} onChange={(e) => setCloseDate(e.target.value)} />
                  <Button onClick={() => closePeriod.mutate()} disabled={!closeDate} isLoading={closePeriod.isPending}>Close period</Button>
                  <div className="flex gap-2 items-end">
                    <Input label="Reopen/set closed-through (optional)" type="date" value={openDate} onChange={(e) => setOpenDate(e.target.value)} />
                    <Button variant="secondary" onClick={() => openPeriod.mutate()} isLoading={openPeriod.isPending}>Update/Open</Button>
                  </div>
                  {closePeriod.error && <p className="text-xs text-danger sm:col-span-3">{(closePeriod.error as Error).message}</p>}
                  {openPeriod.error && <p className="text-xs text-danger sm:col-span-3">{(openPeriod.error as Error).message}</p>}
                </div>
              )}
              {canPostJournal && (
                <div className="grid gap-2 sm:grid-cols-3 items-end border-t border-line pt-4">
                  <div className="sm:col-span-3 text-xs font-semibold uppercase tracking-wide text-muted">Opening journal (balanced)</div>
                  <Input label="Entry date" type="date" value={openDate} onChange={(e) => setOpenDate(e.target.value)} />
                  <Input label="Memo" value={openMemo} onChange={(e) => setOpenMemo(e.target.value)} />
                  <Input label="Amount" type="number" value={openAmount} onChange={(e) => setOpenAmount(e.target.value)} />
                  <AsyncSelect label="Debit account" value={openDebitAccount} onChange={setOpenDebitAccount} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}`, sublabel: a.type })} />
                  <AsyncSelect label="Credit account" value={openCreditAccount} onChange={setOpenCreditAccount} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}`, sublabel: a.type })} />
                  <Button onClick={() => postOpening.mutate()} disabled={!openDebitAccount || !openCreditAccount || !openAmount} isLoading={postOpening.isPending}>Post opening journal</Button>
                  {postOpening.error && <p className="text-xs text-danger sm:col-span-3">{(postOpening.error as Error).message}</p>}
                  {postOpening.isSuccess && <p className="text-xs text-success sm:col-span-3">Opening journal posted.</p>}
                </div>
              )}
            </CardContent>
          </Card>
        )}
        {!allowed && <Alert variant="info" title="Permission required">You need `{meta.permission}` to view this report.</Alert>}
        {error && allowed && <Alert variant="destructive" title="Unable to load report">{(error as Error).message}</Alert>}
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center gap-2"><CardTitle>{meta.label}</CardTitle><Badge variant="secondary">Live data</Badge>{selected === 'employees' && <Badge variant="warning">BD-004 pending</Badge>}</div>
            <CardDescription>{meta.description}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="hidden print:block border-b border-line pb-2 mb-2">
              <p className="text-base font-semibold text-ink">SpiceRoute — {meta.label}</p>
              <p className="text-xs text-muted">{filters.from || filters.to ? `Period: ${filters.from || '...'} to ${filters.to || '...'}` : 'Current report view'}{entityId ? ` | ${meta.needsId} ID: ${entityId}` : ''}</p>
            </div>
            {isLoading && <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading report...</div>}
            {summary && <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{Object.entries(summary).map(([k, v]) => <div key={k} className="rounded-lg border border-line bg-cream/50 px-3 py-2"><p className="text-[10px] font-semibold uppercase tracking-wide text-muted">{k.replaceAll('_', ' ')}</p><p className="mt-1 text-sm font-semibold text-ink">{fmt(v)}</p></div>)}</div>}
            {!isLoading && allowed && endpoint && <Table rows={rows} />}
            {meta.needsId && !entityId && <p className="text-sm text-muted">Enter a {meta.needsId} ID to load the statement.</p>}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
