import { lazy, Suspense } from 'react'
import { Navigate, useLocation } from 'react-router'
import { sections } from '@/app/navigation'
import { AdminLayout } from '@/layouts/AdminLayout'
import { EmptyState, PageHeader, LoadingState } from '@/components/shared/admin-components'
import { Card } from '@/components/ui/card'
import { LockKeyhole, LayoutGrid } from 'lucide-react'
import { useAdminAuth } from './context'
import { usePreferences } from '@/providers/preferences-context'
import { authMessages } from './messages'
import { SecurityPage } from './SecurityPage'
const DashboardPage = lazy(() => import('../dashboard/DashboardPage'))
const AccountsPage = lazy(() => import('../management/AccountsPage'))
const AccountDetailPage = lazy(() => import('../management/AccountDetailPage'))
const TaxonomyPage = lazy(() => import('../taxonomy/TaxonomyPage'))
const ContentPage = lazy(() => import('../content/ContentPage'))
const ContentDetail = lazy(() => import('../content/ContentDetail'))
const ReviewPage = lazy(() => import('../review/ReviewPage'))
const ReviewDetail = lazy(() => import('../review/ReviewDetail'))
const EconomyPage = lazy(() => import('../economy/EconomyPage'))
const EconomyDetail = lazy(() => import('../economy/EconomyDetail'))
const BillingPage = lazy(() => import('../billing/BillingPage'))
const OperationsPage = lazy(() => import('../operations/OperationsPage'))
const SettingsPage = lazy(() => import('../operations/SettingsPage'))
const BillingDetail = lazy(() => import('../billing/BillingDetail'))
const AiPage = lazy(() => import('../billing/AiPage'))
const UsageDetail = lazy(() => import('../billing/AiPage').then((module) => ({ default: module.UsageDetail })))

