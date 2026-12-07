import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import api, { AdminApiError, getCsrfToken } from '../api/adminApi'
import { usePreferences } from '@/providers/preferences-context'
import { taxonomyMessages } from './messages'
import { taxonomyError } from './data'
import type { Operation, TaxonomyKind } from './data'

export function useTaxonomyMutation(kind: TaxonomyKind, operation: Operation, saved: () => void) {
  const cache = useQueryClient()
  const { language } = usePreferences()
  const m = taxonomyMessages(language)
  const inFlight = useRef(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [fields, setFields] = useState<Record<string, string>>({})
  const path = '/' + kind + (operation.id ? '/' + operation.id : '')
  async function submit(payload: Record<string, unknown>) {
    if (inFlight.current) return
    inFlight.current = true; setBusy(true); setError(''); setFields({})
    try {
      await getCsrfToken()
      const lifecycle = operation.action === 'activate' || operation.action === 'deactivate'
      await api.request({ method: operation.action === 'edit' ? 'patch' : 'post', url: path + (lifecycle ? '/' + operation.action : ''), data: payload })
      saved()
      await Promise.allSettled([
        cache.invalidateQueries({ predicate: (query) => query.queryKey[0] === 'management' && String(query.queryKey[3]).startsWith('/' + kind) }),
        cache.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      ])
    } catch (failure) {
      setError(taxonomyError(failure, language))
      if (failure instanceof AdminApiError && failure.status === 422) {
        const messages: Record<string, string> = { name: m.invalidName, name_en: m.invalidName, name_ar: m.invalidName, slug: m.invalidSlug, icon: m.invalidIcon, reason: m.invalidReason }
        setFields(Object.fromEntries(Object.keys(failure.fields ?? {}).filter((field) => Object.hasOwn(messages, field)).map((field) => [field, messages[field]])))
      }
      if (failure instanceof AdminApiError && [404, 409].includes(failure.status ?? 0)) {
        await cache.invalidateQueries({ predicate: (query) => query.queryKey[0] === 'management' && String(query.queryKey[3]).startsWith('/' + kind) && query.queryKey[3] !== path })
      }
    } finally { inFlight.current = false; setBusy(false) }
  }
  return { busy, error, fields, submit }
}
