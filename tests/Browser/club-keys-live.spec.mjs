import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test('T02-12 | Vereinsschlüssel einmal sehen, begrenzt nutzen und widerrufen', async ({ page, request, baseURL, playwright }) => {
    test.setTimeout(100000)
    const origin = 'http://127.0.0.1:45243'
    expect(baseURL).toBe(origin)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', '--club-keys', 'seed-workspace'])
    const { login, clubs } = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const { password } = JSON.parse(await readFile('tmp/browser-qa-club-keys/credentials.json', 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fsettings%3Ftab%3Dsecurity', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    const fillPassword = async input => input.evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await fillPassword(page.locator('#password'))
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    const area = page.getByTestId('club-keys')
    await expect(area).toBeVisible({ timeout: 20000 })
    await area.getByRole('combobox', { name: 'Verein' }).selectOption(String(clubs.B.id))
    await area.getByLabel('Bezeichnung').fill('QA-Mitgliederaustausch')
    await expect(area.getByRole('combobox', { name: 'Zugriff' })).toHaveValue('read')
    await fillPassword(area.getByLabel('Aktuelles Passwort'))
    await area.getByRole('button', { name: 'Schlüssel erstellen' }).click()
    await expect(area.locator('textarea')).toBeVisible({ timeout: 12000 })
    const secret = await area.locator('textarea').inputValue()
    expect(secret.length > 30).toBe(true)
    const fits = async () => expect(await area.evaluate(el =>
        Math.max(el.scrollWidth - el.clientWidth, document.documentElement.scrollWidth - window.innerWidth))).toBeLessThanOrEqual(1)
    await fits()
    const client = await playwright.request.newContext({ baseURL, extraHTTPHeaders: { Accept: 'application/json', Authorization: 'Bearer ' + secret } })
    const members = club => '/api/v1/external/clubs/' + club.id + '/members'
    try {
        expect((await client.get(members(clubs.B))).status()).toBe(200)
        expect((await client.get(members(clubs.A))).status()).toBe(403)
        expect((await client.post(members(clubs.B), { data: { email: 'blocked@example.test' } })).status()).toBe(403)
        expect((await client.get('/api/v1/me')).status()).toBe(401)
        await area.getByRole('button', { name: 'Schließen', exact: true }).click()
        await expect(area.locator('textarea')).toHaveCount(0)
        await page.reload({ waitUntil: 'domcontentloaded' })
        await expect(area.locator('li')).toContainText('QA-Mitgliederaustausch', { timeout: 15000 })
        await expect(area.locator('li')).toContainText(clubs.B.name)
        await expect(area.locator('textarea')).toHaveCount(0)
        await fits()
        await area.getByRole('button', { name: /Widerrufen/ }).click()
        await page.getByRole('dialog').getByRole('button', { name: 'Widerrufen' }).click()
        await expect(area.getByRole('status')).toContainText('widerrufen')
        await expect(area.locator('li')).toHaveCount(0)
        expect((await client.get(members(clubs.B))).status()).toBe(401)
    } finally {
        await client.dispose()
    }
})
