import { lazy, Suspense } from 'react'
import { BrowserRouter, Route, Routes } from 'react-router'
import { PreferencesProvider } from '@/providers/PreferencesProvider'
import { AuthProvider } from '@/features/admin/auth/AuthProvider'
import { AuthPage, SessionGate } from '@/features/admin/auth/AuthPages'
import { ProtectedAdmin } from '@/features/admin/auth/ProtectedAdmin'

const Preview = import.meta.env.DEV ? lazy(() => import('@/features/admin/preview/AdminPreview')) : null
const EnrollmentPage = lazy(() => import('@/features/admin/management/EnrollmentPage'))
const UserAuth = lazy(() => import('@/features/user/auth/UserAuth').then(module => ({ default: module.UserAuth })))

function AdminRoutes() {
  return <AuthProvider><SessionGate><Routes>
    <Route path="login" element={<AuthPage key="login" />} />
    <Route path="2fa" element={<AuthPage key="2fa" secondFactor />} />
    <Route path="*" element={<ProtectedAdmin />} />
  </Routes></SessionGate></AuthProvider>
}

export default function App({ enrollmentSecret = { read: () => '', clear: () => {} } }: { enrollmentSecret?: { read: () => string; clear: () => void } }) {
  return <PreferencesProvider><BrowserRouter><Routes>
    <Route path="/admin/enrollment" element={<Suspense><EnrollmentPage secret={enrollmentSecret} /></Suspense>} />
    <Route path="/admin/*" element={<AdminRoutes />} />
    {Preview && <Route path="/admin-preview/*" element={<Suspense><Preview /></Suspense>} />}
    <Route path="*" element={<Suspense><UserAuth /></Suspense>} />
  </Routes></BrowserRouter></PreferencesProvider>
}
