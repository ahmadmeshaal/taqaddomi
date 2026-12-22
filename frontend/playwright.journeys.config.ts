import config from './playwright.user.config'

export default { ...config, testMatch: 'user-journeys.spec.ts' }
