import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { mkdtempSync, writeFileSync, mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn, execFileSync } from 'node:child_process'
import { createServer } from 'node:net'
import { chromium } from '@playwright/test'

const backend = fileURLToPath(new URL('../../backend/', import.meta.url))
const directory = mkdtempSync(join(tmpdir(), 'taqaddomi-blade-test-'))
const database = join(directory, 'browser.sqlite')
writeFileSync(database, '')
const portProbe = createServer()
await new Promise(resolve => portProbe.listen(0, '127.0.0.1', resolve))
const port = portProbe.address().port
await new Promise(resolve => portProbe.close(resolve))
const origin = 'http://127.0.0.1:' + port
const password = randomBytes(20).toString('hex') + 'Za!'
const env = { ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_URL: origin, USER_FRONTEND_URL: origin, DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
  CACHE_STORE: 'database', SESSION_DRIVER: 'database', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync',
  BLADE_FIXTURE_PASSWORD: password }
const php = process.env.BLADE_TEST_PHP || 'php'
const options = process.env.BLADE_TEST_SQLITE_EXTENSION ? ['-d', 'extension=pdo_sqlite'] : []
const run = args => execFileSync(php, [...options, ...args], { cwd: backend, env, stdio: ['ignore','pipe','pipe'] })
run(['artisan', 'migrate', '--force'])
run(['-r', String.raw`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('DB_DATABASE'))) exit(3);
App\Models\Account\User::factory()->create(['username'=>'blade.browser','email'=>'blade-browser@example.test','password'=>getenv('BLADE_FIXTURE_PASSWORD')]);`])
const server = spawn(php, [...options, '-S', '127.0.0.1:' + port, '-t', 'public', 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
  { cwd: backend, env, stdio: 'ignore', windowsHide: true })
let browser
try {
  for (let i = 0; i < 50; i++) {
    try { if ((await fetch(origin + '/up')).ok) break } catch {}
    await new Promise(resolve => setTimeout(resolve, 100))
  }
  browser = await chromium.launch({channel: process.env.BLADE_BROWSER_CHANNEL || 'msedge', headless: true})
  const context = await browser.newContext()
  const page = await context.newPage()
  const failures = []
  page.on('pageerror', error => failures.push(error.message))
  const go = async path => {
    const response = await page.goto(origin + path)
    assert.ok(response.ok(), path + ' HTTP ' + response.status())
    assert.equal(await page.locator('#root').count(), 0)
  }
  await go('/login')
  await page.locator('[name=identity]').fill('blade.browser')
  await page.locator('[name=password]').fill(password)
  await page.locator('form[action$="/login"] button[type=submit]').click()
  await page.waitForURL('**/app')
  await go('/app/my-trackers')
  await page.locator('details summary').first().click()
  await page.locator('[name=title]').fill('Browser journey')
  await page.locator('form[action$="/app/my-trackers"] button.primary').click()
  await page.waitForURL(/\/app\/my-trackers\/\d+$/)
  const detail = new URL(page.url()).pathname
  await page.locator('#add-entry [name=content]').fill('First browser entry')
  await page.locator('#add-entry button.primary').click()
  await page.getByText('First browser entry', {exact:true}).waitFor()
  await go('/app/profile')
  await page.locator('[name=full_name]').fill('Browser Tester')
  await page.locator('form[action$="/app/profile"] button.primary').click()
  await page.getByRole('heading', {name:'Browser Tester'}).waitFor()
  const evidence = join(directory,'screenshots')
  mkdirSync(evidence)
  for (const width of [360,390,768,1024,1440,1920]) {
    await page.setViewportSize({width,height:900})
    for (const [language,theme] of [['ar','dark'],['en','light']]) {
      await go('/app')
      const preferences = page.locator('form[action$="/preferences"]')
      await preferences.locator('[name=locale]').selectOption(language)
      await preferences.locator('[name=theme]').selectOption(theme)
      await preferences.locator('button').click()
      await page.waitForFunction(lang => document.documentElement.lang === lang, language)
      for (const path of ['/app','/app/my-trackers',detail,'/app/profile','/app/onboarding','/account/security','/app/settings','/change-password','/app/add-entry']) {
        await go(path)
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)
        assert.equal(overflow,false,path + ' overflow at ' + width)
      }
      await page.screenshot({ path:join(evidence, language+'-'+theme+'-'+width+'.png') })
    }
  }
  await go('/app')
  await page.locator('form[action$="/logout"] button').click()
  await page.waitForURL('**/login')
  await go('/app')
  assert.equal(new URL(page.url()).pathname,'/login')
  assert.deepEqual(failures,[])
  console.log('Blade browser workflows and viewport matrix passed. Screenshots: '+evidence)
} finally {
  if (browser) await browser.close()
  server.kill()
}
