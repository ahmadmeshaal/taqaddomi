import { mergeConfig } from 'vite'
import base from './vite.config'

// Only the isolated end-to-end runner uses these loopback integration ports.
export default mergeConfig(base, {
  server: { proxy: {
    '/api/v1/user': { target: 'http://127.0.0.1:8014' },
    '/api/v1/admin': { target: 'http://127.0.0.1:8014' },
  } },
})
