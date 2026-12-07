import type { ReactNode } from 'react'
import { ChevronRight, CircleAlert, LoaderCircle } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Table, TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

export function PageHeader({ title, description, action }: { title: string; description: string; action?: ReactNode }) {
  return <div className="page-heading">
    <div><h1>{title}</h1><p>{description}</p></div>{action}
  </div>
}

export function Breadcrumbs({ root, group, current, label }: { root: string; group?: string; current: string; label: string }) {
  const separator = <ChevronRight size={14} className="rtl:rotate-180" aria-hidden="true" />
  return <nav aria-label={label} className="min-w-0">
    <ol className="breadcrumbs">
      <li className="hidden sm:flex">{root}{separator}</li>
      {group && <li className="hidden xl:flex">{group}{separator}</li>}
      <li className="min-w-0 truncate" aria-current="page">{current}</li>
    </ol>
  </nav>
}

export function StatCard({ label, value, detail, icon }: { label: string; value: string; detail: string; icon: ReactNode }) {
  return <Card className="metric-card">
    <div className="metric-top"><h3>{label}</h3><span className="metric-icon">{icon}</span></div>
    <p className="metric-value">{value}</p><p className="metric-detail">{detail}</p>
  </Card>
}

export function StatusBadge({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'neutral' | 'success' | 'warning' | 'error' }) {
  return <Badge className={`status-badge status-${tone}`} variant="secondary">{children}</Badge>
}

export function LoadingState({ label }: { label: string }) {
  return <div role="status" className="state-block"><LoaderCircle className="motion-safe:animate-spin" aria-hidden="true" />{label}</div>
}

export function EmptyState({ title, description, icon }: { title: string; description: string; icon: ReactNode }) {
  return <div className="state-block"><span className="state-icon">{icon}</span><strong>{title}</strong><p>{description}</p></div>
}

export function ErrorState({ message, retryLabel, retry }: { message: string; retryLabel?: string; retry?: () => void }) {
  return <div role="alert" className="state-block"><CircleAlert aria-hidden="true" /><p>{message}</p>
    {retry && retryLabel && <Button variant="outline" onClick={retry}>{retryLabel}</Button>}
  </div>
}

export function ConfirmationDialog({ open, onOpenChange, title, description, cancel, confirm, onConfirm, busy = false, children }: {
  open: boolean; onOpenChange: (open: boolean) => void; title: string; description: string; cancel: string;
  confirm: string; onConfirm: () => void; busy?: boolean; children?: ReactNode
}) {
  return <Dialog open={open} onOpenChange={onOpenChange}>
    <DialogContent showCloseButton={false}>
      <DialogTitle>{title}</DialogTitle><DialogDescription>{description}</DialogDescription>
      {children}
      <DialogFooter>
        <DialogClose render={<Button variant="outline" disabled={busy} />}>{cancel}</DialogClose>
        <Button disabled={busy} onClick={onConfirm}>{confirm}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
}

export function DataTable({ caption, columns, rows, empty, className }: {
  className?: string;
  caption: string; columns: readonly { id: string; label: string }[];
  rows: readonly { id: string | number; cells: Record<string, ReactNode> }[]; empty: ReactNode
}) {
  return <Table className={className}>
    <TableCaption className="sr-only">{caption}</TableCaption>
    <TableHeader><TableRow>{columns.map((column) => <TableHead key={column.id} scope="col" className="text-start">{column.label}</TableHead>)}</TableRow></TableHeader>
    <TableBody>{rows.length ? rows.map((row) => <TableRow key={row.id}>
      {columns.map((column) => <TableCell key={column.id}>{row.cells[column.id]}</TableCell>)}
    </TableRow>) : <TableRow><TableCell colSpan={columns.length}>{empty}</TableCell></TableRow>}</TableBody>
  </Table>
}

export function Pagination({ page, lastPage, previous, next, label, summary, onPage }: {
  page: number; lastPage: number; previous: string; next: string; label: string; summary: string; onPage: (page: number) => void
}) {
  return <nav aria-label={label} className="flex flex-wrap items-center gap-2">
    <Button variant="outline" disabled={page <= 1} onClick={() => onPage(page - 1)}>{previous}</Button>
    <span aria-live="polite" className="text-sm text-muted-foreground">{summary}</span>
    <Button variant="outline" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>{next}</Button>
  </nav>
}

export function FormField({ id, label, error, children }: {
  id: string; label: string; error?: string; children: (props: { id: string; 'aria-invalid': boolean; 'aria-describedby'?: string }) => ReactNode
}) {
  return <div className="grid gap-2">
    <Label htmlFor={id}>{label}</Label>
    {children({ id, 'aria-invalid': Boolean(error), 'aria-describedby': error ? `${id}-error` : undefined })}
    {error && <p className="text-sm text-destructive" id={`${id}-error`}>{error}</p>}
  </div>
}
