import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'journey-entries.spec.ts',
  workers: 1,
  use: { channel: 'msedge', baseURL: 'http://127.0.0.1:5187' },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 5187 --strictPort --bypass-lock',
    url: 'http://127.0.0.1:5187',
    reuseExistingServer: false,
  },
})
