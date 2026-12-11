import axios from 'axios'

export const userApi = axios.create({ baseURL: '/api/v1/user/auth', withCredentials: true, headers: { Accept: 'application/json' } })
export async function userMutation(path: string, body = {}) {
  const csrf = await userApi.get('/csrf-token')
  return userApi.post(path, body, { headers: { 'X-CSRF-TOKEN': csrf.data.data.csrf_token } })
}
