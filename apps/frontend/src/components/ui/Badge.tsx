import React from 'react'
import { cn } from '../../lib/utils'

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
  variant?: 'default' | 'success' | 'warning' | 'destructive' | 'info' | 'secondary'
}

export function Badge({
  className,
  variant = 'default',
  children,
  ...props
}: BadgeProps) {
  const variantStyles = {
    default: 'bg-saffron-soft text-[#8a5207] border-saffron/30',
    success: 'bg-success-soft text-success border-success/25',
    warning: 'bg-warning-soft text-[#8a6200] border-warning/30',
    destructive: 'bg-danger-soft text-danger border-danger/25',
    info: 'bg-info-soft text-info border-info/25',
    secondary: 'bg-cream text-muted border-line',
  }

  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-[0.08em]',
        variantStyles[variant],
        className
      )}
      {...props}
    >
      {children}
    </span>
  )
}
