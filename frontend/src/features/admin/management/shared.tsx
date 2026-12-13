import type { ReactNode } from 'react'
import { ErrorState, LoadingState } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import { labelValue, managementError } from './data'

export function Result<T>({ query, children, loadingLabel }: { query: { isPending: boolean; error: Error | null; data?: T; refetch: () => unknown }; children: (data: T) => ReactNode; loadingLabel?: string }) {
  const { language } = usePreferences()
  const m = managementMessages(language)
  if (query.isPending) return <LoadingState label={loadingLabel ?? m.loading} />
  if (query.error) return <ErrorState message={managementError(query.error, language)} retryLabel={m.retry} retry={() => { query.refetch() }} />
  return query.data ? children(query.data) : null
}

export function Fields({ values, literalStrings = false }: { values: [string, unknown][]; literalStrings?: boolean }) {
  const { language } = usePreferences()
  return <dl className="grid gap-3 sm:grid-cols-2">{values.map(([label, value]) => <div className="min-w-0 rounded-lg border p-3" key={label}>
    <dt className="text-xs text-muted-foreground">{label}</dt><dd className="mt-1 break-words text-sm font-medium">{literalStrings && typeof value === 'string' && value ? value : labelValue(value, language)}</dd>
  </div>)}</dl>
}
