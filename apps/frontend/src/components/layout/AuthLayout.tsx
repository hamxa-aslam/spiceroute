import type { ReactNode } from 'react'
import { CheckCircle2, Languages, ShieldCheck, Truck, Wallet } from 'lucide-react'
import { BrandLockup } from '../brand/BrandMark'
import { useI18n } from '../../features/i18n/I18nContext'

export interface AuthLayoutProps {
  eyebrow?: string
  title: string
  subtitle?: string
  children: ReactNode
  footer?: ReactNode
}

export function AuthLayout({ eyebrow, title, subtitle, children, footer }: AuthLayoutProps) {
  const { t, locale, setLocale } = useI18n()

  const pillars = [
    { icon: Truck, label: locale === 'ur' ? 'گودام سے وین تک انوینٹری ایک ہی لیجر میں' : 'Warehouse-to-van inventory in one ledger' },
    { icon: Wallet, label: locale === 'ur' ? 'ہر لین دین پر ڈبل انٹری فنانس' : 'Double-entry finance on every transaction' },
    { icon: ShieldCheck, label: locale === 'ur' ? 'بیک اینڈ سے نافذ کردار اور آڈٹ تاریخ' : 'Backend-enforced roles and audit history' },
  ]

  return (
    <div className="min-h-screen bg-cream lg:grid lg:grid-cols-[minmax(0,1.02fr)_minmax(0,1fr)]">
      <aside className="relative hidden overflow-hidden bg-ink p-12 lg:flex lg:flex-col lg:justify-between xl:p-16">
        <div className="absolute inset-0 bg-paper opacity-80" aria-hidden="true" />
        <div
          className="absolute -bottom-32 -end-24 h-96 w-96 rounded-full border border-cream/5"
          aria-hidden="true"
        />

        <div className="relative">
          <BrandLockup inverted />
        </div>

        <div className="relative max-w-md animate-fade-up">
          <p className="text-[11px] font-semibold uppercase tracking-[0.28em] text-saffron">
            {locale === 'ur' ? 'ہول سیل آپریشنز، ایک نظام میں' : 'Wholesale operations, unified'}
          </p>
          <h2 className="mt-5 font-display text-[2.6rem] font-semibold leading-[1.08] tracking-tight text-cream xl:text-5xl">
            {locale === 'ur' ? 'ہر کریٹ، روپیہ اور راستہ — حساب میں۔' : 'Every crate, rupee and route — accounted for.'}
          </h2>
          <p className="mt-5 max-w-sm text-sm leading-relaxed text-cream/60">
            {locale === 'ur'
              ? 'اسپائس روٹ انوینٹری، فیلڈ سیلز، ڈسٹری بیوشن اور اکاؤنٹنگ کو ایک قابلِ آڈٹ نظام میں جوڑتا ہے۔'
              : 'Spice Route connects inventory, field sales, distribution and accounting in one auditable system built for wholesale food distribution.'}
          </p>

          <ul className="mt-8 space-y-3.5">
            {pillars.map(({ icon: Icon, label }) => (
              <li key={label} className="flex items-center gap-3 text-sm text-cream/75">
                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-cream/5 text-saffron ring-1 ring-inset ring-cream/10">
                  <Icon className="h-4 w-4" strokeWidth={1.9} />
                </span>
                {label}
              </li>
            ))}
          </ul>
        </div>

        <div className="relative flex items-center gap-5 text-[10px] font-semibold uppercase tracking-[0.18em] text-cream/35">
          <span className="inline-flex items-center gap-1.5">
            <CheckCircle2 className="h-3.5 w-3.5 text-saffron" /> PKR
          </span>
          <span className="h-1 w-1 rounded-full bg-cream/20" aria-hidden="true" />
          <span>{locale === 'ur' ? 'ایشیا / کراچی' : 'Asia / Karachi'}</span>
          <span className="h-1 w-1 rounded-full bg-cream/20" aria-hidden="true" />
          <span>{locale === 'ur' ? 'آف لائن تیار' : 'Offline-first'}</span>
        </div>
      </aside>

      <main className="flex min-h-screen items-center justify-center px-5 py-10 sm:px-8">
        <div className="w-full max-w-[430px] animate-fade-up">
          <div className="mb-9 flex items-center justify-between gap-3">
            <div className="lg:hidden">
              <BrandLockup />
            </div>
            <div className="ms-auto flex items-center gap-2">
              <button
                type="button"
                onClick={() => setLocale(locale === 'en' ? 'ur' : 'en')}
                className="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-[11px] font-medium text-muted transition-colors hover:text-ink"
                aria-label={t('common.language')}
                title={locale === 'en' ? t('common.urdu') : t('common.english')}
              >
                <Languages className="h-3.5 w-3.5 text-saffron" strokeWidth={2} />
                <span>{locale === 'en' ? 'اردو' : 'English'}</span>
              </button>
              <span className="rounded-full border border-line bg-surface px-2.5 py-1 text-[9px] font-semibold uppercase tracking-[0.16em] text-muted lg:hidden">
                ERP
              </span>
            </div>
          </div>

          {eyebrow && (
            <p className="text-[11px] font-semibold uppercase tracking-[0.22em] text-chili">
              {eyebrow}
            </p>
          )}
          <h1 className="mt-2 font-display text-[2rem] font-semibold leading-tight tracking-tight text-ink">
            {title}
          </h1>
          {subtitle && (
            <p className="mt-2 text-sm leading-relaxed text-muted">{subtitle}</p>
          )}

          <div className="mt-8">{children}</div>

          {footer && <div className="mt-6 text-center text-xs text-muted">{footer}</div>}
        </div>
      </main>
    </div>
  )
}
