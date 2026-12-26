import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests', testMatch: 'user-google-sessions.spec.ts',
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5177' },
  webServer: { command: 'npm run dev -- --host 127.0.0.1 --port 5177 --strictPort --bypass-lock', url: 'http://127.0.0.1:5177', reuseExistingServer: true },
})
