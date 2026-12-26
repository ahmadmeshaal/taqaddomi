import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  testMatch: 'admin-*.spec.ts',
  use: { channel: process.env.F01_BROWSER_CHANNEL || undefined },
  webServer: [
    { command: 'rtk proxy npm run dev -- --host 127.0.0.1 --port 5175 --strictPort --bypass-lock', url: 'http://127.0.0.1:5175',
      env: { VITE_ADMIN_API_URL: '/api/v1/admin' } },
    { command: 'rtk proxy npm run preview -- --host 127.0.0.1 --port 4173 --strictPort', url: 'http://127.0.0.1:4173' },
  ],
})
