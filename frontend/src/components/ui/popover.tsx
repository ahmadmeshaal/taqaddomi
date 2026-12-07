import { Popover as PopoverPrimitive } from '@base-ui/react/popover'
import { cn } from 'cn'

export const Popover = PopoverPrimitive.Root
export const PopoverTrigger = PopoverPrimitive.Trigger

export function PopoverContent({ className, ...props }: PopoverPrimitive.Popup.Props) {
  return <PopoverPrimitive.Portal><PopoverPrimitive.Positioner sideOffset={6} align="start" className="z-50 outline-none">
    <PopoverPrimitive.Popup data-slot="popover-content" className={cn('max-h-[min(32rem,calc(100dvh-2rem))] w-64 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-xl border bg-popover p-1.5 text-popover-foreground shadow-lg outline-none', className)} {...props} />
  </PopoverPrimitive.Positioner></PopoverPrimitive.Portal>
}
