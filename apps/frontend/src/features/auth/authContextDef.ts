import { createContext } from 'react'
import type { AuthResponse, LoginCredentials, RegisterData, User } from '../../types/auth'

export interface AuthContextType {
  user: User | null
  isLoading: boolean
  isAuthenticated: boolean
  login: (credentials: LoginCredentials) => Promise<AuthResponse>
  register: (data: RegisterData) => Promise<AuthResponse>
  logout: () => Promise<void>
  hasPermission: (permission: string) => boolean
  hasAnyPermission: (permissions: string[]) => boolean
  hasRole: (slug: string) => boolean
}

export const AuthContext = createContext<AuthContextType | undefined>(undefined)
