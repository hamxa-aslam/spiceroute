import { Route } from 'lucide-react'
import { cn } from '../../lib/utils'

export interface BrandMarkProps {
  /** `ink` for light surfaces, `saffron` for the dark sidebar. */
  variant?: 'ink' | 'saffron'
  className?: string
}

/**
 * Spice Route brand mark: a routed path inside a soft tile with a chili seal.
 * Purely presentational; the accessible name lives on the surrounding link.
 */
export function BrandMark({ variant = 'ink', className }: BrandMarkProps) {
  const isSaffron = variant === 'saffron'

  return (
    <span
      aria-hidden="true"
      className={cn(
        'relative inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
        isSaffron
          ? 'bg-saffron text-ink shadow-[0_6px_18px_-8px_rgba(232,137,12,0.9)]'
          : 'bg-ink text-saffron ring-1 ring-black/5',
        className
      )}
    >
      <Route className="h-5 w-5" strokeWidth={2.25} />
      <span
        className={cn(
          'absolute -right-1 -top-1 h-2.5 w-2.5 rounded-full bg-chili ring-2',
          isSaffron ? 'ring-ink' : 'ring-white'
        )}
      />
    </span>
  )
}

export interface BrandLockupProps {
  /** Use on the ink sidebar, where text must be cream. */
  inverted?: boolean
  /** Hide the tagline when space is tight. */
  compact?: boolean
  className?: string
}

export function BrandLockup({ inverted = false, compact = false, className }: BrandLockupProps) {
  return (
    <span className={cn('flex items-center gap-3', className)}>
      <BrandMark variant={inverted ? 'saffron' : 'ink'} />
      <span className="flex min-w-0 flex-col leading-none">
        <span
          className={cn(
            'font-display text-[19px] font-semibold tracking-tight',
            inverted ? 'text-cream' : 'text-ink'
          )}
        >
          Spice Route
        </span>
        {!compact && (
          <span
            className={cn(
              'mt-1 text-[9px] font-semibold uppercase tracking-[0.22em]',
              inverted ? 'text-cream/45' : 'text-muted'
            )}
          >
            Wholesale Distribution
          </span>
        )}
      </span>
    </span>
  )
}
