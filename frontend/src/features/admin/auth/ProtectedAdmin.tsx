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
  const section = sections.find((item) => item.id === (accountRoute?.[1] ?? contentRoute?.[1] ?? reviewKind ?? key))
  const security = key === 'account-security'
  const allowed = security
    ? auth.permissions.has('auth.sessions.view') || auth.permissions.has('auth.2fa.status')
    : section?.permissions.every((permission) => auth.permissions.has(permission))
      && (section.id !== 'administrators' || auth.admin.role === 'super_admin')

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
      : key === 'categories' || key === 'tags' ? <Suspense fallback={<LoadingState label={m.loading} />}><TaxonomyPage key={key} kind={key} /></Suspense>
      : key === 'dashboard' || key === 'analytics' ?
        <Suspense fallback={<LoadingState label={m.loading} />}><DashboardPage key={key} detailed={key === 'analytics'} /></Suspense> : <>
        <PageHeader title={t(section!.id)} description={section!.id === 'dashboard' ? t('dashboardIntro') : t('pendingPage')} />
        <Card className="dashboard-panel"><EmptyState title={m.pending} description={section!.id === 'dashboard' ? t('summaryDetail') : t('pendingPage')} icon={<LayoutGrid />} /></Card>
      </>}
  </AdminLayout>
}
