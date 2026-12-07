import { useCallback, useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import api, { AdminApiError, clearAdminCsrf, getCsrfToken, onAdminSessionExpired } from '../api/adminApi'
import { adminLogin, getAdmin, verifyTwoFactor } from '../api/auth.Api'
import { AuthContext } from './context'
import type { AuthState } from './context'
import type { Admin } from '../types/auth'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [queryClient] = useState(() => new QueryClient({ defaultOptions: { queries: {
    retry: false, refetchOnWindowFocus: false, staleTime: 60_000, gcTime: 300_000,
  } } }))
  const [state, setState] = useState<AuthState>('initializing')
  const [admin, setAdmin] = useState<Admin | null>(null)
  const [permissions, setPermissions] = useState<ReadonlySet<string>>(new Set())
  const [expiresAt, setExpiresAt] = useState<number | null>(null)
  const generation = useRef(0)
  const reset = useCallback((next: AuthState) => {
    queryClient.clear()
    generation.current++
    setAdmin(null)
    setPermissions(new Set())
    setExpiresAt(null)
    setState(next)
  }, [queryClient])
  const restore = useCallback(async () => {
    reset('initializing')
    const current = generation.current
    try {
      const me = await getAdmin()
      const grants = await api.get('/auth/permissions')
      if (current !== generation.current) return
      if (me.data.authenticated !== true || !Array.isArray(grants.data.data.permissions)) throw new Error('Invalid identity response')
      setAdmin(me.data.admin)
      setPermissions(new Set(grants.data.data.permissions))
      const expiry = me.data.session?.expires_at
      setExpiresAt(typeof expiry === 'number' ? expiry * 1000 : null)
      setState('authenticated')
    } catch (error) {
      if (current !== generation.current) return
      reset(error instanceof AdminApiError && error.status === 401 ? 'unauthenticated' : 'unavailable')
    }
  }, [reset])

  useEffect(() => { void restore() }, [restore])
  useEffect(() => onAdminSessionExpired(() => {
    if (state === 'authenticated' || state === 'pending') reset('expired')
  }), [reset, state])
  useEffect(() => {
    if (state !== 'authenticated' || expiresAt === null) return
    const timer = window.setTimeout(() => { clearAdminCsrf(); reset('expired') }, Math.max(0, expiresAt - Date.now()))
    return () => window.clearTimeout(timer)
  }, [state, expiresAt, reset])
  // Revalidate on focus so a revoked session or changed permissions cannot remain trusted.
  useEffect(() => {
    const check = () => { if (state === 'authenticated') void restore() }
    window.addEventListener('focus', check)
    return () => window.removeEventListener('focus', check)
  }, [state, restore])

  return <QueryClientProvider client={queryClient}><AuthContext.Provider value={{ state, admin, permissions, restore,
    login: async (email, password) => {
      const result = await adminLogin({ email, password })
      if (result.data?.two_factor_required !== true || result.data?.authenticated !== false) throw new Error('Two-factor verification required')
      reset('pending')
    },
    verify: async (code) => {
      try {
        const result = await verifyTwoFactor(code)
        if (result.data?.authenticated !== true) throw new Error('Authentication incomplete')
        await restore()
      } catch (error) {
        if (error instanceof AdminApiError && ['AUTHENTICATION_SESSION_EXPIRED', 'AUTHENTICATION_SESSION_INVALIDATED'].includes(error.code ?? '')) reset('expired')
        throw error
      }
    },
    cancel: () => { clearAdminCsrf(); reset('unauthenticated') },
    logout: async () => {
      await getCsrfToken()
      await api.post('/auth/logout')
      clearAdminCsrf()
      reset('unauthenticated')
    },
  }}>{children}</AuthContext.Provider></QueryClientProvider>
}
