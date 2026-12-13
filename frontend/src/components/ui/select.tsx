import { Select as SelectPrimitive } from '@base-ui/react/select'
import { Check, ChevronDown } from 'lucide-react'

export function Select({ id, label, value, options, onValueChange }: {
  id?: string; label: string; value: string; options: { value: string; label: string }[]; onValueChange: (value: string) => void
}) {
  return <SelectPrimitive.Root value={value} onValueChange={(next) => { if (next !== null) onValueChange(next) }} items={options}>
    <SelectPrimitive.Trigger id={id} aria-label={label} className="inline-flex h-8 min-w-16 items-center justify-between gap-3 rounded-lg border bg-background px-2 text-xs outline-none hover:bg-accent focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50">
      <SelectPrimitive.Value /><SelectPrimitive.Icon><ChevronDown size={13} /></SelectPrimitive.Icon>
    </SelectPrimitive.Trigger>
    <SelectPrimitive.Portal><SelectPrimitive.Positioner sideOffset={5} alignItemWithTrigger={false} className="z-50 outline-none">
      <SelectPrimitive.Popup className="max-h-(--available-height) min-w-24 overflow-y-auto rounded-xl border bg-popover p-1 text-popover-foreground shadow-lg outline-none">
        <SelectPrimitive.List>{options.map((option) => <SelectPrimitive.Item key={option.value} value={option.value}
          className="relative flex cursor-default items-center gap-4 rounded-md py-2 ps-3 pe-8 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground">
          <SelectPrimitive.ItemText>{option.label}</SelectPrimitive.ItemText><SelectPrimitive.ItemIndicator className="absolute end-2"><Check size={14} /></SelectPrimitive.ItemIndicator>
        </SelectPrimitive.Item>)}</SelectPrimitive.List>
      </SelectPrimitive.Popup>
    </SelectPrimitive.Positioner></SelectPrimitive.Portal>
  </SelectPrimitive.Root>
}