export function ProtectedAdmin() {
  const auth = useAdminAuth()
  const { pathname, search } = useLocation()
  const { t, language } = usePreferences()
  const m = authMessages(language)
  if (auth.state === 'pending') return <Navigate to="/admin/2fa" replace />
  if (auth.state !== 'authenticated' || !auth.admin) return <Navigate to="/admin/login" replace />
  if (pathname === '/admin' || pathname === '/admin/') return <Navigate to="/admin/dashboard" replace />
  const key = pathname.slice('/admin/'.length)
  const accountRoute = /^(users|administrators)(?:\/([1-9][0-9]{0,17}))?$/.exec(key)
  const contentRoute = /^(trackers|entries|posts|comments)(?:\/([1-9][0-9]*))?$/.exec(key)
  const reviewRoute = /^(reports|moderation-actions|account-appeals|appeals)(?:\/([1-9][0-9]{0,17}))?$/.exec(key)
  const reviewKind = reviewRoute?.[1] === 'account-appeals' ? 'appeals' : reviewRoute?.[1]
  if (reviewRoute?.[1] === 'appeals') return <Navigate to={'/admin/account-appeals' + (reviewRoute[2] ? '/' + reviewRoute[2] : '')} replace />
  const economyRoute = /^(creator-applications|creators|books|marketplace\/products|marketplace\/versions|marketplace\/purchases|product-review)(?:\/([1-9][0-9]{0,17}))?$/.exec(key)
  const billingRoute = /^(plans|subscriptions)(?:\/([1-9][0-9]{0,17}))?$/.exec(key)
  const aiRoute = /^ai(?:\/usage\/([1-9][0-9]{0,17}))?$/.exec(key)
  const operationsRoute = /^(notifications|broadcasts|reminders|audit-logs|security-events)(?:\/([A-Za-z0-9-]+))?$/.exec(key)
  const economyKinds: Record<string, 'applications' | 'creators' | 'books' | 'products' | 'versions' | 'purchases'> = { 'creator-applications': 'applications', creators: 'creators', books: 'books', 'marketplace/products': 'products', 'marketplace/versions': 'versions', 'marketplace/purchases': 'purchases', 'product-review': 'versions' }
  const economySection = economyRoute ? ({ 'marketplace/products': 'marketplace-products', 'marketplace/versions': 'product-review', 'marketplace/purchases': 'purchases' } as Record<string, string>)[economyRoute[1]] ?? economyRoute[1] : undefined
  if (key === 'marketplace-products' || key === 'purchases') return <Navigate to={'/admin/marketplace/' + (key === 'purchases' ? 'purchases' : 'products')} replace />
  const section = sections.find((item) => item.id === (accountRoute?.[1] ?? contentRoute?.[1] ?? reviewKind ?? economySection ?? billingRoute?.[1] ?? operationsRoute?.[1] ?? (aiRoute ? 'ai' : key)))
  const security = key === 'account-security'
  const economyPermission = economyRoute ? (['creator-applications', 'creators'].includes(economyRoute[1]) ? 'creators.view' : economyRoute[1] === 'books' ? 'books.view' : economyRoute[1] === 'marketplace/purchases' ? 'marketplace.purchases.view' : 'marketplace.products.view') : undefined
  const allowed = security
    ? auth.permissions.has('auth.sessions.view') || auth.permissions.has('auth.2fa.status')
    : (section?.id === 'security-events' && !operationsRoute?.[2] ? ['security_events.view', 'security.settings.manage'].some((permission) => auth.permissions.has(permission)) : aiRoute ? (aiRoute[1] ? auth.permissions.has('ai.usage.view') : ['ai.analytics.view', 'ai.usage.view', 'ai.settings.manage'].some((permission) => auth.permissions.has(permission))) : economyPermission ? auth.permissions.has(economyPermission) : section?.permissions.every((permission) => auth.permissions.has(permission)))
      && ((section?.id !== 'administrators' && !economyRoute && !billingRoute && !aiRoute && !operationsRoute && key !== 'settings') || auth.admin.role === 'super_admin')

  return <AdminLayout base="/admin" current={section?.id ?? 'account'} grants={auth.permissions}
    identity={{ name: auth.admin.full_name, role: auth.admin.role === 'super_admin' ? m.superRole : m.adminRole }}
    onLogout={auth.logout}>
    {!allowed ? <EmptyState title={m.denied} description={m.deniedHelp} icon={<LockKeyhole />} />
      : security ? <SecurityPage /> : accountRoute ?
        <Suspense fallback={<LoadingState label={m.loading} />}>{accountRoute[2]
          ? <AccountDetailPage key={key} id={accountRoute[2]} administrators={accountRoute[1] === 'administrators'} />
          : <AccountsPage key={key} administrators={accountRoute[1] === 'administrators'} />}</Suspense>
      : contentRoute ? <Suspense fallback={<LoadingState label={m.loading} />}>{contentRoute[2]
        ? <ContentDetail key={pathname + search} kind={contentRoute[1] as 'trackers' | 'entries' | 'posts' | 'comments'} id={contentRoute[2]} />
        : <ContentPage key={key} kind={contentRoute[1] as 'trackers' | 'entries' | 'posts' | 'comments'} />}</Suspense>
      : reviewRoute ? <Suspense fallback={<LoadingState label={m.loading} />}>{reviewRoute[2]
        ? <ReviewDetail key={pathname} kind={reviewKind as 'reports' | 'appeals' | 'moderation-actions'} id={reviewRoute[2]} />
        : <ReviewPage key={reviewKind} kind={reviewKind as 'reports' | 'appeals' | 'moderation-actions'} />}</Suspense>
      : economyRoute ? <Suspense fallback={<LoadingState label={m.loading} />}>{economyRoute[2]
        ? <EconomyDetail key={pathname + search} kind={economyKinds[economyRoute[1]]} id={economyRoute[2]} />
        : <EconomyPage key={economyRoute[1]} kind={economyKinds[economyRoute[1]]} />}</Suspense>
      : billingRoute ? <Suspense fallback={<LoadingState label={m.loading} />}>{billingRoute[2]
        ? <BillingDetail key={pathname} kind={billingRoute[1] as 'plans' | 'subscriptions'} id={billingRoute[2]} />
        : <BillingPage key={billingRoute[1]} kind={billingRoute[1] as 'plans' | 'subscriptions'} />}</Suspense>
      : key === 'settings' ? <Suspense fallback={<LoadingState label={m.loading} />}><SettingsPage /></Suspense>
      : operationsRoute ? <Suspense fallback={<LoadingState label={m.loading} />}><OperationsPage key={pathname} kind={operationsRoute[1] as 'notifications' | 'broadcasts' | 'reminders' | 'audit-logs' | 'security-events'} id={operationsRoute[2]} /></Suspense>
      : aiRoute ? <Suspense fallback={<LoadingState label={m.loading} />}>{aiRoute[1] ? <UsageDetail key={pathname} id={aiRoute[1]} /> : <AiPage />}</Suspense>
      : key === 'categories' || key === 'tags' ? <Suspense fallback={<LoadingState label={m.loading} />}><TaxonomyPage key={key} kind={key} /></Suspense>
      : key === 'dashboard' || key === 'analytics' ?
        <Suspense fallback={<LoadingState label={m.loading} />}><DashboardPage key={key} detailed={key === 'analytics'} /></Suspense> : <>
        <PageHeader title={t(section!.id)} description={section!.id === 'dashboard' ? t('dashboardIntro') : t('pendingPage')} />
        <Card className="dashboard-panel"><EmptyState title={m.pending} description={section!.id === 'dashboard' ? t('summaryDetail') : t('pendingPage')} icon={<LayoutGrid />} /></Card>
      </>}
  </AdminLayout>
}
