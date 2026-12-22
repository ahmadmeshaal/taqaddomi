import { defineConfig } from '@playwright/test'

const baseURL = 'http://127.0.0.1:5177'
export default defineConfig({
  testDir: './tests',
  testMatch: 'user-*.spec.ts',
  workers: 2,
  timeout: 60000,
  use: {
    channel: 'msedge', baseURL, serviceWorkers: 'block',
    locale: 'en-US', timezoneId: 'Asia/Amman', colorScheme: 'light', deviceScaleFactor: 1,
  },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 5177 --strictPort --bypass-lock',
    url: baseURL, reuseExistingServer: true,
  },
})
