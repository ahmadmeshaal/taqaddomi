import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'journey-calendar.spec.ts',
  workers: 1,
  timeout: 60_000,
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5188', timezoneId: 'America/Adak' },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 5188 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5188',
    reuseExistingServer: false,
  },
})
