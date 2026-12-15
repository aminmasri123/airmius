import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { existsSync } from 'node:fs'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_CONSENT_SYNC !== '1', 'Requires a dedicated local SQLite server and the Flutter SDK')

// Each side has its own expectations. Empty marker files only synchronize the two UI drivers.
test('T02-06 | Edge und Flutter speichern und widerrufen alle drei Einwilligungen über dasselbe Konto', async ({ page, baseURL, request }) => {
    test.setTimeout(180000)
    expect(baseURL).toBe('http://127.0.0.1:44916')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = resolve('tmp/qa36admin')
    const id = randomBytes(16).toString('hex')
    const dir = join(state, 'consent-' + id)
    await mkdir(dir)
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    const button = name => page.getByRole('button', { name, exact: true })
    await page.goto('/login?redirect=%2Fsettings%3Ftab%3Dprivacy')
    await button('Nur notwendige').click()
    await page.locator('#email').fill('sportler@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/settings(?:\?|$)/)
    await page.goto('/settings?tab=privacy&locale=de')

    const names = ['ads_personalization_consent', 'ads_measurement_consent', 'product_analytics_consent']
    const switches = [/Personalisierte Anzeigen/, /Conversion-Messung|Werbemessung/, /Produktverbesserung/]
        .map(name => page.getByRole('checkbox', { name }))
    const check = async mask => {
        for (const [i, toggle] of switches.entries()) await expect(toggle).toBeChecked({ checked: mask[i] === '1' })
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    }
    const save = async (before, after) => {
        const changes = {}
        for (const [i, toggle] of switches.entries()) {
            if (before[i] === after[i]) continue
            changes[names[i]] = after[i] === '1'
            await toggle.setChecked(changes[names[i]])
        }
        const sent = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === '/settings')
        await button('Privatsphäre speichern').click()
        expect((await sent).request().postDataJSON()).toEqual(changes)
        await expect(button('Privatsphäre speichern')).toBeEnabled()
        await page.reload()
        await check(after)
    }
    // Restore only the three QA switches when retrying an interrupted run.
    await expect(switches[0]).toBeVisible()
    const initial = (await Promise.all(switches.map(async toggle => Number(await toggle.isChecked())))).join('')
    if (initial !== '000') await save(initial, '000')
    await check('000')

    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    let appError
    const app = promisify(execFile)(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/consent_sync_bridge_test.dart'], {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 155000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state, QA_BRIDGE_ID: id,
            QA_BRIDGE_ACCOUNT: 'sportler@airmius.test', QA_BRIDGE_PHASE: 'start',
        },
    }).catch(error => { appError = new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 1700)) })
    let step = 0
    const sync = async () => {
        await writeFile(join(dir, 'web-' + step), '')
        await expect.poll(() => {
            if (appError) throw appError
            return existsSync(join(dir, 'app-' + step))
        }, { timeout: 35000, intervals: [100, 200, 300] }).toBe(true)
        step++
    }
    try {
        await sync()
        let current = '000'
        for (const next of ['100', '110', '111', '011', '001', '000', '111']) {
            await save(current, next)
            await sync()
            current = next
        }
        // Flutter confirms a full withdrawal, then exercises each switch independently.
        for (const mask of ['000', '001', '101', '111', '110', '010', '000', '111']) {
            await sync()
            await page.reload()
            await check(mask)
        }
        page.once('dialog', dialog => dialog.accept())
        const revoke = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/settings/privacy/withdraw-consents')
        await button('Alle Einwilligungen widerrufen').click()
        expect((await revoke).request().postDataJSON()).toEqual({ consents: ['all'] })
        await check('000')
        await page.reload()
        await check('000')
        await sync()
        const result = await app
        if (appError) throw appError
        expect(result.stdout).toContain('All tests passed!')
    } finally {
        await writeFile(join(dir, 'done'), '')
        await app
    }
})
