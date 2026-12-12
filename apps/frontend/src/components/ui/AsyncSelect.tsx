import { useEffect, useMemo, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { cn } from '../../lib/utils'
import { apiClient } from '../../lib/api/client'

type Option = { id: number | string; label: string; sublabel?: string; raw?: unknown }

interface AsyncSelectProps {
  label?: string
  value: string | number | ''
  onChange: (value: string) => void
  endpoint: string
  placeholder?: string
  mapOption: (item: any) => Option
  disabled?: boolean
  error?: string
  params?: Record<string, string | number | undefined>
  allowEmpty?: boolean
}

export function AsyncSelect({
  label,
  value,
  onChange,
  endpoint,
  placeholder = 'Search...',
  mapOption,
  disabled,
  error,
  params,
  allowEmpty = true,
}: AsyncSelectProps) {
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [debounced, setDebounced] = useState('')
  const wrapRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const t = setTimeout(() => setDebounced(query.trim()), 250)
    return () => clearTimeout(t)
  }, [query])

  useEffect(() => {
    const onDoc = (e: MouseEvent) => {
      if (!wrapRef.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', onDoc)
    return () => document.removeEventListener('mousedown', onDoc)
  }, [])

  const searchParams = useMemo(() => {
    const p = new URLSearchParams()
    if (debounced) p.set('search', debounced)
    p.set('per_page', '20')
    for (const [k, v] of Object.entries(params ?? {})) {
      if (v !== undefined && v !== '') p.set(k, String(v))
    }
    const qs = p.toString()
    return qs ? `${endpoint}?${qs}` : endpoint
  }, [endpoint, debounced, params])

  const { data, isFetching } = useQuery<any>({
    queryKey: ['async-select', searchParams],
    queryFn: () => apiClient.get<any>(searchParams),
    enabled: open,
    staleTime: 10_000,
  })

  const options: Option[] = useMemo(() => {
    const raw = Array.isArray(data?.data) ? data.data : Array.isArray(data) ? data : data?.data?.data ?? []
    return raw.map(mapOption)
  }, [data, mapOption])

  // Resolve selected label when closed
  const { data: selectedData } = useQuery<any>({
    queryKey: ['async-select-selected', endpoint, String(value)],
    queryFn: async () => {
      // Try fetching by listing and finding; simple and compatible.
      const res = await apiClient.get<any>(endpoint.includes('?') ? `${endpoint}&per_page=50` : `${endpoint}?per_page=50`)
      const raw = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : res?.data?.data ?? []
      return raw.find((i: any) => String(mapOption(i).id) === String(value)) ?? null
    },
    enabled: !!value && !open,
    staleTime: 30_000,
  })

  const selectedLabel = useMemo(() => {
    if (!value) return ''
    if (selectedData) return mapOption(selectedData).label
    const inList = options.find((o) => String(o.id) === String(value))
    return inList?.label ?? `#${value}`
  }, [value, selectedData, options, mapOption])

  return (
    <div className="w-full space-y-1.5 text-left" ref={wrapRef}>
      {label && <label className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">{label}</label>}
      <div className="relative">
        <input
          type="text"
          disabled={disabled}
          className={cn(
            'w-full rounded-lg border bg-surface px-3.5 py-2.5 text-sm text-body transition-colors placeholder:text-muted/60 focus:outline-none focus:ring-2 disabled:bg-cream disabled:opacity-60',
            error ? 'border-danger focus:border-danger focus:ring-danger/25' : 'border-line hover:border-line-strong focus:border-saffron focus:ring-saffron/25'
          )}
          placeholder={value && !open ? selectedLabel : placeholder}
          value={open ? query : (value ? selectedLabel : query)}
          onFocus={() => { setOpen(true); setQuery('') }}
          onChange={(e) => { setQuery(e.target.value); if (!open) setOpen(true) }}
        />
        {value && allowEmpty && !disabled && (
          <button type="button" className="absolute right-2 top-1/2 -translate-y-1/2 text-xs text-muted hover:text-ink" onClick={() => { onChange(''); setQuery(''); }}>
            ×
          </button>
        )}
        {open && (
          <div className="absolute z-30 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-line bg-surface shadow-lg">
            {isFetching && <div className="px-3 py-2 text-xs text-muted">Searching...</div>}
            {!isFetching && options.length === 0 && <div className="px-3 py-2 text-xs text-muted">No results</div>}
            {options.map((opt) => (
              <button
                type="button"
                key={String(opt.id)}
                className={cn('block w-full px-3 py-2 text-left text-sm hover:bg-cream', String(opt.id) === String(value) && 'bg-chili/5 text-chili')}
                onClick={() => { onChange(String(opt.id)); setOpen(false); setQuery('') }}
              >
                <div className="font-medium">{opt.label}</div>
                {opt.sublabel && <div className="text-[11px] text-muted">{opt.sublabel}</div>}
              </button>
            ))}
          </div>
        )}
      </div>
      {error && <p className="text-xs font-medium text-danger">{error}</p>}
    </div>
  )
}
