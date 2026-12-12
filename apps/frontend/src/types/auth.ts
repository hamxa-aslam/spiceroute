export interface RoleSummary {
  id: number
  name: string
  slug: string
}

export interface User {
  id: number
  name: string
  email: string
  email_verified_at: string | null
  roles: RoleSummary[]
  permissions: string[]
  is_owner: boolean
  created_at: string
  updated_at: string
}

export interface LoginCredentials {
  email: string
  password: string
  device_name?: string
}

export interface RegisterData {
  name: string
  email: string
  password: string
  password_confirmation: string
  device_name?: string
}

export interface AuthResponse {
  user: User
  message: string
  token?: string
  token_type?: string
}
