import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation } from './profile-api'
import type { Profile } from './profile-api'
import './profile.css'
import './settings.css'
import { ProfileJourneys } from '../trackers/JourneyPages'

export function PublicProfilePage() {
  const { username } = useParams()
  return (
    <div className="user-app-root public-profile-root">
      <ProfilePage username={username} />
    </div>
  )
}

export function ProfilePage({ username, onAvatar }: { username?: string; onAvatar?: (url: string | null) => void }) {
  const { language } = usePreferences(),
    ar = language === 'ar',
    own = !username
  const [profile, setProfile] = useState<Profile | null>(null),
    [error, setError] = useState(''),
    [busy, setBusy] = useState(false),
    [success, setSuccess] = useState('')
  const [tab, setTab] = useState('trackers'),
    [revision, setRevision] = useState(0)
  const dialog = useRef<HTMLDialogElement>(null),
    avatarInput = useRef<HTMLInputElement>(null),
    coverInput = useRef<HTMLInputElement>(null)
  useEffect(() => {
    const controller = new AbortController()
    profileApi
      .get(own ? '/me/profile' : '/profiles/' + encodeURIComponent(username!), {
        signal: controller.signal,
      })
      .then((result) => {
        if (controller.signal.aborted) return
        setProfile(result.data.data)
        onAvatar?.(result.data.data.avatar_url)
      })
      .catch(() => {
        if (!controller.signal.aborted)
          setError(
            ar
              ? 'الملف غير متاح أو لا تملك صلاحية عرضه.'
              : 'Profile unavailable or you do not have permission to view it.',
          )
      })
    return () => controller.abort()
  }, [own, username, ar, revision, onAvatar])
  async function upload(kind: 'avatar' | 'cover', file?: File) {
    if (!file || busy) return
    setBusy(true)
    setError('')
    setSuccess('')
    try {
      const form = new FormData()
      form.set('image', file)
      const result = await profileMutation('/me/images/' + kind, form)
      setProfile(result.data.data)
      window.dispatchEvent(new Event('user-profile-updated'))
      setSuccess(ar ? 'حُفظت الصورة.' : 'Image saved.')
    } catch {
      setError(
        ar
          ? 'تعذر حفظ الصورة. استخدم JPG أو PNG أو WebP ضمن الحد المسموح.'
          : 'Image could not be saved. Use JPG, PNG or WebP within the size limit.',
      )
    } finally {
      setBusy(false)
    }
  }
  if (!profile)
    return (
      <section className="profile-panel">
        <p role={error ? 'alert' : 'status'}>
          {error || (ar ? 'جارٍ التحميل…' : 'Loading profile…')}
        </p>
        <button
          className="btn-tactile-white"
          onClick={() => {
            setError('')
            setRevision((value) => value + 1)
          }}
        >
          {ar ? 'إعادة المحاولة' : 'Try again'}
        </button>
      </section>
    )
  return (
    <div className="profile-content">
      <div className="profile-page-heading">
        <div>
          <span className="profile-eyebrow">
            {ar ? 'مساحتك' : 'YOUR SPACE'}
          </span>
          <h1>
            {own ? (ar ? 'ملفي الشخصي' : 'My Profile') : profile.full_name}
          </h1>
          <p>
            {ar
              ? 'تقدمك، مجتمعك، رحلتك.'
              : 'Your progress, your people, your journey.'}
          </p>
        </div>
      </div>
      {error && (
        <p role="alert" className="profile-feedback">
          {error}
        </p>
      )}
      {success && (
        <p role="status" className="profile-feedback">
          {success}
        </p>
      )}
      <section className="profile-hero">
        <div
          className="profile-cover"
          style={
            profile.cover_url
              ? { backgroundImage: `url(${profile.cover_url})` }
              : undefined
          }
        >
          {own && (
            <button
              className="cover-change-button"
              disabled={busy}
              onClick={() => coverInput.current?.click()}
            >
              <span aria-hidden="true" className="icon">
                photo_camera
              </span>
              {ar ? 'تغيير الغلاف' : 'Change cover'}
            </button>
          )}
        </div>
        <div className="profile-hero-body">
          <div className="profile-avatar-wrap">
            <div className="profile-avatar-large">
              {profile.avatar_url ? (
                <img src={profile.avatar_url} alt="" />
              ) : (
                profile.full_name.charAt(0)
              )}
            </div>
            {own && (
              <button
                className="avatar-change-button"
                disabled={busy}
                aria-label={ar ? 'تغيير صورة الملف' : 'Change profile picture'}
                onClick={() => avatarInput.current?.click()}
              >
                <span aria-hidden="true" className="icon">
                  photo_camera
                </span>
              </button>
            )}
          </div>
          <div className="profile-identity">
            <span className="member-label">
              <span aria-hidden="true" className="icon">
                person
              </span>
              {ar ? 'مساحة شخصية' : 'PERSONAL SPACE'}
            </span>
            <h2>{profile.full_name}</h2>
            <span className="profile-handle" dir="ltr">
              @{profile.username}
            </span>
            {profile.bio && <p>{profile.bio}</p>}
          </div>
          {own && (
            <button
              className="btn-tactile-white edit-profile-button"
              onClick={() => dialog.current?.showModal()}
            >
              <span aria-hidden="true" className="icon">
                edit
              </span>
              {ar ? 'تعديل الملف' : 'Edit Profile'}
            </button>
          )}
        </div>
      </section>
      {own && (
        <>
          <input
            ref={avatarInput}
            type="file"
            accept="image/png,image/jpeg,image/webp"
            hidden
            onChange={(event) => {
              void upload('avatar', event.target.files?.[0])
              event.target.value = ''
            }}
          />
          <input
            ref={coverInput}
            type="file"
            accept="image/png,image/jpeg,image/webp"
            hidden
            onChange={(event) => {
              void upload('cover', event.target.files?.[0])
              event.target.value = ''
            }}
          />
        </>
      )}
      <section
        className="profile-stats"
        aria-label={
          ar ? 'إحصاءات غير متاحة بعد' : 'Statistics not available yet'
        }
      >
        {[
          ['track_changes', 'Trackers', 'المتتبعات'],
          ['edit_note', 'Entries', 'الإدخالات'],
          ['public', 'Community posts', 'منشورات المجتمع'],
          ['person_add', 'Following', 'المتابَعون'],
          ['groups', 'Followers', 'المتابِعون'],
        ].map(([icon, en, arabic]) => (
          <article className="profile-stat" key={icon}>
            <span aria-hidden="true" className="stat-icon icon">
              {icon}
            </span>
            <div>
              <strong aria-label={ar ? 'غير متاح' : 'Unavailable'}>—</strong>
              <small>{ar ? arabic : en}</small>
            </div>
          </article>
        ))}
      </section>
      <div className="profile-columns">
        <section className="profile-panel social-panel">
          <div className="profile-panel-heading">
            <div>
              <span className="profile-eyebrow">
                {ar ? 'مساحتك' : 'YOUR SPACE'}
              </span>
              <h2>{ar ? 'حول الملف' : 'Profile details'}</h2>
            </div>
          </div>
          <div
            className="social-tabs"
            role="tablist"
            aria-label={ar ? 'أقسام الملف' : 'Profile sections'}
          >
            {['trackers', 'posts', 'about'].map((value) => (
              <button
                className={'social-tab' + (tab === value ? ' is-active' : '')}
                role="tab"
                id={'profile-tab-' + value}
                aria-controls="profile-tab-panel"
                tabIndex={tab === value ? 0 : -1}
                aria-selected={tab === value}
                key={value}
                onClick={() => setTab(value)}
                onKeyDown={(event) => {
                  const tabs = ['trackers', 'posts', 'about']
                  const index = tabs.indexOf(tab)
                  const next =
                    event.key === 'Home'
                      ? 0
                      : event.key === 'End'
                        ? 2
                        : event.key === (ar ? 'ArrowLeft' : 'ArrowRight')
                          ? (index + 1) % 3
                          : event.key === (ar ? 'ArrowRight' : 'ArrowLeft')
                            ? (index + 2) % 3
                            : -1
                  if (next >= 0) {
                    event.preventDefault()
                    setTab(tabs[next])
                    ;(
                      event.currentTarget.parentElement?.children[
                        next
                      ] as HTMLButtonElement
                    )?.focus()
                  }
                }}
              >
                {ar
                  ? { trackers: 'المتتبعات', posts: 'المنشورات', about: 'حول' }[
                      value
                    ]
                  : { trackers: 'Trackers', posts: 'Posts', about: 'About' }[
                      value
                    ]}
              </button>
            ))}
          </div>
          <div
            className="people-list"
            role="tabpanel"
            id="profile-tab-panel"
            aria-labelledby={'profile-tab-' + tab}
          >
            {tab === 'about' ? (
              <div className="profile-about">
                {[profile.occupation, profile.country, profile.city]
                  .filter(Boolean)
                  .map((value) => (
                    <p key={value}>{value}</p>
                  ))}
                {profile.external_links?.map((url) => (
                  <p key={url}>
                    <a
                      href={url}
                      target="_blank"
                      rel="noopener noreferrer nofollow"
                    >
                      {url}
                    </a>
                  </p>
                ))}
                {profile.interests?.map((interest) => (
                  <span className="interest-chip" key={interest.id}>
                    {ar ? interest.name_ar : interest.name_en}
                  </span>
                ))}
                {![
                  profile.occupation,
                  profile.country,
                  profile.city,
                  profile.external_links?.length,
                  profile.interests?.length,
                ].some(Boolean) && (
                  <p className="people-empty">
                    {ar
                      ? 'لم تُشارك تفاصيل إضافية.'
                      : 'No additional details shared.'}
                  </p>
                )}
              </div>
            ) : tab === 'trackers' ? (
              <ProfileJourneys key={username ?? 'own'} username={username} ar={ar} />
            ) : (
              <p className="people-empty">
                {ar
                  ? 'ستتوفر هذه الميزة في تحديث قادم.'
                  : 'This feature will be available in a future update.'}
              </p>
            )}
          </div>
        </section>
        <section className="profile-panel progress-panel">
          <div className="profile-panel-heading">
            <div>
              <span className="profile-eyebrow">
                {ar ? 'استمر بالتقدم' : 'KEEP SHOWING UP'}
              </span>
              <h2>{ar ? 'تقدمك' : 'Your progress'}</h2>
            </div>
            {own && (
              <Link to="/app/my-trackers">
                {ar ? 'المتتبعات' : 'View trackers'}{' '}
                <span aria-hidden="true" className="icon">
                  arrow_forward
                </span>
              </Link>
            )}
          </div>
          <div className="progress-summary">
            <span aria-hidden="true" className="progress-summary-icon icon">
              track_changes
            </span>
            <div>
              <strong>
                {ar
                  ? 'بيانات التقدم غير متاحة بعد'
                  : 'Progress data is not available yet'}
              </strong>
              <p>
                {ar
                  ? 'ستظهر هنا عند توفر الميزة.'
                  : 'Your progress will appear here when tracking is available.'}
              </p>
            </div>
          </div>
        </section>
      </div>
      <section className="profile-panel activity-panel">
        <div className="profile-panel-heading">
          <div>
            <span className="profile-eyebrow">
              {ar ? 'الخطوات الصغيرة تصنع الفرق' : 'LITTLE STEPS ADD UP'}
            </span>
            <h2>{ar ? 'النشاط الأخير' : 'Recent activity'}</h2>
          </div>
        </div>
        <p className="activity-empty">
          {ar ? 'النشاط غير متاح بعد.' : 'Activity is not available yet.'}
        </p>
      </section>
      {own && (
        <dialog
          ref={dialog}
          className="profile-editor-dialog"
          aria-labelledby="profile-editor-title"
        >
          <form
            onSubmit={async (event) => {
              event.preventDefault()
              if (busy) return
              const form = new FormData(event.currentTarget)
              setBusy(true)
              setError('')
              try {
                const data = Object.fromEntries(
                  ['full_name', 'bio', 'occupation', 'country', 'city'].map(
                    (key) => [key, form.get(key)],
                  ),
                )
                const result = await profileMutation(
                  '/me/profile',
                  {
                    ...data,
                    external_links: String(form.get('external_links') || '')
                      .split('\n')
                      .map((value) => value.trim())
                      .filter(Boolean),
                  },
                  'PATCH',
                )
                setProfile(result.data.data)
                window.dispatchEvent(new Event('user-profile-updated'))
                dialog.current?.close()
                setSuccess(ar ? 'حُفظ الملف.' : 'Profile saved.')
              } catch {
                setError(
                  ar
                    ? 'تعذر الحفظ. راجع الحقول وحاول مجدداً.'
                    : 'Unable to save. Check the fields and try again.',
                )
              } finally {
                setBusy(false)
              }
            }}
          >
            <div className="editor-heading">
              <h2 id="profile-editor-title">
                {ar ? 'تعديل الملف' : 'Edit Profile'}
              </h2>
              <button
                type="button"
                className="editor-close"
                aria-label={ar ? 'إغلاق' : 'Close'}
                onClick={() => dialog.current?.close()}
              >
                ×
              </button>
            </div>
            {error && <p role="alert">{error}</p>}
            {(
              ['full_name', 'bio', 'occupation', 'country', 'city'] as const
            ).map((field) => (
              <label key={field}>
                {ar
                  ? {
                      full_name: 'الاسم الكامل',
                      bio: 'نبذة عنك',
                      occupation: 'المهنة',
                      country: 'الدولة',
                      city: 'المدينة',
                    }[field]
                  : {
                      full_name: 'Full Name',
                      bio: 'About you',
                      occupation: 'Occupation',
                      country: 'Country',
                      city: 'City',
                    }[field]}
                {field === 'bio' ? (
                  <textarea
                    name={field}
                    maxLength={300}
                    defaultValue={profile[field] ?? ''}
                  />
                ) : (
                  <input
                    name={field}
                    required={field === 'full_name'}
                    minLength={field === 'full_name' ? 2 : undefined}
                    maxLength={field === 'city' ? 100 : 80}
                    defaultValue={profile[field] ?? ''}
                  />
                )}
              </label>
            ))}
            {profile.can_add_links && (
              <label>
                {ar
                  ? 'روابط خارجية، رابط في كل سطر (حتى 5)'
                  : 'External links, one per line (up to 5)'}
                <textarea
                  name="external_links"
                  defaultValue={profile.external_links?.join('\n') ?? ''}
                />
              </label>
            )}
            <p>
              {ar
                ? 'الصور: 5 ميغابايت للصورة الشخصية و10 للغلاف، حتى 4096×4096.'
                : 'Images: avatar up to 5 MB, cover up to 10 MB; maximum 4096×4096.'}
            </p>
            <p>
              <Link
                to={'/users/' + profile.username}
                target="_blank"
                rel="noopener"
              >
                {ar ? 'معاينة كزائر' : 'Preview as visitor'}
              </Link>
            </p>
            <div className="editor-actions">
              <button
                type="button"
                className="btn-tactile-white"
                onClick={() => dialog.current?.close()}
              >
                {ar ? 'إلغاء' : 'Cancel'}
              </button>
              <button className="btn-tactile-green" disabled={busy}>
                {ar ? 'حفظ الملف' : 'Save Profile'}
              </button>
            </div>
            {(['avatar', 'cover'] as const).map((kind) => (
              <button
                className="btn-tactile-white"
                type="button"
                key={kind}
                disabled={
                  busy ||
                  !profile[(kind + '_url') as 'avatar_url' | 'cover_url']
                }
                onClick={async () => {
                  setBusy(true)
                  try {
                    const result = await profileMutation(
                      '/me/images/' + kind,
                      {},
                      'DELETE',
                    )
                    setProfile(result.data.data)
                  } catch {
                    setError(
                      ar ? 'تعذر حذف الصورة.' : 'Unable to remove image.',
                    )
                  } finally {
                    setBusy(false)
                  }
                }}
              >
                {ar
                  ? kind === 'avatar'
                    ? 'حذف الصورة الشخصية'
                    : 'حذف الغلاف'
                  : 'Remove ' + kind}
              </button>
            ))}
          </form>
        </dialog>
      )}
    </div>
  )
}
