import { useEffect, useState } from 'react'
import api from './adminApi'
import { useAdminAuth } from '../auth/context'
import type { Params } from '../management/data'

// Inspection responses never enter TanStack Query or browser storage. A new key
// hides the old response immediately; cancellation/unmount discards the evidence.
export function useInspection<T>(path: string, params: Params, enabled = true, revision = 0) {
  const { admin, permissions } = useAdminAuth()
  const key = JSON.stringify([admin?.id, [...permissions].sort(), path, params, revision, enabled])
  const [result, setResult] = useState<{ key: string; data?: T; error?: unknown }>({ key: '' })
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    if (!enabled) return
    const controller = new AbortController()
    let current = true
    api.get<{ data: T }>(path, { params: JSON.parse(JSON.stringify(params)), signal: controller.signal })
      .then((response) => { if (current) setResult({ key, data: response.data.data }) })
      .catch((error: unknown) => { if (current && !controller.signal.aborted) setResult({ key, error }) })
    return () => { current = false; controller.abort() }
    // key includes all request and authorization inputs.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, retry])
  return { data: enabled && result.key === key ? result.data : undefined, error: enabled && result.key === key ? result.error : undefined,
    loading: enabled && result.key !== key, reload: () => { setResult({ key: '' }); setRetry((value) => value + 1) } }
}
