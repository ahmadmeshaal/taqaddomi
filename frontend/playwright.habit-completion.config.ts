import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'habit-completion.spec.ts',
  workers: 1,
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5190', timezoneId: 'America/Adak' },
  webServer: {
    command: 'npm run dev -- --config vite.integration.config.ts --host 127.0.0.1 --port 5190 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5190',
    reuseExistingServer: false,
  },
})
