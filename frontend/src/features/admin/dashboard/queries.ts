import { useQueries } from '@tanstack/react-query'
import api from '../api/adminApi'
import type { AdminEnvelope } from '../api/adminApi'
import { useAdminAuth } from '../auth/context'
import type { DashboardData, Filters } from './contracts'

export function useDashboardQueries(endpoints: string[], filters: Filters) {
  const { admin, permissions, state } = useAdminAuth()
  const scope = [...permissions].sort().join('|')
  return useQueries({ queries: endpoints.map((endpoint) => ({
    queryKey: ['admin-dashboard', admin?.id, scope, endpoint, filters],
    enabled: state === 'authenticated',
    queryFn: async ({ signal }: { signal: AbortSignal }) => {
      const response = await api.get<AdminEnvelope<DashboardData>>('/dashboard/' + endpoint, { params: filters, signal })
      const data = response.data.data
      if (!response.data.success || !data || typeof data.period?.timezone !== 'string') throw new Error('Invalid dashboard response')
      return data
    },
  })) })
}
