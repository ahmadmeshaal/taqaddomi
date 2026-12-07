import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import { ArrowLeft, Check, ChevronRight, Plus, PlusCircle, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'

export type FilterOption = { value: string; label: string; icon?: ReactNode }

export function FacetedFilter({ label, value, options, change }: { label: string; value: string; options: FilterOption[]; change: (value: string) => void }) {
  const [open, setOpen] = useState(false)
  return <DropdownMenu open={open} onOpenChange={setOpen}><DropdownMenuTrigger render={<Button variant="outline" className="h-9 border-dashed" />}>
    <PlusCircle size={15} />{label}{value && <span className="border-s ps-2 text-xs text-muted-foreground">{options.find((option) => option.value === value)?.label}</span>}
  </DropdownMenuTrigger><DropdownMenuContent className="w-60 max-w-[calc(100vw-1rem)] rounded-xl p-1.5">
    <DropdownMenuGroup><DropdownMenuLabel>{label}</DropdownMenuLabel><DropdownMenuRadioGroup value={value} onValueChange={(next) => { change(next); setOpen(false) }}>
      {options.map((option) => <DropdownMenuRadioItem key={option.value} value={option.value} className="min-h-9 gap-2 ps-2 pe-8 rtl:pl-8 rtl:pr-2 [&>[data-slot]]:end-2 [&>[data-slot]]:start-auto">
        {option.icon}{option.label}
      </DropdownMenuRadioItem>)}
    </DropdownMenuRadioGroup></DropdownMenuGroup>
  </DropdownMenuContent></DropdownMenu>
}

// Popover panels retain native button semantics and roving arrow-key focus.
export function FilterOptionList({ label, options, value, choose }: { label: string; options: FilterOption[]; value?: string; choose: (value: string) => void }) {
  const first = useRef<HTMLButtonElement>(null)
  useEffect(() => { first.current?.focus() }, [label])
  return <div role="menu" aria-label={label} onKeyDown={(event) => {
    const items = [...event.currentTarget.querySelectorAll<HTMLButtonElement>('button')]
    const index = items.indexOf(document.activeElement as HTMLButtonElement)
    const next = event.key === 'ArrowDown' ? (index + 1) % items.length : event.key === 'ArrowUp' ? (index - 1 + items.length) % items.length
      : event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : -1
    if (next >= 0) { event.preventDefault(); items.forEach((item, index) => { item.tabIndex = index === next ? 0 : -1 }); items[next]?.focus() }
  }}>
    {options.map((option, index) => <button ref={index === 0 ? first : undefined} key={option.value} type="button"
      tabIndex={index === 0 ? 0 : -1} role={value === undefined ? 'menuitem' : 'menuitemradio'} aria-checked={value === undefined ? undefined : value === option.value}
      className="flex min-h-9 w-full items-center gap-2 rounded-md px-2 text-start text-sm outline-none hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50"
      onClick={() => choose(option.value)}>{option.icon}<span className="flex-1">{option.label}</span>
      {value === undefined ? <ChevronRight size={14} className="rtl:rotate-180 text-muted-foreground" /> : value === option.value && <Check size={14} className="text-primary" />}
    </button>)}
  </div>
}

export type FilterCategory = { key: string; label: string; icon: ReactNode; editor: (close: () => void) => ReactNode }
export function AddFilter({ label, backLabel, fields }: { label: string; backLabel: string; fields: FilterCategory[] }) {
  const [open, setOpen] = useState(false)
  const [selected, setSelected] = useState<string | null>(null)
  const field = fields.find((item) => item.key === selected)
  return <Popover open={open} onOpenChange={(next) => { setOpen(next); if (!next) setSelected(null) }}>
    <PopoverTrigger disabled={!fields.length} render={<Button variant="ghost" className="h-9 text-muted-foreground" />}><Plus size={15} />{label}</PopoverTrigger>
    <PopoverContent className={field?.key === 'registration' ? 'w-80' : undefined}>
      {field ? <><Button variant="ghost" size="sm" className="mb-1 w-full justify-start text-muted-foreground" onClick={() => setSelected(null)}>
        <ArrowLeft size={14} className="rtl:rotate-180" /><span className="sr-only">{backLabel}: </span>{field.label}</Button>
        {field.editor(() => { setOpen(false); setSelected(null) })}</> : <>
        <p className="px-2 py-1.5 text-xs font-medium text-muted-foreground">{label}</p>
        <FilterOptionList label={label} options={fields.map((item) => ({ value: item.key, label: item.label, icon: item.icon }))} choose={setSelected} />
      </>}
    </PopoverContent>
  </Popover>
}

export function FilterChip({ label, editLabel, removeLabel, editor, remove }: {
  label: string; editLabel: string; removeLabel: string; editor?: (close: () => void) => ReactNode; remove: () => void
}) {
  const [open, setOpen] = useState(false)
  return <div className="inline-flex max-w-full items-center rounded-lg border bg-muted/40 text-xs">
    {editor ? <Popover open={open} onOpenChange={setOpen}><PopoverTrigger render={<Button variant="ghost" size="sm" className="h-auto min-h-7 max-w-full whitespace-normal rounded-e-none text-start text-xs" />} aria-label={editLabel + ': ' + label}>{label}</PopoverTrigger>
      <PopoverContent className="w-80"><p className="px-2 py-1 text-xs font-medium text-muted-foreground">{label}</p>{editor(() => setOpen(false))}</PopoverContent>
    </Popover> : <span className="break-all px-2 py-1">{label}</span>}
    <Button size="icon-xs" variant="ghost" className="me-0.5 shrink-0" aria-label={removeLabel + ': ' + label} onClick={remove}><X size={12} /></Button>
  </div>
}
