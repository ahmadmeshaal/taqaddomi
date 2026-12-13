import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'user-journeys.spec.ts',
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5184' },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 5184 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5184',
    reuseExistingServer: true,
  },
})
