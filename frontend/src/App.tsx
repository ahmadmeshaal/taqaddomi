import { lazy, Suspense } from 'react'
import { BrowserRouter, Link, Navigate, Route, Routes } from 'react-router'
import { LockKeyhole, TrendingUp } from 'lucide-react'
import { PreferencesProvider } from '@/providers/PreferencesProvider'
import { usePreferences } from '@/providers/preferences-context'
import { PreferenceMenus } from '@/components/shared/PreferenceMenus'
import { Button } from '@/components/ui/button'

const Preview = import.meta.env.DEV ? lazy(() => import('@/features/admin/preview/AdminPreview')) : null

function AuthBoundary({ secondFactor = false }: { secondFactor?: boolean }) {
  const { t } = usePreferences()
  return <div className="grid min-h-dvh place-items-center bg-background p-5">
    <div className="fixed end-5 top-5 flex gap-2"><PreferenceMenus /></div>
    <main className="w-full max-w-md rounded-2xl border bg-card p-8 shadow-sm">
      <div className="mb-8 flex items-center gap-2 font-bold">
        <span className="brand-mark"><TrendingUp size={21} /></span>{t('brand')}
      </div>
      <LockKeyhole className="mb-3 text-muted-foreground" size={22} />
      <h1 className="text-xl font-semibold">{t(secondFactor ? 'twoFactor' : 'login')}</h1>
      <p className="mt-2 text-sm leading-relaxed text-muted-foreground">{t('lockedDetail')}</p>
      {import.meta.env.DEV && <Button className="mt-6" render={<Link to="/admin-preview/dashboard" />} nativeButton={false}>{t('openPreview')}</Button>}
    </main>
  </div>
}

export default function App() {
  return <PreferencesProvider><BrowserRouter><Routes>
    <Route path="/admin/login" element={<AuthBoundary />} />
    <Route path="/admin/2fa" element={<AuthBoundary secondFactor />} />
    <Route path="/admin/*" element={<Navigate to="/admin/login" replace />} />
    {Preview && <Route path="/admin-preview/*" element={<Suspense><Preview /></Suspense>} />}
    <Route path="*" element={<Navigate to="/admin/login" replace />} />
  </Routes></BrowserRouter></PreferencesProvider>
}
