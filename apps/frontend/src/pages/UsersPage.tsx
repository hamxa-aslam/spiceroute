import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ShieldPlus, Trash2, UserPlus, Users } from 'lucide-react'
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
import type { User } from '../types/auth'
import type { Paginated, Role } from '../types/rbac'

function errorMessage(error: unknown, fallback: string): string {
  if (error instanceof ApiError) return error.message
  return fallback
}

function RoleMultiSelect({
  roles,
  value,
  onChange,
  label,
  id,
  placeholder = 'Select roles',
  compact = false,
  ariaLabel,
}: {
  roles: Role[]
  value: number[]
  onChange: (next: number[]) => void
  label?: string
  id?: string
  placeholder?: string
  compact?: boolean
  ariaLabel?: string
}) {
  const [open, setOpen] = useState(false)
  const rootRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    if (!open) return
    const onPointerDown = (event: MouseEvent) => {
      if (!rootRef.current?.contains(event.target as Node)) setOpen(false)
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', onPointerDown)
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.removeEventListener('mousedown', onPointerDown)
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [open])

  const selected = roles.filter((role) => value.includes(role.id))
  const summary =
    selected.length === 0
      ? placeholder
      : selected.length <= 2
        ? selected.map((role) => role.name).join(', ')
        : `${selected.length} roles selected`

  const toggle = (roleId: number) => {
    onChange(value.includes(roleId) ? value.filter((idValue) => idValue !== roleId) : [...value, roleId])
  }

  return (
    <div className="space-y-1.5" ref={rootRef}>
      {label && (
        <label
          htmlFor={id}
          className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted"
        >
          {label}
        </label>
      )}
      <div className="relative">
        <button
          id={id}
          type="button"
          aria-haspopup="listbox"
          aria-expanded={open}
          aria-label={ariaLabel ?? label}
          onClick={() => setOpen((current) => !current)}
          className={[
            'flex w-full items-center justify-between gap-2 rounded-lg border border-line bg-surface text-left text-sm text-body transition-colors',
            'focus:border-saffron focus:outline-none focus:ring-2 focus:ring-saffron/25',
            compact ? 'h-[38px] min-w-[180px] px-2 text-xs' : 'h-[42px] px-3',
          ].join(' ')}
        >
          <span className={selected.length === 0 ? 'truncate text-muted' : 'truncate'}>
            {summary}
          </span>
          <ChevronDown className={`h-4 w-4 shrink-0 text-muted transition-transform ${open ? 'rotate-180' : ''}`} />
        </button>

        {open && (
          <div className="absolute z-20 mt-1 w-full min-w-[220px] rounded-lg border border-line bg-surface p-1.5 shadow-lg">
            <div className="max-h-56 overflow-y-auto" role="listbox" aria-multiselectable="true">
              {roles.length === 0 ? (
                <p className="px-2 py-2 text-xs text-muted">No roles available.</p>
              ) : (
                roles.map((role) => {
                  const checked = value.includes(role.id)
                  return (
                    <label
                      key={role.id}
                      className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm text-body hover:bg-cream/70"
                    >
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={() => toggle(role.id)}
                        className="h-4 w-4 rounded border-line text-chili focus:ring-saffron/30"
                      />
                      <span className="truncate">{role.name}</span>
                    </label>
                  )
                })
              )}
            </div>
            {selected.length > 0 && (
              <div className="mt-1 border-t border-line/70 px-2 pt-2">
                <button
                  type="button"
                  onClick={() => onChange([])}
                  className="text-xs font-medium text-muted hover:text-ink"
                >
                  Clear selection
                </button>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  )
}

export function UsersPage() {
  const queryClient = useQueryClient()
  const { hasPermission } = useAuth()
  const canView = hasPermission('users.view')
  const canManage = hasPermission('users.manage')

  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [newRoleIds, setNewRoleIds] = useState<number[]>([])
  const [roleOverrides, setRoleOverrides] = useState<Record<number, number[]>>({})
  const [message, setMessage] = useState<{ kind: 'success' | 'destructive'; text: string } | null>(
    null
  )

  const usersQuery = useQuery<Paginated<User>>({
    queryKey: ['rbac', 'users'],
    queryFn: () => apiClient.get<Paginated<User>>('/api/v1/users'),
    enabled: canView,
  })

  const rolesQuery = useQuery<Paginated<Role>>({
    queryKey: ['rbac', 'roles'],
    queryFn: () => apiClient.get<Paginated<Role>>('/api/v1/roles'),
    enabled: canView && canManage,
  })

  const roles = rolesQuery.data?.data ?? []

  const roleIdsFor = (user: User): number[] =>
    roleOverrides[user.id] ??
    roles
      .filter((role) => user.roles.some((assigned) => assigned.slug === role.slug))
      .map((role) => role.id)

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['rbac', 'users'] })
    queryClient.invalidateQueries({ queryKey: ['rbac', 'roles'] })
    queryClient.invalidateQueries({ queryKey: ['auth', 'me'] })
  }

  const createMutation = useMutation({
    mutationFn: () =>
      apiClient.post<{ data: User }>('/api/v1/users', {
        name,
        email,
        password,
        password_confirmation: password,
        role_ids: newRoleIds,
      }),
    onSuccess: () => {
      setName('')
      setEmail('')
      setPassword('')
      setNewRoleIds([])
      setMessage({ kind: 'success', text: 'User created.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not create user.') }),
  })

  const assignMutation = useMutation({
    mutationFn: ({ userId, roleIds }: { userId: number; roleIds: number[] }) =>
      apiClient.put<{ data: User }>(`/api/v1/users/${userId}/roles`, { role_ids: roleIds }),
    onSuccess: () => {
      setMessage({ kind: 'success', text: 'Role assignment saved.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not save roles.') }),
  })

  const deleteMutation = useMutation({
    mutationFn: (userId: number) => apiClient.delete<{ message: string }>(`/api/v1/users/${userId}`),
    onSuccess: () => {
      setMessage({ kind: 'success', text: 'User deleted.' })
      invalidate()
    },
    onError: (error: unknown) =>
      setMessage({ kind: 'destructive', text: errorMessage(error, 'Could not delete user.') }),
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setMessage(null)
    createMutation.mutate()
  }

  if (!canView) {
    return (
      <AppShell>
        <Alert variant="destructive" className="mt-6 max-w-2xl">
          You do not have permission to view users.
        </Alert>
      </AppShell>
    )
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader
          eyebrow="Access control"
          title="Users"
          description="Manage accounts and role assignments. Backend permissions determine what each user can actually do."
          actions={
            <Badge variant={canManage ? 'success' : 'secondary'}>
              {canManage ? 'Management granted' : 'Read only'}
            </Badge>
          }
        />

        {message && (
          <Alert variant={message.kind}>{message.text}</Alert>
        )}

        {canManage && (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base">
                <UserPlus className="h-4 w-4 text-chili" />
                Invite a user
              </CardTitle>
            </CardHeader>
            <CardContent>
              <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                <Input
                  label="Name"
                  name="name"
                  value={name}
                  onChange={(event) => setName(event.target.value)}
                  required
                />
                <Input
                  label="Email"
                  name="email"
                  type="email"
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  required
                />
                <Input
                  label="Temporary password"
                  name="password"
                  type="password"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  required
                />
                <RoleMultiSelect
                  id="new-roles"
                  label="Roles"
                  roles={roles}
                  value={newRoleIds}
                  onChange={setNewRoleIds}
                  placeholder="Select roles"
                />
                <div className="md:col-span-2">
                  <Button type="submit" isLoading={createMutation.isPending}>
                    <ShieldPlus className="h-4 w-4" />
                    Create user
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-base">
              <Users className="h-4 w-4 text-chili" />
              Accounts
            </CardTitle>
          </CardHeader>
          <CardContent>
            {usersQuery.isLoading ? (
              <div className="flex justify-center py-8">
                <Spinner size="md" />
              </div>
            ) : (
              <div className="space-y-3">
                {usersQuery.data?.data.map((user) => (
                  <div
                    key={user.id}
                    className="flex flex-col gap-3 rounded-lg border border-line/70 bg-cream/40 p-4 md:flex-row md:items-center"
                  >
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-semibold text-ink">{user.name}</p>
                      <p className="text-xs text-muted">{user.email}</p>
                      <div className="mt-1 flex flex-wrap gap-1">
                        {user.roles.length ? (
                          user.roles.map((role) => (
                            <Badge key={role.id} variant="secondary">
                              {role.name}
                            </Badge>
                          ))
                        ) : (
                          <Badge variant="warning">No role</Badge>
                        )}
                      </div>
                    </div>

                    {canManage && (
                      <div className="flex flex-wrap items-center gap-2">
                        <RoleMultiSelect
                          roles={roles}
                          value={roleIdsFor(user)}
                          onChange={(next) =>
                            setRoleOverrides((current) => ({
                              ...current,
                              [user.id]: next,
                            }))
                          }
                          placeholder="Select roles"
                          ariaLabel={`Roles for ${user.name}`}
                          compact
                        />
                        <Button
                          size="sm"
                          variant="outline"
                          isLoading={
                            assignMutation.isPending &&
                            assignMutation.variables?.userId === user.id
                          }
                          onClick={() =>
                            assignMutation.mutate({
                              userId: user.id,
                              roleIds: roleIdsFor(user),
                            })
                          }
                        >
                          Save roles
                        </Button>
                        <Button
                          size="sm"
                          variant="destructive"
                          disabled={user.is_owner}
                          isLoading={deleteMutation.isPending}
                          onClick={() => deleteMutation.mutate(user.id)}
                          aria-label={`Delete ${user.name}`}
                        >
                          <Trash2 className="h-4 w-4" />
                        </Button>
                      </div>
                    )}
                  </div>
                ))}
                {usersQuery.data?.data.length === 0 && (
                  <p className="py-6 text-sm text-muted">No users found.</p>
                )}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppShell>
  )
}
