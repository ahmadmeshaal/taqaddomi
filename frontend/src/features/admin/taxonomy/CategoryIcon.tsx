import { useState } from 'react'
import { BookOpen, Briefcase, Building2, CalendarCheck, Code, Dumbbell, GraduationCap, HeartPulse, Languages, Palette, Shapes, Timer, TrendingUp } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { FilterOptionList } from '@/components/shared/filter-menus'
import { usePreferences } from '@/providers/preferences-context'
import { taxonomyMessages } from './messages'

// The Prompt 15 seed identifiers; every entry satisfies the backend icon-token rule.
const icons = { code: Code, 'graduation-cap': GraduationCap, dumbbell: Dumbbell, 'book-open': BookOpen, 'trending-up': TrendingUp,
  languages: Languages, briefcase: Briefcase, 'building-2': Building2, palette: Palette, 'heart-pulse': HeartPulse, timer: Timer, 'calendar-check': CalendarCheck }

export function CategoryIcon({ value }: { value?: string | null }) {
  const Icon = value && Object.hasOwn(icons, value) ? icons[value as keyof typeof icons] : Shapes
  return <Icon size={18} aria-hidden="true" />
}

export function IconPicker({ id, value, original, disabled, invalid, describedBy, change }: { id: string; value: string; original?: string | null; disabled: boolean; invalid?: boolean; describedBy?: string; change: (value: string) => void }) {
  const { language } = usePreferences()
  const m = taxonomyMessages(language)
  const [open, setOpen] = useState(false)
  const preserved = original && original.length <= 80 && /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/.test(original) && !Object.hasOwn(icons, original)
    ? [{ value: original, label: m.currentIcon + ': ' + original, icon: <CategoryIcon value={original} /> }] : []
  return <Popover open={open} onOpenChange={setOpen}><PopoverTrigger id={id} disabled={disabled} aria-invalid={invalid} aria-describedby={describedBy} aria-label={m.icon} render={<Button variant="outline" className="h-9 w-full justify-start" />}>
    <CategoryIcon value={value} /><span dir="auto">{value || m.noIcon}</span>
  </PopoverTrigger><PopoverContent className="w-72 max-h-[min(18rem,var(--available-height,18rem))]!">
    <p className="px-2 py-1 text-xs text-muted-foreground">{m.chooseIcon}</p>
    <FilterOptionList label={m.chooseIcon} value={value} options={[{ value: '', label: m.noIcon }, ...preserved,
      ...Object.keys(icons).map((key) => ({ value: key, label: key, icon: <CategoryIcon value={key} /> }))]}
      choose={(next) => { change(next); setOpen(false) }} />
  </PopoverContent></Popover>
}
