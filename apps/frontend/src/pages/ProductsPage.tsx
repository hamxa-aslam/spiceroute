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

type VariantForm = { name: string; sku: string; stock_unit_id: string; reorder_level: string; cost_price: string; minimum_selling_price: string; standard_selling_price: string; is_active: boolean }
const emptyVariant = (): VariantForm => ({ name: '', sku: '', stock_unit_id: '', reorder_level: '', cost_price: '0', minimum_selling_price: '0', standard_selling_price: '0', is_active: true })

export function ProductsPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canCreate = hasPermission('products.create')
  const canUpdate = hasPermission('products.update')
  const [search, setSearch] = useState('')
  const [form, setForm] = useState({ name: '', sku: '', category_id: '', base_unit_id: '', brand: '', description: '', track_batch: false, track_expiry: false })
  const [variants, setVariants] = useState<VariantForm[]>([emptyVariant()])
  const [detailId, setDetailId] = useState<number | null>(null)
  const [editVariantId, setEditVariantId] = useState<number | null>(null)
  const [variantEdit, setVariantEdit] = useState<VariantForm>(emptyVariant())
  const [newVariant, setNewVariant] = useState<VariantForm>(emptyVariant())
  const [imgFile, setImgFile] = useState<File | null>(null)
  const [imgAlt, setImgAlt] = useState('')
  const [editProduct, setEditProduct] = useState<any | null>(null)

  const { data, isLoading, error } = useQuery<any>({
    queryKey: ['products', search],
    queryFn: () => apiClient.get<any>(`/api/v1/products${search ? `?search=${encodeURIComponent(search)}` : ''}`),
  })
  const products: any[] = data?.data ?? []

  const detail = useQuery<any>({
    queryKey: ['product', detailId],
    queryFn: () => apiClient.get<any>(`/api/v1/products/${detailId}`),
    enabled: !!detailId,
  })
  const p = detail.data?.data

  const refresh = () => { qc.invalidateQueries({ queryKey: ['products'] }); if (detailId) qc.invalidateQueries({ queryKey: ['product', detailId] }) }

  const create = useMutation({
    mutationFn: () => apiClient.post('/api/v1/products', {
      name: form.name, sku: form.sku || undefined, category_id: form.category_id ? Number(form.category_id) : undefined,
      base_unit_id: form.base_unit_id ? Number(form.base_unit_id) : undefined, brand: form.brand || undefined,
      description: form.description || undefined, track_batch: form.track_batch, track_expiry: form.track_expiry,
      variants: variants.filter(v => v.name && v.sku).map(v => ({
        name: v.name, sku: v.sku, stock_unit_id: Number(v.stock_unit_id || form.base_unit_id), is_active: v.is_active,
        reorder_level: v.reorder_level === '' ? undefined : Number(v.reorder_level),
        cost_price: Number(v.cost_price || 0), minimum_selling_price: Number(v.minimum_selling_price || 0), standard_selling_price: Number(v.standard_selling_price || 0), pack_size: Number((v as any).pack_size || 1),
      })),
    }),
    onSuccess: () => { refresh(); setForm({ name: '', sku: '', category_id: '', base_unit_id: '', brand: '', description: '', track_batch: false, track_expiry: false }); setVariants([emptyVariant()]) },
  })

  const addVariant = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/products/${detailId}/variants`, {
      name: newVariant.name, sku: newVariant.sku, stock_unit_id: Number(newVariant.stock_unit_id || p?.base_unit_id), is_active: newVariant.is_active,
      reorder_level: newVariant.reorder_level === '' ? undefined : Number(newVariant.reorder_level),
      cost_price: Number(newVariant.cost_price || 0), minimum_selling_price: Number(newVariant.minimum_selling_price || 0), standard_selling_price: Number(newVariant.standard_selling_price || 0), pack_size: Number((newVariant as any).pack_size || 1),
    }),
    onSuccess: () => { setNewVariant(emptyVariant()); refresh() },
  })

  const saveVariant = useMutation({
    mutationFn: () => apiClient.patch(`/api/v1/products/${detailId}/variants/${editVariantId}`, {
      name: variantEdit.name, sku: variantEdit.sku, stock_unit_id: Number(variantEdit.stock_unit_id), is_active: variantEdit.is_active,
      reorder_level: variantEdit.reorder_level === '' ? null : Number(variantEdit.reorder_level),
      cost_price: Number(variantEdit.cost_price || 0), minimum_selling_price: Number(variantEdit.minimum_selling_price || 0), standard_selling_price: Number(variantEdit.standard_selling_price || 0), pack_size: Number((variantEdit as any).pack_size || 1),
    }),
    onSuccess: () => { setEditVariantId(null); refresh() },
  })

  const deleteVariant = useMutation({
    mutationFn: (id: number) => apiClient.delete(`/api/v1/products/${detailId}/variants/${id}`),
    onSuccess: () => refresh(),
  })

  const uploadImage = useMutation({
    mutationFn: async () => {
      if (!detailId || !imgFile) throw new Error('Select an image')
      const fd = new FormData(); fd.append('image', imgFile); if (imgAlt) fd.append('alt_text', imgAlt)
      return apiClient.post(`/api/v1/products/${detailId}/images`, fd)
    },
    onSuccess: () => { setImgFile(null); setImgAlt(''); refresh() },
  })
  const setPrimary = useMutation({ mutationFn: (imageId: number) => apiClient.patch(`/api/v1/products/${detailId}/images/${imageId}`, { is_primary: true }), onSuccess: () => refresh() })
  const deleteImage = useMutation({ mutationFn: (imageId: number) => apiClient.delete(`/api/v1/products/${detailId}/images/${imageId}`), onSuccess: () => refresh() })

  const saveProduct = useMutation({
    mutationFn: () => apiClient.patch(`/api/v1/products/${detailId}`, {
      name: editProduct.name,
      sku: editProduct.sku || undefined,
      brand: editProduct.brand || undefined,
      description: editProduct.description || undefined,
      is_active: !!editProduct.is_active,
      track_batch: !!editProduct.track_batch,
      track_expiry: !!editProduct.track_expiry,
      shelf_life_days: editProduct.shelf_life_days === '' ? null : Number(editProduct.shelf_life_days),
    }),
    onSuccess: () => { setEditProduct(null); refresh() },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Catalogue" title="Products" description="Manage products, variants, pricing, and images. Batch/expiry flags are tracked per product; repackaging remains blocked (BD-015)." />

        {canCreate && (
          <Card>
            <CardHeader><CardTitle>Create product</CardTitle></CardHeader>
            <CardContent className="space-y-4">
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Input label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} required />
                <Input label="SKU" value={form.sku} onChange={e => setForm({ ...form, sku: e.target.value })} />
                <Input label="Brand" value={form.brand} onChange={e => setForm({ ...form, brand: e.target.value })} />
                <AsyncSelect label="Category" value={form.category_id} onChange={v => setForm({ ...form, category_id: v })} endpoint="/api/v1/categories" mapOption={(c: any) => ({ id: c.id, label: c.name })} />
                <AsyncSelect label="Base unit" value={form.base_unit_id} onChange={v => setForm({ ...form, base_unit_id: v })} endpoint="/api/v1/units" mapOption={(u: any) => ({ id: u.id, label: `${u.name} (${u.symbol})` })} />
                <Input label="Description" value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} />
              </div>
              <div className="flex gap-4 text-sm"><label className="flex items-center gap-2"><input type="checkbox" checked={form.track_batch} onChange={e => setForm({ ...form, track_batch: e.target.checked })} /> Track batch</label><label className="flex items-center gap-2"><input type="checkbox" checked={form.track_expiry} onChange={e => setForm({ ...form, track_expiry: e.target.checked })} /> Track expiry</label></div>
              <div className="space-y-2">
                <div className="flex items-center justify-between"><p className="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Variants</p><Button size="sm" variant="secondary" onClick={() => setVariants([...variants, emptyVariant()])}>Add variant</Button></div>
                {variants.map((v, idx) => (
                  <div key={idx} className="grid gap-2 rounded border border-line p-3 sm:grid-cols-6">
                    <Input label="Name" value={v.name} onChange={e => { const n=[...variants]; n[idx]={...v,name:e.target.value}; setVariants(n) }} />
                    <Input label="SKU" value={v.sku} onChange={e => { const n=[...variants]; n[idx]={...v,sku:e.target.value}; setVariants(n) }} />
                    <AsyncSelect label="Stock unit" value={v.stock_unit_id || form.base_unit_id} onChange={val => { const n=[...variants]; n[idx]={...v,stock_unit_id:val}; setVariants(n) }} endpoint="/api/v1/units" mapOption={(u: any) => ({ id: u.id, label: u.symbol || u.name })} />
                    <Input label="Cost" type="number" value={v.cost_price} onChange={e => { const n=[...variants]; n[idx]={...v,cost_price:e.target.value}; setVariants(n) }} />
                    <Input label="Sell" type="number" value={v.standard_selling_price} onChange={e => { const n=[...variants]; n[idx]={...v,standard_selling_price:e.target.value}; setVariants(n) }} />
                    <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setVariants(variants.filter((_, i) => i !== idx))} disabled={variants.length === 1}>Remove</Button></div>
                  </div>
                ))}
              </div>
              {create.error && <p className="text-xs text-danger">{(create.error as Error).message}</p>}
              <Button onClick={() => create.mutate()} disabled={!form.name || !form.base_unit_id} isLoading={create.isPending}>Create product</Button>
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader><CardTitle>Products</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <Input placeholder="Search products..." value={search} onChange={e => setSearch(e.target.value)} />
            {error && <Alert variant="destructive" title="Failed to load">{(error as Error).message}</Alert>}
            {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto">
                <table className="min-w-full text-left text-sm">
                  <thead><tr className="border-b border-line text-xs uppercase tracking-wide text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">SKU</th><th className="px-2 py-2">Category</th><th className="px-2 py-2">Variants</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead>
                  <tbody>{products.map((prod: any) => (
                    <tr key={prod.id} className="border-b border-line/60">
                      <td className="px-2 py-2"><div className="font-medium text-ink">{prod.name}</div><div className="text-xs text-muted">{prod.brand || '—'}</div></td>
                      <td className="px-2 py-2 text-xs text-muted">{prod.sku || '—'}</td>
                      <td className="px-2 py-2 text-xs">{prod.category?.name || '—'}</td>
                      <td className="px-2 py-2 text-xs">{(prod.variants || []).length}</td>
                      <td className="px-2 py-2">{prod.is_active ? <Badge variant="success">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}</td>
                      <td className="px-2 py-2"><Button size="sm" variant="secondary" onClick={() => { setDetailId(detailId === prod.id ? null : prod.id); setEditVariantId(null) }}>{detailId === prod.id ? 'Close' : 'Details'}</Button></td>
                    </tr>
                  ))}{!products.length && <tr><td className="px-2 py-4 text-muted" colSpan={6}>No products found.</td></tr>}</tbody>
                </table>
              </div>
            )}
          </CardContent>
        </Card>

        {detailId && (
          <Card>
            <CardHeader><div className="flex items-center justify-between gap-2 flex-wrap"><CardTitle>Product detail</CardTitle>{canUpdate && p && <div className="flex gap-2"><Button size="sm" variant="secondary" onClick={() => setEditProduct({ name: p.name || '', sku: p.sku || '', brand: p.brand || '', description: p.description || '', is_active: !!p.is_active, track_batch: !!p.track_batch, track_expiry: !!p.track_expiry, shelf_life_days: p.shelf_life_days ?? '' })}>Edit product</Button><Button size="sm" variant="ghost" onClick={() => { apiClient.patch(`/api/v1/products/${p.id}`, { is_active: !p.is_active }).then(() => refresh()) }}>{p.is_active ? 'Archive' : 'Activate'}</Button></div>}</div></CardHeader>
            <CardContent className="space-y-4">
              {detail.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : !p ? <p className="text-sm text-muted">Product not found.</p> : (<>
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 text-sm">
                  <div><span className="text-muted">Name:</span> <span className="font-medium">{p.name}</span></div>
                  <div><span className="text-muted">SKU:</span> {p.sku || '—'}</div>
                  <div><span className="text-muted">Category:</span> {p.category?.name || '—'}</div>
                  <div><span className="text-muted">Base unit:</span> {p.base_unit?.name || p.baseUnit?.name || p.base_unit?.symbol || p.baseUnit?.symbol || '—'}</div>
                  <div><span className="text-muted">Brand:</span> {p.brand || '—'}</div>
                  <div><span className="text-muted">Track batch:</span> {p.track_batch ? 'Yes' : 'No'}</div>
                  <div><span className="text-muted">Track expiry:</span> {p.track_expiry ? 'Yes' : 'No'}</div>
                  <div><span className="text-muted">Shelf life:</span> {p.shelf_life_days ?? '—'}</div>
                </div>
                {p.description && <p className="text-sm text-muted">{p.description}</p>}
                {editProduct && canUpdate && (
                  <div className="grid gap-2 rounded border border-line p-3 sm:grid-cols-3">
                    <Input label="Name" value={editProduct.name} onChange={e => setEditProduct({ ...editProduct, name: e.target.value })} />
                    <Input label="SKU" value={editProduct.sku} onChange={e => setEditProduct({ ...editProduct, sku: e.target.value })} />
                    <Input label="Brand" value={editProduct.brand} onChange={e => setEditProduct({ ...editProduct, brand: e.target.value })} />
                    <Input label="Description" value={editProduct.description} onChange={e => setEditProduct({ ...editProduct, description: e.target.value })} />
                    <Input label="Shelf life days" type="number" value={String(editProduct.shelf_life_days)} onChange={e => setEditProduct({ ...editProduct, shelf_life_days: e.target.value })} />
                    <div className="flex items-end gap-3 text-sm"><label className="flex items-center gap-2"><input type="checkbox" checked={!!editProduct.is_active} onChange={e => setEditProduct({ ...editProduct, is_active: e.target.checked })} /> Active</label><label className="flex items-center gap-2"><input type="checkbox" checked={!!editProduct.track_batch} onChange={e => setEditProduct({ ...editProduct, track_batch: e.target.checked })} /> Batch</label><label className="flex items-center gap-2"><input type="checkbox" checked={!!editProduct.track_expiry} onChange={e => setEditProduct({ ...editProduct, track_expiry: e.target.checked })} /> Expiry</label></div>
                    <div className="sm:col-span-3 flex gap-2"><Button size="sm" onClick={() => saveProduct.mutate()} isLoading={saveProduct.isPending}>Save product</Button><Button size="sm" variant="secondary" onClick={() => setEditProduct(null)}>Cancel</Button>{saveProduct.error && <span className="text-xs text-danger self-center">{(saveProduct.error as Error).message}</span>}</div>
                  </div>
                )}

                <div className="space-y-2">
                  <p className="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Variants</p>
                  <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">SKU</th><th className="px-2 py-2">Reorder level</th><th className="px-2 py-2">Unit</th><th className="px-2 py-2">Cost</th><th className="px-2 py-2">Sell</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                    {(p.variants || []).map((v: any) => <tr key={v.id} className="border-b border-line/60"><td className="px-2 py-2">{v.name}</td><td className="px-2 py-2">{v.sku}</td><td className="px-2 py-2">{v.reorder_level === null || v.reorder_level === undefined ? 'Not set' : Number(v.reorder_level).toFixed(3)}</td><td className="px-2 py-2">{v.stock_unit?.symbol || v.stock_unit?.name || '—'}</td><td className="px-2 py-2">{Number((v.latest_price || v.latestPrice)?.cost_price ?? 0).toFixed(2)}</td><td className="px-2 py-2">{Number((v.latest_price || v.latestPrice)?.standard_selling_price ?? 0).toFixed(2)}</td><td className="px-2 py-2">{v.is_active ? <Badge variant="success">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}</td><td className="px-2 py-2 flex gap-1">{canUpdate && <Button size="sm" variant="secondary" onClick={() => { setEditVariantId(v.id); setVariantEdit({ name: v.name, sku: v.sku, stock_unit_id: String(v.stock_unit_id || ''), reorder_level: v.reorder_level === null || v.reorder_level === undefined ? '' : String(v.reorder_level), cost_price: String((v.latest_price || v.latestPrice)?.cost_price ?? 0), minimum_selling_price: String((v.latest_price || v.latestPrice)?.minimum_selling_price ?? 0), standard_selling_price: String((v.latest_price || v.latestPrice)?.standard_selling_price ?? 0), is_active: !!v.is_active }) }}>Edit</Button>}{canUpdate && <Button size="sm" variant="destructive" onClick={() => { if (confirm('Delete variant? This is only allowed when no pricing/inventory history exists.')) deleteVariant.mutate(v.id) }}>Delete</Button>}</td></tr>)}
                  </tbody></table></div>
                  {deleteVariant.error && <p className="text-xs text-danger">{(deleteVariant.error as Error).message}</p>}
                  {editVariantId && canUpdate && (
                    <div className="grid gap-2 rounded border border-line p-3 sm:grid-cols-6">
                      <Input label="Name" value={variantEdit.name} onChange={e => setVariantEdit({ ...variantEdit, name: e.target.value })} />
                      <Input label="SKU" value={variantEdit.sku} onChange={e => setVariantEdit({ ...variantEdit, sku: e.target.value })} />
                      <AsyncSelect label="Unit" value={variantEdit.stock_unit_id} onChange={v => setVariantEdit({ ...variantEdit, stock_unit_id: v })} endpoint="/api/v1/units" mapOption={(u: any) => ({ id: u.id, label: u.symbol || u.name })} />
                      <Input label="Cost" type="number" value={variantEdit.cost_price} onChange={e => setVariantEdit({ ...variantEdit, cost_price: e.target.value })} />
                      <Input label="Min sell" type="number" value={variantEdit.minimum_selling_price} onChange={e => setVariantEdit({ ...variantEdit, minimum_selling_price: e.target.value })} />
                      <Input label="Sell" type="number" value={variantEdit.standard_selling_price} onChange={e => setVariantEdit({ ...variantEdit, standard_selling_price: e.target.value })} />
                      <Input label="Pack size" type="number" value={(variantEdit as any).pack_size ?? '1'} onChange={e => setVariantEdit({ ...variantEdit, pack_size: e.target.value } as any)} />
                      <Input label="Reorder level" type="number" value={variantEdit.reorder_level} onChange={e => setVariantEdit({ ...variantEdit, reorder_level: e.target.value })} />
                      <div className="flex items-end gap-1"><Button size="sm" onClick={() => saveVariant.mutate()} isLoading={saveVariant.isPending}>Save</Button><Button size="sm" variant="secondary" onClick={() => setEditVariantId(null)}>Cancel</Button></div>
                      <label className="sm:col-span-6 flex items-center gap-2 text-xs"><input type="checkbox" checked={variantEdit.is_active} onChange={e => setVariantEdit({ ...variantEdit, is_active: e.target.checked })} /> Active</label>
                      {saveVariant.error && <p className="sm:col-span-6 text-xs text-danger">{(saveVariant.error as Error).message}</p>}
                    </div>
                  )}
                  {canUpdate && (
                    <div className="grid gap-2 rounded border border-line p-3 sm:grid-cols-6">
                      <Input label="New variant name" value={newVariant.name} onChange={e => setNewVariant({ ...newVariant, name: e.target.value })} />
                      <Input label="SKU" value={newVariant.sku} onChange={e => setNewVariant({ ...newVariant, sku: e.target.value })} />
                      <AsyncSelect label="Unit" value={newVariant.stock_unit_id || String(p.base_unit_id || '')} onChange={v => setNewVariant({ ...newVariant, stock_unit_id: v })} endpoint="/api/v1/units" mapOption={(u: any) => ({ id: u.id, label: u.symbol || u.name })} />
                      <Input label="Cost" type="number" value={newVariant.cost_price} onChange={e => setNewVariant({ ...newVariant, cost_price: e.target.value })} />
                      <Input label="Min sell" type="number" value={newVariant.minimum_selling_price} onChange={e => setNewVariant({ ...newVariant, minimum_selling_price: e.target.value })} />
                      <Input label="Sell" type="number" value={newVariant.standard_selling_price} onChange={e => setNewVariant({ ...newVariant, standard_selling_price: e.target.value })} />
                      <Input label="Pack size" type="number" value={(newVariant as any).pack_size ?? '1'} onChange={e => setNewVariant({ ...newVariant, pack_size: e.target.value } as any)} />
                      <Input label="Reorder level" type="number" value={newVariant.reorder_level} onChange={e => setNewVariant({ ...newVariant, reorder_level: e.target.value })} />
                      <div className="flex items-end"><Button size="sm" onClick={() => addVariant.mutate()} disabled={!newVariant.name || !newVariant.sku} isLoading={addVariant.isPending}>Add variant</Button></div>
                      {addVariant.error && <p className="sm:col-span-6 text-xs text-danger">{(addVariant.error as Error).message}</p>}
                    </div>
                  )}
                </div>

                <div className="space-y-2">
                  <p className="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Price history</p>
                  <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Variant</th><th className="px-2 py-2">Effective</th><th className="px-2 py-2">Cost</th><th className="px-2 py-2">Min sell</th><th className="px-2 py-2">Standard sell</th></tr></thead><tbody>
                    {(p.variants || []).flatMap((v:any) => (v.prices || []).map((pr:any) => (
                      <tr key={`${v.id}-${pr.id}`} className="border-b border-line/60"><td className="px-2 py-2">{v.name}</td><td className="px-2 py-2">{String(pr.effective_from || '').slice(0,10) || '-'}</td><td className="px-2 py-2">{Number(pr.cost_price ?? 0).toFixed(2)}</td><td className="px-2 py-2">{Number(pr.minimum_selling_price ?? 0).toFixed(2)}</td><td className="px-2 py-2">{Number(pr.standard_selling_price ?? 0).toFixed(2)}</td></tr>
                    )))}
                    {!((p.variants || []).some((v:any) => (v.prices || []).length)) && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No price history.</td></tr>}
                  </tbody></table></div>
                </div>

                <div className="space-y-2">
                  <p className="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Images</p>
                  {canUpdate && <div className="flex flex-wrap gap-2 items-end"><Input label="Alt text" value={imgAlt} onChange={e => setImgAlt(e.target.value)} /><label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Image</span><input type="file" accept="image/*" onChange={e => setImgFile(e.target.files?.[0] || null)} className="text-xs" /></label><Button size="sm" onClick={() => uploadImage.mutate()} disabled={!imgFile} isLoading={uploadImage.isPending}>Upload</Button></div>}
                  {uploadImage.error && <p className="text-xs text-danger">{(uploadImage.error as Error).message}</p>}
                  <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {(p.images || []).map((img: any) => (
                      <div key={img.id} className="rounded border border-line p-2 space-y-2">
                        {img.url ? <img src={img.url} alt={img.alt_text || p.name} className="h-32 w-full object-cover rounded" /> : <div className="h-32 bg-surface-2 rounded" />}
                        <div className="text-xs text-muted truncate">{img.alt_text || 'No alt text'}</div>
                        <div className="flex gap-1 flex-wrap">{img.is_primary ? <Badge variant="success">Primary</Badge> : canUpdate && <Button size="sm" variant="secondary" onClick={() => setPrimary.mutate(img.id)}>Primary</Button>}{canUpdate && <Button size="sm" variant="destructive" onClick={() => deleteImage.mutate(img.id)}>Delete</Button>}</div>
                      </div>
                    ))}
                    {!(p.images || []).length && <p className="text-xs text-muted">No images.</p>}
                  </div>
                </div>
              </>)}
            </CardContent>
          </Card>
        )}
      </div>
    </AppShell>
  )
}
