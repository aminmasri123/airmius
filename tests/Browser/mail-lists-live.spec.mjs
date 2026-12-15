import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_MAIL_LISTS !== '1', 'Requires isolated mail data and the Flutter SDK')
const run = promisify(execFile)
const state = resolve('tmp/browser-qa-mail-lists')

async function inspectOnApp(baseURL, fixture) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const result = await run(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/mail_lists_bridge_test.dart'], {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 100000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state,
            QA_MAIL_KEY: fixture.key, QA_MAIL_OLDEST: String(fixture.oldest),
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T33-21 | Mailcenter in Edge und Flutter bis zum ältesten Treffer und nach Rechteentzug', async ({ page, request, baseURL }) => {
    test.setTimeout(180000)
    expect(baseURL).toBe('http://127.0.0.1:45183')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('mail-lists')
    const { stdout } = await run(process.execPath, [resolve('scripts/browser-qa.mjs'), '--mail-lists', 'seed-mail-lists'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('QA_MAIL_LISTS=')).split('=')[1])
    expect(fixture.key).toMatch(/^[a-f0-9]{10}$/)
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    const writes = []
    await page.context().route('**/*', route => {
        const url = new URL(route.request().url())
        if (url.origin !== baseURL) return route.abort()
        if (url.pathname.startsWith('/admin/mail-center') && route.request().method() !== 'GET') {
            writes.push(url.pathname)
            return route.abort()
        }
        return route.continue()
    })
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill('qa-mail-' + fixture.key + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/feed/)
    await page.goto('/admin/mail-center')
    const log = page.locator('[data-mail-deliveries]')
    const type = log.getByRole('combobox', { name: 'Typ', exact: true })
    const status = log.getByRole('combobox', { name: 'Status', exact: true })
    const count = total => expect(log.getByRole('status')).toHaveText('Gesamt · ' + total)
    const apply = async value => {
        await status.selectOption(value)
        const matches = url => url.pathname === '/admin/mail-center'
            && url.searchParams.get('type') === mailType
            && (url.searchParams.get('status') || '') === value
        const [response] = await Promise.all([
            page.waitForResponse(res => res.request().method() === 'GET' && matches(new URL(res.url())), { timeout: 15000 }),
            log.locator('button[type=submit]').click(),
        ])
        expect(response.status()).toBe(200)
        await expect(page).toHaveURL(matches, { timeout: 10000 })
        await expect(type).toHaveValue(mailType)
        await expect(status).toHaveValue(value)
    }
    const oldest = fixture.key + '-0@airmius.test'
    const mailType = 'qa.' + fixture.key
    await type.selectOption(mailType)
    await apply('')
    await count(106)
    await apply('failed')
    await count(101)
    await expect(log.getByText(oldest)).toHaveCount(0)
    for (const n of ['2', '6']) {
        await log.getByRole('link', { name: n, exact: true }).click()
        await expect(log.locator('[aria-current=page]')).toHaveText(n)
        await expect(type).toHaveValue(mailType)
        await expect(status).toHaveValue('failed')
    }
    await expect(log.getByText(oldest)).toBeVisible()
    await page.reload()
    await expect(log.getByText(oldest)).toBeVisible()
    const row = log.locator('tbody tr')
    await row.locator('summary').click()
    await expect(row.getByText('Versuche · 3')).toBeVisible()
    await expect(row.getByText(/Letzter Versuch/)).toBeVisible()
    await expect(row.getByText('absender-' + fixture.key + '@airmius.test')).toBeVisible()
    await expect(row.getByRole('button')).toHaveCount(1)
    expect(await page.content()).not.toContain('internal-only-' + fixture.key)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBeTruthy()
    for (const [value, label] of [['queued', 'In Warteschlange'], ['scheduled', 'Geplant'],
        ['cancelled', 'Abgebrochen'], ['sent', 'Gesendet'], ['resolved', 'Erledigt']]) {
        await apply(value)
        await count(1)
        await expect(row.getByText(label, { exact: true }).first()).toBeVisible()
        await expect(row.getByRole('button')).toHaveCount(0)
    }
    await apply('skipped')
    await count(0)
    await expect(log.getByText('Keine passenden Ergebnisse.')).toBeVisible()
    await log.getByRole('button', { name: 'Filter zurücksetzen' }).click()
    await expect(type).toHaveValue('')
    await expect(status).toHaveValue('')
    await expect(log.locator('tbody tr')).toHaveCount(20)
    await expect(log.getByText(fixture.key + '-105@airmius.test')).toBeVisible()

    await inspectOnApp(baseURL, fixture)
    const denied = await page.reload()
    expect(denied.status()).toBe(403)
    await expect(log).toHaveCount(0)
    expect(await page.content()).not.toContain(fixture.key + '-105@airmius.test')
    expect(writes).toEqual([])
})
