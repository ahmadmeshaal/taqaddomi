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

export function ProtectedAdmin() {
  const auth = useAdminAuth()
  const { pathname } = useLocation()
  const { t, language } = usePreferences()
  const m = authMessages(language)
  if (auth.state === 'pending') return <Navigate to="/admin/2fa" replace />
  if (auth.state !== 'authenticated' || !auth.admin) return <Navigate to="/admin/login" replace />
  if (pathname === '/admin' || pathname === '/admin/') return <Navigate to="/admin/dashboard" replace />
  const key = pathname.slice('/admin/'.length)
  const section = sections.find((item) => item.id === key)
  const security = key === 'account-security'
  const allowed = security
    ? auth.permissions.has('auth.sessions.view') || auth.permissions.has('auth.2fa.status')
    : section?.permissions.every((permission) => auth.permissions.has(permission))

  return <AdminLayout base="/admin" current={section?.id ?? 'account'} grants={auth.permissions}
    identity={{ name: auth.admin.full_name, role: auth.admin.role === 'super_admin' ? m.superRole : m.adminRole }}
    onLogout={auth.logout}>
    {!allowed ? <EmptyState title={m.denied} description={m.deniedHelp} icon={<LockKeyhole />} />
      : security ? <SecurityPage /> : key === 'dashboard' || key === 'analytics' ?
        <Suspense fallback={<LoadingState label={m.loading} />}><DashboardPage key={key} detailed={key === 'analytics'} /></Suspense> : <>
        <PageHeader title={t(section!.id)} description={section!.id === 'dashboard' ? t('dashboardIntro') : t('pendingPage')} />
        <Card className="dashboard-panel"><EmptyState title={m.pending} description={section!.id === 'dashboard' ? t('summaryDetail') : t('pendingPage')} icon={<LayoutGrid />} /></Card>
      </>}
  </AdminLayout>
}
