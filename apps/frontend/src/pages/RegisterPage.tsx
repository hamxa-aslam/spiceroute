import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { ArrowRight, UserPlus } from 'lucide-react'
import { useAuth } from '../features/auth/useAuth'
import { ApiError } from '../lib/api/client'
import { Input } from '../components/ui/Input'
import { Button } from '../components/ui/Button'
import { Alert } from '../components/ui/Alert'
import { AuthLayout } from '../components/layout/AuthLayout'

const registerSchema = z
  .object({
    name: z.string().min(2, 'Name must be at least 2 characters'),
    email: z.string().min(1, 'Email is required').email('Must be a valid email address'),
    password: z.string().min(8, 'Password must be at least 8 characters'),
    password_confirmation: z.string().min(1, 'Password confirmation is required'),
  })
  .refine((data) => data.password === data.password_confirmation, {
    message: 'Passwords do not match',
    path: ['password_confirmation'],
  })

type RegisterFormValues = z.infer<typeof registerSchema>

export function RegisterPage() {
  const { register: registerUser } = useAuth()
  const navigate = useNavigate()
  const [serverError, setServerError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<RegisterFormValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      name: '',
      email: '',
      password: '',
      password_confirmation: '',
    },
  })

  const onSubmit = async (values: RegisterFormValues) => {
    setServerError(null)
    try {
      await registerUser(values)
      navigate('/')
    } catch (err) {
      if (err instanceof ApiError) {
        if (err.errors) {
          Object.entries(err.errors).forEach(([field, messages]) => {
            setError(field as keyof RegisterFormValues, {
              type: 'server',
              message: messages[0],
            })
          })
        } else {
          setServerError(err.message)
        }
      } else {
        setServerError('An unexpected error occurred during registration.')
      }
    }
  }

  return (
    <AuthLayout
      eyebrow="New account"
      title="Create your account"
      subtitle="Registration is intended for authorised Spice Route team members. Your administrator will assign your role and permissions."
      footer={
        <span>
          Already have an account?{' '}
          <Link
            to="/login"
            className="font-semibold text-chili underline-offset-4 hover:underline"
          >
            Sign in
          </Link>
        </span>
      }
    >
      <div className="rounded-card border border-line bg-surface p-6 shadow-card sm:p-7">
        <div className="mb-5 flex items-center gap-3">
          <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-saffron-soft text-[#8a5207] ring-1 ring-inset ring-saffron/25">
            <UserPlus className="h-5 w-5" strokeWidth={1.9} />
          </span>
          <div>
            <p className="text-sm font-semibold text-ink">Team member profile</p>
            <p className="text-[11px] text-muted">Access is governed by role permissions</p>
          </div>
        </div>

        {serverError && (
          <Alert variant="destructive" className="mb-5">
            {serverError}
          </Alert>
        )}

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <Input
            label="Full name"
            placeholder="e.g. Ahmed Raza"
            autoComplete="name"
            error={errors.name?.message}
            {...register('name')}
          />

          <Input
            label="Email address"
            type="email"
            placeholder="you@spiceroute.dev"
            autoComplete="email"
            error={errors.email?.message}
            {...register('email')}
          />

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input
              label="Password"
              type="password"
              placeholder="At least 8 characters"
              autoComplete="new-password"
              error={errors.password?.message}
              {...register('password')}
            />

            <Input
              label="Confirm password"
              type="password"
              placeholder="Re-enter password"
              autoComplete="new-password"
              error={errors.password_confirmation?.message}
              {...register('password_confirmation')}
            />
          </div>

          <Button type="submit" className="mt-2 w-full" size="lg" isLoading={isSubmitting}>
            Create account
            {!isSubmitting && <ArrowRight className="h-4 w-4" />}
          </Button>
        </form>

        <p className="mt-5 border-t border-line pt-4 text-[11px] leading-relaxed text-muted">
          New accounts receive the least-privileged role by default. A Business Owner
          or Administrator must grant additional permissions.
        </p>
      </div>
    </AuthLayout>
  )
}
