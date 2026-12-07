import { useState } from 'react'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { FormField } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { billingPeriods, flags, quotas, limitsValid, slugs } from './data'
import type { Row } from './data'
import { billingMessages } from './messages'

export function PlanEditor({ item, close, submit }: { item?: Row; close: () => void; submit: (body: Record<string, unknown>) => void }) {
  const { language } = usePreferences(), m = billingMessages(language)
  const existing = (item?.feature_limits ?? {}) as Record<string, unknown>
  const [slug, setSlug] = useState(String(item?.slug ?? '')), [name, setName] = useState(String(item?.name ?? '')), [price, setPrice] = useState(String(item?.price ?? ''))
  const [active, setActive] = useState(item ? String(item.is_active) : 'true'), [error, setError] = useState(false)
  const [values, setValues] = useState<Record<string, string>>(() => Object.fromEntries([
    ...flags.map((key) => [key, item ? typeof existing[key] === 'boolean' ? String(existing[key]) : '' : 'false']),
    ...quotas.map((key) => [key, item ? typeof (existing[key] as { limit?: unknown } | undefined)?.limit === 'number' ? String((existing[key] as { limit: number }).limit) : '' : '0']),
  ]))
  const boolOptions = [{ value: '', label: m.choose }, { value: 'true', label: m.on }, { value: 'false', label: m.off }]
  const free = slug === 'free'
  return <Dialog open onOpenChange={(open) => { if (!open) close() }}><DialogContent className="max-h-[90dvh] overflow-y-auto" showCloseButton={false}>
    <DialogTitle>{item ? m.editPlan : m.createPlan}</DialogTitle><DialogDescription>{m.frozenHelp}</DialogDescription>
    <form className="grid gap-4" onSubmit={(event) => {
      event.preventDefault()
      const feature_limits = { ...Object.fromEntries(flags.map((key) => [key, values[key] === 'true' ? true : values[key] === 'false' ? false : null])),
        ...Object.fromEntries(quotas.map((key) => [key, { limit: values[key] === '' ? null : Number(values[key]), period: 'month' }])) }
      if (!slugs.includes(slug) || !limitsValid(feature_limits) || !['true', 'false'].includes(active)) { setError(true); return }
      submit({ name: name.trim(), ...(item ? {} : { slug }), price: free ? '0.000' : price, currency: 'JOD', billing_period: billingPeriods[slug], feature_limits, is_active: free || active === 'true' })
    }}>
      <FormField id="plan-name" label={m.name}>{(props) => <Input {...props} required maxLength={80} value={name} onChange={(event) => setName(event.target.value)} />}</FormField>
      {item ? <p className="text-sm">{m.slug}: <bdi>{slug}</bdi></p> : <Select label={m.slug} value={slug} options={[{ value: '', label: m.choose }, ...slugs.map((value) => ({ value, label: m[value] }))]} onValueChange={setSlug} />}
      <FormField id="plan-price" label={m.price}>{(props) => <Input {...props} required disabled={free} inputMode="decimal" pattern="[0-9]{1,9}(\.[0-9]{1,3})?" value={free ? '0.000' : price} onChange={(event) => setPrice(event.target.value)} />}</FormField>
      <p className="text-sm">{m.currency}: JOD · {m.billing_period}: {m[billingPeriods[slug]] ?? m.unavailable}</p>
      {free ? <p className="text-xs text-muted-foreground">{m.freeHelp}</p> : <Select label={m.is_active} value={active} options={boolOptions} onValueChange={setActive} />}
      <fieldset className="grid gap-3 rounded-lg border p-3"><legend className="px-1 text-sm font-semibold">{m.limits}</legend>
        {flags.map((key) => <div className="flex flex-wrap items-center justify-between gap-2" key={key}><span className="text-sm">{m[key]}</span><Select label={m[key]} value={values[key]} options={boolOptions} onValueChange={(value) => setValues({ ...values, [key]: value })} /></div>)}
        {quotas.map((key) => <FormField key={key} id={'limit-' + key} label={m[key]}>{(props) => <Input {...props} required type="number" step={1} min={0} max={100000} value={values[key]} onChange={(event) => setValues({ ...values, [key]: event.target.value })} />}</FormField>)}
      </fieldset><p className="text-xs text-muted-foreground">{m.quotaHelp}</p>
      {error && <p role="alert">{m.validation}</p>}<div className="flex justify-end gap-2"><Button variant="outline" type="button" onClick={close}>{m.cancel}</Button><Button type="submit">{m.reviewChanges}</Button></div>
    </form>
  </DialogContent></Dialog>
}
