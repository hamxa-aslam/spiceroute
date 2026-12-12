import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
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

export function ReceiptsPage() {
  const { hasPermission } = useAuth()
  const canView = hasPermission('payments.view')
  const [q, setQ] = useState('')
  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['payments'],
    queryFn: () => apiClient.get<any>('/api/v1/payments'),
    enabled: canView,
  })
  const rows: any[] = useMemo(() => (Array.isArray(data?.data) ? data.data : data?.data?.data ?? []), [data])
  const receipts = useMemo(() => rows.filter((p: any) => p.status === 'confirmed'), [rows])
  const filtered = useMemo(() => {
    const s = q.trim().toLowerCase()
    if (!s) return receipts
    return receipts.filter((p: any) => [p.receipt_no, p.payment_no, p.customer?.name, p.method, p.reference].some(v => String(v || '').toLowerCase().includes(s)))
  }, [receipts, q])

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Receipts" description="Read-only receipt list from confirmed customer payments. Payment entry remains in Payments (no duplicate capture)." />
        {!canView && <Alert variant="destructive" title="Access denied">You do not have permission to view receipts.</Alert>}
        <Card>
          <CardHeader><CardTitle>Customer receipts</CardTitle><div className="max-w-sm mt-2"><Input label="Search" value={q} onChange={e => setQ(e.target.value)} placeholder="Receipt, customer, method, reference" /></div></CardHeader>
          <CardContent>
            {error && <Alert variant="destructive" title="Failed to load receipts">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Receipt/Payment</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Method</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {filtered.map((p: any) => (
                  <tr key={p.id} className="border-b border-line/60">
                    <td className="px-2 py-2 font-medium">{p.receipt_no || p.payment_no || `#${p.id}`}</td>
                    <td className="px-2 py-2">{p.customer?.name || '-'}</td>
                    <td className="px-2 py-2">{String(p.received_at || p.created_at || '').slice(0,10) || '-'}</td>
                    <td className="px-2 py-2">{p.method || '-'}</td>
                    <td className="px-2 py-2">{Number(p.amount || 0).toFixed(2)}</td>
                    <td className="px-2 py-2"><Badge variant="success">{p.status}</Badge></td>
                    <td className="px-2 py-2"><div className="flex gap-1 flex-wrap"><Button size="sm" variant="secondary" onClick={() => void apiClient.openPrint(`/api/v1/print/payment-receipts/${p.id}`)}>Print receipt</Button></div></td>
                  </tr>
                ))}
                {!filtered.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No confirmed receipts found.</td></tr>}
              </tbody></table></div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}