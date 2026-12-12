import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import {
  Activity,
  BadgePercent,
  BarChart3,
  Bell,
  Boxes,
  CalendarDays,
  ChevronsLeft,
  ChevronsRight,
  CreditCard,
  FileText,
  Landmark,
  Languages,
  LayoutDashboard,
  LogOut,
  Menu,
  Package,
  ReceiptText,
  ScrollText,
  Settings,
  ShieldCheck,
  Tags,
  Truck,
  Users,
  Wallet,
  Warehouse,
  X,
  type LucideIcon,
} from 'lucide-react'
import { cn } from '../../lib/utils'
import { useAuth } from '../../features/auth/useAuth'
import { useI18n } from '../../features/i18n/I18nContext'
import { BrandLockup, BrandMark } from '../brand/BrandMark'

interface NavItem {
  to: string
  labelKey: string
  icon: LucideIcon
  end?: boolean
  permission?: string
}

interface PlannedModule {
  labelKey: string
  icon: LucideIcon
  phaseKey: string
}

const primaryNav: NavItem[] = [
  { to: '/', labelKey: 'nav.dashboard', icon: LayoutDashboard, end: true },
  { to: '/products', labelKey: 'nav.products', icon: Package, permission: 'products.view' },
  { to: '/categories', labelKey: 'nav.categories', icon: Tags, permission: 'products.view' },
  { to: '/suppliers', labelKey: 'nav.suppliers', icon: Users, permission: 'suppliers.view' },
  { to: '/customers', labelKey: 'nav.customers', icon: Users, permission: 'customers.view' },
  { to: '/warehouses', labelKey: 'nav.warehouses', icon: Warehouse, permission: 'warehouses.view' },
  { to: '/inventory', labelKey: 'nav.inventory', icon: Warehouse, permission: 'inventory.view' },
  { to: '/purchases', labelKey: 'nav.purchases', icon: Boxes, permission: 'purchases.view' },
  { to: '/purchase-returns', labelKey: 'nav.purchaseReturns', icon: Boxes, permission: 'purchases.view' },
  { to: '/quotations', labelKey: 'nav.quotations', icon: ReceiptText, permission: 'sales.view' },
  { to: '/custom-product-requests', labelKey: 'nav.customProductRequests', icon: ReceiptText, permission: 'sales.view' },
  { to: '/sales-orders', labelKey: 'nav.salesOrders', icon: Truck, permission: 'sales.view' },
  { to: '/sales-invoices', labelKey: 'nav.salesInvoices', icon: FileText, permission: 'sales.view' },
  { to: '/sales-returns', labelKey: 'nav.salesReturns', icon: ReceiptText, permission: 'sales.view' },
  { to: '/payments', labelKey: 'nav.payments', icon: CreditCard, permission: 'payments.view' },
  { to: '/receipts', labelKey: 'nav.receipts', icon: ReceiptText, permission: 'payments.view' },
  { to: '/supplier-payments', labelKey: 'nav.supplierPayments', icon: Wallet, permission: 'payments.view' },
  { to: '/commissions', labelKey: 'nav.commissions', icon: BadgePercent, permission: 'reports.view' },
  { to: '/expenses', labelKey: 'nav.expenses', icon: Wallet, permission: 'expenses.view' },
  { to: '/finance', labelKey: 'nav.finance', icon: Landmark, permission: 'accounting.view' },
  { to: '/distribution', labelKey: 'nav.distribution', icon: Truck, permission: 'trips.create' },
  { to: '/employee-advances', labelKey: 'nav.employeeAdvances', icon: Wallet, permission: 'employees.manage' },
  { to: '/salary-payments', labelKey: 'nav.salaryPayments', icon: Wallet, permission: 'employees.manage' },
  { to: '/stock-counts', labelKey: 'nav.stockCounts', icon: Warehouse, permission: 'inventory.view' },
  { to: '/customer-pricing', labelKey: 'nav.customerPricing', icon: BadgePercent, permission: 'customers.view' },
  { to: '/reports', labelKey: 'nav.reports', icon: BarChart3, permission: 'reports.view' },
  { to: '/notifications', labelKey: 'nav.notifications', icon: Bell },
  { to: '/settings', labelKey: 'nav.settings', icon: Settings, permission: 'settings.view' },
  { to: '/system', labelKey: 'nav.system', icon: Activity },
  { to: '/users', labelKey: 'nav.users', icon: Users, permission: 'users.view' },
  { to: '/roles', labelKey: 'nav.roles', icon: ShieldCheck, permission: 'roles.view' },
  { to: '/audit-logs', labelKey: 'nav.auditLogs', icon: ScrollText, permission: 'audit.view' },
]

const plannedModules: PlannedModule[] = []

