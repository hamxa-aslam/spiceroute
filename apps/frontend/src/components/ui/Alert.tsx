import React from 'react'
import { AlertCircle, CheckCircle2, Info, AlertTriangle } from 'lucide-react'
import { cn } from '../../lib/utils'

export interface AlertProps extends React.HTMLAttributes<HTMLDivElement> {
  variant?: 'info' | 'success' | 'warning' | 'destructive'
  title?: string
}

export function Alert({
  variant = 'info',
  title,
  children,
  className,
  ...props
}: AlertProps) {
  const icons = {
    info: <Info className="mt-0.5 h-5 w-5 shrink-0 text-info" />,
    success: <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-success" />,
    warning: <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-warning" />,
    destructive: <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-danger" />,
  }

  const variantStyles = {
    info: 'bg-info-soft/70 border-info/25 text-[#234f66]',
    success: 'bg-success-soft/70 border-success/25 text-[#2f5d3a]',
    warning: 'bg-warning-soft/70 border-warning/30 text-[#7a5700]',
    destructive: 'bg-danger-soft/70 border-danger/25 text-[#8f2b20]',
  }

  return (
    <div
      role="alert"
      className={cn(
        'flex gap-3 rounded-lg border p-4 text-sm',
        variantStyles[variant],
        className
      )}
      {...props}
    >
      {icons[variant]}
      <div className="space-y-1">
        {title && <h5 className="font-semibold leading-none">{title}</h5>}
        <div className="text-sm leading-relaxed opacity-90">{children}</div>
      </div>
    </div>
  )
}
