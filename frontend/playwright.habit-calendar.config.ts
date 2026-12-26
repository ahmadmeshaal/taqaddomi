import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'habit-calendar.spec.ts',
  workers: 1,
  timeout: 75_000,
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5191', timezoneId: 'America/Adak' },
  webServer: {
    command: 'npm run dev -- --config vite.integration.config.ts --host 127.0.0.1 --port 5191 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5191',
    reuseExistingServer: false,
  },
})
