import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { PageHeader } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import { useWorkspace } from '../review/data'
import type { Params } from '../management/data'
import { BillingFields } from './components'
import { amount, modelCatalog } from './data'
import { billingMessages } from './messages'
import AiConfiguration from './AiConfiguration'
import { AiPeriod, AiSummary, UsageList, UserUsage } from './AiViews'

function Analysis({ tab, params, onTimezone }: { tab: string; params: Params; onTimezone: (value: string) => void }) {
  const { language } = usePreferences(), m = billingMessages(language)
  const read = useInspection<Record<string, unknown>>('/ai/' + (tab === 'analytics' ? 'statistics' : tab), params)
  useEffect(() => { const zone = (read.data?.period as Record<string, unknown> | undefined)?.timezone; if (typeof zone === 'string') onTimezone(zone) }, [read.data, onTimezone])
  return <Boundary state={read}>{(data) => tab === 'errors' ? <ul className="grid gap-3">{Array.isArray(data.categories) && (data.categories as Record<string, unknown>[]).map((row, index) => <li key={index} className="rounded-lg border p-3">{m[String(row.value)] ?? m.other}: {typeof row.count === 'number' ? row.count : m.unavailable}</li>)}</ul> : <AiSummary data={data} trends={tab === 'analytics'} />}</Boundary>
}
export function UsageDetail({ id }: { id: string }) {
  const { language } = usePreferences(), m = billingMessages(language), read = useWorkspace('/ai/usage/' + id)
  return <><PageHeader title={m.usage + ' #' + id} description={m.costHelp} action={<Button variant="outline" nativeButton={false} render={<Link to="/admin/ai" />}>{m.back}</Button>} /><Boundary state={{ ...read, reload: read.refresh }}>{(data) => <Card className="gap-4 p-5"><BillingFields data={data} keys={['id', 'feature', 'provider', 'model', 'status', 'input_tokens', 'output_tokens', 'total_recorded_tokens', 'duration_ms', 'error_category', 'created_at']} /><p className="text-sm"><bdi>{amount(data.estimated_cost, data.cost_currency, m.unavailable, 6)}</bdi></p><p className="text-xs text-muted-foreground">{m.costHelp}</p></Card>}</Boundary></>
}
export default function AiPage() {
  const { language } = usePreferences(), m = billingMessages(language), { permissions } = useAdminAuth()
  const tabs = [...(permissions.has('ai.analytics.view') ? ['overview', 'analytics', 'errors'] : []), ...(permissions.has('ai.usage.view') ? ['usage'] : []), ...(permissions.has('ai.analytics.view') || permissions.has('ai.settings.manage') ? ['configuration'] : []), ...(permissions.has('ai.usage.view') && permissions.has('users.view') ? ['users'] : [])]
  const [selected, setSelected] = useState(tabs[0] ?? ''), [params, setParams] = useState<Params>({ period: 'last_30_days', granularity: 'day' })
  const tab = tabs.includes(selected) ? selected : tabs[0]
  const [timezone, setTimezone] = useState<string | undefined>(undefined)
  const providers = useInspection<Record<string, unknown>>('/ai/providers', {}, ['usage', 'users'].includes(tab) && permissions.has('ai.analytics.view'))
  return <><PageHeader title={m.ai} description={m.providerHelp} /><div className="mb-4 flex flex-wrap gap-1" role="tablist" aria-label={m.ai} onKeyDown={(event) => {
    const index = tabs.indexOf(tab), direction = language === 'ar' ? -1 : 1, next = event.key === 'ArrowRight' ? (index + direction + tabs.length) % tabs.length : event.key === 'ArrowLeft' ? (index - direction + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : -1
    if (next >= 0) { event.preventDefault(); setSelected(tabs[next]); document.getElementById('ai-tab-' + tabs[next])?.focus() }
  }}>{tabs.map((key) => <Button key={key} role="tab" id={'ai-tab-' + key} aria-selected={tab === key} aria-controls="ai-panel" tabIndex={tab === key ? 0 : -1} variant={tab === key ? 'secondary' : 'ghost'} onClick={() => setSelected(key)}>{m[key]}</Button>)}</div>
    <div role="tabpanel" id="ai-panel" aria-labelledby={'ai-tab-' + tab} className="grid gap-4">{tab !== 'configuration' && <AiPeriod params={params} change={setParams} timezone={timezone} />}
      {tab === 'configuration' ? <AiConfiguration /> : tab === 'usage' ? <UsageList key={JSON.stringify(params)} period={params} models={modelCatalog(providers.data)} onTimezone={setTimezone} /> : tab === 'users' ? <UserUsage key={JSON.stringify(params)} period={params} models={modelCatalog(providers.data)} onTimezone={setTimezone} /> : <Analysis tab={tab} params={params} onTimezone={setTimezone} />}
    </div>
  </>
}
