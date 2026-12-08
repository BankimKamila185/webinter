import { Globe, LayoutDashboard, LogOut, Plus, Settings } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export function Navbar() {
  const { user, logout } = useAuth();
  const location = useLocation();

  const isActive = (path: string) =>
    location.pathname === path
      ? 'text-neutral-900 font-medium bg-neutral-100'
      : 'text-neutral-600 hover:text-neutral-900 hover:bg-neutral-50';

  return (
    <header className="sticky top-0 z-30 border-b border-neutral-200 bg-white/95 backdrop-blur-sm">
      <div className="mx-auto flex h-14 max-w-6xl items-center justify-between px-4 sm:px-6">
        <Link to={user ? '/dashboard' : '/'} className="flex items-center gap-2.5">
          <div className="flex h-8 w-8 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-900 text-white">
            <Globe className="h-4 w-4" />
          </div>
          <span className="text-sm font-semibold tracking-tight text-neutral-900">
            AI Builds My Website
          </span>
        </Link>

        {user ? (
          <nav className="flex items-center gap-1.5 sm:gap-2">
            <Link
              to="/dashboard"
              className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm transition ${isActive('/dashboard')}`}
            >
              <LayoutDashboard className="h-4 w-4" />
              <span className="hidden sm:inline">Dashboard</span>
            </Link>
            <Link
              to="/onboarding"
              className="inline-flex items-center gap-1.5 rounded-md bg-neutral-900 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-neutral-800"
            >
              <Plus className="h-4 w-4" />
              <span>New Website</span>
            </Link>
            <Link
              to="/settings"
              className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm transition ${isActive('/settings')}`}
              title="Account Settings"
            >
              <Settings className="h-4 w-4" />
              <span className="hidden md:inline">Settings</span>
            </Link>
            <button
              type="button"
              onClick={() => void logout()}
              className="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm text-neutral-600 transition hover:bg-neutral-100 hover:text-neutral-900"
              title="Sign out"
            >
              <LogOut className="h-4 w-4" />
              <span className="hidden md:inline">Log out</span>
            </button>
          </nav>
        ) : (
          <nav className="flex items-center gap-3">
            <Link
              to="/login"
              className="rounded-md px-3 py-1.5 text-sm font-medium text-neutral-700 transition hover:bg-neutral-100 hover:text-neutral-900"
            >
              Sign in
            </Link>
            <Link
              to="/register"
              className="rounded-md bg-neutral-900 px-3.5 py-1.5 text-sm font-medium text-white transition hover:bg-neutral-800"
            >
              Get started
            </Link>
          </nav>
        )}
      </div>
    </header>
  );
}
