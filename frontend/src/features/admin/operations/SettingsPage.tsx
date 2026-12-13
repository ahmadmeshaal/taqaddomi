import { useState } from 'react'
import { Card } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { PageHeader } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import { Fields } from '../management/shared'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import type { AdminPage } from '../api/adminApi'
import { billingMessages } from '../billing/messages'
import { operationLabel } from './labels'

type Row = Record<string, unknown>
function Projection({ data, keys }: { data: Row; keys: string[] }) { const { language } = usePreferences(); return <Fields literalStrings values={keys.map((key) => [operationLabel(language, key), typeof data[key] === 'object' ? undefined : typeof data[key] === 'string' && !['key', 'value', 'previous_value', 'effective_value', 'persisted_value', 'reporting_timezone', 'occurred_at'].includes(key) ? operationLabel(language, String(data[key])) : data[key]])} /> }
export default function SettingsPage() {
  const { language } = usePreferences(), ar = language === 'ar', m = billingMessages(language), { permissions } = useAdminAuth()
  const [view, setView] = useState('settings'), [selected, setSelected] = useState('dashboard.timezone'), [revision, setRevision] = useState(0), [page, setPage] = useState(1), [size, setSize] = useState(20), [search, setSearch] = useState(''), [zone, setZone] = useState(''), [spec, setSpec] = useState<MutationSpec | null>(null)
  const settings = useInspection<{ items: Row[]; revision: number }>('/settings', {}, view === 'settings', revision)
  const groups = useInspection<{ groups: Record<string, string[]> }>('/settings/groups', {}, view === 'settings')
  const detail = useInspection<Row>('/settings/' + selected, {}, view === 'settings', revision)
  const history = useInspection<AdminPage<Row & { id: number }>>('/settings/history', { page, per_page: size }, view === 'history', revision)
  const status = useInspection<Row>('/system/status', {}, view === 'status')
  const capabilities = useInspection<Row>('/system/capabilities', {}, view === 'status')
  const zones = [...new Set(['UTC', 'Asia/Amman', ...Intl.supportedValuesOf('timeZone')])]
  return <><PageHeader title={ar ? 'إعدادات النظام' : 'System settings'} description={ar ? 'تغيير المنطقة الزمنية للتقارير فقط؛ مناطق المستخدمين والتذكيرات لا تتغير.' : 'Reporting timezone changes leave user and tracker timezones intact.'} /><div className="mb-4 flex flex-wrap gap-2">{['settings', 'history', 'status'].map((tab) => <Button key={tab} variant="outline" onClick={() => setView(tab)}>{operationLabel(language, tab)}</Button>)}</div>
    {view === 'settings' && <><Boundary state={groups}>{(data) => <div className="mb-4 flex flex-wrap gap-2">{Object.entries(data.groups).filter(([group]) => ['localization', 'commerce'].includes(group)).map(([group, keys]) => <span key={group}>{operationLabel(language, group)}: {keys.filter((key) => ['dashboard.timezone', 'dashboard.week_start', 'commerce.demo_enabled'].includes(key)).join(', ')}</span>)}</div>}</Boundary><Boundary state={settings}>{(data) => <div className="grid gap-3">{data.items.filter((item) => ['dashboard.timezone', 'dashboard.week_start', 'commerce.demo_enabled'].includes(String(item.key))).map((item) => <Card className="p-4" key={String(item.key)}><Button variant="ghost" onClick={() => setSelected(String(item.key))}>{String(item.key)}</Button><Projection data={item} keys={['effective_value', 'persisted_value', 'persisted_state', 'editable']} /></Card>)}</div>}</Boundary><Card className="mt-4 gap-3 p-4"><h2>{selected}</h2><Boundary state={detail}>{(data) => <><Projection data={data} keys={['revision', 'group', 'effective_value', 'persisted_value', 'persisted_state', 'editable']} />{selected === 'dashboard.timezone' && permissions.has('system_settings.manage') && Number.isSafeInteger(data.revision) && Number(data.revision) >= 0 && <><Input placeholder={ar ? 'البحث عن منطقة زمنية' : 'Search timezones'} aria-label={ar ? 'البحث عن منطقة زمنية' : 'Search timezones'} value={search} onChange={(event) => setSearch(event.target.value)} /><div role="group" aria-label={ar ? 'المناطق الزمنية' : 'Timezones'} className="max-h-48 overflow-auto rounded-lg border">{zones.filter((value) => value.toLowerCase().includes(search.toLowerCase())).map((value) => <Button className="w-full justify-start" variant={zone === value ? 'secondary' : 'ghost'} aria-pressed={zone === value} key={value} onClick={() => setZone(value)}>{value}</Button>)}</div><Button disabled={!zones.includes(zone)} onClick={() => setSpec({ title: ar ? 'تحديث المنطقة الزمنية' : 'Update reporting timezone', target: zone, path: '/settings/dashboard.timezone', method: 'patch', proof: true, body: { value: zone, expected_revision: data.revision } })}>{ar ? 'تعديل' : "Edit"}</Button></>}</>}</Boundary></Card></>}
    {view === 'history' && <Boundary state={history}>{(data) => <Card className="gap-3 p-4">{data.items.map((item) => <Projection key={item.id} data={item} keys={['id', 'key', 'actor_id', 'occurred_at', 'previous_value', 'value']} />)}<DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(value) => { setSize(value); setPage(1) }} /></Card>}</Boundary>}
    {view === 'status' && <div className="grid gap-4"><Card className="p-4"><Boundary state={status}>{(data) => <><Projection data={data} keys={['admin_api', 'database']} /><Projection data={(data.queue ?? {}) as Row} keys={['mode', 'worker_status']} /></>}</Boundary></Card><Card className="p-4"><Boundary state={capabilities}>{(data) => <><Projection data={data} keys={['reporting_timezone', 'real_payments', 'external_ai_execution', 'messaging_runtime']} /><Projection data={(data.demo_subscription_grants ?? {}) as Row} keys={['implemented', 'enabled']} /></>}</Boundary></Card></div>}
    {spec && <MutationDialog spec={spec} close={() => { setSpec(null); setRevision((value) => value + 1) }} success={() => { setRevision((value) => value + 1); setZone('') }} />}
  </>
}
