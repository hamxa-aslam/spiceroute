import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import {
  Activity,
  Database,
  ListTodo,
  PlayCircle,
  RefreshCw,
  Server,
  Shield,
  Zap,
} from 'lucide-react'
import { useAuth } from '../features/auth/useAuth'
import { apiClient, ApiError } from '../lib/api/client'
import type { HealthStatus, DemoTask } from '../types/api'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../components/ui/Card'
import { Button } from '../components/ui/Button'
import { Badge } from '../components/ui/Badge'
import { Alert } from '../components/ui/Alert'
import { Spinner } from '../components/ui/Spinner'

export function SystemStatusPage() {
  const { user } = useAuth()
  const [queueMessage, setQueueMessage] = useState<string | null>(null)
  const [adminCheckResult, setAdminCheckResult] = useState<{
    success: boolean
    message: string
  } | null>(null)

  const {
    data: health,
    isLoading: healthLoading,
    refetch: refetchHealth,
    isRefetching: healthRefetching,
  } = useQuery<HealthStatus>({
    queryKey: ['system', 'health'],
    queryFn: () => apiClient.get<HealthStatus>('/api/v1/health'),
    refetchInterval: 30_000,
  })

  const { data: tasksData, isLoading: tasksLoading } = useQuery<{
    tasks: DemoTask[]
  }>({
    queryKey: ['demo', 'tasks'],
    queryFn: () => apiClient.get<{ tasks: DemoTask[] }>('/api/v1/tasks'),
  })

  const queueMutation = useMutation({
    mutationFn: () =>
      apiClient.post<{ status: string; message: string }>('/api/v1/queue-test'),
    onSuccess: (data) => {
      setQueueMessage(data.message)
      setTimeout(() => setQueueMessage(null), 5000)
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) {
        setQueueMessage(`Error: ${err.message}`)
      } else {
        setQueueMessage('Failed to dispatch queue job.')
      }
    },
  })

  const adminCheckMutation = useMutation({
    mutationFn: () =>
      apiClient.get<{ message: string; user: string }>('/api/v1/admin-check'),
    onSuccess: (data) => {
      setAdminCheckResult({ success: true, message: data.message })
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) {
        setAdminCheckResult({
          success: false,
          message: `${err.status} Forbidden: ${err.message}`,
        })
      } else {
        setAdminCheckResult({
          success: false,
          message: 'Authorization check failed.',
        })
      }
    },
  })

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Diagnostics"
          title="System status"
          description="Live health checks, queue verification and authorization probes for the Spice Route platform foundation."
          actions={
            <Button
              variant="outline"
              size="sm"
              onClick={() => refetchHealth()}
              disabled={healthRefetching}
            >
              <RefreshCw className={healthRefetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'} />
              Refresh
            </Button>
          }
        />

        <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
          {/* System Health */}
          <Card>
            <CardHeader className="flex flex-row items-start justify-between space-y-0 pb-2">
              <div>
                <CardTitle className="flex items-center gap-2 text-base">
                  <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-success-soft text-success ring-1 ring-inset ring-success/20">
                    <Activity className="h-4 w-4" />
                  </span>
                  API & data tier
                </CardTitle>
                <CardDescription>Live backend and service checks</CardDescription>
              </div>
            </CardHeader>
            <CardContent className="space-y-3 pt-2">
              {healthLoading ? (
                <div className="flex items-center justify-center py-8 text-muted">
                  <Spinner size="md" />
                </div>
              ) : health ? (
                <>
                  <div className="flex items-center justify-between border-b border-line/70 py-1.5 text-sm">
                    <span className="text-muted">API status</span>
                    <Badge variant={health.status === 'healthy' ? 'success' : 'destructive'}>
                      {health.status}
                    </Badge>
                  </div>

                  <div className="flex items-center justify-between border-b border-line/70 py-1.5 text-sm">
                    <span className="flex items-center gap-1.5 text-muted">
                      <Database className="h-3.5 w-3.5 text-muted/70" />
                      PostgreSQL
                    </span>
                    <Badge
                      variant={
                        health.services.database?.status === 'up' ? 'success' : 'destructive'
                      }
                    >
                      {health.services.database?.status || 'unknown'}
                    </Badge>
                  </div>

                  <div className="flex items-center justify-between border-b border-line/70 py-1.5 text-sm">
                    <span className="flex items-center gap-1.5 text-muted">
                      <Zap className="h-3.5 w-3.5 text-muted/70" />
                      Redis
                    </span>
                    <Badge
                      variant={
                        health.services.redis?.status === 'up'
                          ? 'success'
                          : health.services.redis?.status === 'skipped'
                            ? 'secondary'
                            : 'destructive'
                      }
                    >
                      {health.services.redis?.status || 'skipped'}
                    </Badge>
                  </div>

                  <div className="flex items-center justify-between pt-1 text-[11px] text-muted">
                    <span>Laravel {health.version.laravel}</span>
                    <span className="capitalize">Env: {health.environment}</span>
                  </div>
                </>
              ) : (
                <Alert variant="destructive">Health check unavailable.</Alert>
              )}
            </CardContent>
          </Card>

          {/* Queue */}
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="flex items-center gap-2 text-base">
                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-info-soft text-info ring-1 ring-inset ring-info/20">
                  <Server className="h-4 w-4" />
                </span>
                Queue & background jobs
              </CardTitle>
              <CardDescription>Verify asynchronous Redis queue workers</CardDescription>
            </CardHeader>
            <CardContent className="space-y-4 pt-2">
              <p className="text-xs leading-relaxed text-muted">
                Dispatch <code className="rounded bg-cream px-1 py-0.5 text-[11px] text-body">ProcessExampleJob</code>{' '}
                to the queue. The configured worker processes it asynchronously.
              </p>

              {queueMessage && (
                <Alert variant="info" className="p-3 text-xs">
                  {queueMessage}
                </Alert>
              )}

              <Button
                variant="default"
                size="sm"
                className="w-full"
                isLoading={queueMutation.isPending}
                onClick={() => queueMutation.mutate()}
              >
                <PlayCircle className="mr-1.5 h-4 w-4" />
                Dispatch test job
              </Button>
            </CardContent>
          </Card>

          {/* Authorization */}
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="flex items-center gap-2 text-base">
                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-warning-soft text-warning ring-1 ring-inset ring-warning/20">
                  <Shield className="h-4 w-4" />
                </span>
                Authorization gate
              </CardTitle>
              <CardDescription>Backend permission enforcement probe</CardDescription>
            </CardHeader>
            <CardContent className="space-y-4 pt-2">
              <p className="text-xs leading-relaxed text-muted">
                Calls <code className="rounded bg-cream px-1 py-0.5 text-[11px] text-body">Gate::authorize('users.view')</code>{' '}
                as <span className="font-medium text-body">{user?.email}</span>.
              </p>

              {adminCheckResult && (
                <Alert
                  variant={adminCheckResult.success ? 'success' : 'destructive'}
                  className="p-3 text-xs"
                >
                  {adminCheckResult.message}
                </Alert>
              )}

              <Button
                variant="outline"
                size="sm"
                className="w-full"
                isLoading={adminCheckMutation.isPending}
                onClick={() => adminCheckMutation.mutate()}
              >
                <Shield className="mr-1.5 h-4 w-4" />
                Check admin permission
              </Button>
            </CardContent>
          </Card>
        </div>

        {/* Demo tasks */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-base">
              <ListTodo className="h-4 w-4 text-chili" />
              Platform demonstration data
            </CardTitle>
            <CardDescription>
              Retrieved from the protected endpoint{' '}
              <code className="rounded bg-cream px-1 py-0.5 text-[11px] text-body">GET /api/v1/tasks</code>
            </CardDescription>
          </CardHeader>
          <CardContent>
            {tasksLoading ? (
              <div className="flex justify-center py-6 text-muted">
                <Spinner size="md" />
              </div>
            ) : tasksData?.tasks && tasksData.tasks.length > 0 ? (
              <div className="divide-y divide-line/70">
                {tasksData.tasks.map((task) => (
                  <div key={task.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                    <div className="min-w-0 space-y-0.5">
                      <p className="truncate font-medium text-ink">{task.title}</p>
                      <p className="text-[11px] text-muted">Assigned to: {task.assigned_to}</p>
                    </div>
                    <Badge
                      variant={
                        task.status === 'completed'
                          ? 'success'
                          : task.status === 'in_progress'
                            ? 'warning'
                            : 'secondary'
                      }
                    >
                      {task.status.replace('_', ' ')}
                    </Badge>
                  </div>
                ))}
              </div>
            ) : (
              <p className="py-4 text-sm text-muted">No demonstration tasks available.</p>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
