import config from './playwright.user.config'

export default { ...config, testMatch: 'user-google-sessions.spec.ts' }
