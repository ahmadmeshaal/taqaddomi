import { useEffect, useRef, useState, type FormEvent } from 'react'
import axios from 'axios'
import { Link, useNavigate } from 'react-router'
import { profileApi, profileMutation } from '../profile/profile-api'
import { entryCount } from './journey-format'
import './entries.css'

export type EntryJourney = { id: number; title: string; start_date: string; local_today: string; day: number | null; type?: 'journey' | 'habit'; can_share_entries?: boolean; can_check_in?: boolean }
type Attachment = { id: number; type: 'image' | 'video' | 'link'; url: string }
type Entry = {
  id: number; title: string | null; content: string | null; activity_date: string;
  duration_minutes: number | null; check_in?: boolean; backdated?: boolean; saved_streak_eligible?: boolean; visibility: 'private' | 'public'; editable: boolean; attachments: Attachment[]
}
type Page<T> = { data: T[]; meta: { current_page: number; last_page: number; total?: number } }
type Preview = { id: string; file: File; type: 'image' | 'video'; url: string }
const icon = (glyph: string) => <span className="icon" aria-hidden="true">{glyph}</span>
const entryPath = (tracker: number) => '/trackers/' + tracker + '/entries'

function entryError(error: unknown, ar: boolean) {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status
    if (status === 404 || status === 403) return ar ? 'هذا السجل غير متاح أو ليس لديك إذن للوصول إليه.' : 'This entry is unavailable or you do not have access.'
    if (status === 409) return ar ? 'يمكن تعديل التقدم في رحلة نشطة فقط.' : 'Entries can only be changed on an active tracker.'
    if (status === 413) return ar ? 'حجم المرفقات أكبر من حد التحميل.' : 'The attachments exceed the upload limit.'
    if (status === 422) {
      const errors = error.response?.data?.errors
      if (ar) {
        if (errors?.activity_date) return 'اختر تاريخًا من اليوم الأول إلى اليوم حسب توقيت الرحلة.'
        if (errors?.link) return 'أدخل رابطًا يبدأ بـ HTTP أو HTTPS.'
        if (errors?.visibility) return 'هذه الرحلة غير مؤهلة للمشاركة العامة.'
        if (errors?.content) return 'أضف نصًا أو صورة أو فيديو أو رابطًا.'
        return 'تحقق من الحقول وأنواع المرفقات وأحجامها.'
      }
      const first = Object.values(errors ?? {}).flat()[0]
      if (typeof first === 'string') return first
    }
  }
  return ar ? 'تعذر إكمال الإجراء. حاول مرة أخرى.' : 'Could not complete the action. Try again.'
}

function Pager({ meta, change, ar }: { meta: Page<unknown>['meta']; change: (page: number) => void; ar: boolean }) {
  if (meta.last_page < 2) return null
  return <div className="journey-pager">
    <button type="button" className="btn-tactile-white" disabled={meta.current_page < 2} onClick={() => change(meta.current_page - 1)}>{ar ? 'السابق' : 'Previous'}</button>
    <span><bdi>{meta.current_page} / {meta.last_page}</bdi></span>
    <button type="button" className="btn-tactile-white" disabled={meta.current_page >= meta.last_page} onClick={() => change(meta.current_page + 1)}>{ar ? 'التالي' : 'Next'}</button>
  </div>
}

function Media({ item, ar }: { item: Pick<Attachment, 'type' | 'url'>; ar: boolean }) {
  const [unavailable, setUnavailable] = useState(false)
  if (unavailable) return <p role="status">{ar ? 'المرفق غير متاح.' : 'Attachment unavailable.'}</p>
  if (item.type === 'link') return <a href={item.url} target="_blank" rel="noopener noreferrer">{icon('link')}<bdi>{item.url}</bdi></a>
  if (item.type === 'video') return <video controls playsInline preload="metadata" aria-label={ar ? 'فيديو التقدم' : 'Progress video'} src={item.url} onError={() => setUnavailable(true)} />
  return <img loading="lazy" src={item.url} alt={ar ? 'صورة التقدم المرفقة' : 'Attached progress photo'} onError={() => setUnavailable(true)} />
}

type ComposerProps = { journey: EntryJourney; ar: boolean; entry?: Entry; selectedDate?: string; cancel: () => void; saved: () => void }

