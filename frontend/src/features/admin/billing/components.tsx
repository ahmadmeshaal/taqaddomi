import { Fields } from '../management/shared'
import { usePreferences } from '@/providers/preferences-context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { useState } from 'react'
import { amount, flags, quotas, limitsValid, validTerms } from './data'
import { billingMessages } from './messages'

const enums = new Set(['slug', 'billing_period', 'status', 'temporal_status', 'source', 'resolution', 'feature', 'provider', 'error_category', 'denial_reason', 'quota_key'])
export function BillingFields({ data, keys }: { data: Record<string, unknown>; keys: string[] }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <Fields literalStrings values={keys.filter((key) => Object.hasOwn(data, key)).map((key) => [m[key] ?? key,
    enums.has(key) && typeof data[key] === 'string' ? m[data[key] as string] ?? m.other : data[key]])} />
}
export function Limits({ value }: { value: unknown }) {
  const { language } = usePreferences(), m = billingMessages(language)
  if (!limitsValid(value)) return <p className="text-sm text-muted-foreground">{m.unavailable}</p>
  return <><Fields literalStrings values={[...flags.map((key) => [m[key], value[key]] as [string, unknown]), ...quotas.map((key) => [m[key], String((value[key] as { limit: number }).limit) + ' / ' + m.month] as [string, unknown])]} /><p className="text-xs text-muted-foreground">{m.quotaHelp}</p></>
}
export function Terms({ value, planId }: { value: unknown; planId?: unknown }) {
  const { language } = usePreferences(), m = billingMessages(language)
  if (!validTerms(value, planId)) return <div className="rounded-lg border p-4"><h3 className="font-semibold">{m.terms_unavailable}</h3><p className="mt-2 text-sm text-muted-foreground">{m.termsHelp}</p></div>
  return <section className="grid gap-3 rounded-lg border p-4"><h3 className="font-semibold">{m.frozen}</h3><BillingFields data={value} keys={['plan_id', 'name', 'slug', 'billing_period']} />
    <Fields literalStrings values={[[m.frozen_price, amount(value.price, value.currency, m.unavailable)]]} /><Limits value={value.feature_limits} /><p className="text-xs text-muted-foreground">{m.frozenHelp}</p></section>
}
export function Entitlement({ data }: { data: Record<string, unknown> }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <div className="grid gap-4"><BillingFields data={data} keys={['user_id', 'subscription_id', 'source', 'resolution', 'features_enabled']} />
    <section className="grid gap-3"><h3 className="font-semibold">{m.effective_plan}</h3><BillingFields data={(data.effective_plan ?? {}) as Record<string, unknown>} keys={['id', 'slug', 'name']} /></section>
    <h3 className="font-semibold">{m.configured_limits}</h3><Limits value={data.configured_limits} /><h3 className="font-semibold">{m.feature_limits}</h3><Limits value={data.feature_limits} /></div>
}
export function UserSubscription({ id }: { id: string }) {
  const { language } = usePreferences(), m = billingMessages(language), [open, setOpen] = useState(false)
  const read = useInspection<Record<string, unknown>>('/users/' + id + '/subscription', {}, open)
  return <Card className="gap-4 p-5"><h2 className="font-semibold">{m.userSubscription}</h2><Button className="w-fit" variant="outline" onClick={() => setOpen(!open)}>{open ? m.hide : m.resolveUser}</Button>{open && <Boundary state={read}>{(data) => <Entitlement data={data} />}</Boundary>}</Card>
}
export function SafeMetrics({ data, keys }: { data: Record<string, unknown>; keys: string[] }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <dl className="grid gap-3 sm:grid-cols-2">{keys.filter((key) => Object.hasOwn(data, key)).map((key) => {
    const value = data[key]
    return <div key={key}><dt className="text-xs text-muted-foreground">{m[key]}</dt><dd className="mt-1 text-sm">{typeof value === 'number' ? value.toLocaleString(language) : typeof value === 'boolean' ? value ? m.yes : m.no
      : value && typeof value === 'object' ? Object.entries(value).filter(([name, count]) => Object.hasOwn(m, name) && typeof count === 'number').map(([name, count]) => `${m[name]}: ${count}`).join(' · ') : m.unavailable}</dd></div>
  })}</dl>
}
