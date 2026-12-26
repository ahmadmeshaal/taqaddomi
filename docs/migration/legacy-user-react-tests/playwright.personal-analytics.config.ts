import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'personal-analytics.spec.ts',
  workers: 1,
  timeout: 90_000,
  expect: { timeout: 12000 },
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5193', timezoneId: 'America/Adak' },
  // The runner owns the isolated Laravel/MariaDB processes. Start/stop Vite explicitly
  // on Windows so child processes cannot outlive Playwright's webServer wrapper.
})
