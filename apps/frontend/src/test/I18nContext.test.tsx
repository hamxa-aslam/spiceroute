import { describe, it, expect, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { I18nProvider, useI18n } from '../features/i18n/I18nContext'

function Probe() {
  const { locale, dir, t, setLocale, formatNumber, formatCurrency } = useI18n()
  return (
    <div>
      <div data-testid="locale">{locale}</div>
      <div data-testid="dir">{dir}</div>
      <div data-testid="label">{t('nav.dashboard')}</div>
      <div data-testid="number">{formatNumber(12345.67)}</div>
      <div data-testid="currency">{formatCurrency(1500)}</div>
      <button onClick={() => setLocale(locale === 'en' ? 'ur' : 'en')}>toggle</button>
    </div>
  )
}

describe('I18nContext', () => {
  beforeEach(() => {
    window.localStorage.clear()
    document.documentElement.lang = 'en'
    document.documentElement.dir = 'ltr'
    delete document.documentElement.dataset.locale
  })

  it('defaults to English LTR and formats PKR', () => {
    render(<I18nProvider><Probe /></I18nProvider>)
    expect(screen.getByTestId('locale').textContent).toBe('en')
    expect(screen.getByTestId('dir').textContent).toBe('ltr')
    expect(screen.getByTestId('label').textContent).toBe('Dashboard')
    expect(document.documentElement.dir).toBe('ltr')
    expect(document.documentElement.lang).toBe('en')
    expect(screen.getByTestId('currency').textContent).toContain('1,500')
  })

  it('switches to Urdu RTL, persists locale, and updates document direction', async () => {
    render(<I18nProvider><Probe /></I18nProvider>)
    fireEvent.click(screen.getByRole('button', { name: 'toggle' }))

    await waitFor(() => {
      expect(screen.getByTestId('locale').textContent).toBe('ur')
      expect(screen.getByTestId('dir').textContent).toBe('rtl')
      expect(screen.getByTestId('label').textContent).toBe('ڈیش بورڈ')
    })

    expect(document.documentElement.dir).toBe('rtl')
    expect(document.documentElement.lang).toBe('ur')
    expect(window.localStorage.getItem('spiceroute.locale')).toBe('ur')
  })

  it('restores persisted Urdu locale on load', () => {
    window.localStorage.setItem('spiceroute.locale', 'ur')
    render(<I18nProvider><Probe /></I18nProvider>)
    expect(screen.getByTestId('locale').textContent).toBe('ur')
    expect(screen.getByTestId('dir').textContent).toBe('rtl')
    expect(document.documentElement.dir).toBe('rtl')
  })
})
