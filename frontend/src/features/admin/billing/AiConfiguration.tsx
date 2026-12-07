import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { FormField } from '@/components/shared/admin-components'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { useInspection, contentError } from '../content/data'
import { Boundary } from '../content/components'
import { AdminApiError } from '../api/adminApi'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { BillingFields } from './components'
import { features, settingsBounds, modelCatalog } from './data'
import { billingMessages } from './messages'

function SettingsForm({ data, models, submit }: { data: Record<string, unknown>; models: string[]; submit: (changes: Record<string, unknown>) => void }) {
  const { language } = usePreferences(), m = billingMessages(language), [draft, setDraft] = useState<Record<string, string>>({}), [error, setError] = useState(false)
  const settings = (data.settings ?? {}) as Record<string, unknown>
  return <form className="grid gap-4" onSubmit={(event) => {
    event.preventDefault(); const changes: Record<string, unknown> = {}
    for (const key of ['enabled', 'requests_enabled']) if (draft[key] === 'true' || draft[key] === 'false') changes[key] = draft[key] === 'true'
    if (draft.provider === 'gemini') changes.provider = 'gemini'
    if (draft.model === '__null') changes.model = null
    else if (models.includes(draft.model)) changes.model = draft.model
    for (const key of Object.keys(settingsBounds)) {
      if (draft[key + '-mode'] === 'null') changes[key] = null
      else if (draft[key + '-mode'] === 'set') { const value = Number(draft[key]); if (!Number.isInteger(value) || draft[key] === undefined || draft[key] === '' || value < settingsBounds[key][0] || value > settingsBounds[key][1]) { setError(true); return } changes[key] = value }
    }
    if (!Object.keys(changes).length) { setError(true); return }
    submit(changes)
  }}>
    <BillingFields data={data} keys={['revision']} /><BillingFields data={settings} keys={['enabled', 'requests_enabled', 'provider', 'model', ...Object.keys(settingsBounds)]} />
    {['enabled', 'requests_enabled'].map((key) => <div className="flex flex-wrap items-center justify-between gap-2" key={key}><span className="text-sm">{m[key]}</span><Select label={m[key]} value={draft[key] ?? '__keep'} options={[{ value: '__keep', label: m.keep }, { value: 'true', label: m.on }, { value: 'false', label: m.off }]} onValueChange={(value) => setDraft({ ...draft, [key]: value })} /></div>)}
    <FormField id="ai-provider-change" label={m.provider}>{(props) => <Select id={props.id} label={m.provider} value={draft.provider ?? '__keep'} options={[{ value: '__keep', label: m.keep }, { value: 'gemini', label: m.gemini }]} onValueChange={(value) => setDraft({ ...draft, provider: value })} />}</FormField>
    <FormField id="ai-model-change" label={m.model}>{(props) => <Select id={props.id} label={m.model} value={draft.model ?? '__keep'} options={[{ value: '__keep', label: m.keep }, { value: '__null', label: m.clearValue }, ...models.map((value) => ({ value, label: value }))]} onValueChange={(value) => setDraft({ ...draft, model: value })} />}</FormField><p className="text-xs text-muted-foreground">{m.modelHelp}</p>
    <div className="grid gap-3 sm:grid-cols-2">{Object.entries(settingsBounds).map(([key, [min, max]]) => <div key={key} className="grid gap-2 rounded-lg border p-3"><span className="text-sm">{m[key]} ({min}–{max})</span><Select label={m[key]} value={draft[key + '-mode'] ?? 'keep'} options={[{ value: 'keep', label: m.keep }, { value: 'null', label: m.clearValue }, { value: 'set', label: m.setValue }]} onValueChange={(value) => setDraft({ ...draft, [key + '-mode']: value })} />
      {draft[key + '-mode'] === 'set' && <FormField id={'ai-' + key} label={m[key]}>{(props) => <Input {...props} type="number" required min={min} max={max} step={1} value={draft[key] ?? ''} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })} />}</FormField>}
    </div>)}</div>{error && <p role="alert">{m.validation}</p>}<Button className="w-fit" type="submit" disabled={!Number.isInteger(data.revision) || Number(data.revision) < 0}>{m.reviewChanges}</Button>
  </form>
}
function FeatureEditor({ feature, fallback, close, submit }: { feature: string; fallback?: Record<string, unknown>; close: () => void; submit: (value: Record<string, unknown>, enabled: boolean) => void }) {
  const { language } = usePreferences(), m = billingMessages(language), { permissions } = useAdminAuth(), [enabled, setEnabled] = useState<string | null>(null)
  const hasRead = permissions.has('ai.analytics.view'), read = useInspection<Record<string, unknown>>('/ai/features/' + feature, {}, hasRead)
  const state = hasRead ? read : { loading: false, data: fallback, reload: () => {} }
  return <Dialog open onOpenChange={(open) => { if (!open) close() }}><DialogContent showCloseButton={false}><DialogTitle>{m.configureFeature}: {m[feature]}</DialogTitle><DialogDescription>{m.quotaUnknown}</DialogDescription><Boundary state={state}>{(value) => <>
    <BillingFields data={value} keys={['revision', 'configured', 'quota_key']} /><Select label={m.configureFeature} value={enabled ?? (value.enabled === true ? 'true' : 'false')} options={[{ value: 'true', label: m.on }, { value: 'false', label: m.off }]} onValueChange={setEnabled} />
    <div className="flex justify-end gap-2"><Button variant="outline" onClick={close}>{m.cancel}</Button><Button disabled={!Number.isInteger(value.revision)} onClick={() => submit(value, (enabled ?? String(value.enabled === true)) === 'true')}>{m.reviewChanges}</Button></div>
  </>}</Boundary></DialogContent></Dialog>
}
export default function AiConfiguration() {
  const { language } = usePreferences(), m = billingMessages(language), { permissions } = useAdminAuth(), [revision, setRevision] = useState(0), [feature, setFeature] = useState(''), [spec, setSpec] = useState<MutationSpec | null>(null)
  const analytics = permissions.has('ai.analytics.view'), manage = permissions.has('ai.settings.manage')
  const settings = useInspection<Record<string, unknown>>('/ai/settings', {}, manage, revision), list = useInspection<Record<string, unknown>>('/ai/features', {}, analytics, revision), providers = useInspection<Record<string, unknown>>('/ai/providers', {}, analytics, revision)
  const config = analytics ? list.data : settings.data, byFeature = (config?.features ?? {}) as Record<string, Record<string, unknown>>
  function update(path: string, expected: unknown, changes: Record<string, unknown>) {
    if (!Number.isInteger(expected) || Number(expected) < 0) return
    setFeature(''); setSpec({ title: m.configuration, target: m.configuration + ' · ' + m.expected_revision + ' ' + expected, path, method: 'patch', proof: true, idempotent: true, body: { expected_revision: expected, ...changes }, fields: [{ key: 'reason', label: 'reason', min: 10, max: 1000 }],
      formatError: (failure) => { if (failure instanceof AdminApiError && failure.status === 409) { setRevision((value) => value + 1); return m.settingsConflict } return contentError(failure, language) } })
  }
  return <div className="grid gap-4"><p className="text-sm text-muted-foreground">{m.providerHelp}</p><p className="text-sm text-muted-foreground">{m.journeyHelp}</p>
    {analytics && <Boundary state={providers}>{(data) => <Card className="gap-3 p-4"><h2 className="font-semibold">{m.provider}: {m.gemini}</h2><p className="text-sm">{m.modelHelp}</p><p className="break-words text-sm">{modelCatalog(data).join(' · ') || m.unavailable}</p></Card>}</Boundary>}
    {manage && <Boundary state={settings}>{(data) => <Card className="p-5"><SettingsForm key={String(data.revision)} data={data} models={modelCatalog(providers.data)} submit={(changes) => update('/ai/settings', data.revision, changes)} /></Card>}</Boundary>}
    <Boundary state={analytics ? list : settings}>{(data) => <div className="grid gap-3 md:grid-cols-2">{features.filter((key) => (data.features as Record<string, unknown> | undefined)?.[key]).map((key) => {
      const row = (data.features as Record<string, Record<string, unknown>>)[key]
      return <Card key={key} className="gap-3 p-4"><h2 className="font-semibold">{m[key]}</h2><BillingFields data={{ feature_enabled: row.enabled, configured: row.configured, quota_key: row.quota_key }} keys={['feature_enabled', 'configured', 'quota_key']} />{manage && <Button variant="outline" className="w-fit" onClick={() => setFeature(key)}>{m.configureFeature}: {m[key]}</Button>}</Card>
    })}</div>}</Boundary>
    {feature && <FeatureEditor key={feature + ':' + revision} feature={feature} fallback={{ revision: config?.revision, feature, ...byFeature[feature] }} close={() => setFeature('')} submit={(data, enabled) => update('/ai/features/' + feature, data.revision, { enabled })} />}
    {spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => setRevision((value) => value + 1)} />}
  </div>
}
