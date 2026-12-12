import React from 'react'
import { cn } from '../../lib/utils'
import { Spinner } from './Spinner'

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'default' | 'secondary' | 'outline' | 'destructive' | 'accent' | 'ghost'
  size?: 'sm' | 'md' | 'lg'
  isLoading?: boolean
}

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  (
    {
      className,
      variant = 'default',
      size = 'md',
      isLoading = false,
      disabled,
      children,
      ...props
    },
    ref
  ) => {
    const baseClasses =
      'inline-flex items-center justify-center font-semibold rounded-lg transition-all duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-cream disabled:opacity-50 disabled:pointer-events-none cursor-pointer active:translate-y-px'

    const variantClasses = {
      default:
        'bg-saffron text-ink shadow-[0_6px_16px_-10px_rgba(232,137,12,0.9)] hover:bg-saffron-dark focus-visible:ring-saffron',
      secondary:
        'bg-saffron-soft text-ink ring-1 ring-inset ring-saffron/25 hover:bg-[#f8e3c2] focus-visible:ring-saffron',
      outline:
        'border border-line bg-surface text-ink hover:border-line-strong hover:bg-cream focus-visible:ring-saffron',
      destructive:
        'bg-danger text-white shadow-[0_6px_16px_-10px_rgba(192,57,43,0.9)] hover:bg-[#a93226] focus-visible:ring-danger',
      accent:
        'bg-chili text-white shadow-[0_6px_16px_-10px_rgba(179,54,27,0.9)] hover:bg-chili-dark focus-visible:ring-chili',
      ghost:
        'bg-transparent text-body hover:bg-cream hover:text-ink focus-visible:ring-saffron',
    }

    const sizeClasses = {
      sm: 'text-xs px-3 py-1.5 gap-1.5',
      md: 'text-sm px-4 py-2 gap-2',
      lg: 'text-base px-6 py-2.5 gap-2.5',
    }

    return (
      <button
        ref={ref}
        disabled={disabled || isLoading}
        className={cn(baseClasses, variantClasses[variant], sizeClasses[size], className)}
        {...props}
      >
        {isLoading && <Spinner size={size === 'lg' ? 'md' : 'sm'} />}
        {children}
      </button>
    )
  }
)

Button.displayName = 'Button'
