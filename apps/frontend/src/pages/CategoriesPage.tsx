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

type Category = { id: number; name: string; slug: string; is_active: boolean; sort_order: number; parent_id?: number | null; parent?: { name: string } | null; products_count?: number }

export function CategoriesPage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canWrite = hasPermission('products.update') || hasPermission('products.create')
  const [form, setForm] = useState({ name: '', parent_id: '', sort_order: '0' })
  const [editing, setEditing] = useState<Category | null>(null)
  const [productId, setProductId] = useState('')
  const [imgAlt, setImgAlt] = useState('')
  const [imgFile, setImgFile] = useState<File | null>(null)

  const { data, isLoading, error } = useQuery<any>({ queryKey: ['categories'], queryFn: () => apiClient.get<any>('/api/v1/categories') })
  const cats: Category[] = data?.data ?? []

  const { data: prodData, refetch: refetchProd } = useQuery<any>({
    queryKey: ['product-images', productId],
    queryFn: () => apiClient.get<any>(`/api/v1/products/${productId}`),
    enabled: !!productId,
  })
  const product = prodData?.data
  const images: any[] = product?.images ?? []

  const save = useMutation({
    mutationFn: () => editing
      ? apiClient.request(`/api/v1/categories/${editing.id}`, { method: 'PATCH', body: JSON.stringify({ name: form.name, parent_id: form.parent_id ? Number(form.parent_id) : null, sort_order: Number(form.sort_order || 0) }) })
      : apiClient.post('/api/v1/categories', { name: form.name, parent_id: form.parent_id ? Number(form.parent_id) : undefined, sort_order: Number(form.sort_order || 0) }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['categories'] }); setForm({ name: '', parent_id: '', sort_order: '0' }); setEditing(null) },
  })
  const del = useMutation({
    mutationFn: (id: number) => apiClient.delete(`/api/v1/categories/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['categories'] }),
  })

  const uploadImage = useMutation({
    mutationFn: async () => {
      if (!productId || !imgFile) throw new Error('Select product and image')
      const fd = new FormData()
      fd.append('image', imgFile)
      if (imgAlt) fd.append('alt_text', imgAlt)
      return apiClient.post(`/api/v1/products/${productId}/images`, fd)
    },
    onSuccess: () => { setImgFile(null); setImgAlt(''); refetchProd(); },
  })
  const delImage = useMutation({
    mutationFn: (imageId: number) => apiClient.delete(`/api/v1/products/${productId}/images/${imageId}`),
    onSuccess: () => refetchProd(),
  })
  const setPrimary = useMutation({
    mutationFn: (imageId: number) => apiClient.request(`/api/v1/products/${productId}/images/${imageId}`, { method: 'PATCH', body: JSON.stringify({ is_primary: true }) }),
    onSuccess: () => refetchProd(),
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Catalogue" title="Categories & images" description="Manage product categories and product image uploads." />
        {error && <Alert variant="destructive" title="Failed to load categories">{(error as Error).message}</Alert>}
        <Card><CardHeader><CardTitle>{editing ? 'Edit category' : 'Create category'}</CardTitle></CardHeader><CardContent className="grid gap-2 sm:grid-cols-3">
          <Input label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
          <AsyncSelect label="Parent (optional)" value={form.parent_id} onChange={(v) => setForm({ ...form, parent_id: v })} endpoint="/api/v1/categories" mapOption={(c: any) => ({ id: c.id, label: c.name })} />
          <Input label="Sort order" value={form.sort_order} onChange={e => setForm({ ...form, sort_order: e.target.value })} />
          <div className="sm:col-span-3 flex gap-2">
            {canWrite && <Button onClick={() => save.mutate()} isLoading={save.isPending}>{editing ? 'Update' : 'Create'}</Button>}
            {editing && <Button variant="secondary" onClick={() => { setEditing(null); setForm({ name: '', parent_id: '', sort_order: '0' }) }}>Cancel</Button>}
            {save.error && <span className="text-xs text-danger self-center">{(save.error as Error).message}</span>}
          </div>
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Categories</CardTitle></CardHeader><CardContent>
          {isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Parent</th><th className="px-2 py-2">Products</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Actions</th></tr></thead><tbody>
              {cats.map(c => (
                <tr key={c.id} className="border-b border-line/60"><td className="px-2 py-2">{c.name}</td><td className="px-2 py-2">{c.parent?.name ?? '—'}</td><td className="px-2 py-2">{c.products_count ?? '—'}</td><td className="px-2 py-2"><Badge variant={c.is_active ? 'success' : 'secondary'}>{c.is_active ? 'active' : 'inactive'}</Badge></td><td className="px-2 py-2 flex gap-1">
                  {canWrite && <Button size="sm" variant="secondary" onClick={() => { setEditing(c); setForm({ name: c.name, parent_id: c.parent_id ? String(c.parent_id) : '', sort_order: String(c.sort_order ?? 0) }) }}>Edit</Button>}
                  {canWrite && <Button size="sm" variant="destructive" onClick={() => del.mutate(c.id)}>Delete</Button>}
                </td></tr>
              ))}
              {!cats.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No categories found.</td></tr>}
            </tbody></table></div>
          )}
          {del.error && <p className="mt-2 text-xs text-danger">{(del.error as Error).message}</p>}
        </CardContent></Card>

        <Card><CardHeader><CardTitle>Product image management</CardTitle></CardHeader><CardContent className="space-y-3">
          <div className="max-w-md"><AsyncSelect label="Product" value={productId} onChange={setProductId} endpoint="/api/v1/products" mapOption={(p: any) => ({ id: p.id, label: p.name, sublabel: p.sku })} /></div>
          {productId && (
            <>
              <div className="grid gap-2 sm:grid-cols-3 items-end">
                <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Image file</span><input type="file" accept="image/*" onChange={e => setImgFile(e.target.files?.[0] ?? null)} className="text-xs" /></label>
                <Input label="Alt text" value={imgAlt} onChange={e => setImgAlt(e.target.value)} />
                <div>{canWrite && <Button onClick={() => uploadImage.mutate()} isLoading={uploadImage.isPending} disabled={!imgFile}>Upload</Button>}</div>
              </div>
              {uploadImage.error && <p className="text-xs text-danger">{(uploadImage.error as Error).message}</p>}
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {images.map((img: any) => (
                  <div key={img.id} className="rounded-lg border border-line p-2 space-y-2">
                    <img src={img.url} alt={img.alt_text || 'Product image'} className="h-28 w-full rounded object-cover bg-cream" />
                    <div className="flex items-center justify-between gap-1"><span className="text-[11px] text-muted truncate">{img.is_primary ? 'Primary' : `#${img.sort_order}`}</span>
                      <div className="flex gap-1">
                        {canWrite && !img.is_primary && <Button size="sm" variant="secondary" onClick={() => setPrimary.mutate(img.id)}>Primary</Button>}
                        {canWrite && <Button size="sm" variant="destructive" onClick={() => delImage.mutate(img.id)}>Delete</Button>}
                      </div>
                    </div>
                  </div>
                ))}
                {!images.length && <p className="text-sm text-muted">No images for this product.</p>}
              </div>
            </>
          )}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
