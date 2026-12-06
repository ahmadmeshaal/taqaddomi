import { createContext, useContext } from 'react'
import type { Admin } from '../types/auth'
export type AuthState = 'initializing' | 'unauthenticated' | 'pending' | 'authenticated' | 'expired' | 'unavailable'
export const AuthContext = createContext<{
  state: AuthState; admin: Admin | null; permissions: ReadonlySet<string>;
  restore: () => Promise<void>; login: (email: string, password: string) => Promise<void>;
  verify: (code: string) => Promise<void>; cancel: () => void; logout: () => Promise<void>;
} | null>(null)
export function useAdminAuth() {
  const value = useContext(AuthContext)
  if (!value) throw new Error('Admin authentication provider required')
  return value
}
