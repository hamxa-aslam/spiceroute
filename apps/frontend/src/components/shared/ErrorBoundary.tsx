import { Component, type ErrorInfo, type ReactNode } from 'react'
import { AlertCircle, RotateCcw } from 'lucide-react'
import { Button } from '../ui/Button'
import { BrandMark } from '../brand/BrandMark'

interface Props {
  children: ReactNode
  fallback?: ReactNode
}

interface State {
  hasError: boolean
  error: Error | null
}

export class ErrorBoundary extends Component<Props, State> {
  public override state: State = {
    hasError: false,
    error: null,
  }

  public static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error }
  }

  public override componentDidCatch(error: Error, errorInfo: ErrorInfo): void {
    console.error('Uncaught error in component tree:', error, errorInfo)
  }

  private handleReset = (): void => {
    this.setState({ hasError: false, error: null })
    window.location.reload()
  }

  public override render(): ReactNode {
    if (this.state.hasError) {
      if (this.props.fallback) {
        return this.props.fallback
      }

      return (
        <div className="flex min-h-screen items-center justify-center bg-cream p-4">
          <div className="w-full max-w-md space-y-4 rounded-card border border-line bg-surface p-6 text-center shadow-card">
            <BrandMark className="mx-auto" />
            <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-danger-soft text-danger">
              <AlertCircle className="h-6 w-6" />
            </div>
            <h2 className="font-display text-xl font-semibold text-ink">Application error</h2>
            <p className="text-sm leading-relaxed text-muted">
              An unexpected error occurred while rendering this interface. Your data has not
              been changed.
            </p>
            {this.state.error && (
              <pre className="overflow-x-auto rounded-lg border border-line bg-cream p-3 text-left text-xs text-body">
                {this.state.error.message}
              </pre>
            )}
            <Button onClick={this.handleReset} className="w-full">
              <RotateCcw className="mr-2 h-4 w-4" />
              Reload page
            </Button>
          </div>
        </div>
      )
    }

    return this.props.children
  }
}