function Composer({ journey, ar, entry, selectedDate, cancel, saved }: ComposerProps) {
  const photo = useRef<HTMLInputElement>(null)
  const video = useRef<HTMLInputElement>(null)
  const submitting = useRef(false)
  const requestKey = useRef<string | null>(null)
  const urls = useRef(new Set<string>())
  const [draft, setDraft] = useState<Preview[]>([])
  const [removed, setRemoved] = useState<number[]>([])
  const originalLink = entry?.attachments.find(item => item.type === 'link')?.url ?? ''
  const [link, setLink] = useState(originalLink)
  const [showLink, setShowLink] = useState(!!originalLink)
  const [busy, setBusy] = useState(false)
  const [progress, setProgress] = useState<number | null>(null)
  const [error, setError] = useState('')
  const retained = entry?.attachments.filter(item => item.type !== 'link' && !removed.includes(item.id)) ?? []
  useEffect(() => {
    const active = urls.current
    return () => { active.forEach(url => URL.revokeObjectURL(url)); active.clear() }
  }, [])

  function pick(input: HTMLInputElement, type: Preview['type']) {
    const files = Array.from(input.files ?? [])
    input.value = ''
    if (files.length + draft.length + retained.length > 4 || files.some(file => file.size > (type === 'image' ? 10 : 50) * 1024 ** 2 || !file.size)) {
      setError(ar ? 'أرفق أربعة ملفات كحد أقصى. الصور حتى 10 MiB والفيديو حتى 50 MiB.' : 'Attach up to four files. Photos are limited to 10 MiB and videos to 50 MiB.')
      return
    }
    setError('')
    const previews = files.map(file => {
      const url = URL.createObjectURL(file)
      urls.current.add(url)
      return { id: url, file, type, url }
    })
    setDraft(old => [...old, ...previews])
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting.current) return
    const form = new FormData(event.currentTarget)
    if (!entry?.check_in && !String(form.get('content')).trim() && !link.trim() && !retained.length && !draft.length) {
      setError(ar ? 'أضف نصًا أو صورة أو فيديو أو رابطًا.' : 'Add text, a photo, a video or a link.')
      return
    }
    if (entry) form.set('_method', 'PATCH')
    if (link !== originalLink) form.set('link', link.trim())
    removed.forEach(id => form.append('remove_attachments[]', String(id)))
    draft.forEach(item => form.append('files[]', item.file))
    if (!entry && journey.type === 'habit') requestKey.current ??= crypto.randomUUID()
    submitting.current = true
    setBusy(true); setError(''); setProgress(draft.length ? 0 : null)
    try {
      await profileMutation(entryPath(journey.id) + (entry ? '/' + entry.id : ''), form, 'POST', 'json', event => {
        if (draft.length && event.total) setProgress(Math.min(100, Math.round(event.loaded / event.total * 100)))
      }, requestKey.current ?? undefined)
      saved()
    } catch (failure) { setError(entryError(failure, ar)) }
    finally { submitting.current = false; setBusy(false); setProgress(null) }
  }

  return <form onSubmit={event => void submit(event)} className="entry-card">
    <header className="card-heading">
      <div className="heading-icon">{icon('edit_note')}</div>
      <div><h2 id="entry-form-title">{entry ? (ar ? 'تعديل التقدم' : 'Edit Entry') : (ar ? 'إضافة تقدم' : 'Add Entry')}</h2>
        <p>{ar ? 'سجّل ما أنجزته في رحلتك.' : 'Record what you worked on in your tracker.'}</p></div>
      <button type="button" className="close-button" onClick={cancel} disabled={busy} aria-label={ar ? 'إغلاق' : 'Close'}>{icon('close')}</button>
    </header>
    <fieldset disabled={busy} className="entry-fields">
      <div className="field-group"><span>{ar ? 'المتتبع' : 'Tracker'}</span>
        <div className="tracker-picker"><span className="tracker-dot" /><strong>{journey.title}</strong>
          {journey.day !== null && <span className="day-badge">{icon('bolt')}{ar ? 'اليوم' : 'Day'} {journey.day}</span>}</div>
      </div>
      <label className="field-group">{ar ? 'العنوان (اختياري)' : 'Title (optional)'}
        <input name="title" maxLength={150} defaultValue={entry?.title ?? ''} /></label>
      <label className="field-group">{ar ? 'الوصف' : 'Description'}
        <textarea name="content" rows={5} maxLength={20000} defaultValue={entry?.content ?? ''} placeholder={ar ? 'ما الذي عملت عليه اليوم؟' : 'What did you work on today?'} /></label>
      <div className="entry-date-row">
        <label className="field-group">{ar ? 'تاريخ التقدم' : 'Entry date'}
          <input name="activity_date" type="date" required min={journey.start_date} max={journey.local_today} defaultValue={entry?.activity_date ?? (selectedDate || journey.local_today)} /></label>
        <label className="field-group">{ar ? 'المدة بالدقائق (اختيارية)' : 'Minutes (optional)'}
          <input name="duration_minutes" type="number" min={1} max={1440} defaultValue={entry?.duration_minutes ?? ''} /></label>
      </div>
      <div className="attachments">
        <div className="attachment-buttons">
          <button type="button" onClick={() => photo.current?.click()}>{icon('photo_camera')}{ar ? 'صورة' : 'Photo'}</button>
          <button type="button" onClick={() => video.current?.click()}>{icon('videocam')}{ar ? 'فيديو' : 'Video'}</button>
          <button type="button" aria-expanded={showLink} onClick={() => setShowLink(true)}>{icon('link')}{ar ? 'رابط' : 'Link'}</button>
          <input ref={photo} type="file" hidden multiple accept="image/jpeg,image/png,image/webp" aria-label={ar ? 'اختيار الصور' : 'Choose photos'} onChange={event => pick(event.currentTarget, 'image')} />
          <input ref={video} type="file" hidden multiple accept="video/mp4,video/webm" aria-label={ar ? 'اختيار الفيديو' : 'Choose videos'} onChange={event => pick(event.currentTarget, 'video')} />
        </div>
        <p className="attachment-storage-note">{ar ? 'الصور حتى 10 MiB والفيديو حتى 50 MiB. أربعة ملفات كحد أقصى.' : 'Photos up to 10 MiB and videos up to 50 MiB. Up to four files.'}</p>
        {showLink && <label className="field-group entry-link">{ar ? 'رابط خارجي' : 'External link'}
          <input type="url" maxLength={2048} dir="ltr" value={link} onChange={event => setLink(event.target.value)} placeholder="https://…" /></label>}
        {(retained.length > 0 || draft.length > 0) && <ul className="entry-attachment-list">
          {retained.map(item => <li key={item.id}><Media item={item} ar={ar} />
            <button type="button" className="btn-tactile-white" onClick={() => setRemoved(old => [...old, item.id])}>{ar ? 'إزالة المرفق' : 'Remove attachment'}</button></li>)}
          {draft.map(item => <li key={item.id}><Media item={item} ar={ar} /><bdi>{item.file.name}</bdi>
            <button type="button" className="btn-tactile-white" onClick={() => {
              URL.revokeObjectURL(item.url); urls.current.delete(item.url)
              setDraft(old => old.filter(file => file.id !== item.id))
            }}>{ar ? 'إزالة الملف' : 'Remove file'}</button></li>)}
        </ul>}
      </div>
      <label className="community-option">{icon('public')}<span>{ar ? 'ظهور التقدم' : 'Entry visibility'}</span>
        <select name="visibility" defaultValue={journey.can_share_entries ? entry?.visibility ?? 'private' : 'private'}>
          <option value="private">{ar ? 'خاص' : 'Private'}</option>
          {journey.can_share_entries && !entry?.check_in && <option value="public">{ar ? 'عام' : 'Public'}</option>}
        </select></label>
    </fieldset>
    {error && <p className="entry-error" role="alert">{error}</p>}
    {busy && <div role="status" className="upload-status">
      {progress !== null && progress < 100 ? (ar ? 'جارٍ رفع المرفقات…' : 'Uploading attachments…') : (ar ? 'جارٍ الحفظ…' : 'Saving entry…')}
      {progress !== null && <progress value={progress} max={100} aria-label={ar ? 'تقدم التحميل' : 'Upload progress'} />}
    </div>}
    <footer className="form-actions">
      <button type="button" className="btn-tactile-white" disabled={busy} onClick={cancel}>{ar ? 'إلغاء' : 'Cancel'}</button>
      <button type="submit" className="btn-tactile-green save-button" disabled={busy}>{ar ? 'حفظ التقدم' : 'Save Entry'}</button>
    </footer>
  </form>
}

