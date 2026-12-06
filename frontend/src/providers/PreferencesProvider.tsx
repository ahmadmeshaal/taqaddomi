import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { DirectionProvider } from '@base-ui/react/direction-provider'
import { ar, en } from '@/locales/admin'
import { Preferences } from './preferences-context'
import type { Language, Theme } from './preferences-context'

function readChoice<T extends string>(key: string, options: readonly T[], fallback: T): T {
  try {
    return options.find((choice) => choice === localStorage.getItem(key)) ?? fallback
  } catch {
    return fallback
  }
}

export function PreferencesProvider({ children }: { children: ReactNode }) {
  const [language, setLanguage] = useState<Language>(() => readChoice('taqaddomi.language', ['en', 'ar'], 'en'))
  const [theme, setTheme] = useState<Theme>(() => readChoice('taqaddomi.theme', ['light', 'dark', 'system'], 'system'))

  useEffect(() => {
    const root = document.documentElement
    const system = matchMedia('(prefers-color-scheme: dark)')
    const sync = () => root.classList.toggle('dark', theme === 'dark' || (theme === 'system' && system.matches))
    root.lang = language
    root.dir = language === 'ar' ? 'rtl' : 'ltr'
    sync()
    system.addEventListener('change', sync)
    try {
      localStorage.setItem('taqaddomi.language', language)
      localStorage.setItem('taqaddomi.theme', theme)
    } catch {
      // Preferences still work for the current page.
    }
    return () => system.removeEventListener('change', sync)
  }, [language, theme])

  return <Preferences.Provider value={{ language, theme, setLanguage, setTheme, t: (key) => (language === 'ar' ? ar : en)[key] }}>
    <DirectionProvider direction={language === 'ar' ? 'rtl' : 'ltr'}>{children}</DirectionProvider>
  </Preferences.Provider>
}
