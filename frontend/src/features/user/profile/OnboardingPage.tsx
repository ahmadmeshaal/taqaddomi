import { useEffect, useEffectEvent, useState } from 'react'
import { useNavigate } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation } from './profile-api'

export function OnboardingPage({ onAvatar }: { onAvatar: (url: string | null) => void }) {
  const { language, setLanguage, setTheme } = usePreferences(),
    ar = language === 'ar',
    navigate = useNavigate()
  const [categories, setCategories] = useState<
      { id: number; name_en: string; name_ar: string }[]
    >([]),
    [interests, setInterests] = useState<number[]>([]),
    [terminal, setTerminal] = useState(false)
  const [busy, setBusy] = useState(false),
    [error, setError] = useState(''),
    [loaded, setLoaded] = useState(false)
  const reportLoadError = useEffectEvent(() => setError(ar ? 'تعذر تحميل الاهتمامات.' : 'Interests could not load.'))
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      profileApi.get('/categories', { signal: controller.signal }),
      profileApi.get('/me/profile', { signal: controller.signal }),
      profileApi.get('/me/settings', { signal: controller.signal }),
    ])
      .then(([available, profile, settings]) => {
        if (controller.signal.aborted) return
        onAvatar(profile.data.data.avatar_url)
        setLanguage(settings.data.data.locale)
        setTheme(settings.data.data.theme)
        setCategories(available.data.data)
        setInterests(
          (profile.data.data.interests ?? []).map(
            (item: { id: number }) => item.id,
          ),
        )
        setTerminal(
          settings.data.data.onboarding_state.completed ||
            settings.data.data.onboarding_state.skipped,
        )
        setLoaded(true)
      })
      .catch(() => {
        if (!controller.signal.aborted)
          reportLoadError()
      })
    return () => controller.abort()
  }, [onAvatar, setLanguage, setTheme])
  async function save(action: string) {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await profileMutation(
        terminal ? '/me/interests' : '/me/onboarding',
        terminal ? { interests } : { action, current_step: 1, interests },
        terminal ? 'PATCH' : 'POST',
      )
      if (action !== 'save') navigate('/app')
      else setError(ar ? 'حُفظ التقدم.' : 'Progress saved.')
    } catch {
      setError(ar ? 'تعذر حفظ الاهتمامات.' : 'Interests could not be saved.')
    } finally {
      setBusy(false)
    }
  }
  return (
    <section className="profile-panel settings-stack">
      <h1>{ar ? 'اختر اهتماماتك' : 'Choose your interests'}</h1>
      <p>
        {ar
          ? 'خطوة اختيارية. اختر حتى 10 فئات أو تخطَّ الآن. لن تُنشر اهتماماتك تلقائياً.'
          : 'This step is optional. Choose up to 10 categories or skip for now. Interests are never published automatically.'}
      </p>
      {!loaded && <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading…'}</p>}
      {error && <p role="status">{error}</p>}
      {loaded && categories.length === 0 && (
        <p>
          {ar
            ? 'لا توجد فئات متاحة حالياً.'
            : 'No categories are available right now.'}
        </p>
      )}
      {categories.map((item) => (
        <label className="checkbox-row" key={item.id}>
          <input
            type="checkbox"
            checked={interests.includes(item.id)}
            disabled={
              busy || (!interests.includes(item.id) && interests.length >= 10)
            }
            onChange={(event) =>
              setInterests(
                event.target.checked
                  ? [...interests, item.id]
                  : interests.filter((id) => id !== item.id),
              )
            }
          />
          {ar ? item.name_ar : item.name_en}
        </label>
      ))}
      <button
        className="btn-tactile-green"
        disabled={busy || !loaded}
        onClick={() => void save('complete')}
      >
        {ar ? 'حفظ ومتابعة' : 'Save and continue'}
      </button>
      {!terminal && (
        <>
          <button
            className="btn-tactile-white"
            disabled={busy || !loaded}
            onClick={() => void save('save')}
          >
            {ar ? 'حفظ للمتابعة لاحقاً' : 'Save for later'}
          </button>
          <button
            className="btn-tactile-white"
            disabled={busy}
            onClick={() => void save('skip')}
          >
            {ar ? 'تخطي الآن' : 'Skip for now'}
          </button>
        </>
      )}
    </section>
  )
}
