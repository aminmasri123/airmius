import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { execFile } from 'node:child_process'
import { promisify } from 'node:util'

test('T36-11 | reach a late contact, switch pages, search, retry and cancel at narrow widths', async ({ page, baseURL }) => {
    expect(baseURL).toBe('http://127.0.0.1:45245')
    const origin = new URL(baseURL).origin
    await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', '--chat-contacts', 'seed-chat'])
    const { password } = JSON.parse(await readFile('tmp/browser-qa-chat-contacts/credentials.json', 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    const writes = []
    page.on('request', request => {
        if (request.method() === 'POST' && new URL(request.url()).pathname === '/conversations') writes.push(request.method())
    })
    await page.goto('/login?redirect=%2Fconversations', { waitUntil: 'domcontentloaded' })
    const button = name => page.getByRole('button', { name, exact: true })
    await button('Nur notwendige').click()
    await page.locator('#email').fill('sportler@airmius.test')
    await page.locator('#password').fill(password)
    await button('Anmelden').click()
    await expect(button('Neue Konversation')).toBeVisible({ timeout: 15000 })
    await button('Neue Konversation').click()
    const search = page.getByRole('searchbox', { name: 'Kontakte suchen' })
    await button('Gruppe').click()
    await button('Kontakt 001').click()
    await expect(button('Kontakt 001')).toHaveAttribute('aria-pressed', 'true')
    for (let i = 0; i < 4; i++) await button('Weitere Kontakte').click()
    const late = page.getByRole('button', { name: /^Zürich/ })
    await late.click()
    await expect(button('Chat starten')).toBeEnabled()
    await expect(late).toHaveAttribute('aria-pressed', 'true')
    expect(await late.evaluate(el => Math.max(el.scrollWidth - el.clientWidth,
        document.documentElement.scrollWidth - innerWidth))).toBeLessThanOrEqual(1)
    await button('Vorherige Kontakte').click()
    await expect(button('Kontakt 076')).toBeVisible()
    await page.route('**/friends?*', async route => {
        const q = new URL(route.request().url()).searchParams.get('q')
        if (q === 'Fehler') return route.fulfill({ status: 503, json: {} })
        if (q === 'alt') {
            await new Promise(resolve => setTimeout(resolve, 750))
            return route.fulfill({ json: { data: { friends: [] }, meta: { current_page: 1, last_page: 1 } } })
        }
        await route.continue()
    })
    await search.fill('Fehler')
    const retry = button('Kontakte erneut laden')
    await expect(retry).toBeVisible()
    const pending = page.waitForRequest(r => new URL(r.url()).searchParams.get('q') === 'alt')
    await search.fill('alt')
    await pending
    await search.fill('Zürich 🏃')
    await search.press('Enter')
    await expect(late).toHaveAttribute('aria-pressed', 'true')
    await search.fill('Kontakt 001')
    await expect(button('Kontakt 001')).toHaveAttribute('aria-pressed', 'true')
    await page.unroute('**/friends?*')
    await button('Abbrechen').click()
    await expect(search).toHaveCount(0)
    expect(writes).toEqual([])
})
