import { useId, useState } from 'react'
import type { ReactNode } from 'react'
import { ArrowDownUp, ChevronLeft, ChevronRight, Search, SlidersHorizontal, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet'

export function DataTableToolbar({ search, searchLabel, searchMaxLength, onSearch, children }: {
  search: string; searchLabel: string; searchMaxLength: number; onSearch: (value: string) => void; children: ReactNode
}) {
  return <div className="flex flex-wrap items-center gap-2">
    <div className="relative min-w-40 flex-1 sm:max-w-72">
      <Search size={16} className="pointer-events-none absolute start-3 top-2.5 text-muted-foreground" aria-hidden="true" />
      <Input aria-label={searchLabel} placeholder={searchLabel} type="search" maxLength={searchMaxLength}
        className="h-9 ps-9" value={search} onChange={(event) => onSearch(event.target.value)} />
    </div>{children}
  </div>
}

export function AdvancedFilters({ title, description, count, language, children }: {
  title: string; description: string; count: number; language: string; children: (close: () => void) => ReactNode
}) {
  const [open, setOpen] = useState(false)
  return <Sheet open={open} onOpenChange={setOpen}>
    <SheetTrigger render={<Button variant="outline" className="h-9" />}>
      <SlidersHorizontal size={15} aria-hidden="true" />{title}
      {count > 0 && <span className="rounded-full bg-primary/15 px-1.5 text-xs tabular-nums">{count.toLocaleString(language)}</span>}
    </SheetTrigger>
    <SheetContent side={language === 'ar' ? 'left' : 'right'} showCloseButton={false} className="w-full! sm:max-w-md!" dir={language === 'ar' ? 'rtl' : 'ltr'}>
      <SheetHeader className="border-b p-5"><SheetTitle>{title}</SheetTitle><SheetDescription>{description}</SheetDescription></SheetHeader>
      {open && children(() => setOpen(false))}
    </SheetContent>
  </Sheet>
}

export function ActiveFilterChips({ chips, removeLabel, clearLabel, clear }: {
  chips: { key: string; label: string; remove: () => void }[]; removeLabel: string; clearLabel: string; clear: () => void
}) {
  if (!chips.length) return null
  return <div className="flex flex-wrap items-center gap-2 border-t pt-3">
    {chips.map((chip) => <Button key={chip.key} size="sm" variant="secondary" className="h-auto min-h-7 max-w-full whitespace-normal py-1 text-start text-xs"
      aria-label={removeLabel + ': ' + chip.label} onClick={chip.remove}>{chip.label}<X size={12} className="shrink-0" aria-hidden="true" /></Button>)}
    <Button size="sm" variant="ghost" className="h-7 text-xs" onClick={clear}>{clearLabel}</Button>
  </div>
}

export function SortControl({ label, value, options, change }: {
  label: string; value: string; options: { value: string; label: string }[]; change: (value: string) => void
}) {
  return <div className="relative min-w-0 max-w-full">
    <ArrowDownUp size={15} className="pointer-events-none absolute start-3 top-2.5 text-muted-foreground" aria-hidden="true" />
    <select aria-label={label} className="dashboard-select h-9! w-full max-w-60 ps-9! text-xs" value={value} onChange={(event) => change(event.target.value)}>
      {options.map((option) => <option key={option.value} value={option.value}>{label}: {option.label}</option>)}
    </select>
  </div>
}

export function DataTablePagination({ page, lastPage, perPage, total, sizes, language, labels, onPage, onSize }: {
  page: number; lastPage: number; perPage: number; total: number; sizes: readonly number[]; language: string;
  labels: { range: string; of: string; results: string; perPage: string; page: string; previous: string; next: string; pagination: string };
  onPage: (page: number) => void; onSize: (size: number) => void
}) {
  const format = (value: number) => value.toLocaleString(language)
  const sizeId = useId()
  const first = total === 0 ? 0 : (page - 1) * perPage + 1
  const last = total === 0 ? 0 : Math.min(page * perPage, total)
  return <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-xs text-muted-foreground">
    <p aria-live="polite">{labels.range} <bdi>{format(first)}–{format(last)}</bdi> {labels.of} {format(total)} {labels.results}</p>
    <div className="flex flex-wrap items-center gap-3">
      <div className="flex items-center gap-2"><Label htmlFor={sizeId} className="text-xs">{labels.perPage}</Label>
        <select id={sizeId} className="dashboard-select h-8! w-auto! text-xs" value={perPage} onChange={(event) => onSize(Number(event.target.value))}>
          {sizes.map((size) => <option key={size} value={size}>{format(size)}</option>)}
        </select>
      </div>
      <nav aria-label={labels.pagination} className="flex items-center gap-2">
        <span>{labels.page} {format(page)} {labels.of} {format(Math.max(1, lastPage))}</span>
        <Button variant="outline" size="icon-sm" aria-label={labels.previous} disabled={page <= 1 || total === 0} onClick={() => onPage(page - 1)}><ChevronLeft className="rtl:rotate-180" /></Button>
        <Button variant="outline" size="icon-sm" aria-label={labels.next} disabled={page >= lastPage || total === 0} onClick={() => onPage(page + 1)}><ChevronRight className="rtl:rotate-180" /></Button>
      </nav>
    </div>
  </div>
}
