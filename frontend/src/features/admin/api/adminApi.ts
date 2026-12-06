import axios from "axios";

export type AdminErrorKind = 'unauthorized' | 'forbidden' | 'session-expired' | 'csrf' | 'validation' | 'reauthentication' | 'unexpected'
export type AdminPagination = { current_page: number; last_page: number; per_page: number; total: number }
export type AdminPage<T> = { items: T[]; pagination: AdminPagination }
export type AdminEnvelope<T> = { success: boolean; data: T; message?: string }
type ErrorBody = { code?: string; message?: string; errors?: Record<string, string[]> }

export class AdminApiError extends Error {
  readonly kind: AdminErrorKind
  readonly status?: number
  readonly code?: string
  readonly fields?: Record<string, string[]>

  constructor(message: string, kind: AdminErrorKind, status?: number, code?: string, fields?: Record<string, string[]>) {
    super(message)
    this.name = 'AdminApiError'
    this.kind = kind
    this.status = status
    this.code = code
    this.fields = fields
  }
}

let csrfToken: string | undefined
const expiredListeners = new Set<() => void>()
export function onAdminSessionExpired(listener: () => void) {
  expiredListeners.add(listener)
  return () => { expiredListeners.delete(listener) }
}
export function clearAdminCsrf() { csrfToken = undefined }

const adminApi = axios.create({
  baseURL: import.meta.env.VITE_ADMIN_API_URL || '/api/v1/admin',
  withCredentials: true,
  withXSRFToken: false,
  allowAbsoluteUrls: false,
  headers: {
    Accept: "application/json",
  },
});

adminApi.interceptors.request.use((request) => {
  const method = request.method?.toUpperCase()
  if (csrfToken && (method === 'POST' || method === 'PUT' || method === 'PATCH' || method === 'DELETE')) {
    request.headers.set('X-CSRF-TOKEN', csrfToken)
  }
  return request
})

adminApi.interceptors.response.use((response) => {
  const rotated = response.data?.data?.csrf_token
  if (typeof rotated === 'string' && rotated) csrfToken = rotated
  return response
}, (failure: unknown) => {
  if (!axios.isAxiosError<ErrorBody>(failure) || axios.isCancel(failure)) return Promise.reject(failure)
  const status = failure.response?.status
  const body = failure.response?.data
  const code = body?.code
  let kind: AdminErrorKind = 'unexpected'
  if (code === 'REAUTHENTICATION_REQUIRED') kind = 'reauthentication'
  else if (code === 'SESSION_EXPIRED' || code === 'SESSION_INVALIDATED') kind = 'session-expired'
  else if (status === 401) kind = 'unauthorized'
  else if (status === 403) kind = 'forbidden'
  else if (status === 419) kind = 'csrf'
  else if (status === 422) kind = 'validation'
  if (kind === 'session-expired' || kind === 'unauthorized' || kind === 'csrf') csrfToken = undefined
  if (code === 'UNAUTHENTICATED' || kind === 'session-expired') expiredListeners.forEach((listener) => listener())
  return Promise.reject(new AdminApiError(body?.message ?? 'Administrative request failed.', kind, status, code, body?.errors))
})

export async function getCsrfToken() {
  const response = await adminApi.get<AdminEnvelope<{ csrf_token: string }>>('/csrf-token')
  return response.data.data.csrf_token
}

export default adminApi;
