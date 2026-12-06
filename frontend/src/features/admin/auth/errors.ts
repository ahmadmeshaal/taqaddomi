import { authMessages } from './messages'
import { AdminApiError } from '../api/adminApi'

export function safeAuthError(error: unknown, language: string) {
  const m = authMessages(language)
  if (!(error instanceof AdminApiError)) return m.failed
  if (error.status === 429) return m.throttled
  if (error.status === 419) return m.csrf
  if (error.code === 'TOTP_NOT_CONFIGURED') return m.enrollment
  if (error.code?.startsWith('AUTHENTICATION_SESSION_') || error.code === 'UNAUTHENTICATED') return m.expired
  if (error.status === 401 || error.status === 422) return m.invalid
  if (error.status === 403) return m.denied
  return m.failed
}