const pageTitleKeys: Record<string, string> = {
  '/': 'title.dashboard',
  '/products': 'title.products',
  '/quotations': 'title.quotations',
  '/custom-product-requests': 'title.customProductRequests',
  '/sales-orders': 'title.salesOrders',
  '/sales-invoices': 'title.salesInvoices',
  '/sales-returns': 'title.salesReturns',
  '/payments': 'title.payments',
  '/receipts': 'title.receipts',
  '/supplier-payments': 'title.supplierPayments',
  '/commissions': 'title.commissions',
  '/expenses': 'title.expenses',
  '/finance': 'title.finance',
  '/distribution': 'title.distribution',
  '/employee-advances': 'title.employeeAdvances',
  '/salary-payments': 'title.salaryPayments',
  '/suppliers': 'title.suppliers',
  '/customers': 'title.customers',
  '/warehouses': 'title.warehouses',
  '/inventory': 'title.inventory',
  '/purchases': 'title.purchases',
  '/settings': 'title.settings',
  '/customer-pricing': 'title.customerPricing',
  '/categories': 'title.categories',
  '/purchase-returns': 'title.purchaseReturns',
  '/stock-counts': 'title.stockCounts',
  '/reports': 'title.reports',
  '/notifications': 'title.notifications',
  '/system': 'title.system',
  '/users': 'title.users',
  '/roles': 'title.roles',
  '/audit-logs': 'title.auditLogs',
}

function initialsOf(name?: string | null) {
  if (!name) return 'SR'
  return name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('')
}

