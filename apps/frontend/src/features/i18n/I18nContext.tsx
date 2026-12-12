import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { translations, type Locale, type TranslationKey } from './translations'

const STORAGE_KEY = 'spiceroute.locale'

interface I18nContextValue {
  locale: Locale
  dir: 'ltr' | 'rtl'
  setLocale: (locale: Locale) => void
  t: (key: TranslationKey | string) => string
  formatDate: (date: Date | string | number, options?: Intl.DateTimeFormatOptions) => string
  formatNumber: (value: number, options?: Intl.NumberFormatOptions) => string
  formatCurrency: (value: number, currency?: string) => string
}

const I18nContext = createContext<I18nContextValue | undefined>(undefined)

function normalizeLocale(value: string | null | undefined): Locale {
  return value === 'ur' ? 'ur' : 'en'
}

function getInitialLocale(): Locale {
  if (typeof window === 'undefined') return 'en'
  return normalizeLocale(window.localStorage.getItem(STORAGE_KEY))
}

function applyDocumentLocale(locale: Locale) {
  if (typeof document === 'undefined') return
  const dir = locale === 'ur' ? 'rtl' : 'ltr'
  document.documentElement.lang = locale === 'ur' ? 'ur' : 'en'
  document.documentElement.dir = dir
  document.documentElement.dataset.locale = locale
}

export function I18nProvider({ children }: { children: ReactNode }) {
  const [locale, setLocaleState] = useState<Locale>(getInitialLocale)

  const setLocale = useCallback((next: Locale) => {
    setLocaleState(next)
    if (typeof window !== 'undefined') {
      window.localStorage.setItem(STORAGE_KEY, next)
    }
    applyDocumentLocale(next)
  }, [])

  useEffect(() => {
    applyDocumentLocale(locale)
  }, [locale])

  const value = useMemo<I18nContextValue>(() => {
    const dir = locale === 'ur' ? 'rtl' : 'ltr'
    const intlLocale = locale === 'ur' ? 'ur-PK' : 'en-PK'
    const dict = translations[locale]
    const fallback = translations.en

    return {
      locale,
      dir,
      setLocale,
      t: (key: string) => dict[key] ?? fallback[key as TranslationKey] ?? key,
      formatDate: (date, options) => {
        const d = date instanceof Date ? date : new Date(date)
        if (Number.isNaN(d.getTime())) return String(date)
        return new Intl.DateTimeFormat(intlLocale, { timeZone: 'Asia/Karachi', ...options }).format(d)
      },
      formatNumber: (num, options) => new Intl.NumberFormat(intlLocale, options).format(num),
      formatCurrency: (num, currency = 'PKR') =>
        new Intl.NumberFormat(intlLocale, { style: 'currency', currency, maximumFractionDigits: 2 }).format(num),
    }
  }, [locale, setLocale])

  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>
}

export function useI18n() {
  const ctx = useContext(I18nContext)
  if (!ctx) throw new Error('useI18n must be used within an I18nProvider')
  return ctx
}
