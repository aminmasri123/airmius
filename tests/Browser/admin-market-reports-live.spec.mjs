import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ adminReportsFixture: ['browser-qa', { option: true }] })

test('T33-21 T36-11 Verkäuferbericht und Audit getrennt filtern, blättern und Zugriff verlieren', async ({
    page, request, baseURL, adminReportsFixture: dir,
}) => {
    test.setTimeout(110000)
    const { hostname, origin } = new URL(baseURL)
    expect(hostname).toBe('127.0.0.1')
    expect(dir).toMatch(/^[a-z0-9-]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/' + dir + '/credentials.json', 'utf8'))
    const runner = ['browser-qa', 'browser-qa-club-keys'].includes(dir) ? 'scripts/browser-qa.mjs' : 'tmp/' + dir + '/isolated33.mjs'
    const run = async (...args) => (await promisify(execFile)(process.execPath, [runner, ...(dir === 'browser-qa-club-keys' ? ['--club-keys'] : []), 'seed-market-reports', ...args])).stdout
    const sample = JSON.parse((await run()).split(/\r?\n/).find(s => s.startsWith('QA_MARKET_REPORTS=')).split('=')[1])
    const shop = '/admin/commerce?tab=reports'
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(shop))
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill('qa-reports-' + sample.key + '@airmius.test')
    await page.locator('#password').evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/commerce/, { timeout: 18000 })
    const sellers = page.locator('[data-admin-list="seller_reports"]')
    const audit = page.locator('[data-admin-list="audit_logs"]')
    const filter = async (control, value) => {
        await control.locator('input').fill(value)
        await control.locator('button[type=submit]').click()
    }
    await expect(sellers).toBeVisible()
    await filter(sellers, sample.key)
    // The unfiltered inventory may contain 1010 rows on repeated runs.
    // Wait for this filter to finish before the next Inertia visit.
    await expect(sellers.getByText('Gesamt · 101', { exact: true })).toBeVisible()
    await expect(sellers).toContainText('1 / 6')
    await filter(audit, sample.key)
    await expect(audit.getByText('Gesamt · 101', { exact: true })).toBeVisible()
    await expect(audit).toContainText('1 / 6')
    const times = []
    const go = async (control, list) => {
        const response = page.waitForResponse(r => r.request().method() === 'GET'
            && new URL(r.url()).pathname === '/admin/commerce'
            && new URL(r.url()).searchParams.get(list + '_page') === '2')
        const start = Date.now()
        await control.getByRole('button', { name: 'Weiter' }).click()
        await expect(control).toContainText('2 / 6')
        const data = await response
        expect(data.status()).toBe(200)
        const body = await data.body()
        expect(body.toString()).not.toContain('PRIVATE-BEFORE-' + sample.key)
        times.push({ list, ms: Date.now() - start, bytes: body.length })
    }
    await go(sellers, 'seller_reports')
    await go(audit, 'audit_logs')
    await expect(sellers).toContainText('2 / 6')
    const endpoint = shop + '&seller_reports_search=' + sample.key + '&audit_logs_search=' + sample.key
    await page.goto(endpoint + '&seller_reports_page=6&audit_logs_page=6')
    await expect(page.getByText(sample.oldest, { exact: true })).toBeVisible()
    await expect(page.getByText(sample.note, { exact: true })).toBeVisible()
    await expect(page.getByText('REF-' + sample.key, { exact: true })).toBeVisible()
    await expect(page.getByText('Lager Nord ' + sample.key, { exact: false })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    await sellers.locator('select').selectOption('archived')
    await filter(sellers, 'Anbieter Süd ' + sample.key)
    await expect(sellers).toContainText(/Gesamt\s*·\s*1$/)
    await expect(audit).toContainText('6 / 6')
    await filter(audit, 'absent-' + sample.key)
    await expect(page.getByText('Noch keine Audit-Einträge.')).toBeVisible()
    await expect(page.getByText(sample.oldest, { exact: true })).toBeVisible()
    await filter(audit, sample.note)
    await expect(page.getByText(sample.note, { exact: true })).toBeVisible()
    await filter(sellers, 'absent-' + sample.key)
    await expect(page.getByText('Noch keine Verkäuferdaten.')).toBeVisible()
    expect(await run(sample.key)).toContain('QA_REPORTS_REVOKED')
    const denied = await page.goto(endpoint)
    expect(denied.status()).toBe(403)
    await expect(page.getByText(sample.note, { exact: true })).toHaveCount(0)
    console.log('Report visits ' + JSON.stringify({ width: page.viewportSize().width, times }))
})
