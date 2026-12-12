import type { RoleSummary } from './auth'

export interface Paginated<T> {
  data: T[]
  links?: Record<string, string | null>
  meta?: Record<string, number>
}

export interface Permission {
  id: number
  name: string
  group: string
  description: string | null
}

export interface Role extends RoleSummary {
  description: string | null
  is_system: boolean
  is_owner: boolean
  permissions: string[]
  users_count?: number
  created_at: string
  updated_at: string
}

export interface AuditLog {
  id: number
  user: { id: number; name: string; email: string } | null
  action: string
  entity_type: string | null
  entity_id: number | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  reason: string | null
  ip_address: string | null
  request_id: string | null
  created_at: string
}
