import { Link } from 'react-router-dom'
import { LogOut, ShieldCheck, User as UserIcon } from 'lucide-react'
import { useAuth } from '../../features/auth/useAuth'
import { Button } from '../ui/Button'
import { Badge } from '../ui/Badge'
import { BrandLockup } from '../brand/BrandMark'

export function Navbar() {
  const { user, logout } = useAuth()

  return (
    <header className="sticky top-0 z-30 border-b border-line bg-surface/90 backdrop-blur-md">
      <div className="mx-auto flex h-16 max-w-[1440px] items-center justify-between px-4 sm:px-6 lg:px-8">
        <Link to="/" className="flex items-center gap-2.5" aria-label="Spice Route dashboard">
          <BrandLockup />
          <Badge variant="secondary" className="ml-1 hidden text-[9px] sm:inline-flex">
            ERP
          </Badge>
        </Link>

        {user && (
          <div className="flex items-center gap-3">
            <div className="hidden items-center gap-2 rounded-full border border-line bg-cream px-3 py-1.5 text-[11px] text-muted md:flex">
              <ShieldCheck className="h-3.5 w-3.5 text-success" />
              <span>Sanctum session</span>
            </div>

            <div className="flex items-center gap-2 text-sm text-body">
              <span className="flex h-8 w-8 items-center justify-center rounded-full bg-saffron-soft text-[#8a5207] ring-1 ring-inset ring-saffron/25">
                <UserIcon className="h-4 w-4" />
              </span>
              <span className="hidden font-medium sm:inline">{user.name}</span>
            </div>

            <Button
              variant="outline"
              size="sm"
              onClick={() => logout()}
              title="Sign out"
            >
              <LogOut className="h-4 w-4 sm:mr-1.5" />
              <span className="hidden sm:inline">Logout</span>
            </Button>
          </div>
        )}
      </div>
    </header>
  )
}
