import axios from 'axios'
import { userApi, userMutation } from '../auth/user-api'

export async function googleProof(intent: 'prove' | 'recover') {
  const result = await userMutation('/google/redirect', { intent })
  const url = new URL(result.data.data.url)
  if (url.protocol !== 'https:' || url.hostname !== 'accounts.google.com')
    throw new Error('Invalid authorization destination')
  location.assign(url.href)
}

export const profileApi = axios.create({
  baseURL: '/api/v1/user',
  withCredentials: true,
  headers: { Accept: 'application/json' },
})
export async function profileMutation(
  path: string,
  data: unknown = {},
  method = 'POST',
  responseType: 'json' | 'blob' = 'json',
  onUploadProgress?: (event: import('axios').AxiosProgressEvent) => void,
) {
  const csrf = await userApi.get('/csrf-token')
  const response = await profileApi.request({
    url: path,
    method,
    data,
    responseType,
    onUploadProgress,
    headers: { 'X-CSRF-TOKEN': csrf.data.data.csrf_token },
  })
  if (/^\/trackers(?:\/|$)/.test(path)) window.dispatchEvent(new Event('journey-progress-changed'))
  return response
}
export type Profile = {
  id: number
  full_name: string
  username: string
  bio?: string | null
  occupation?: string | null
  country?: string | null
  city?: string | null
  external_links?: string[]
  interests?: { id: number; name_en: string; name_ar: string; icon: string }[]
  avatar_url: string | null
  cover_url: string | null
  account_visibility?: 'public' | 'private'
  profile_preferences?: Record<string, boolean>
  can_publish_profile?: boolean
  can_add_links?: boolean
}
