import { mergeConfig } from 'vite'
import base from './vite.config'

// Only the isolated end-to-end runner uses these loopback integration ports.
const target = process.env.TAQADDOMI_INTEGRATION_API_URL ?? 'http://127.0.0.1:8014'
export default mergeConfig(base, {
  server: { proxy: {
    '/api/v1/user': { target },
    '/api/v1/admin': { target },
  } },
})
