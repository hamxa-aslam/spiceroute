import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, AlertTriangle, CheckCircle2, Info, RefreshCw, Check, CheckCheck } from 'lucide-react'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Alert } from '../components/ui/Alert'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent } from '../components/ui/Card'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'

interface NotificationItem {
  key: string
  type: string
  severity: 'danger' | 'warning' | 'info' | 'success'
  title: string
  message: string
  entity_type: string
  entity_id: string | number
  occurred_at: string
  read: boolean
  read_at: string | null
}

interface NotificationsResponse {
  data: NotificationItem[]
  meta: { count: number; unread_count: number; generated_at: string }
}

function severityBadge(severity: NotificationItem['severity']) {
  if (severity === 'danger') return <Badge variant="destructive">Critical</Badge>
  if (severity === 'warning') return <Badge variant="warning">Warning</Badge>
  if (severity === 'success') return <Badge variant="success">Success</Badge>
  return <Badge variant="info">Info</Badge>
}

function severityIcon(severity: NotificationItem['severity']) {
  if (severity === 'danger' || severity === 'warning') return AlertTriangle
  if (severity === 'success') return CheckCircle2
  return Info
}

// Alerts are derived from live data, so the inbox refreshes on a short interval
// plus manual refresh and window focus. This keeps notifications effectively
// live in the admin app without holding a long-lived connection open.
const REFRESH_INTERVAL_MS = 20_000

export function NotificationsPage() {
  const qc = useQueryClient()
  const [filter, setFilter] = useState<'all' | 'unread'>('all')

  const { data, isLoading, error, isFetching, refetch, dataUpdatedAt } = useQuery<NotificationsResponse>({
    queryKey: ['notifications'],
    queryFn: () => apiClient.get<NotificationsResponse>('/api/v1/notifications'),
    refetchInterval: REFRESH_INTERVAL_MS,
    refetchOnWindowFocus: true,
  })

  const markRead = useMutation({
    mutationFn: (key: string) => apiClient.post('/api/v1/notifications/read', { keys: [key] }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }),
  })

  const markAllRead = useMutation({
    mutationFn: () => apiClient.post('/api/v1/notifications/read-all'),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }),
  })

  const rows = useMemo(() => {
    const all = data?.data ?? []
    return filter === 'unread' ? all.filter((item) => !item.read) : all
  }, [data, filter])

  const unreadCount = data?.meta?.unread_count ?? 0
  const lastUpdated = dataUpdatedAt ? new Date(dataUpdatedAt).toLocaleTimeString() : null

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Operations"
          title="Notifications"
          description="Operational alerts computed from live ledger, inventory, distribution and mobile-sync data. Alerts are filtered to your permissions and refresh automatically."
        />

        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant={filter === 'all' ? 'default' : 'secondary'}
            size="sm"
            onClick={() => setFilter('all')}
          >
            All ({data?.data.length ?? 0})
          </Button>
          <Button
            variant={filter === 'unread' ? 'default' : 'secondary'}
            size="sm"
            onClick={() => setFilter('unread')}
          >
            Unread ({unreadCount})
          </Button>
          <div className="ml-auto flex items-center gap-2">
            {lastUpdated && <span className="text-xs text-muted">Updated {lastUpdated}</span>}
            <Button variant="secondary" size="sm" onClick={() => refetch()} isLoading={isFetching}>
              <RefreshCw className="mr-1 h-4 w-4" /> Refresh
            </Button>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => markAllRead.mutate()}
              disabled={unreadCount === 0 || markAllRead.isPending}
            >
              <CheckCheck className="mr-1 h-4 w-4" /> Mark all read
            </Button>
          </div>
        </div>

        {markAllRead.error && (
          <Alert variant="destructive" title="Unable to mark notifications read">
            {(markAllRead.error as Error).message}
          </Alert>
        )}
        {markRead.error && (
          <Alert variant="destructive" title="Unable to update notification">
            {(markRead.error as Error).message}
          </Alert>
        )}

        {isLoading && (
          <div className="flex items-center gap-2 text-sm text-muted">
            <Spinner size="sm" /> Loading notifications...
          </div>
        )}

        {error && (
          <Alert variant="destructive" title="Unable to load notifications">
            {(error as Error).message}
          </Alert>
        )}

        {data && rows.length === 0 && (
          <Card>
            <CardContent className="flex items-center gap-3 p-6 text-sm text-muted">
              <Bell className="h-4 w-4" />
              {filter === 'unread' ? 'No unread notifications.' : 'No notifications right now.'}
            </CardContent>
          </Card>
        )}

        {rows.length > 0 && (
          <div className="space-y-3">
            {rows.map((item) => {
              const Icon = severityIcon(item.severity)
              return (
                <Card
                  key={item.key}
                  className={item.read ? 'opacity-70' : 'border-saffron/40'}
                >
                  <CardContent className="flex items-start gap-3 p-4">
                    <span className="mt-0.5 rounded-lg bg-cream p-2 text-muted ring-1 ring-inset ring-line">
                      <Icon className="h-4 w-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2">
                        {!item.read && <span className="h-2 w-2 rounded-full bg-saffron" aria-label="Unread" />}
                        <p className="text-sm font-semibold text-ink">{item.title}</p>
                        {severityBadge(item.severity)}
                        <Badge variant="secondary">{item.type.replaceAll('_', ' ')}</Badge>
                      </div>
                      <p className="mt-1 text-sm text-muted">{item.message}</p>
                      <p className="mt-1 text-[11px] text-muted">
                        {item.occurred_at ? new Date(item.occurred_at).toLocaleString() : ''}
                        {item.read_at ? ` · Read ${new Date(item.read_at).toLocaleString()}` : ''}
                      </p>
                    </div>
                    {!item.read && (
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => markRead.mutate(item.key)}
                        isLoading={markRead.isPending}
                      >
                        <Check className="mr-1 h-3.5 w-3.5" /> Mark read
                      </Button>
                    )}
                  </CardContent>
                </Card>
              )
            })}
          </div>
        )}
      </div>
    </AppShell>
  )
}
