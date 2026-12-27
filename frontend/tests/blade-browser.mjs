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
const m061 = process.env.BLADE_TEST_M061 === '1'
const m062 = process.env.BLADE_TEST_M062 === '1'
const trackerDialog = process.env.BLADE_TEST_TRACKER_DIALOG === '1'
const restoration = process.env.BLADE_TEST_UI_RESTORATION === '1'
const isolatedStorage = m061 || m062 || trackerDialog || restoration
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
if (isolatedStorage) {
  env.LARAVEL_STORAGE_PATH = join(directory, 'storage')
  env.VIEW_COMPILED_PATH = join(env.LARAVEL_STORAGE_PATH, 'framework', 'views')
  for (const sub of ['framework/views','framework/cache','framework/sessions','app/private','logs']) mkdirSync(join(env.LARAVEL_STORAGE_PATH, sub), {recursive:true})
}
const php = process.env.BLADE_TEST_PHP || 'php'
const options = process.env.BLADE_TEST_SQLITE_EXTENSION ? ['-d', 'extension=pdo_sqlite'] : []
if (isolatedStorage && process.env.BLADE_TEST_GD_EXTENSION) options.push('-d', 'extension=gd')
if (isolatedStorage) options.push('-d', 'variables_order=EGPCS')
const run = args => execFileSync(php, [...options, ...args], { cwd: backend, env, stdio: ['ignore','pipe','pipe'] })
run(['-r', String.raw`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('DB_DATABASE'))) exit(3);
if ((getenv('BLADE_TEST_M061') || getenv('BLADE_TEST_M062') || getenv('BLADE_TEST_TRACKER_DIALOG') || getenv('BLADE_TEST_UI_RESTORATION')) && realpath(storage_path()) !== realpath(getenv('LARAVEL_STORAGE_PATH'))) exit(4);`])
run(['artisan', 'migrate', '--force'])
const publicTracker = run(['-r', String.raw`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('DB_DATABASE'))) exit(3);
$owner = App\Models\Account\User::factory()->create(['username'=>'blade.browser','email'=>'blade-browser@example.test','password'=>getenv('BLADE_FIXTURE_PASSWORD'),'date_of_birth'=>'1990-01-01']);
if (getenv('BLADE_TEST_TRACKER_DIALOG')) {
    App\Models\Tracking\Category::factory()->create(['name_en'=>'Fitness','slug'=>'fitness']);
    App\Models\Tracking\Category::factory()->create(['name_en'=>'Reading','slug'=>'reading']);
    App\Models\Tracking\Tag::factory()->create(['name'=>'Artificial Intelligence','slug'=>'artificial-intelligence']);
    App\Models\Tracking\Tag::factory()->count(12)->create();
}
if (getenv('BLADE_TEST_M061')) {
    App\Models\Tracking\Tracker::factory()->completed()->create(['user_id'=>$owner->id,'title'=>'Completed fixture']);
    App\Models\Tracking\Tracker::factory()->archived()->create(['user_id'=>$owner->id,'title'=>'Archived fixture']);
}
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
    assert.equal(new URL(page.url()).pathname, new URL(path,origin).pathname)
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
  if (m062) {
    const rootResponse = await page.goto(origin + '/')
    assert.ok(rootResponse.ok())
    assert.equal(new URL(page.url()).pathname,'/login')
    for (const path of ['/login','/register','/forgot-password','/reset-password','/verify-email','/account/recover','/google/error','/users/visual.public','/trackers/'+publicTracker]) await go(path)
    const pending = await page.goto(origin + '/google/complete')
    assert.equal(pending.status(),410,'Google completion must require pending identity proof')
  } else if (!m061 && !trackerDialog && !restoration) for (const path of ['/login','/register','/forgot-password','/reset-password','/verify-email','/account/recover','/google/error']) {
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
  if (restoration) {
    await go('/app/my-trackers')
    if (await page.locator('html').getAttribute('lang') !== 'en') {
      await page.locator('.topbar .language').click()
      await page.waitForFunction(() => document.documentElement.lang === 'en')
    }
    await page.locator('button[onclick*="create-tracker"]').click()
    await page.locator('#create-tracker [name=title]').fill('Restoration journey')
    await page.locator('#create-tracker button[type=submit]').click()
    await page.waitForURL(/\/app\/my-trackers\/\d+$/)
    const detail = new URL(page.url()).pathname
    await go('/app/my-trackers')
    const card = page.locator('.tracker-card').filter({hasText:'Restoration journey'})
    await capture('/app/my-trackers','restored-tracker-list',false)
    await card.locator('.tracker-card-add-entry').click()
    const composer = page.locator('#add-entry')
    await composer.waitFor({state:'visible'})
    for (const width of [1440,768,390]) {
      await page.setViewportSize({width,height:900})
      await capture(detail,'restored-entry-'+width,false)
      assert.ok(await composer.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    }
    await composer.locator('[name=content]').fill('Restored entry workflow')
    await composer.locator('[name=link]').fill('https://example.com/progress')
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),composer.locator('button[type=submit]').click()])
    const entry = page.locator('.entry-card').filter({hasText:'Restored entry workflow'})
    await entry.locator('a[href="https://example.com/progress"]').waitFor()
    await entry.locator('summary').click()
    await entry.locator('[name=content]').fill('Edited restored entry')
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),entry.locator('button.primary').click()])
    await page.locator('.entry-card').filter({hasText:'Edited restored entry'}).locator('a[href="https://example.com/progress"]').waitFor()
    await page.setViewportSize({width:1440,height:900})
    await capture(detail,'restored-detail',false)
    await capture('/app/profile','restored-profile')
    await page.locator('.profile-tracker-row').filter({hasText:'Restoration journey'}).waitFor()
    await capture('/app','restored-dashboard')
    if (await page.locator('html').getAttribute('lang') !== 'ar') {
      await page.locator('.topbar .language').click()
      await page.waitForFunction(() => document.documentElement.lang === 'ar')
    }
    for (let i=0; i<3 && await page.locator('html').getAttribute('data-theme') !== 'dark'; i++) {
      const previous = await page.locator('html').getAttribute('data-theme')
      await page.locator('.topbar button[title]').first().click()
      await page.waitForFunction(value => document.documentElement.dataset.theme !== value, previous)
    }
    await page.setViewportSize({width:390,height:900})
    await go(detail)
    await page.locator('a[href="#add-entry"]').click()
    await capture(detail,'restored-entry-ar-dark-390',false)
    assert.deepEqual(failures,[])
    console.log('Targeted original-design restoration workflows passed.')
  } else if (trackerDialog) {
    await go('/app/my-trackers')
    if (await page.locator('html').getAttribute('lang') !== 'en') {
      await page.locator('.topbar .language').click()
      await page.waitForFunction(() => document.documentElement.lang === 'en')
    }
    assert.equal(await page.locator('html').getAttribute('lang'),'en')
    await page.locator('button[onclick*="create-tracker"]').click()
    const dialog = page.locator('#create-tracker')
    await dialog.waitFor({state:'visible'})
    assert.ok(await dialog.locator('.tag-options').last().isHidden())
    for (const width of [1440,768,390]) {
      await page.setViewportSize({width,height:900})
      await capture('/app/my-trackers','tracker-create-en-light-'+width,false)
      assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    }
    await page.setViewportSize({width:1440,height:900})
    await dialog.locator('[name=title]').fill('Tracker dialog smoke')
    await dialog.locator('.category-options label').filter({hasText:'Reading'}).click()
    await dialog.locator('label:has(input[name=type][value=habit])').click()
    await dialog.locator('[name="schedule[rule_type]"]').selectOption('daily')
    await dialog.locator('summary').click()
    await dialog.locator('.tracker-tag-options label').filter({hasText:'Artificial Intelligence'}).click()
    assert.equal(await dialog.locator('[name="tag_ids[]"]:checked').count(),1)
    assert.ok(await dialog.locator('[name=target_date]').isDisabled())
    await capture('/app/my-trackers','tracker-tags-and-schedule',false)
    await dialog.locator('button[type=submit]').click()
    await page.waitForURL(/\/app\/my-trackers\/\d+$/)
    const detail = new URL(page.url()).pathname
    await page.locator('button[onclick*="edit-tracker"]').click()
    const edit = page.locator('#edit-tracker')
    assert.equal(await edit.locator('[name=title]').inputValue(),'Tracker dialog smoke')
    assert.equal(await edit.locator('[name="tag_ids[]"]:checked').count(),1)
    assert.equal(await edit.locator('[name="schedule[rule_type]"]').inputValue(),'daily')
    assert.match(await edit.locator('.category-options label:has(input:checked)').textContent(),/Reading/)
    await edit.locator('[name=title]').fill('Updated tracker dialog')
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),edit.locator('button[type=submit]').click()])
    assert.equal(new URL(page.url()).pathname,detail)
    await page.getByText('Updated tracker dialog',{exact:true}).first().waitFor()
    await go('/app/my-trackers')
    if (await page.locator('html').getAttribute('lang') !== 'ar') {
      await page.locator('.topbar .language').click()
      await page.waitForFunction(() => document.documentElement.lang === 'ar')
    }
    for (let i=0; i<3 && await page.locator('html').getAttribute('data-theme') !== 'dark'; i++) {
      const previous = await page.locator('html').getAttribute('data-theme')
      await page.locator('.topbar button[title]').first().click()
      await page.waitForFunction(value => document.documentElement.dataset.theme !== value, previous)
    }
    assert.equal(await page.locator('html').getAttribute('dir'),'rtl')
    assert.equal(await page.locator('html').getAttribute('data-theme'),'dark')
    await page.setViewportSize({width:390,height:900})
    await page.locator('button[onclick*="create-tracker"]').click()
    await capture('/app/my-trackers','tracker-create-ar-dark-390',false)
    assert.deepEqual(failures,[])
    console.log('Tracker dialog create/edit and responsive theme checks passed.')
  } else if (m062) {
    const rootResponse = await page.goto(origin + '/')
    assert.ok(rootResponse.ok())
    assert.equal(new URL(page.url()).pathname,'/app')
    for (const path of ['/app','/app/profile','/app/onboarding','/app/settings','/app/my-trackers','/app/add-entry','/account/security','/change-password','/app/community-feed','/app/messages','/app/insights-and-recap','/app/notifications']) await go(path)
    await go('/app/my-trackers')
    await page.locator('button[onclick*="create-tracker"]').click()
    await page.locator('#create-tracker [name=title]').fill('M062 protected media smoke')
    await page.locator('#create-tracker button[type=submit]').click()
    await page.waitForURL(/\/app\/my-trackers\/\d+$/)
    const detail = new URL(page.url()).pathname
    await go(detail)
    await page.locator('a[href="#add-entry"]').click()
    await page.locator('#add-entry [name=content]').fill('Protected video entry')
    await page.locator('#add-entry input[type=file]').setInputFiles(['journey-progress.mp4','journey-progress.webm'].map(name=>join(backend,'tests','Fixtures',name)))
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#add-entry button.primary').click()])
    const videos = page.locator('.entry-card video')
    assert.equal(await videos.count(),2,'Both protected clips must render')
    const guest = await browser.newContext()
    try {
      const types = []
      for (const video of await videos.all()) {
        const src = await video.getAttribute('src')
        const range = await context.request.get(new URL(src,origin).href,{headers:{Range:'bytes=0-31'}})
        assert.equal(range.status(),206)
        assert.equal((await range.body()).length,32)
        types.push(range.headers()['content-type'])
        const denied = await guest.request.get(new URL(src,origin).href,{headers:{Range:'bytes=0-31'}})
        assert.ok([401,403,404].includes(denied.status()),'Guest must not access owner-only video')
      }
      assert.deepEqual(types.sort(),['video/mp4','video/webm'])
    } finally { await guest.close() }
    await page.locator('.small-avatar').click()
    await page.locator('form[action$="/logout"] button').click()
    await page.waitForURL('**/login')
    await page.goto(origin + '/app')
    assert.equal(new URL(page.url()).pathname,'/login')
    assert.deepEqual(failures,[])
    console.log('M06.2: 24 User destinations checked; both protected video formats/ranges and guest denial passed; no screenshot matrix captured.')
  } else if (m061) {
    const submit = async button => Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), button.click()])
    const lifecycleOnly = process.env.BLADE_TEST_M061_LIFECYCLE_ONLY === '1'
    if (!lifecycleOnly && process.env.BLADE_TEST_M061_REMAINING !== '1') {
    const prompt = page.getByText('Finish setting up your account (optional)',{exact:true})
    await prompt.waitFor()
    await capture('/app','onboarding-prompt-desktop',false)
    await prompt.click()
    await submit(page.locator('button[value=skip]'))
    assert.equal(await page.locator('.profile-feedback a[href$="/app/onboarding"]').count(),0)

    await go('/app/my-trackers')
    await page.locator('button[onclick*="create-tracker"]').click()
    await page.locator('#create-tracker [name=title]').fill('M061 browser journey')
    await page.locator('#create-tracker button[type=submit]').click()
    await page.waitForURL(/\/app\/my-trackers\/\d+$/)
    const detail = new URL(page.url()).pathname
    await page.locator('a[href="#add-entry"]').click()
    await page.locator('#add-entry [name=content]').fill('Linked browser entry')
    await page.locator('#add-entry [name=link]').fill('https://example.com/original')
    await submit(page.locator('#add-entry button.primary'))
    const card = page.locator('.entry-card').filter({hasText:'Linked browser entry'})
    const edit = card.locator('.entry-manage')
    await edit.locator('summary').click()
    assert.equal(await edit.locator('[name=link]').inputValue(),'https://example.com/original')
    await capture(detail,'entry-edit-link-desktop',false)
    await edit.locator('[name=content]').fill('Updated browser entry')
    await submit(edit.locator('button.primary'))
    const updated = page.locator('.entry-card').filter({hasText:'Updated browser entry'})
    await updated.locator('a[href="https://example.com/original"]').waitFor()
    await updated.locator('summary').click()
    await updated.locator('[name=link]').fill('https://example.org/changed')
    await submit(updated.locator('button.primary'))
    await updated.locator('a[href="https://example.org/changed"]').waitFor()
    await updated.locator('summary').click()
    await updated.locator('[name=link]').fill('')
    await submit(updated.locator('button.primary'))
    assert.equal(await updated.locator('a[href="https://example.org/changed"]').count(),0)
    await go('/app/add-entry?status=archived')
    await page.getByText('M061 browser journey',{exact:true}).waitFor()
    assert.equal(await page.getByText('Completed fixture',{exact:true}).count(),0)
    assert.equal(await page.getByText('Archived fixture',{exact:true}).count(),0)
    await page.setViewportSize({width:768,height:900})
    await capture('/app/add-entry?status=archived','active-tracker-picker-tablet',false)
    await go('/app/profile')
    const png = await page.evaluate(() => {
      const canvas = document.createElement('canvas'); canvas.width = canvas.height = 64
      const ctx = canvas.getContext('2d'); ctx.fillStyle = '#58cc02'; ctx.fillRect(0,0,64,64)
      return canvas.toDataURL('image/png').split(',')[1]
    })
    await page.locator('.avatar-change-button').click()
    const avatarForm = page.locator('form[action$="/me/images/avatar"]')
    await avatarForm.locator('[name=image]').setInputFiles({name:'avatar.png',mimeType:'image/png',buffer:Buffer.from(png,'base64')})
    await submit(avatarForm.locator('button.primary'))
    await page.locator('.small-avatar img').waitFor()
    await page.waitForFunction(() => {const img = document.querySelector('.small-avatar img'); return img?.complete && img.naturalWidth > 0})
    await go('/app')
    assert.equal(await page.locator('.sidebar .avatar img').count(),1)
    await page.setViewportSize({width:390,height:900})
    await capture('/app','avatar-mobile',false)
    }

    if (!lifecycleOnly) {
    await page.setViewportSize({width:1440,height:900})
    await go('/app/my-trackers')
    await page.locator('button[onclick*="create-tracker"]').click()
    await page.locator('#create-tracker [name=title]').fill('M061 browser habit')
    await page.locator('#create-tracker label:has(input[name=type][value=habit])').click()
    await page.locator('#create-tracker [name="schedule[rule_type]"]').selectOption('daily')
    await submit(page.locator('#create-tracker button[type=submit]'))
    assert.match(new URL(page.url()).pathname,/\/app\/my-trackers\/\d+$/,
      (await page.locator('[role=alert]').allTextContents()).join(' '))
    const habit = new URL(page.url()).pathname
    await go('/app/my-trackers')
    await submit(page.locator('.tracker-card').filter({hasText:'M061 browser habit'}).locator('form[action$="/check-in"] button[type=submit]'))
    assert.equal(new URL(page.url()).pathname,habit)
    await capture(habit,'habit-check-in-desktop',false)

    await go('/app/settings')
    const exportForm = page.locator('form[action$="/me/exports"]')
    await exportForm.locator('[value=account]').check()
    await exportForm.locator('[name=current_password]').fill(password)
    await submit(exportForm.locator('button.primary'))
    run(['artisan','queue:work','database','--once','--tries=1'])
    await go('/app/settings')
    const download = page.locator('form[action$="/download"]')
    await download.locator('[name=current_password]').fill(password)
    const downloadEvent = page.waitForEvent('download',{timeout:10000}).catch(error => error)
    const [downloadResponse] = await Promise.all([page.waitForResponse(response => response.url().endsWith('/download') && response.request().method() === 'POST'),download.locator('button[type=submit]').click()])
    if (!downloadResponse.ok()) throw new Error(`Export download HTTP ${downloadResponse.status()}: ${await downloadResponse.text()}`)
    const file = await downloadEvent
    if (file instanceof Error) throw new Error(`Download event missing: ${await download.locator('[role=status]').textContent()}`)
    assert.equal(file.suggestedFilename(),'taqaddomi-personal-data.zip')
    assert.equal(await file.failure(),null)
    // The API's five-per-minute identity limiter covers login, export and
    // lifecycle actions. Respect its real time window before the next scenario.
    await new Promise(resolve => setTimeout(resolve,61000))
    } else {
      await go('/app/settings')
    }
    const deactivate = page.locator('form[action$="/me/lifecycle"]').filter({has:page.locator('input[value=deactivate]')})
    await deactivate.locator('..').locator('summary').click()
    await deactivate.locator('[name=confirmation]').fill('DEACTIVATE')
    await deactivate.locator('[name=current_password]').fill(password)
    await deactivate.locator('[name=acknowledged]').check()
    await submit(deactivate.locator('button.primary'))
    assert.equal(new URL(page.url()).pathname,'/login')
    await go('/account/recover')
    const prove = page.locator('form[action$="/lifecycle/prove"]')
    await prove.locator('[name=identity]').fill('blade.browser')
    await prove.locator('[name=password]').fill(password)
    await submit(prove.locator('button.primary'))
    const restore = page.locator('form[action$="/lifecycle/restore"]')
    await restore.locator('[name=confirmation]').fill('REACTIVATE')
    await restore.locator('[name=reviewed_visibility]').check()
    const restoredNavigation = page.waitForNavigation({waitUntil:'domcontentloaded',timeout:10000}).catch(error => error)
    const [restoreResponse] = await Promise.all([page.waitForResponse(response => response.url().endsWith('/lifecycle/restore') && response.request().method() === 'POST'),restore.locator('button.primary').click()])
    if (!restoreResponse.ok()) throw new Error(`Restore HTTP ${restoreResponse.status()}: ${await restoreResponse.text()}`)
    const restored = await restoredNavigation
    if (restored instanceof Error) throw restored
    assert.equal(new URL(page.url()).pathname,'/login')
    assert.deepEqual(failures,[])
    console.log('M06.1 targeted browser workflows passed. Screenshots: '+evidence)
  } else {
  await go('/app/my-trackers')
  await page.getByRole('button', {name:'Create New Tracker'}).click()
  await page.screenshot({path:join(evidence,'create-dialog.png')})
  await page.locator('[name=title]').fill('Browser journey')
  await page.locator('#create-tracker button[type=submit]').click()
  await page.waitForURL(/\/app\/my-trackers\/\d+$/)
  const detail = new URL(page.url()).pathname
  await page.locator('a[href="#add-entry"]').click()
  await page.locator('#add-entry [name=content]').fill('First browser entry')
  await page.locator('#add-entry button.primary').click()
  await page.locator('.entry-card p').getByText('First browser entry', {exact:true}).waitFor()
  await go('/app/profile')
  await page.screenshot({path:join(evidence,'profile-before-edit.png')})
  await page.locator('.edit-profile-button').click()
  await page.locator('[name=full_name]').fill('Browser Tester')
  await page.locator('[name=external_links_text]').fill('https://example.com/progress\nhttps://example.org/journey')
  await page.locator('dialog[open] button.primary').click()
  await page.getByRole('heading', {name:'Browser Tester'}).waitFor()
  await page.locator('[role=tab]').nth(2).click()
  await page.locator('a[href="https://example.com/progress"]').waitFor()
  await page.locator('.edit-profile-button').click()
  assert.equal(await page.locator('[name=external_links_text]').inputValue(), 'https://example.com/progress\nhttps://example.org/journey')
  await page.locator('[name=external_links_text]').fill('')
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), page.locator('dialog[open] button.primary').click()])
  await page.locator('.edit-profile-button').click()
  assert.equal(await page.locator('[name=external_links_text]').inputValue(), '')
  await page.locator('dialog[open] .editor-close').click()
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
  }
} finally {
  if (browser) await browser.close()
  server.kill()
}