function SidebarContent({
  collapsed,
  onNavigate,
  onToggleCollapse,
  showCollapse,
}: {
  collapsed: boolean
  onNavigate?: () => void
  onToggleCollapse?: () => void
  showCollapse?: boolean
}) {
  const { user, logout, hasPermission } = useAuth()
  const { t, dir } = useI18n()
  const visibleNav = primaryNav.filter(
    (item) => !item.permission || hasPermission(item.permission)
  )
  const CollapseIcon = dir === 'rtl' ? ChevronsRight : ChevronsLeft

  return (
    <div className="flex h-full flex-col">
      <div
        className={cn(
          'flex h-20 shrink-0 items-center gap-2 border-b border-cream/10 px-4',
          collapsed ? 'justify-center' : 'justify-between'
        )}
      >
        {collapsed ? (
          <NavLink to="/" onClick={onNavigate} aria-label={t('app.name')}>
            <BrandMark variant="saffron" />
          </NavLink>
        ) : (
          <>
            <NavLink to="/" onClick={onNavigate} aria-label={t('app.name')}>
              <BrandLockup inverted />
            </NavLink>
            {showCollapse && (
              <button
                type="button"
                onClick={onToggleCollapse}
                className="flex h-8 w-8 items-center justify-center rounded-lg text-cream/40 transition-colors hover:bg-cream/5 hover:text-cream"
                aria-label={t('common.collapseSidebar')}
                title={t('common.collapseSidebar')}
              >
                <CollapseIcon className="h-4 w-4" />
              </button>
            )}
          </>
        )}
      </div>

      <nav className="flex-1 overflow-y-auto px-3 py-5" aria-label={t('nav.workspace')}>
        <p
          className={cn(
            'mb-2 px-2 text-[9px] font-semibold uppercase tracking-[0.2em] text-cream/30',
            collapsed && 'sr-only'
          )}
        >
          {t('nav.workspace')}
        </p>
        <ul className="space-y-1">
          {visibleNav.map(({ to, labelKey, icon: Icon, end }) => {
            const label = t(labelKey)
            return (
            <li key={to}>
              <NavLink
                to={to}
                end={end}
                onClick={onNavigate}
                title={collapsed ? label : undefined}
                className={({ isActive }) =>
                  cn(
                    'group relative flex items-center gap-3 rounded-lg py-2.5 text-sm font-medium transition-colors',
                    collapsed ? 'justify-center px-0' : 'px-3',
                    isActive
                      ? 'bg-cream/[0.07] text-cream'
                      : 'text-cream/55 hover:bg-cream/[0.04] hover:text-cream/85'
                  )
                }
              >
                {({ isActive }) => (
                  <>
                    <span
                      className={cn(
                        'absolute top-1/2 h-5 w-[3px] -translate-y-1/2 bg-saffron transition-opacity ltr:left-0 ltr:rounded-r-full rtl:right-0 rtl:rounded-l-full',
                        isActive ? 'opacity-100' : 'opacity-0'
                      )}
                      aria-hidden="true"
                    />
                    <Icon
                      className={cn(
                        'h-[18px] w-[18px] shrink-0 transition-colors',
                        isActive ? 'text-saffron' : 'text-cream/40 group-hover:text-cream/70'
                      )}
                      strokeWidth={1.9}
                    />
                    {!collapsed && <span>{label}</span>}
                  </>
                )}
              </NavLink>
            </li>
          )})}
        </ul>

        {plannedModules.length > 0 && (
          <div className={cn('mt-7 border-t border-cream/10 pt-5', collapsed && 'mt-5')}>
            <p
              className={cn(
                'mb-3 px-2 text-[9px] font-semibold uppercase tracking-[0.2em] text-cream/30',
                collapsed && 'sr-only'
              )}
            >
              {t('nav.roadmap')}
            </p>
            <ul className="space-y-0.5" aria-label={t('nav.roadmap')}>
              {plannedModules.map(({ labelKey, icon: Icon, phaseKey }) => {
                const label = t(labelKey)
                const phase = t(phaseKey)
                return (
                <li key={labelKey}>
                  <div
                    className={cn(
                      'flex cursor-default items-center gap-3 rounded-lg py-2 text-xs text-cream/30',
                      collapsed ? 'justify-center px-0' : 'px-3'
                    )}
                    title={`${label} - ${phase}`}
                  >
                    <Icon className="h-4 w-4 shrink-0" strokeWidth={1.8} />
                    {!collapsed && (
                      <>
                        <span className="truncate">{label}</span>
                        <span className="ms-auto rounded border border-cream/10 px-1 py-0.5 text-[8px] font-semibold uppercase tracking-wider text-cream/25">
                          {phase}
                        </span>
                      </>
                    )}
                  </div>
                </li>
              )})}
            </ul>
          </div>
        )}
      </nav>

      <div className="shrink-0 border-t border-cream/10 p-3">
        {collapsed ? (
          <div className="flex flex-col items-center gap-2">
            <span
              className="flex h-9 w-9 items-center justify-center rounded-full bg-saffron/15 text-xs font-semibold text-saffron ring-1 ring-saffron/25"
              title={user?.name ?? t('common.signedIn')}
            >
              {initialsOf(user?.name)}
            </span>
            <button
              type="button"
              onClick={() => logout()}
              className="flex h-8 w-8 items-center justify-center rounded-lg text-cream/40 transition-colors hover:bg-cream/5 hover:text-cream"
              aria-label={t('common.signOut')}
              title={t('common.signOut')}
            >
              <LogOut className="h-4 w-4" />
            </button>
          </div>
        ) : (
          <div className="flex items-center gap-3 rounded-lg bg-cream/[0.04] p-2.5 ring-1 ring-inset ring-cream/10">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-saffron/15 text-xs font-semibold text-saffron ring-1 ring-saffron/25">
              {initialsOf(user?.name)}
            </span>
            <div className="min-w-0 flex-1 leading-tight">
              <p className="truncate text-xs font-semibold text-cream/90">{user?.name}</p>
              <p className="truncate text-[10px] text-cream/40">{user?.email}</p>
              <p className="truncate text-[9px] uppercase tracking-wide text-saffron/70">
                {user?.roles.map((role) => role.name).join(', ') || t('common.noRole')}
              </p>
            </div>
            <button
              type="button"
              onClick={() => logout()}
              className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-cream/40 transition-colors hover:bg-cream/10 hover:text-cream"
              aria-label={t('common.signOut')}
              title={t('common.signOut')}
            >
              <LogOut className="h-4 w-4" />
            </button>
          </div>
        )}
      </div>
    </div>
  )
}

