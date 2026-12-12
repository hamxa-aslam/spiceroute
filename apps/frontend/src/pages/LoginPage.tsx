import { useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { ArrowRight, KeyRound, Sparkles } from 'lucide-react'
import { useAuth } from '../features/auth/useAuth'
import { useI18n } from '../features/i18n/I18nContext'
import { ApiError } from '../lib/api/client'
import { Input } from '../components/ui/Input'
import { Button } from '../components/ui/Button'
import { Alert } from '../components/ui/Alert'
import { AuthLayout } from '../components/layout/AuthLayout'

type LoginFormValues = { email: string; password: string }

const DEMO_EMAIL = 'admin@spiceroute.dev'

export function LoginPage() {
  const { login } = useAuth()
  const { t } = useI18n()
  const navigate = useNavigate()
  const [serverError, setServerError] = useState<string | null>(null)

  const loginSchema = useMemo(
    () =>
      z.object({
        email: z.string().min(1, t('auth.emailRequired')).email(t('auth.emailInvalid')),
        password: z.string().min(1, t('auth.passwordRequired')),
      }),
    [t],
  )

  const {
    register,
    handleSubmit,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: {
      email: '',
      password: '',
    },
  })

  const onSubmit = async (values: LoginFormValues) => {
    setServerError(null)
    try {
      await login(values)
      navigate('/')
    } catch (err) {
      if (err instanceof ApiError) {
        setServerError(err.message)
      } else {
        setServerError(t('auth.unexpectedError'))
      }
    }
  }

  const fillDemoCredentials = () => {
    setValue('email', DEMO_EMAIL, { shouldValidate: true })
    setValue('password', 'password', { shouldValidate: true })
    setServerError(null)
  }

  return (
    <AuthLayout
      eyebrow={t('auth.administration')}
      title={t('auth.signInTitle')}
      subtitle={t('auth.signInSubtitle')}
      footer={
        <span>
          {t('auth.needAccount')}{' '}
          <Link
            to="/register"
            className="font-semibold text-chili underline-offset-4 hover:underline"
          >
            {t('auth.createOne')}
          </Link>
        </span>
      }
    >
      <div className="rounded-card border border-line bg-surface p-6 shadow-card sm:p-7">
        <div className="mb-5 flex items-center gap-3">
          <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-saffron-soft text-[#8a5207] ring-1 ring-inset ring-saffron/25">
            <KeyRound className="h-5 w-5" strokeWidth={1.9} />
          </span>
          <div>
            <p className="text-sm font-semibold text-ink">{t('auth.secureSession')}</p>
            <p className="text-[11px] text-muted">{t('auth.sanctum')}</p>
          </div>
        </div>

        {serverError && (
          <Alert variant="destructive" className="mb-5">
            {serverError}
          </Alert>
        )}

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <Input
            label={t('auth.email')}
            type="email"
            placeholder="you@spiceroute.dev"
            autoComplete="email"
            error={errors.email?.message}
            {...register('email')}
          />

          <Input
            label={t('auth.password')}
            type="password"
            placeholder={t('auth.passwordPlaceholder')}
            autoComplete="current-password"
            error={errors.password?.message}
            {...register('password')}
          />

          <Button type="submit" className="mt-2 w-full" size="lg" isLoading={isSubmitting}>
            {t('auth.signIn')}
            {!isSubmitting && <ArrowRight className="h-4 w-4 rtl:rotate-180" />}
          </Button>
        </form>

        <div className="mt-5 rounded-lg border border-dashed border-line bg-cream/60 p-3">
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div className="text-[11px] leading-relaxed text-muted">
              <span className="font-semibold text-ink">{t('auth.devAccess')}</span>
              <br />
              {DEMO_EMAIL}
            </div>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              onClick={fillDemoCredentials}
              className="shrink-0"
            >
              <Sparkles className="h-3.5 w-3.5" />
              {t('auth.fillDemo')}
            </Button>
          </div>
        </div>
      </div>
    </AuthLayout>
  )
}
