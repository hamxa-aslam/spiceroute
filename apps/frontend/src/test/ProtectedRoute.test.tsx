import { describe, it, expect, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { ProtectedRoute } from '../components/shared/ProtectedRoute'
import { I18nProvider } from '../features/i18n/I18nContext'
import * as authHook from '../features/auth/useAuth'

vi.mock('../features/auth/useAuth')

describe('ProtectedRoute', () => {
  it('renders loading indicator when auth is loading', () => {
    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: null,
      isLoading: true,
      isAuthenticated: false,
      login: vi.fn(),
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => true),
      hasAnyPermission: vi.fn(() => true),
      hasRole: vi.fn(() => false),
    })

    render(
      <I18nProvider>
        <MemoryRouter initialEntries={['/dashboard']}>
        <ProtectedRoute>
          <div>Protected Content</div>
        </ProtectedRoute>
        </MemoryRouter>
      </I18nProvider>
    )

    expect(screen.getByText(/verifying session/i)).toBeInTheDocument()
    expect(screen.queryByText(/protected content/i)).not.toBeInTheDocument()
  })

  it('redirects to /login when unauthenticated', () => {
    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: null,
      isLoading: false,
      isAuthenticated: false,
      login: vi.fn(),
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => true),
      hasAnyPermission: vi.fn(() => true),
      hasRole: vi.fn(() => false),
    })

    render(
      <I18nProvider>
        <MemoryRouter initialEntries={['/dashboard']}>
        <Routes>
          <Route
            path="/dashboard"
            element={
              <ProtectedRoute>
                <div>Protected Content</div>
              </ProtectedRoute>
            }
          />
          <Route path="/login" element={<div>Login Page</div>} />
        </Routes>
        </MemoryRouter>
      </I18nProvider>
    )

    expect(screen.getByText(/login page/i)).toBeInTheDocument()
    expect(screen.queryByText(/protected content/i)).not.toBeInTheDocument()
  })

  it('renders protected child component when authenticated', () => {
    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: {
        id: 1,
        name: 'Ada Lovelace',
        email: 'ada@spiceroute.dev',
        email_verified_at: null,
        roles: [],
        permissions: [],
        is_owner: false,
        created_at: '',
        updated_at: '',
      },
      isLoading: false,
      isAuthenticated: true,
      login: vi.fn(),
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => true),
      hasAnyPermission: vi.fn(() => true),
      hasRole: vi.fn(() => false),
    })

    render(
      <I18nProvider>
        <MemoryRouter initialEntries={['/dashboard']}>
        <ProtectedRoute>
          <div>Protected Content</div>
        </ProtectedRoute>
        </MemoryRouter>
      </I18nProvider>
    )

    expect(screen.getByText(/protected content/i)).toBeInTheDocument()
  })

  it('hides a permission-gated route when the backend permission is absent', () => {
    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: {
        id: 1,
        name: 'Ada Lovelace',
        email: 'ada@spiceroute.dev',
        email_verified_at: null,
        roles: [],
        permissions: [],
        is_owner: false,
        created_at: '',
        updated_at: '',
      },
      isLoading: false,
      isAuthenticated: true,
      login: vi.fn(),
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => false),
      hasAnyPermission: vi.fn(() => false),
      hasRole: vi.fn(() => false),
    })

    render(
      <I18nProvider>
        <MemoryRouter initialEntries={['/users']}>
        <ProtectedRoute permission="users.view">
          <div>Protected Content</div>
        </ProtectedRoute>
        </MemoryRouter>
      </I18nProvider>
    )

    expect(screen.getByText(/permission required/i)).toBeInTheDocument()
    expect(screen.queryByText(/protected content/i)).not.toBeInTheDocument()
  })

  it('renders a permission-gated route when the backend permission is present', () => {
    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: {
        id: 1,
        name: 'Ada Lovelace',
        email: 'ada@spiceroute.dev',
        email_verified_at: null,
        roles: [{ id: 1, name: 'Administrator', slug: 'administrator' }],
        permissions: ['users.view'],
        is_owner: false,
        created_at: '',
        updated_at: '',
      },
      isLoading: false,
      isAuthenticated: true,
      login: vi.fn(),
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => true),
      hasAnyPermission: vi.fn(() => true),
      hasRole: vi.fn(() => false),
    })

    render(
      <I18nProvider>
        <MemoryRouter initialEntries={['/users']}>
        <ProtectedRoute permission="users.view">
          <div>Protected Content</div>
        </ProtectedRoute>
        </MemoryRouter>
      </I18nProvider>
    )

    expect(screen.getByText(/protected content/i)).toBeInTheDocument()
    expect(screen.queryByText(/permission required/i)).not.toBeInTheDocument()
  })
})

