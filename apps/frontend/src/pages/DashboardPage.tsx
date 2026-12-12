import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Activity, ArrowRight, Banknote, Boxes, CircleDollarSign, Landmark, ReceiptText, Truck, Wallet } from 'lucide-react'
import { AppShell } from '../components/layout/AppShell'
import { Alert } from '../components/ui/Alert'
import { Badge } from '../components/ui/Badge'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../components/ui/Card'
import { Spinner } from '../components/ui/Spinner'
import { Input } from '../components/ui/Input'
import { useAuth } from '../features/auth/useAuth'
import { apiClient, ApiError } from '../lib/api/client'

interface DashboardData {
  sales_total: number
  sales_count: number
  collected: number
  receivables: number
  payables: number
  inventory_value: number
  cash_bank: number
  open_trips: number
}

function MetricCard({ icon: Icon, label, value, detail }: { icon: typeof Activity; label: string; value: string; detail: string }) {
  return (
    <Card>
      <CardContent className="flex items-start gap-3 p-4">
        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-saffron-soft text-[#8a5207] ring-1 ring-inset ring-saffron/20">
          <Icon className="h-5 w-5" strokeWidth={1.9} />
        </span>
        <div className="min-w-0">
          <p className="text-[10px] font-semibold uppercase tracking-[0.14em] text-muted">{label}</p>
          <p className="mt-0.5 text-lg font-semibold text-ink">{value}</p>
          <p className="text-[11px] text-muted">{detail}</p>
        </div>
      </CardContent>
    </Card>
  )
}

function fmtMoney(n: number | undefined) {
  return `PKR ${Number(n ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

export function DashboardPage() {
  const { user, hasPermission } = useAuth()
  const canViewReports = hasPermission('reports.view')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')

  const { data, isLoading, error } = useQuery<{ data: DashboardData }>({
    queryKey: ['reports', 'dashboard', from, to],
    queryFn: () => {
      const p = new URLSearchParams()
      if (from) p.set('from', from)
      if (to) p.set('to', to)
      const qs = p.toString()
      return apiClient.get<{ data: DashboardData }>(`/api/v1/reports/dashboard${qs ? `?${qs}` : ''}`)
    },
    enabled: canViewReports,
  })

  const d = data?.data
  const firstName = user?.name?.split(' ')[0] ?? 'there'
  const forbidden = error instanceof ApiError && error.status === 403

  return (
    <AppShell>
      <div className="space-y-6">
        <section className="relative overflow-hidden rounded-card border border-ink-soft bg-ink px-6 py-7 text-cream shadow-panel sm:px-8">
          <div className="absolute inset-0 bg-paper opacity-60" aria-hidden="true" />
          <div className="relative flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
              <Badge variant="default">Executive dashboard</Badge>
              <h1 className="mt-3 font-display text-3xl font-semibold tracking-tight text-cream sm:text-4xl">
                Welcome back, {firstName}.
              </h1>
              <p className="mt-2 max-w-2xl text-sm text-cream/65">
                Live business signals derived from posted sales, inventory, payments, and finance records. No placeholder metrics.
              </p>
            </div>
            <div className="flex flex-col gap-2">
              <div className="flex gap-2">
                {canViewReports && (
                  <Link to="/reports" className="inline-flex items-center gap-1 rounded-lg bg-saffron px-3 py-2 text-xs font-semibold text-ink">
                    View reports <ArrowRight className="h-3.5 w-3.5" />
                  </Link>
                )}
                <Link to="/notifications" className="inline-flex items-center gap-1 rounded-lg border border-cream/20 px-3 py-2 text-xs font-semibold text-cream/90">
                  Notifications
                </Link>
              </div>
              <div className="grid grid-cols-2 gap-2 max-w-xs">
                <Input label="From" type="date" value={from} onChange={e => setFrom(e.target.value)} />
                <Input label="To" type="date" value={to} onChange={e => setTo(e.target.value)} />
              </div>
            </div>
          </div>
        </section>

        {canViewReports && isLoading && (
          <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading dashboard...</div>
        )}
        {canViewReports && error && !forbidden && (
          <Alert variant="destructive" title="Unable to load dashboard">{(error as Error).message}</Alert>
        )}
        {(!canViewReports || forbidden) && (
          <Alert variant="info" title="Limited dashboard access">
            Your account does not have `reports.view`. Ask an administrator for report access to see executive metrics.
          </Alert>
        )}

        {d && (
          <>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              <MetricCard icon={CircleDollarSign} label="Sales total" value={fmtMoney(d.sales_total)} detail={`${d.sales_count} confirmed invoices`} />
              <MetricCard icon={Wallet} label="Collected" value={fmtMoney(d.collected)} detail="Confirmed customer payments" />
              <MetricCard icon={ReceiptText} label="Receivables" value={fmtMoney(d.receivables)} detail="Outstanding customer balances" />
              <MetricCard icon={Banknote} label="Payables" value={fmtMoney(d.payables)} detail="Outstanding supplier balances" />
              <MetricCard icon={Boxes} label="Inventory value" value={fmtMoney(d.inventory_value)} detail="Qty × average cost" />
              <MetricCard icon={Landmark} label="Cash / bank" value={fmtMoney(d.cash_bank)} detail="Posted journal net cash/bank" />
              <MetricCard icon={Truck} label="Open trips" value={String(d.open_trips ?? 0)} detail="Trips not completed/cancelled" />
              <MetricCard icon={Activity} label="Overall position" value={fmtMoney((d.cash_bank ?? 0) + (d.receivables ?? 0) + (d.inventory_value ?? 0) - (d.payables ?? 0))} detail="Cash+receivables+inventory-payables" />
            </div>

            <Card>
              <CardHeader>
                <CardTitle>Business answers</CardTitle>
                <CardDescription>Key PRD success-criteria questions answered from live data.</CardDescription>
              </CardHeader>
              <CardContent className="grid gap-2 sm:grid-cols-2">
                {[
                  ['How much inventory do we own, and where?', `${fmtMoney(d.inventory_value)} across tracked locations.`],
                  ['Which distributors/customers owe us money?', `${fmtMoney(d.receivables)} outstanding receivables.`],
                  ['How much did we sell?', `${fmtMoney(d.sales_total)} in confirmed sales.`],
                  ['How much was collected / outstanding?', `${fmtMoney(d.collected)} collected; ${fmtMoney(d.receivables)} outstanding.`],
                  ['What cash/bank balances do we hold?', `${fmtMoney(d.cash_bank)} posted cash/bank position.`],
                  ['What is our overall position?', `${fmtMoney((d.cash_bank ?? 0) + (d.receivables ?? 0) + (d.inventory_value ?? 0) - (d.payables ?? 0))} simple net position.`],
                ].map(([q, a]) => (
                  <div key={q} className="rounded-lg border border-line bg-cream/50 px-3 py-3">
                    <p className="text-xs font-semibold text-ink">{q}</p>
                    <p className="mt-1 text-xs text-muted">{a}</p>
                  </div>
                ))}
              </CardContent>
            </Card>
          </>
        )}
      </div>
    </AppShell>
  )
}
