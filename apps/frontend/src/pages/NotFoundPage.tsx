import { Link } from 'react-router-dom'
import { ArrowLeft, Compass } from 'lucide-react'
import { Button } from '../components/ui/Button'
import { BrandLockup } from '../components/brand/BrandMark'

export function NotFoundPage() {
  return (
    <div className="relative flex min-h-screen flex-col overflow-hidden bg-cream">
      <div className="absolute inset-0 bg-paper opacity-40" aria-hidden="true" />

      <header className="relative px-6 py-6 sm:px-10">
        <Link to="/" aria-label="Spice Route home">
          <BrandLockup />
        </Link>
      </header>

      <main className="relative flex flex-1 items-center justify-center px-6 pb-16">
        <div className="w-full max-w-lg text-center">
          <span className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-ink text-saffron shadow-card">
            <Compass className="h-7 w-7" strokeWidth={1.8} />
          </span>

          <p className="mt-6 font-display text-[5rem] font-semibold leading-none tracking-tight text-ink">
            404
          </p>
          <p className="mt-4 text-[11px] font-semibold uppercase tracking-[0.24em] text-chili">
            Off the route map
          </p>
          <h1 className="mt-2 font-display text-2xl font-semibold text-ink">
            This page could not be found
          </h1>
          <p className="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-muted">
            The address may have changed, or the module may not be part of the current
            foundation build.
          </p>

          <div className="mt-7 flex flex-col items-center justify-center gap-2 sm:flex-row">
            <Link to="/">
              <Button>
                <ArrowLeft className="h-4 w-4" />
                Return to dashboard
              </Button>
            </Link>
            <Link to="/system">
              <Button variant="outline">System status</Button>
            </Link>
          </div>
        </div>
      </main>

      <footer className="relative px-6 py-5 text-center text-[10px] uppercase tracking-[0.16em] text-muted sm:px-10">
        Spice Route · Wholesale Distribution ERP
      </footer>
    </div>
  )
}
