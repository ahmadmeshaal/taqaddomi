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
run(['-r', String.raw`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('DB_DATABASE'))) exit(3);`])
run(['artisan', 'migrate', '--force'])
const publicTracker = run(['-r', String.raw`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('DB_DATABASE'))) exit(3);
App\Models\Account\User::factory()->create(['username'=>'blade.browser','email'=>'blade-browser@example.test','password'=>getenv('BLADE_FIXTURE_PASSWORD')]);
$visitor = App\Models\Account\User::factory()->create(['username'=>'visual.public','full_name'=>'Public Tester','date_of_birth'=>'1990-01-01','email_verified_at'=>now(),'account_visibility'=>'public']);
$tracker = App\Models\Tracking\Tracker::factory()->create(['user_id'=>$visitor->id,'type'=>'journey','title'=>'Public journey','visibility'=>'shared']);
echo $tracker->id;`]).toString().trim()
const server = spawn(php, [...options, '-S', '127.0.0.1:' + port, join(backend,'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(backend,'public'), env, stdio: 'ignore', windowsHide: true })
let browser
try {
  for (let i = 0; i < 50; i++) {
    try { if ((await fetch(origin + '/up')).ok) break } catch {}
    await new Promise(resolve => setTimeout(resolve, 100))
  }
  assert.ok((await fetch(origin + '/up')).ok, 'Isolated server health check failed')
  browser = await chromium.launch({channel: process.env.BLADE_BROWSER_CHANNEL || 'msedge', headless: true})
  const context = await browser.newContext()
  const page = await context.newPage()
  const failures = []
  page.on('pageerror', error => failures.push(error.message))
  const go = async path => {
    const response = await page.goto(origin + path)
    assert.ok(response.ok(), path + ' HTTP ' + response.status())
    assert.equal(await page.locator('#root').count(), 0)
    assert.equal(new URL(page.url()).pathname, path)
  }
  const evidence = join(directory,'screenshots')
  mkdirSync(evidence)
  const capture = async (path, label, navigate = true) => {
    if (navigate) await go(path)
    await page.evaluate(() => document.fonts.ready)
    await page.screenshot({ path:join(evidence, label+'.png'), fullPage:true })
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)
    assert.equal(overflow,false,path + ' overflow at ' + (await page.viewportSize()).width)
    const contrast = await page.evaluate(() => {
      const button = [...document.querySelectorAll('.btn-tactile-green, .primary, .user-tactile-primary')]
        .find(el => el.getBoundingClientRect().width && !el.disabled)
      if (!button) return null
      const luminance = color => {
        const values = color.match(/[\d.]+/g).slice(0,3).map(value => {
          const s = Number(value)/255
          return s <= .04045 ? s/12.92 : ((s+.055)/1.055)**2.4
        })
        return values[0]*.2126 + values[1]*.7152 + values[2]*.0722
      }
      const style = getComputedStyle(button)
      const values = [luminance(style.color),luminance(style.backgroundColor)].sort((a,b)=>b-a)
      return (values[0]+.05)/(values[1]+.05)
    })
    if (contrast !== null) assert.ok(contrast >= 4.5, path+' primary text contrast '+contrast)
  }
  console.log('Screenshots: '+evidence)
  await go('/login')
  await page.setViewportSize({width:1440,height:900})
  // Use the real preference form and verify the resulting document state.
  if (await page.locator('html').getAttribute('lang') !== 'en') {
    await page.getByRole('button',{name:'EN',exact:true}).click()
    await page.waitForFunction(() => document.documentElement.lang === 'en')
  }
  for (let i=0; i<3 && await page.locator('html').getAttribute('data-theme') !== 'light'; i++) {
    const previous = await page.locator('html').getAttribute('data-theme')
    await page.locator('.public-navbar .theme-toggle-public').first().click()
    await page.waitForFunction(value => document.documentElement.dataset.theme !== value, previous)
  }
  for (const path of ['/login','/register','/forgot-password','/reset-password','/verify-email','/account/recover','/google/error']) {
    await go(path)
    for (const width of [390,768,1440]) {
      await page.setViewportSize({width,height:900})
      await capture(path, path.slice(1).replaceAll('/','-')+'-en-light-'+width,false)
    }
  }
  await go('/login')
  await page.locator('[name=identity]').fill('blade.browser')
  await page.locator('[name=password]').fill(password)
  await page.locator('form[action$="/login"] button[type=submit]').click()
  await page.waitForURL('**/app')
  await go('/app/my-trackers')
  await page.getByRole('button', {name:'Create New Tracker'}).click()
  await page.screenshot({path:join(evidence,'create-dialog.png')})
  await page.locator('[name=title]').fill('Browser journey')
  await page.locator('#create-tracker button[type=submit]').click()
  await page.waitForURL(/\/app\/my-trackers\/\d+$/)
  const detail = new URL(page.url()).pathname
  await page.locator('#add-entry [name=content]').fill('First browser entry')
  await page.locator('#add-entry button.primary').click()
  await page.locator('.entry-card p').getByText('First browser entry', {exact:true}).waitFor()
  await go('/app/profile')
  await page.screenshot({path:join(evidence,'profile-before-edit.png')})
  await page.locator('.edit-profile-button').click()
  await page.locator('[name=full_name]').fill('Browser Tester')
  await page.locator('dialog[open] button.primary').click()
  await page.getByRole('heading', {name:'Browser Tester'}).waitFor()
  for (const [language,theme] of [['ar','dark'],['en','light']]) {
    await page.setViewportSize({width:1440,height:900})
      await go('/app')
      if (await page.locator('html').getAttribute('lang') !== language) {
        await page.locator('.topbar .language').click()
        await page.waitForFunction(lang => document.documentElement.lang === lang, language)
      }
      for (let i = 0; i < 3 && await page.locator('html').getAttribute('data-theme') !== theme; i++) {
        const previous = await page.locator('html').getAttribute('data-theme')
        await page.locator('.topbar button[title]').first().click()
        await page.waitForFunction(value => document.documentElement.dataset.theme !== value, previous)
      }
      assert.equal(await page.locator('html').getAttribute('data-theme'),theme)
    for (const path of ['/app','/app/my-trackers',detail,'/app/profile','/app/onboarding','/account/security','/app/settings','/change-password','/app/add-entry','/app/messages','/app/notifications','/app/community-feed','/app/insights-and-recap']) {
      await go(path)
      for (const width of [360,390,768,1440]) {
        await page.setViewportSize({width,height:900})
        await capture(path, path.slice(1).replaceAll('/','-')+'-'+language+'-'+theme+'-'+width,false)
      }
    }
  }
  await go('/app')
  await page.locator('.small-avatar').click()
  await page.locator('#user-account-menu').waitFor({state:'visible'})
  await page.screenshot({path:join(evidence,'account-menu.png')})
  await page.keyboard.press('Escape')
  assert.equal(await page.locator('.small-avatar').getAttribute('aria-expanded'),'false')
  await page.locator('.small-avatar').click()
  await page.locator('form[action$="/logout"] button').click()
  await page.waitForURL('**/login')
  await page.goto(origin + '/app')
  assert.equal(new URL(page.url()).pathname,'/login')
  await page.setViewportSize({width:390,height:900})
  if (await page.locator('html').getAttribute('lang') !== 'ar') {
    await page.locator('.mobile-language').click()
    await page.waitForFunction(() => document.documentElement.lang === 'ar')
  }
  for (let i=0; i<3 && await page.locator('html').getAttribute('data-theme') !== 'dark'; i++) {
    const previous = await page.locator('html').getAttribute('data-theme')
    await page.locator('.public-navbar .theme-toggle-public').first().click()
    await page.waitForFunction(value => document.documentElement.dataset.theme !== value, previous)
  }
  assert.equal(await page.locator('html').getAttribute('data-theme'),'dark')
  for (const path of ['/login','/register','/forgot-password','/reset-password','/verify-email','/account/recover','/google/error']) {
    await go(path)
    for (const width of [390,768,1440]) {
      await page.setViewportSize({width,height:900})
      await capture(path,path.slice(1).replaceAll('/','-')+'-ar-dark-'+width,false)
    }
  }
  for (const [path,label] of [['/users/visual.public','public-profile'],['/trackers/'+publicTracker,'public-tracker']]) {
    await go(path)
    for (const width of [390,768,1440]) {
      await page.setViewportSize({width,height:900})
      await capture(path,label+'-'+width,false)
    }
  }
  await go('/login')
  await page.locator('.public-navbar .theme-toggle-public').first().click()
  await page.waitForFunction(() => document.documentElement.dataset.theme === 'system')
  await page.emulateMedia({colorScheme:'dark'})
  await page.waitForFunction(() => document.documentElement.classList.contains('dark'))
  await page.emulateMedia({colorScheme:'light'})
  await page.waitForFunction(() => !document.documentElement.classList.contains('dark'))
  assert.deepEqual(failures,[])
  console.log('Blade browser workflows and viewport matrix passed. Screenshots: '+evidence)
} finally {
  if (browser) await browser.close()
  server.kill()
}