export function EntryDialog({ cancel, ...props }: ComposerProps) {
  const dialog = useRef<HTMLDialogElement>(null)
  useEffect(() => { dialog.current?.showModal() }, [])
  return <dialog ref={dialog} className="entry-dialog entry-ui" aria-labelledby="entry-form-title" onCancel={event => {
    event.preventDefault()
    if (!dialog.current?.querySelector('fieldset:disabled')) cancel()
  }}><Composer {...props} cancel={cancel} /></dialog>
}

type HistoryProps = {
  journey: EntryJourney; ar: boolean; writable: boolean; visitor?: boolean
  date: string; chooseDate: (date: string) => void; revision: number; entriesChanged: () => void
}

export function JourneyHistory({ journey, ar, writable, visitor, date, chooseDate, revision, entriesChanged }: HistoryProps) {
  const [response, setResponse] = useState<{ key: string; data: Page<Entry> & { entry_count: number } } | null>(null)
  const [pagination, setPagination] = useState({ date, page: 1 })
  const page = pagination.date === date ? pagination.page : 1
  const [editor, setEditor] = useState<Entry | 'new' | null>(null)
  const [removing, setRemoving] = useState(false)
  const [error, setError] = useState('')
  const path = entryPath(journey.id)
  const queryKey = [path, page, date, revision, visitor].join(':')
  const result = response?.key === queryKey ? response.data : null
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get(path, { params: { page, date: date || undefined, audience: visitor ? 'public' : undefined }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) { setResponse({ key: queryKey, data }); setError('') } })
      .catch(failure => { if (!controller.signal.aborted) { setError(entryError(failure, ar)); setResponse(null) } })
    return () => controller.abort()
  }, [path, page, date, queryKey, ar, visitor, journey.can_share_entries, writable])

  async function remove(entry: Entry) {
    if (removing || !window.confirm(ar ? 'هل تريد إزالة هذا السجل من الرحلة؟' : 'Remove this entry from the tracker?')) return
    setRemoving(true); setError('')
    try {
      await profileMutation(path + '/' + entry.id, null, 'DELETE')
      if (result?.data.length === 1 && page > 1) setPagination({ date, page: page - 1 })
      setResponse(null); entriesChanged()
    } catch (failure) { setError(entryError(failure, ar)) }
    finally { setRemoving(false) }
  }
  return <section id="entry-history" className="details-panel entry-ui">
    <div className="panel-heading"><div><span className="panel-eyebrow">{ar ? 'تقدمك' : 'YOUR PROGRESS'}</span>
      <h2>{ar ? 'سجل التقدم' : 'Entry history'}</h2></div>
      {result && <span className="entry-count-badge" aria-live="polite"><bdi>{entryCount(result.meta.total ?? result.entry_count, ar)}</bdi></span>}
    </div>
    <div className="entry-history-controls">
      <label className="field-group">{ar ? 'عرض يوم محدد' : 'Filter by date'}<input type="date" value={date} min={journey.start_date} max={journey.local_today}
        onChange={event => { chooseDate(event.target.value); setPagination({ date: event.target.value, page: 1 }); setResponse(null); setError('') }} /></label>
      {writable && <button type="button" className="btn-tactile-green" onClick={() => setEditor('new')}>{icon('edit_note')}{ar ? 'إضافة تقدم' : 'Add Entry'}</button>}
    </div>
    {!result && !error && <p className="empty-entry-history" role="status">{ar ? 'جارٍ التحميل…' : 'Loading entries…'}</p>}
    {error && <p className="entry-error" role="alert">{error}</p>}
    {result && !result.data.length && <p className="empty-entry-history">{ar ? 'لا توجد سجلات تقدم.' : 'No entries to show.'}</p>}
    <div className="entry-history">{result?.data.map(entry => <article className="entry-history-item" key={entry.id}>
      <header className="entry-history-top"><h3>{entry.title || (entry.check_in ? (ar ? 'محاولة عادة' : 'Habit check-in') : (ar ? 'سجل تقدم' : 'Progress entry'))}</h3>
        <time dateTime={entry.activity_date}><bdi>{entry.activity_date}</bdi></time></header>
      <span className="entry-visibility">{icon(entry.visibility === 'private' ? 'lock' : 'public')}
        {entry.visibility === 'private' ? (ar ? 'خاص' : 'Private') : (ar ? 'عام' : 'Public')}</span>
      {entry.backdated ? <span className="entry-visibility">{icon('history')}{ar ? 'مسجل بأثر رجعي' : 'Backdated'}</span>
        : entry.saved_streak_eligible === false && <span className="entry-visibility">{icon('event_busy')}{ar ? 'لا يُحتسب في السلسلة' : 'Does not count toward the streak'}</span>}
      {entry.duration_minutes && <span className="entry-visibility entry-duration">{icon('schedule')}{entry.duration_minutes} {ar ? 'دقيقة' : 'min'}</span>}
      {entry.content && <p>{entry.content}</p>}
      {entry.attachments.length > 0 && <ul className="entry-attachment-list">{entry.attachments.map(item => <li key={item.id}><Media item={item} ar={ar} /></li>)}</ul>}
      {entry.editable && writable && <div className="entry-actions">
        <button type="button" className="btn-tactile-white" disabled={removing} onClick={() => setEditor(entry)}>{icon('edit')}{ar ? 'تعديل' : 'Edit'}</button>
        <button type="button" className="btn-tactile-white" disabled={removing} onClick={() => void remove(entry)}>{icon('delete')}{ar ? 'إزالة' : 'Remove'}</button>
      </div>}
    </article>)}</div>
    {result && <Pager ar={ar} meta={result.meta} change={value => { setPagination({ date, page: value }); setResponse(null) }} />}
    {editor && writable && <EntryDialog journey={journey} ar={ar} entry={editor === 'new' ? undefined : editor} selectedDate={date} cancel={() => setEditor(null)}
      saved={() => { setEditor(null); setPagination({ date, page: 1 }); setResponse(null); entriesChanged() }} />}
  </section>
}

