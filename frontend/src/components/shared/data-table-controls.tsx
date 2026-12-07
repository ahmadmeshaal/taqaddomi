import { useId } from 'react'
import type { ReactNode } from 'react'
import { ArrowDown, ArrowDownUp, ArrowUp, ChevronLeft, ChevronRight, Search } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { FilterChip } from './filter-menus'
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'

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

export function ActiveFilterChips({ chips, editLabel, removeLabel, clearLabel, clear }: {
  chips: { key: string; label: string; remove: () => void; editor?: (close: () => void) => ReactNode }[]; editLabel: string; removeLabel: string; clearLabel: string; clear: () => void
}) {
  if (!chips.length) return null
  return <div className="flex flex-wrap items-center gap-2 border-t pt-3">
    {chips.map(({ key, ...chip }) => <FilterChip key={key} {...chip} editLabel={editLabel} removeLabel={removeLabel} />)}
    <Button size="sm" variant="ghost" className="h-7 text-xs" onClick={clear}>{clearLabel}</Button>
  </div>
}

export function SortControl({ field, direction, options, labels, change }: {
  field: string; direction: string; options: { value: string; label: string }[];
  labels: { sortButton: string; sort: string; direction: string; asc: string; desc: string }; change: (field: string, direction: string) => void
}) {
  return <DropdownMenu><DropdownMenuTrigger render={<Button variant="ghost" className="h-9 text-muted-foreground" />}><ArrowDownUp size={15} />{labels.sortButton}
    {(field !== 'created_at' || direction !== 'desc') && <span aria-hidden="true" className="size-1.5 rounded-full bg-primary" />}
  </DropdownMenuTrigger><DropdownMenuContent className="w-56 max-w-[calc(100vw-1rem)] rounded-xl p-1.5">
    <DropdownMenuGroup><DropdownMenuLabel>{labels.sort}</DropdownMenuLabel><DropdownMenuRadioGroup value={field} onValueChange={(value) => change(value, direction)}>
      {options.map((option) => <DropdownMenuRadioItem closeOnClick={false} className="min-h-8 ps-2 pe-8 rtl:pl-8 rtl:pr-2 [&>[data-slot]]:end-2 [&>[data-slot]]:start-auto" key={option.value} value={option.value}>{option.label}</DropdownMenuRadioItem>)}
    </DropdownMenuRadioGroup></DropdownMenuGroup><DropdownMenuSeparator />
    <DropdownMenuGroup><DropdownMenuLabel>{labels.direction}</DropdownMenuLabel><DropdownMenuRadioGroup value={direction} onValueChange={(value) => change(field, value)}>
      <DropdownMenuRadioItem closeOnClick={false} value="asc" className="min-h-8 gap-2"><ArrowUp size={14} />{labels.asc}</DropdownMenuRadioItem>
      <DropdownMenuRadioItem closeOnClick={false} value="desc" className="min-h-8 gap-2"><ArrowDown size={14} />{labels.desc}</DropdownMenuRadioItem>
    </DropdownMenuRadioGroup></DropdownMenuGroup>
  </DropdownMenuContent></DropdownMenu>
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
        <Select id={sizeId} label={labels.perPage} value={String(perPage)} options={sizes.map((size) => ({ value: String(size), label: format(size) }))} onValueChange={(value) => onSize(Number(value))} />
      </div>
      <nav aria-label={labels.pagination} className="flex items-center gap-2">
        <span>{labels.page} {format(page)} {labels.of} {format(Math.max(1, lastPage))}</span>
        <Button variant="outline" size="icon-sm" aria-label={labels.previous} disabled={page <= 1 || total === 0} onClick={() => onPage(page - 1)}><ChevronLeft className="rtl:rotate-180" /></Button>
        <Button variant="outline" size="icon-sm" aria-label={labels.next} disabled={page >= lastPage || total === 0} onClick={() => onPage(page + 1)}><ChevronRight className="rtl:rotate-180" /></Button>
      </nav>
    </div>
  </div>
}