export function AppShell({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  const { t, locale, setLocale, formatDate, dir } = useI18n()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  // The drawer is bound to the path it was opened on, so a route change closes it
  // during render instead of via a cascading effect.
  const [mobileOpenPath, setMobileOpenPath] = useState<string | null>(null)
  const [shellNow] = useState(() => new Date())
  const mobileOpen = mobileOpenPath === location.pathname
  const setMobileOpen = (open: boolean) => setMobileOpenPath(open ? location.pathname : null)

  const title = t(pageTitleKeys[location.pathname] ?? 'app.name')
  const dateLabel = useMemo(
    () =>
      formatDate(shellNow, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Karachi',
      }),
    [formatDate, shellNow],
  )
  const shellYear = shellNow.getFullYear()
  const ExpandIcon = dir === 'rtl' ? ChevronsLeft : ChevronsRight

  useEffect(() => {
    if (!mobileOpen) return
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMobileOpenPath(null)
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [mobileOpen])

  return (
    <div className="min-h-screen bg-cream">
      {/* Desktop sidebar */}
      <aside
        className={cn(
          'fixed inset-y-0 z-40 hidden border-cream/5 bg-ink transition-[width] duration-300 lg:block ltr:left-0 ltr:border-r rtl:right-0 rtl:border-l',
          collapsed ? 'w-[78px]' : 'w-[272px]'
        )}
      >
        <SidebarContent
          collapsed={collapsed}
          onToggleCollapse={() => setCollapsed((value) => !value)}
          showCollapse
        />
        {collapsed && (
          <button
            type="button"
            onClick={() => setCollapsed(false)}
            className="absolute top-[92px] flex h-6 w-6 items-center justify-center rounded-full border border-line bg-surface text-muted shadow-sm transition-colors hover:text-ink ltr:-right-3 rtl:-left-3"
            aria-label={t('common.expandSidebar')}
            title={t('common.expandSidebar')}
          >
            <ExpandIcon className="h-3.5 w-3.5" />
          </button>
        )}
      </aside>

      {/* Mobile drawer */}
      {mobileOpen && (
        <div
          className="fixed inset-0 z-40 bg-ink/60 backdrop-blur-sm lg:hidden"
          onClick={() => setMobileOpen(false)}
          aria-hidden="true"
        />
      )}
      <aside
        className={cn(
          'fixed inset-y-0 z-50 w-[280px] bg-ink shadow-panel transition-transform duration-300 lg:hidden ltr:left-0 rtl:right-0',
          mobileOpen
            ? 'translate-x-0'
            : 'ltr:-translate-x-full rtl:translate-x-full'
        )}
        aria-label={t('common.openNav')}
        aria-hidden={!mobileOpen}
      >
        <button
          type="button"
          onClick={() => setMobileOpen(false)}
          className="absolute top-3 z-10 flex h-8 w-8 items-center justify-center rounded-lg text-cream/50 hover:bg-cream/5 hover:text-cream ltr:right-3 rtl:left-3"
          aria-label={t('common.closeNav')}
        >
          <X className="h-4 w-4" />
        </button>
        <SidebarContent collapsed={false} onNavigate={() => setMobileOpen(false)} />
      </aside>

      <div
        className={cn(
          'flex min-h-screen flex-col transition-[padding] duration-300',
          collapsed ? 'lg:ps-[78px]' : 'lg:ps-[272px]'
        )}
      >
        <header className="sticky top-0 z-30 border-b border-line bg-surface/85 backdrop-blur-md">
          <div className="flex h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface text-ink lg:hidden"
              aria-label={t('common.openNav')}
            >
              <Menu className="h-4 w-4" />
            </button>

            <div className="min-w-0">
              <div className="flex items-center gap-1.5 text-[9px] font-semibold uppercase tracking-[0.16em] text-muted">
                <span>{t('app.name')}</span>
                <span className="text-line-strong">/</span>
                <span className="text-chili">{title}</span>
              </div>
              <p className="truncate font-display text-lg font-semibold leading-tight text-ink">
                {title}
              </p>
            </div>

            <div className="ms-auto flex items-center gap-3">
              <button
                type="button"
                onClick={() => setLocale(locale === 'en' ? 'ur' : 'en')}
                className="inline-flex items-center gap-2 rounded-full border border-line bg-cream px-3 py-1.5 text-[11px] font-medium text-muted transition-colors hover:text-ink"
                aria-label={t('common.language')}
                title={locale === 'en' ? t('common.urdu') : t('common.english')}
              >
                <Languages className="h-3.5 w-3.5 text-saffron" strokeWidth={2} />
                <span>{locale === 'en' ? 'اردو' : 'English'}</span>
              </button>

              <div className="hidden items-center gap-2 rounded-full border border-line bg-cream px-3 py-1.5 text-[11px] font-medium text-muted md:flex">
                <CalendarDays className="h-3.5 w-3.5 text-saffron" strokeWidth={2} />
                {dateLabel}
              </div>

              <div className="hidden h-8 w-px bg-line sm:block" aria-hidden="true" />

              <div className="flex items-center gap-2.5">
                <span className="flex h-9 w-9 items-center justify-center rounded-full bg-saffron-soft text-xs font-bold text-[#8a5207] ring-1 ring-inset ring-saffron/25">
                  {initialsOf(user?.name)}
                </span>
                <div className="hidden leading-tight sm:block">
                  <p className="text-xs font-semibold text-ink">{user?.name ?? t('common.signedIn')}</p>
                  <p className="max-w-[180px] truncate text-[10px] text-muted">{user?.email}</p>
                </div>
              </div>
            </div>
          </div>
        </header>

        <main className="mx-auto w-full max-w-[1440px] flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
          {children}
        </main>

        <footer className="border-t border-line/70 px-4 py-4 sm:px-6 lg:px-8">
          <div className="mx-auto flex max-w-[1440px] flex-col items-center justify-between gap-1 text-[10px] text-muted sm:flex-row">
            <span>(c) {shellYear} {t('footer.rights')}</span>
            <span>{t('footer.meta')}</span>
          </div>
        </footer>
      </div>
    </div>
  )
}
