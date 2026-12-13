import { AlarmClock, Bell, BookOpen, ChartNoAxesCombined, ClipboardList, CreditCard, FileText, Flag, Folder, Gavel, Layers, LayoutDashboard, List, ListChecks, Megaphone, MessageSquare, Palette, Scale, ScrollText, Settings, ShieldAlert, ShieldCheck, ShoppingBag, Sparkles, Store, Tags, Target, Users } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import type { MessageKey } from '@/locales/admin'

type NavigationItem = { id: MessageKey; icon: LucideIcon; permissions: readonly string[] }
type NavigationGroup = { id: MessageKey; items: readonly NavigationItem[] }

export const navigation: readonly NavigationGroup[] = [
  { id: 'overview', items: [
    { id: 'dashboard', icon: LayoutDashboard, permissions: ['dashboard.view'] },
    { id: 'analytics', icon: ChartNoAxesCombined, permissions: ['dashboard.view', 'dashboard.analytics.view'] },
  ] },
  { id: 'accounts', items: [
    { id: 'users', icon: Users, permissions: ['users.view'] },
    { id: 'administrators', icon: ShieldCheck, permissions: ['admins.view'] },
  ] },
  { id: 'content', items: [
    { id: 'categories', icon: Folder, permissions: ['categories.view'] },
    { id: 'tags', icon: Tags, permissions: ['tags.view'] },
    { id: 'trackers', icon: Target, permissions: ['trackers.view_moderation'] },
    { id: 'entries', icon: List, permissions: ['entries.view_moderation'] },
    { id: 'posts', icon: FileText, permissions: ['posts.view_moderation'] },
    { id: 'comments', icon: MessageSquare, permissions: ['comments.view_moderation'] },
  ] },
  { id: 'safety', items: [
    { id: 'reports', icon: Flag, permissions: ['reports.view'] },
    { id: 'moderation-actions', icon: Gavel, permissions: ['moderation.actions.view'] },
    { id: 'appeals', icon: Scale, permissions: ['appeals.view', 'moderation.actions.view'] },
  ] },
  { id: 'economy', items: [
    { id: 'creator-applications', icon: ClipboardList, permissions: ['creators.view'] },
    { id: 'creators', icon: Palette, permissions: ['creators.view'] },
    { id: 'books', icon: BookOpen, permissions: ['books.view'] },
    { id: 'marketplace-products', icon: Store, permissions: ['marketplace.products.view'] },
    { id: 'product-review', icon: ListChecks, permissions: ['marketplace.products.review', 'marketplace.products.view'] },
    { id: 'purchases', icon: ShoppingBag, permissions: ['marketplace.purchases.view'] },
  ] },
  { id: 'business', items: [
    { id: 'plans', icon: Layers, permissions: ['plans.view'] },
    { id: 'subscriptions', icon: CreditCard, permissions: ['subscriptions.view'] },
    { id: 'ai', icon: Sparkles, permissions: ['ai.analytics.view'] },
  ] },
  { id: 'operations', items: [
    { id: 'notifications', icon: Bell, permissions: ['notifications.view'] },
    { id: 'broadcasts', icon: Megaphone, permissions: ['notifications.view'] },
    { id: 'reminders', icon: AlarmClock, permissions: ['notifications.view'] },
    { id: 'audit-logs', icon: ScrollText, permissions: ['audit_logs.view'] },
    { id: 'security-events', icon: ShieldAlert, permissions: ['security_events.view'] },
    { id: 'settings', icon: Settings, permissions: ['system_settings.view'] },
  ] },
]

export const sections = navigation.flatMap((group) => group.items)

export function visibleNavigation(grants: ReadonlySet<string>) {
  return navigation.map((group) => ({
    ...group, items: group.items.filter((item) => item.id === 'security-events' ? ['security_events.view', 'security.settings.manage'].some((permission) => grants.has(permission)) : item.id === 'ai' ? ['ai.analytics.view', 'ai.usage.view', 'ai.settings.manage'].some((permission) => grants.has(permission)) : item.permissions.every((permission) => grants.has(permission))),
  })).filter((group) => group.items.length > 0)
}
