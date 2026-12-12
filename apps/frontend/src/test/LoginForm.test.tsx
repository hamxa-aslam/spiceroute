import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { LoginPage } from '../pages/LoginPage'
import { I18nProvider } from '../features/i18n/I18nContext'
import * as authHook from '../features/auth/useAuth'
import { ApiError } from '../lib/api/client'

vi.mock('../features/auth/useAuth')

function renderLogin() {
  return render(
    <I18nProvider>
      <MemoryRouter>
        <LoginPage />
      </MemoryRouter>
    </I18nProvider>
  )
}

describe('LoginPage', () => {
  beforeEach(() => {
    window.localStorage.clear()
    document.documentElement.lang = 'en'
    document.documentElement.dir = 'ltr'
  })

  it('displays validation errors when submitted with empty fields', async () => {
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

    renderLogin()

    const submitBtn = screen.getByRole('button', { name: /sign in/i })
    fireEvent.click(submitBtn)

    await waitFor(() => {
      expect(screen.getByText(/email is required/i)).toBeInTheDocument()
      expect(screen.getByText(/password is required/i)).toBeInTheDocument()
    })
  })

  it('populates demo credentials when clicking demo button', async () => {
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

    renderLogin()

    const demoBtn = screen.getByRole('button', { name: /fill demo credentials/i })
    fireEvent.click(demoBtn)

    const emailInput = screen.getByLabelText(/email address/i) as HTMLInputElement
    const passwordInput = screen.getByLabelText(/password/i) as HTMLInputElement

    expect(emailInput.value).toBe('admin@spiceroute.dev')
    expect(passwordInput.value).toBe('password')
  })

  it('displays server rate limit error message when login is throttled', async () => {
    const mockLogin = vi.fn().mockRejectedValue(
      new ApiError(429, 'Too many login attempts. Please try again later.')
    )

    vi.spyOn(authHook, 'useAuth').mockReturnValue({
      user: null,
      isLoading: false,
      isAuthenticated: false,
      login: mockLogin,
      register: vi.fn(),
      logout: vi.fn(),
      hasPermission: vi.fn(() => true),
      hasAnyPermission: vi.fn(() => true),
      hasRole: vi.fn(() => false),
    })

    renderLogin()

    const demoBtn = screen.getByRole('button', { name: /fill demo credentials/i })
    fireEvent.click(demoBtn)

    const submitBtn = screen.getByRole('button', { name: /sign in/i })
    fireEvent.click(submitBtn)

    await waitFor(() => {
      expect(screen.getByText(/too many login attempts/i)).toBeInTheDocument()
    })
  })

  it('switches to Urdu RTL mode and persists locale selection', async () => {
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

    renderLogin()

    const toggle = screen.getByRole('button', { name: /language/i })
    fireEvent.click(toggle)

    await waitFor(() => {
      expect(document.documentElement.dir).toBe('rtl')
      expect(document.documentElement.lang).toBe('ur')
      expect(screen.getByText('سائن ان')).toBeInTheDocument()
    })

    expect(window.localStorage.getItem('spiceroute.locale')).toBe('ur')
  })
})