export function DashboardEntry({ ar }: { ar: boolean }) {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page<EntryJourney> | null>(null)
  const [selected, setSelected] = useState<EntryJourney | null>(null)
  const [error, setError] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get('/trackers', { params: { status: 'active', type: 'all', include_habit_progress: 0, page }, signal: controller.signal })
      .then(({ data }) => setResult(data)).catch(() => { if (!controller.signal.aborted) setError(true) })
    return () => controller.abort()
  }, [page])


  return <section className="entry-ui entry-page">
    <div className="entry-card">
      <header className="card-heading"><div className="heading-icon">{icon('edit_note')}</div>
        <div><h1>{ar ? 'إضافة تقدم' : 'Add Entry'}</h1><p>{ar ? 'اختر متتبعًا نشطًا.' : 'Select an active tracker.'}</p></div></header>
      {error ? <p className="entry-error" role="alert">{ar ? 'تعذر تحميل المتتبعات.' : 'Could not load your trackers.'}</p>
        : !result ? <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading trackers…'}</p>
        : !result.data.length ? <p>{ar ? 'أنشئ متتبعًا أو أعد فتحه لإضافة تقدم.' : 'Create or reopen a tracker to record progress.'}</p>
        : <div className="tracker-choices">{result.data.map(journey => <button key={journey.id} type="button" className="tracker-picker"
          disabled={journey.type === 'habit' && !journey.can_check_in}
          onClick={() => setSelected(journey)}><span className="tracker-dot" /><strong>{journey.title}</strong>{icon(ar ? 'chevron_left' : 'chevron_right')}</button>)}</div>}
      {result && <Pager ar={ar} meta={result.meta} change={value => { setPage(value); setResult(null); setError(false) }} />}
      <Link to="/app/my-trackers" className="btn-tactile-white">{ar ? 'متتبعاتي' : 'My Trackers'}</Link>
    </div>
    {selected && <EntryDialog journey={selected} ar={ar} cancel={() => setSelected(null)}
      saved={() => navigate('/app/my-trackers/' + selected.id + '#entry-history')} />}
  </section>
}
