import React from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { ShieldAlert } from 'lucide-react'
import { useAuth } from '../../features/auth/useAuth'
import { Spinner } from '../ui/Spinner'
import { BrandMark } from '../brand/BrandMark'
import { AppShell } from '../layout/AppShell'
import { PageHeader } from '../layout/PageHeader'
import { Alert } from '../ui/Alert'

interface ProtectedRouteProps {
  children: React.ReactNode
  permission?: string | string[]
  requireAll?: boolean
}

export function ProtectedRoute({
  children,
  permission,
  requireAll = false,
}: ProtectedRouteProps) {
  const { isAuthenticated, isLoading, hasPermission, hasAnyPermission } = useAuth()
  const location = useLocation()

  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-cream">
        <div className="flex flex-col items-center gap-4 text-muted">
          <div className="relative">
            <span className="absolute inset-0 animate-ping rounded-xl bg-saffron/10" />
            <BrandMark />
          </div>
          <div className="flex items-center gap-2">
            <Spinner size="sm" className="text-saffron" />
            <p className="text-sm font-medium">Verifying session…</p>
          </div>
        </div>
      </div>
    )
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />
  }

  const isAllowed =
    !permission ||
    (Array.isArray(permission)
      ? requireAll
        ? permission.every((item) => hasPermission(item))
        : hasAnyPermission(permission)
      : hasPermission(permission))

  if (!isAllowed) {
    return (
      <AppShell>
        <PageHeader
          eyebrow="Access control"
          title="Permission required"
          description="Your account does not have access to this area. Ask an authorised administrator if you need this permission."
        />
        <Alert variant="destructive" className="mt-6 max-w-2xl">
          <span className="flex items-center gap-2 font-medium">
            <ShieldAlert className="h-4 w-4" />
            This screen is hidden because the backend has not granted its permission.
          </span>
        </Alert>
      </AppShell>
    )
  }

  return <>{children}</>
}
