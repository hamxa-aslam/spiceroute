import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { RefreshCw, ScrollText } from 'lucide-react'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Button } from '../components/ui/Button'
import { Input } from '../components/ui/Input'
import { Badge } from '../components/ui/Badge'
import { Alert } from '../components/ui/Alert'
import { Spinner } from '../components/ui/Spinner'
import { useAuth } from '../features/auth/useAuth'
import { apiClient } from '../lib/api/client'
import type { Paginated, AuditLog } from '../types/rbac'

export function AuditLogsPage() {
  const { hasPermission } = useAuth()
  const [action, setAction] = useState('')

  const logsQuery = useQuery<Paginated<AuditLog>>({
    queryKey: ['rbac', 'audit-logs', action],
    queryFn: () =>
      apiClient.get<Paginated<AuditLog>>(
        `/api/v1/audit-logs${action ? `?action=${encodeURIComponent(action)}` : ''}`
      ),
    enabled: hasPermission('audit.view'),
  })

  if (!hasPermission('audit.view')) {
    return (
      <AppShell>
        <Alert variant="destructive" className="mt-6 max-w-2xl">
          You do not have permission to view the audit log.
        </Alert>
      </AppShell>
    )
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Access control"
          title="Audit log"
          description="Append-only record of permission and account changes. Values shown are the snapshots captured at the time of the event."
          actions={
            <Button
              variant="outline"
              size="sm"
              onClick={() => logsQuery.refetch()}
              disabled={logsQuery.isRefetching}
            >
              <RefreshCw
                className={logsQuery.isRefetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'}
              />
              Refresh
            </Button>
          }
        />

        <Card>
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <ScrollText className="h-4 w-4 text-chili" />
              Events
            </CardTitle>
            <div className="pt-2">
              <Input
                label="Filter by action"
                name="action-filter"
                placeholder="e.g. role.permissions.updated"
                value={action}
                onChange={(event) => setAction(event.target.value)}
              />
            </div>
          </CardHeader>
          <CardContent>
            {logsQuery.isLoading ? (
              <div className="flex justify-center py-10">
                <Spinner size="md" />
              </div>
            ) : (
              <div className="space-y-3">
                {logsQuery.data?.data.map((log) => (
                  <div
                    key={log.id}
                    className="rounded-lg border border-line/70 bg-cream/30 p-4 text-sm"
                  >
                    <div className="flex flex-wrap items-center gap-2">
                      <Badge variant="info">{log.action}</Badge>
                      <span className="text-xs text-muted">
                        {log.user?.name ?? 'System'} ·{' '}
                        {new Date(log.created_at).toLocaleString('en-PK', {
                          timeZone: 'Asia/Karachi',
                        })}
                      </span>
                      {log.entity_type && (
                        <span className="text-[11px] text-muted">
                          {log.entity_type}
                          {log.entity_id ? ` #${log.entity_id}` : ''}
                        </span>
                      )}
                    </div>
                    {(log.old_values || log.new_values) && (
                      <div className="mt-3 grid gap-3 md:grid-cols-2">
                        <div>
                          <p className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-muted">
                            Before
                          </p>
                          <pre className="overflow-x-auto rounded bg-surface p-2 text-[11px] text-body">
                            {JSON.stringify(log.old_values ?? null, null, 2)}
                          </pre>
                        </div>
                        <div>
                          <p className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-muted">
                            After
                          </p>
                          <pre className="overflow-x-auto rounded bg-surface p-2 text-[11px] text-body">
                            {JSON.stringify(log.new_values ?? null, null, 2)}
                          </pre>
                        </div>
                      </div>
                    )}
                  </div>
                ))}
                {logsQuery.data?.data.length === 0 && (
                  <p className="py-6 text-sm text-muted">No audit events found.</p>
                )}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
