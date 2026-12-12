import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, Plus, Save, ShieldCheck, Trash2 } from 'lucide-react'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Button } from '../components/ui/Button'
import { Input } from '../components/ui/Input'
import { Badge } from '../components/ui/Badge'
import { Alert } from '../components/ui/Alert'
import { Spinner } from '../components/ui/Spinner'
import { useAuth } from '../features/auth/useAuth'
import { ApiError, apiClient } from '../lib/api/client'
import type { Paginated, Permission, Role } from '../types/rbac'

function errorMessage(error: unknown, fallback: string): string {
  if (error instanceof ApiError) return error.message
  return fallback
}

export function RolesPage() {
  const queryClient = useQueryClient()
  const { hasPermission } = useAuth()
  const canView = hasPermission('roles.view')
  const canManage = hasPermission('roles.manage')

  const [name, setName] = useState('')
  const [description, setDescription] = useState('')
  const [permissionOverrides, setPermissionOverrides] = useState<Record<number, number[]>>({})
  const [message, setMessage] = useState<{ kind: 'success' | 'destructive'; text: string } | null>(
    null
  )

  const rolesQuery = useQuery<Paginated<Role>>({
    queryKey: ['rbac', 'roles'],
    queryFn: () => apiClient.get<Paginated<Role>>('/api/v1/roles'),
    enabled: canView,
  })

  const permissionsQuery = useQuery<Paginated<Permission>>({
    queryKey: ['rbac', 'permissions'],
    queryFn: () => apiClient.get<Paginated<Permission>>('/api/v1/permissions'),
    enabled: canView,
  })

  const permissions = permissionsQuery.data?.data ?? []
  const grouped = permissions.reduce<Record<string, Permission[]>>((groups, permission) => {
    groups[permission.group] = [...(groups[permission.group] ?? []), permission]
    return groups
  }, {})

  const permissionIdsFor = (role: Role): number[] =>
    permissionOverrides[role.id] ??
    permissions.filter((permission) => role.permissions.includes(permission.name)).map((p) => p.id)

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['rbac', 'roles'] })
    queryClient.invalidateQueries({ queryKey: ['auth', 'me'] })
  }

  const createMutation = useMutation({
    mutationFn: () =>
      apiClient.post<{ data: Role }>('/api/v1/roles', {
        name,
        description: description || null,
      }),
    onSuccess: () => {
      setName('')
      setDescription('')
      setMessage({ kind: 'success', text: 'Role created. Assign permissions below.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not create role.') }),
  })

  const saveMutation = useMutation({
    mutationFn: ({ roleId, permissionIds }: { roleId: number; permissionIds: number[] }) =>
      apiClient.put<{ data: Role }>(`/api/v1/roles/${roleId}/permissions`, {
        permission_ids: permissionIds,
      }),
    onSuccess: () => {
      setMessage({ kind: 'success', text: 'Permission matrix saved.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not save permissions.') }),
  })

  const deleteMutation = useMutation({
    mutationFn: (roleId: number) => apiClient.delete<{ message: string }>(`/api/v1/roles/${roleId}`),
    onSuccess: () => {
      setMessage({ kind: 'success', text: 'Role deleted.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not delete role.') }),
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setMessage(null)
    createMutation.mutate()
  }

  const togglePermission = (role: Role, permissionId: number, checked: boolean) => {
    setPermissionOverrides((current) => {
      const selected = current[role.id] ?? permissionIdsFor(role)
      return {
        ...current,
        [role.id]: checked
          ? [...new Set([...selected, permissionId])]
          : selected.filter((id) => id !== permissionId),
      }
    })
  }

  if (!canView) {
    return (
      <AppShell>
        <Alert variant="destructive" className="mt-6 max-w-2xl">
          You do not have permission to view roles.
        </Alert>
      </AppShell>
    )
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Access control"
          title="Roles & permissions"
          description="Owner-managed role matrix. Changes are written to the backend audit log and enforced on every API request."
          actions={
            <Badge variant={canManage ? 'success' : 'secondary'}>
              {canManage ? 'Management granted' : 'Read only'}
            </Badge>
          }
        />

        {message && <Alert variant={message.kind}>{message.text}</Alert>}

        {canManage && (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base">
                <Plus className="h-4 w-4 text-chili" />
                Create custom role
              </CardTitle>
            </CardHeader>
            <CardContent>
              <form onSubmit={submit} className="grid gap-4 md:grid-cols-3">
                <Input
                  label="Role name"
                  name="role-name"
                  value={name}
                  onChange={(event) => setName(event.target.value)}
                  required
                />
                <Input
                  label="Description"
                  name="role-description"
                  value={description}
                  onChange={(event) => setDescription(event.target.value)}
                />
                <div className="flex items-end">
                  <Button type="submit" isLoading={createMutation.isPending}>
                    <Plus className="h-4 w-4" />
                    Create role
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        )}

        {rolesQuery.isLoading || permissionsQuery.isLoading ? (
          <div className="flex justify-center py-12">
            <Spinner size="md" />
          </div>
        ) : (
          <div className="space-y-5">
            {rolesQuery.data?.data.map((role) => (
              <Card key={role.id}>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0 pb-3">
                  <div>
                    <CardTitle className="flex items-center gap-2 text-base">
                      <ShieldCheck className="h-4 w-4 text-chili" />
                      {role.name}
                      {role.is_owner && <Badge variant="warning">Owner</Badge>}
                      {role.is_system && !role.is_owner && (
                        <Badge variant="secondary">System</Badge>
                      )}
                    </CardTitle>
                    <p className="mt-1 text-xs text-muted">
                      {role.description || 'No description'} · {role.permissions.length} permissions ·{' '}
                      {role.users_count ?? 0} users
                    </p>
                  </div>
                  {canManage && !role.is_system && (
                    <Button
                      size="sm"
                      variant="destructive"
                      disabled={(role.users_count ?? 0) > 0}
                      isLoading={deleteMutation.isPending}
                      onClick={() => deleteMutation.mutate(role.id)}
                    >
                      <Trash2 className="h-4 w-4" />
                      Delete
                    </Button>
                  )}
                </CardHeader>
                <CardContent>
                  {role.is_owner ? (
                    <Alert variant="info" className="text-xs">
                      Owner always has full access. This matrix is display-only and cannot be
                      restricted.
                    </Alert>
                  ) : (
                    <div className="space-y-4">
                      {Object.entries(grouped).map(([group, items]) => (
                        <div key={group}>
                          <p className="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] text-muted">
                            {group}
                          </p>
                          <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {items.map((permission) => (
                              <label
                                key={permission.id}
                                className="flex items-start gap-2 rounded-lg border border-line/70 bg-cream/30 p-2.5 text-xs"
                                title={permission.description ?? undefined}
                              >
                                <input
                                  type="checkbox"
                                  className="mt-0.5 h-3.5 w-3.5 accent-saffron"
                                  disabled={!canManage}
                                  checked={permissionIdsFor(role).includes(permission.id)}
                                  onChange={(event) =>
                                    togglePermission(role, permission.id, event.target.checked)
                                  }
                                />
                                <span className="font-mono text-[11px] text-body">
                                  {permission.name}
                                </span>
                              </label>
                            ))}
                          </div>
                        </div>
                      ))}
                      {canManage && (
                        <div className="flex justify-end">
                          <Button
                            size="sm"
                            isLoading={
                              saveMutation.isPending && saveMutation.variables?.roleId === role.id
                            }
                            onClick={() =>
                              saveMutation.mutate({
                                roleId: role.id,
                                permissionIds: permissionIdsFor(role),
                              })
                            }
                          >
                            <Save className="h-4 w-4" />
                            Save permissions
                          </Button>
                        </div>
                      )}
                    </div>
                  )}
                </CardContent>
              </Card>
            ))}
          </div>
        )}

        {rolesQuery.data?.data.length === 0 && (
          <Card>
            <CardContent className="pt-6">
              <div className="flex items-center gap-2 text-sm text-muted">
                <KeyRound className="h-4 w-4" />
                No roles available.
              </div>
            </CardContent>
          </Card>
        )}
      </div>
    </AppShell>
  )
}
