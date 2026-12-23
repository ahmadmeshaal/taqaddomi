import { useCallback, useEffect, useState } from 'react'
import { profileApi } from './profile-api'

type Result<T> = { path: string; data?: T; failed?: boolean }

export function useProgress<T extends { next_midnight?: string }>(path: string) {
  const [result, setResult] = useState<Result<T>>()
  const [revision, setRevision] = useState(0)
  const retry = useCallback(() => setRevision(value => value + 1), [])
  useEffect(() => {
    let request: AbortController
    let timer: number | undefined
    function read() {
      request?.abort()
      clearTimeout(timer)
      const current = new AbortController()
      request = current
      setResult({ path })
      profileApi.get<{ data: T }>(path, { signal: current.signal }).then(({ data }) => {
        if (current.signal.aborted) return
        setResult({ path, data: data.data })
        if (data.data.next_midnight) {
          timer = window.setTimeout(read, Math.max(1000, Date.parse(data.data.next_midnight) - Date.now() + 100))
        }
      }).catch(() => { if (!current.signal.aborted) setResult({ path, failed: true }) })
    }
    read()
    window.addEventListener('focus', read)
    window.addEventListener('journey-progress-changed', read)
    return () => {
      request.abort()
      clearTimeout(timer)
      window.removeEventListener('focus', read)
      window.removeEventListener('journey-progress-changed', read)
    }
  }, [path, revision])
  return { ...(result?.path === path ? result : {}), retry }
}
