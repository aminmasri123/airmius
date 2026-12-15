import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ routeFixture: ['browser-qa', { option: true }] })

test('T02-06 | Einzelne Einwilligung speichern und vollständigen Widerruf mit Recruiting bestätigen', async ({ page, request, baseURL, routeFixture }) => {
    test.setTimeout(120000)
    const origin = new URL(baseURL).origin
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    expect(['browser-qa', 'qa15-nutrition']).toContain(routeFixture)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = routeFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated19.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-routes'])
    const runner = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_ROUTES=')).split('=')[1]).runner
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + routeFixture + '/credentials.json', import.meta.url), 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fsettings%3Ftab%3Dprivacy')
    const button = name => page.getByRole('button', { name, exact: true })
    await button('Nur notwendige').click()
    await page.locator('#email').fill(runner + '@airmius.test')
    await page.locator('#password').fill(password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/settings(?:\?|$)/)
    await page.goto('/settings?tab=privacy&locale=de')
    const ads = page.getByRole('checkbox', { name: /Personalisierte Anzeigen/ })
    const analytics = page.getByRole('checkbox', { name: /Produktverbesserung/ })
    const persist = async expected => {
        const finished = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === '/settings')
        await button('Privatsphäre speichern').click()
        expect((await finished).request().postDataJSON()).toEqual(expected)
        await expect(button('Privatsphäre speichern')).toBeEnabled()
        await page.reload()
    }
    await ads.check()
    await analytics.check()
    await persist({ ads_personalization_consent: true, product_analytics_consent: true })
    await expect(analytics).toBeChecked()
    await ads.uncheck()
    await persist({ ads_personalization_consent: false })
    await expect(analytics).toBeChecked()
    await expect(ads).not.toBeChecked()

    const sent = []
    page.on('request', request => {
        if (request.method() === 'POST' && request.url().endsWith('/privacy/withdraw-consents')) {
            sent.push(request.postDataJSON())
        }
    })
    for (const accept of [false, true]) {
        let prompt
        page.once('dialog', async dialog => {
            prompt = dialog.message()
            if (accept) await dialog.accept()
            else await dialog.dismiss()
        })
        await button('Alle Einwilligungen widerrufen').click()
        for (const label of ['Werbepersonalisierung', 'Werbemessung', 'Produktanalyse', 'Recruiting']) {
            expect(prompt).toContain(label)
        }
        if (!accept) {
            await expect(analytics).toBeChecked()
            expect(sent).toHaveLength(0)
        }
    }
    await expect(analytics).not.toBeChecked()
    expect(sent).toEqual([{ consents: ['all'] }])
    await page.reload()
    await expect(analytics).not.toBeChecked()
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
})
