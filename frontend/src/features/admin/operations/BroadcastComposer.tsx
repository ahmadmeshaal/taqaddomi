import { useRef, useState } from 'react'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/select'
import { operationLabel } from './labels'
import { usePreferences } from '@/providers/preferences-context'
import api, { getCsrfToken } from '../api/adminApi'
import { contentError } from '../content/data'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'

export function BroadcastComposer({ success }: { success: () => void }) {
  const { language } = usePreferences(), ar = language === 'ar'
  const [audience, setAudience] = useState('adult_users'), [title, setTitle] = useState(''), [body, setBody] = useState(''), [preview, setPreview] = useState<{ key: string; count: number } | null>(null), [busy, setBusy] = useState(false), [error, setError] = useState(''), [spec, setSpec] = useState<MutationSpec | null>(null)
  const locked = useRef(false), input = { audience, title, body }, key = JSON.stringify(input)
  return <Card className="mb-4 gap-3 p-4"><h2>{ar ? 'إنشاء بث جماعي' : 'Compose broadcast'}</h2><form className="grid gap-3" onSubmit={async (event) => {
    event.preventDefault(); if (locked.current) return; locked.current = true; setBusy(true); setError(''); const captured = key
    try { await getCsrfToken(); const result = (await api.post<{ data: { eligible_recipients: number } }>('/notifications/broadcasts/preview', input)).data.data; setPreview({ key: captured, count: result.eligible_recipients }) } catch (failure) { setError(contentError(failure, language)) } finally { locked.current = false; setBusy(false) }
  }}><Select label={ar ? 'الجمهور' : 'Audience'} value={audience} onValueChange={setAudience} options={['regular_users', 'adult_users', 'creators', 'premium_subscribers'].map((value) => ({ value, label: operationLabel(language, value) }))} /><Input placeholder={ar ? 'العنوان' : 'Title'} aria-label={ar ? 'العنوان' : 'Title'} required minLength={3} maxLength={120} value={title} onChange={(event) => setTitle(event.target.value)} /><textarea placeholder={ar ? 'الرسالة' : 'Message'} className="min-h-24 rounded-lg border bg-background p-3" aria-label={ar ? 'الرسالة' : 'Message'} required minLength={10} maxLength={1000} value={body} onChange={(event) => setBody(event.target.value)} /><Button disabled={busy} type="submit">{ar ? 'معاينة الجمهور من الخادم' : 'Preview server audience'}</Button></form>
    <section className="rounded-lg border p-4"><h3 className="font-semibold">{title}</h3><p className="whitespace-pre-wrap break-words">{body}</p></section><p className="text-sm text-muted-foreground">{ar ? 'المستلمون البالغون المؤهلون يعاد التحقق منهم عند التسليم. المعاينة تقديرية. التسليم يعني التخزين في قاعدة البيانات فقط.' : 'Eligible verified adults are checked again at delivery. Preview is an estimate. Delivered means stored in the database only.'}</p>
    {error && <p role="alert">{error}</p>}{preview?.key === key && <><p>{ar ? 'المستلمون المؤهلون' : 'Eligible recipients'}: {preview.count}</p><Button disabled={preview.count < 1} onClick={() => setSpec({ title: ar ? 'تأكيد البث' : 'Confirm broadcast', target: title + ' · ' + audience + ' · ' + preview.count, path: '/notifications/broadcasts', body: { ...input, confirm: true }, proof: true, idempotent: true })}>{ar ? 'تأكيد' : 'Review and confirm'}</Button></>}{spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => { setPreview(null); setTitle(''); setBody(''); success() }} />}
  </Card>
}
