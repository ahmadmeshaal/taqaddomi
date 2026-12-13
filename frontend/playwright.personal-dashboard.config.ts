import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'personal-dashboard.spec.ts',
  workers: 1,
  timeout: 90_000,
  expect: { timeout: 12000 },
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5192', timezoneId: 'America/Adak' },
  webServer: {
    command: 'npm run dev -- --config vite.integration.config.ts --host 127.0.0.1 --port 5192 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5192',
    reuseExistingServer: false,
  },
})
