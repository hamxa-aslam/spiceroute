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

type PriceRule = {
  id: number
  price: string
  effective_from?: string | null
  variant?: { id: number; name: string; sku?: string; product?: { name: string; sku?: string }; latest_price?: { standard_selling_price?: string } }
}

export function CustomerPricingPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManage = hasPermission('customers.update')
  const [customerId, setCustomerId] = useState('')
  const [variantId, setVariantId] = useState('')
  const [price, setPrice] = useState('')
  const [effectiveFrom, setEffectiveFrom] = useState('')

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['customer-prices', customerId],
    queryFn: () => apiClient.get<any>(`/api/v1/customers/${customerId}/prices`),
    enabled: !!customerId,
  })
  const rows: PriceRule[] = data?.data ?? []
  const historyQ = useQuery<any>({
    queryKey: ['customer-prices-history', customerId],
    queryFn: () => apiClient.get<any>(`/api/v1/customers/${customerId}/prices/history`),
    enabled: !!customerId,
  })
  const historyRows: any[] = historyQ.data?.data ?? []

  const save = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/customers/${customerId}/prices`, {
      variant_id: Number(variantId),
      price: Number(price),
      effective_from: effectiveFrom || undefined,
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['customer-prices', customerId] }); qc.invalidateQueries({ queryKey: ['customer-prices-history', customerId] }); setPrice('') },
  })
  const remove = useMutation({
    mutationFn: (id: number) => apiClient.delete(`/api/v1/customers/${customerId}/prices/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['customer-prices', customerId] }),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Sales" title="Customer pricing rules" description="Set per-customer, per-variant prices. Sales documents auto-resolve these rules before standard pricing." />
        <Card>
          <CardHeader><CardTitle>Select customer</CardTitle></CardHeader>
          <CardContent className="max-w-md">
            <AsyncSelect label="Customer" value={customerId} onChange={setCustomerId} endpoint="/api/v1/customers" mapOption={(c: any) => ({ id: c.id, label: c.name, sublabel: c.business_name || c.phone || undefined })} />
          </CardContent>
        </Card>

        {customerId && canManage && (
          <Card>
            <CardHeader><CardTitle>Add / update price rule</CardTitle></CardHeader>
            <CardContent className="grid gap-2 sm:grid-cols-4 items-end">
              <AsyncSelect label="Product variant" value={variantId} onChange={setVariantId} endpoint="/api/v1/product-variants" mapOption={(v: any) => ({ id: v.id, label: `${v.product?.name ?? 'Product'} — ${v.name}`, sublabel: v.sku })} />
              <Input label="Customer price" type="number" value={price} onChange={(e) => setPrice(e.target.value)} />
              <Input label="Effective from (optional)" type="date" value={effectiveFrom} onChange={(e) => setEffectiveFrom(e.target.value)} />
              <Button onClick={() => save.mutate()} disabled={!variantId || !price} isLoading={save.isPending}>Save rule</Button>
              {save.error && <p className="sm:col-span-4 text-xs text-danger">{(save.error as Error).message}</p>}
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader><CardTitle>Price rules</CardTitle></CardHeader>
          <CardContent>
            {!customerId && <p className="text-sm text-muted">Select a customer to view pricing rules.</p>}
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading && <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div>}
            {customerId && !isLoading && (
              <div className="overflow-x-auto">
                <table className="min-w-full text-left text-xs">
                  <thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Product</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Standard</th><th className="px-2 py-2">Customer price</th><th className="px-2 py-2">Effective</th><th className="px-2 py-2">Action</th></tr></thead>
                  <tbody>
                    {rows.map((r) => (
                      <tr key={r.id} className="border-b border-line/60">
                        <td className="px-2 py-2">{r.variant?.product?.name ?? '—'}</td>
                        <td className="px-2 py-2">{r.variant?.name ?? '—'} {r.variant?.sku ? <span className="text-muted">({r.variant.sku})</span> : null}</td>
                        <td className="px-2 py-2">{r.variant?.latest_price?.standard_selling_price ?? '—'}</td>
                        <td className="px-2 py-2"><Badge variant="secondary">{r.price}</Badge></td>
                        <td className="px-2 py-2">{r.effective_from ?? '—'}</td>
                        <td className="px-2 py-2">{canManage && <Button size="sm" variant="destructive" onClick={() => remove.mutate(r.id)} isLoading={remove.isPending}>Remove</Button>}</td>
                      </tr>
                    ))}
                    {!rows.length && <tr><td className="px-2 py-3 text-muted" colSpan={6}>No customer pricing rules.</td></tr>}
                  </tbody>
                </table>
              </div>
            )}
            {remove.error && <p className="mt-2 text-xs text-danger">{(remove.error as Error).message}</p>}
          </CardContent>
        </Card>

        {customerId && (
          <Card>
            <CardHeader><CardTitle>Negotiated price history</CardTitle></CardHeader>
            <CardContent>
              {historyQ.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
                <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">When</th><th className="px-2 py-2">Product</th><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Price</th><th className="px-2 py-2">Effective</th></tr></thead><tbody>
                  {historyRows.map((h:any) => (
                    <tr key={h.id} className="border-b border-line/60"><td className="px-2 py-2">{String(h.created_at||'').slice(0,19).replace('T',' ')}</td><td className="px-2 py-2">{h.variant?.product?.name ?? '-'}</td><td className="px-2 py-2">{h.variant?.name ?? '-'}</td><td className="px-2 py-2">{h.price}</td><td className="px-2 py-2">{h.effective_from ?? '-'}</td></tr>
                  ))}
                  {!historyRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No price history recorded yet.</td></tr>}
                </tbody></table></div>
              )}
            </CardContent>
          </Card>
        )}
      </div>
    </AppShell>
  )
}
