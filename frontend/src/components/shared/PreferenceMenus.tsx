import { Globe, Monitor, Moon, Sun } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { usePreferences } from '@/providers/preferences-context'
import type { Theme } from '@/providers/preferences-context'

export function PreferenceMenus() {
  const { language, theme, setLanguage, setTheme, t } = usePreferences()
  const ThemeIcon = theme === 'light' ? Sun : theme === 'dark' ? Moon : Monitor

  return <>
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button variant="ghost" size="icon" aria-label={t('theme')} title={t('theme')} />}>
        <ThemeIcon />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuRadioGroup value={theme} onValueChange={(value) => setTheme(value as Theme)}>
          {(['light', 'dark', 'system'] as const).map((choice) => <DropdownMenuRadioItem key={choice} value={choice}>{t(choice)}</DropdownMenuRadioItem>)}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button className="gap-2" variant="ghost" aria-label={t('language')} title={t('language')} />}>
        <Globe /> <span className="hidden text-xs font-semibold sm:inline">{language.toUpperCase()}</span>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuRadioGroup value={language} onValueChange={(value) => setLanguage(value === 'ar' ? 'ar' : 'en')}>
          <DropdownMenuRadioItem value="en"><span lang="en">English</span></DropdownMenuRadioItem>
          <DropdownMenuRadioItem value="ar"><span lang="ar">العربية</span></DropdownMenuRadioItem>
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  </>
}
