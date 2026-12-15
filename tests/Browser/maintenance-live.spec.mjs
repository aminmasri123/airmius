import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'

const day = '2027-01-15T12:15:00+01:00'
const notice = 'Training & Spiel <U18> ab 12:15 Uhr wieder verfügbar.'

test('T36-10 T36-09 maintenance limits access, login and logout work and the original links recover', async ({ browser, baseURL, request }, info) => {
    test.setTimeout(120000)
    expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL('../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    const tabs = []
    const errors = []
    const { viewport, isMobile, hasTouch } = info.project.use
    async function tab() {
        const page = await browser.newPage({ viewport, isMobile, hasTouch, locale: 'de-DE', timezoneId: 'Europe/Berlin' })
        tabs.push(page)
        page.on('pageerror', err => errors.push(err.name))
        await page.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
        await page.context().routeWebSocket('**/*', socket => socket.close())
        return page
    }
    const signIn = async (page, account) => {
        await page.locator('#email').fill(account + '@airmius.test')
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const success = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
        await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        expect((await success).status()).toBe(302)
        await expect(page.locator('#email')).toBeHidden({ timeout: 15000 })
    }
    db.exec('PRAGMA busy_timeout=5000')
    const changes = {
        maintenance_title: 'Kurze Wartung',
        maintenance_message: notice,
        maintenance_ends_at: day,
        maintenance_mode: '1',
    }
    const original = Object.keys(changes).map(key => [key, db.prepare('SELECT value FROM settings WHERE key=?').get(key)])
    function restore() {
        for (const [key, old] of original) {
            if (old) db.prepare('UPDATE settings SET value=? WHERE key=?').run(old.value, key)
            else db.prepare('DELETE FROM settings WHERE key=?').run(key)
        }
    }
    try {
        const member = await tab()
        const guest = await tab()
        const admin = await tab()
        await member.goto('/login?redirect=%2Ffeed')
        await member.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await signIn(member, 'sportler')
        await expect(member).toHaveURL(/\/feed/)
        expect((await member.reload()).status()).toBe(200)
        for (const [key, value] of Object.entries(changes)) {
            const result = db.prepare('UPDATE settings SET value=? WHERE key=?').run(value, key)
            if (!result.changes) db.prepare('INSERT INTO settings (key, value) VALUES (?,?)').run(key, value)
        }
        for (const [page,url] of [[guest,'/'],[member,'/feed'],[admin,'/']]) {
            const response = await page.goto(url)
            expect(response.status(), url + ' -> ' + new URL(response.url()).pathname).toBe(503)
            expect(response.headers()['cache-control']).toMatch(/no-store|no-cache/)
            await expect(page.getByRole('heading', { name: 'Kurze Wartung' })).toBeVisible()
            await expect(page.getByText(notice, { exact: true })).toBeVisible()
            await expect(page.locator('main')).toContainText('12:15')
            await expect(page.locator('main a[href^="mailto:"]')).toBeVisible()
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
        }
        await expect(member.locator('main a[href$="/login"]')).toHaveCount(0)
        await member.getByRole('button', { name: 'Abmelden', exact: true }).click()
        await expect(member.locator('main a[href$="/login"], #email').first()).toBeVisible()
        const direct = await request.get('/training', { maxRedirects: 0 })
        expect(direct.status()).toBe(302)
        expect(new URL(direct.headers().location, baseURL).pathname).toBe('/login')
        await admin.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await admin.getByRole('link', { name: 'Für Admins anmelden' }).click()
        await expect(admin.locator('#email')).toBeVisible()
        await signIn(admin, 'admin')
        expect((await admin.goto('/feed')).status()).toBe(200)
        await expect(admin).toHaveURL(/\/feed/)
        for (const url of ['/robots.txt','/sitemap.xml','/site.webmanifest']) {
            const response = await request.get(url, { maxRedirects: 0 })
            expect(response.status()).toBe(200)
            const cached = await request.get(url, { headers: { 'If-None-Match': response.headers().etag }, maxRedirects: 0 })
            expect(cached.status()).toBe(304)
        }
        restore()
        const restored = await guest.reload()
        expect(restored.status()).toBe(200)
        await expect(guest.getByRole('heading', { name: 'Kurze Wartung' })).toHaveCount(0)
        const restricted = await member.goto('/feed')
        expect(restricted.status()).toBe(200)
        await expect(member).toHaveURL(/\/login/)
        const missing = await guest.goto('/qa-page-does-not-exist')
        expect(missing.status()).toBe(404)
        await expect(guest.locator('body')).toContainText('404')
        expect(errors).toEqual([])
    } finally {
        restore()
        db.close()
        await Promise.all(tabs.map(page => page.context().close()))
    }
})
