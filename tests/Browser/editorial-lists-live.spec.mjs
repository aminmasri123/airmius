import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_EDITORIAL_LISTS !== '1', 'Requires isolated editorial data and the Flutter SDK')
const run = promisify(execFile)
const state = resolve('tmp/qa37editorial')

async function editOnApp(baseURL, fixture) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const result = await run(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/editorial_lists_bridge_test.dart'], {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 100000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state,
            QA_EDITOR_KEY: fixture.key, QA_EDITOR_POST: String(fixture.post),
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T33-21 T33-10 | Redaktion öffnet denselben älteren Entwurf in Edge und Flutter', async ({ page, request, baseURL }) => {
    test.setTimeout(180000)
    expect(baseURL).toBe('http://127.0.0.1:44916')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await run(process.execPath, [join(state, 'isolated.mjs'), 'seed-editorial-lists'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('QA_EDITORIAL_LISTS=')).split('=')[1])
    expect(fixture.key).toMatch(/^[a-f0-9]{10}$/)
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill('qa-editor-' + fixture.key + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/feed/)
    await page.goto('/admin/blogs')
    const filters = page.locator('[data-editorial-filters]')
    const search = filters.locator('input[type=search]')
    const status = filters.locator('select').first()
    const language = filters.locator('select').last()
    const count = n => expect(page.getByText('Gesamt · ' + n, { exact: true })).toBeVisible()
    const pagination = page.locator('main nav').filter({ has: page.locator('[aria-current=page]') })
    const card = title => page.locator('main article').filter({ has: page.getByRole('heading', { name: title, exact: true }) })
    const form = page.locator('main aside form')
    const title = form.locator('input[required]')
    const series = 'Chronique ' + fixture.key
    const original = series + ' · 0'
    const revised = original + ' · Mobile'
    const finalTitle = revised + ' · Web'
    await search.fill(series)
    await search.press('Enter')
    await count(63)
    await status.selectOption('draft')
    await count(62)
    await language.selectOption('fr')
    await count(61)
    await expect(card(original)).toHaveCount(0)
    await pagination.getByRole('link', { name: '2', exact: true }).click()
    await expect(pagination.locator('[aria-current=page]')).toHaveText('2')
    await pagination.getByRole('link', { name: '6', exact: true }).click()
    await expect(pagination.locator('[aria-current=page]')).toHaveText('6')
    await card(original).getByRole('button', { name: 'Bearbeiten' }).click()
    await expect(title).toHaveValue(original)
    await expect(form.locator('select').first()).toHaveValue('fr')
    await expect(form.locator('select').nth(2)).toHaveValue('draft')
    await expect(form.locator('option[value="published"]')).toHaveCount(0)
    await expect(form.locator('[contenteditable] strong')).toHaveText('une équipe')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)

    await editOnApp(baseURL, fixture)
    await page.reload()
    await count(60)
    await expect(pagination.locator('[aria-current=page]')).toHaveText('5')
    await expect(page.locator('main article')).toHaveCount(12)
    await status.selectOption('review')
    await count(2)
    await card(revised).getByRole('button', { name: 'Bearbeiten' }).click()
    await expect(title).toHaveValue(revised)
    await expect(form.locator('select').nth(2)).toHaveValue('review')
    await expect(form.locator('[contenteditable] strong')).toHaveText('une équipe')
    await title.fill(finalTitle)
    await form.getByRole('button', { name: 'Aktualisieren', exact: true }).click()
    await expect(card(finalTitle)).toBeVisible()
    await page.reload()
    await expect(card(finalTitle)).toBeVisible()
    await search.fill('inconnu-' + fixture.key)
    await search.press('Enter')
    await count(0)
    await expect(page.getByText('Keine passenden Ergebnisse.', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Filter zurücksetzen', exact: true }).click()
    await expect(card(finalTitle)).toBeVisible()
    await expect(language).toHaveValue('all')
    await expect(status).toHaveValue('all')
    await expect(search).toHaveValue('')
})
