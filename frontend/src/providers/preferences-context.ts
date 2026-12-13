import { createContext, useContext } from 'react'
import type { MessageKey } from '@/locales/admin'

export type Language = 'en' | 'ar'
export type Theme = 'light' | 'dark' | 'system'

export const Preferences = createContext<{
  language: Language
  theme: Theme
  setLanguage: (value: Language) => void
  setTheme: (value: Theme) => void
  t: (key: MessageKey) => string
} | null>(null)

export function usePreferences() {
  const value = useContext(Preferences)
  if (!value) throw new Error('Preferences provider is required')
  return value
}
