import { Activity, ArrowUpRight, ClipboardCheck, Flag, LayoutGrid, Target, TrendingUp, Users } from 'lucide-react'
import { Link, Navigate, useLocation } from 'react-router'
import { sections } from '@/app/navigation'
import { AdminLayout } from '@/layouts/AdminLayout'
import { EmptyState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { Card } from '@/components/ui/card'
import { usePreferences } from '@/providers/preferences-context'

const base = '/admin-preview'
const previewGrants = new Set(sections.flatMap((section) => section.permissions))

const metrics = [
  { id: 'totalUsers', icon: Users }, { id: 'activeTrackers', icon: Target },
  { id: 'openReports', icon: Flag }, { id: 'newCreators', icon: ClipboardCheck },
] as const

function Dashboard() {
  const { t } = usePreferences()
  return <>
    <PageHeader title={t('dashboard')} description={t('dashboardIntro')} action={<StatusBadge>{t('preview')}</StatusBadge>} />
    <section className="dashboard-hero" aria-labelledby="summary">
      <div><h2 id="summary">{t('summary')}</h2><p>{t('summaryDetail')}</p></div>
      <TrendingUp aria-hidden="true" className="hero-icon" />
    </section>
    <div className="metrics-grid">
      {metrics.map(({ id, icon: Icon }) => <StatCard key={id} label={t(id)} value="—" detail={t('unavailable')} icon={<Icon aria-hidden="true" size={18} />} />)}
    </div>
    <div className="dashboard-panels">
      <Card className="dashboard-panel">
        <h2>{t('activity')}</h2>
        <EmptyState title={t('noActivity')} description={t('activityDetail')} icon={<Activity aria-hidden="true" size={20} />} />
      </Card>
      <Card className="dashboard-panel">
        <h2>{t('attention')}</h2>
        <EmptyState title={t('noAttention')} description={t('attentionDetail')} icon={<Flag aria-hidden="true" size={20} />} />
      </Card>
    </div>
    <section className="shortcuts" aria-labelledby="shortcuts">
      <h2 id="shortcuts">{t('shortcuts')}</h2>
      <div className="shortcut-grid">
        {sections.filter((section) => ['users', 'reports', 'settings'].includes(section.id)).map(({ id, icon: Icon }) =>
          <Link to={`${base}/${id}`} key={id} className="shortcut">
            <Icon aria-hidden="true" size={17} /><span>{t(id)}</span><ArrowUpRight className="rtl:scale-x-[-1]" aria-hidden="true" size={15} />
          </Link>
        )}
      </div>
    </section>
  </>
}

export default function AdminPreview() {
  const { pathname } = useLocation()
  const { t } = usePreferences()
  if (!import.meta.env.DEV) return <Navigate to="/admin/login" replace />
  const segment = pathname.slice(base.length + 1).replace(/\/$/, '')
  const section = sections.find((item) => item.id === segment)
  if (!section) return <Navigate to={`${base}/dashboard`} replace />
  return <AdminLayout base={base} current={section.id} grants={previewGrants}>
    {section.id === 'dashboard' ? <Dashboard /> : <>
      <PageHeader title={t(section.id)} description={t('pendingPage')} action={<StatusBadge>{t('preview')}</StatusBadge>} />
      <Card className="dashboard-panel"><EmptyState title={t('pending')} description={t('pendingPage')} icon={<LayoutGrid aria-hidden="true" size={20} />} /></Card>
    </>}
  </AdminLayout>
}
