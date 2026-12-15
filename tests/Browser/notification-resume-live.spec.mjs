import { execFile } from 'node:child_process'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const item = (parent, id) => parent.locator('[data-notification-id="' + id + '"]')
const bell = page => page.locator('button[aria-controls="notification-popover"]')
const main = page => page.getByRole('main')
const badge = page => page.locator('#app-navigation a[href$="/notifications"] > span.bg-buttonPrimary')
const partial = page => page.waitForResponse(response => {
    const headers = response.request().headers()
    return response.request().method() === 'GET' && headers['x-inertia-partial-data']?.includes('notificationCenter')
})

async function login(page, email, password, returning = false) {
    await page.goto('/login?redirect=%2Fnotifications')
    if (!returning) await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(email)
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(/\/notifications$/, { timeout: 20000 })
}

async function prepare(context, baseURL) {
    await context.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
    await context.addInitScript(() => {
        // Keep a connected Echo channel without opening a socket. All reads and writes go through Laravel.
        window.channels = new Map()
        function channel(key) {
            if (!channels.has(key)) channels.set(key, {
                subscribed(callback) { queueMicrotask(callback); return this },
                error() { return this },
                listen(event, callback) { this[event] = callback; return this },
                stopListening(event) { delete this[event] },
            })
            return channels.get(key)
        }
        window.Echo = { private: channel, channel, leave: key => channels.delete(key) }
        window.deliver = (actor, id, title) => channels.get('notifications.user.' + actor)?.['.notification.created']({
            notification: { id, type: 'system.news', data: { title }, read: false },
        })
    })
}

test('T06-10 T06-11 T34-05 | late events, two sessions, offline history and account change', async ({ browser, page, request, baseURL }, info) => {
    test.setTimeout(120000)
    const isolated = baseURL === 'http://127.0.0.1:44913' && info.project.use.teamFixture === 'qa15-nutrition'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const root = new URL(isolated ? '../../tmp/qa15-nutrition/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL(isolated ? 'isolation.sqlite' : 'airmius.sqlite', root))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-nutrition/isolated33.mjs' : 'scripts/browser-qa.mjs', 'seed-members',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { login: owner, clubs: { A } } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', root), 'utf8'))
    const db = new DatabaseSync(file)
    const second = await browser.newPage({ baseURL, viewport: page.viewportSize(), serviceWorkers: 'block', locale: 'de-DE' })
    try {
        db.exec('PRAGMA busy_timeout = 5000')
        const person = login => db.prepare('SELECT id FROM users WHERE email = ?').get(login + '@airmius.test').id
        const add = (user, title, read = false) =>
            db.prepare('INSERT INTO notifications (user_id, type, data, read, created_at, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
                .run(user, 'system.news', JSON.stringify({ title }), Number(read)).lastInsertRowid
        const actor = person(owner)
        const older = add(actor, 'Projekt Alt')
        for (let i = 1; i < 20; i++) add(actor, 'Gelesene Notiz ' + i, true)
        const newest = add(actor, 'Projekt Neu')
        const foreign = add(person(A.memberLogin), 'Separates Konto')
        await prepare(page.context(), baseURL)
        await prepare(second.context(), baseURL)
        await login(page, owner + '@airmius.test', password)
        await expect(bell(page)).toHaveText('2')
        await expect(badge(page)).toHaveText('2')
        await login(second, owner + '@airmius.test', password)
        await expect(bell(second)).toHaveText('2')
        await page.waitForFunction(actor => channels.has('notifications.user.' + actor), actor)
        const refreshed = partial(page)
        await page.evaluate(({ actor, older }) => {
            deliver(actor, older, 'Verspätete Doppelzustellung')
            deliver(actor, older, 'Verspätete Doppelzustellung')
        }, { actor, older })
        await (await refreshed).finished()
        await bell(page).click()
        await expect.soft(bell(page)).toHaveText('2', { timeout: 2200 })
        const popup = page.locator('#notification-popover')
        await expect.soft(item(popup, older)).toHaveCount(0, { timeout: 1200 })
        await expect(item(popup, newest)).toHaveCount(1)
        const lastPreview = popup.locator('[data-notification-id]').last()
        await lastPreview.click()
        await expect(lastPreview).toBeInViewport({ ratio: 0.5 })
        await expect(bell(page)).toHaveText('2')
        await bell(page).click()
        // Hold the page-one refresh until after navigation to a different
        // cursor on the same path. A late response must not restore page one.
        const delayed = Promise.withResolvers()
        const release = Promise.withResolvers()
        await page.route('**/notifications', async route => {
            if (!route.request().headers()['x-inertia-partial-data']) return route.fallback()
            const response = await route.fetch()
            delayed.resolve(route.request())
            await release.promise
            await route.fulfill({ response })
        }, { times: 1 })
        await page.evaluate(() => dispatchEvent(new Event('focus')))
        const outdated = await delayed.promise
        try {
            await button(page, '2').click()
            await expect(item(main(page), older)).toBeVisible()
        } finally {
            release.resolve()
        }
        await expect.poll(() => outdated.failure()?.errorText).toMatch(/abort|cancel/i)
        await expect(item(main(page), older)).toBeVisible()
        await item(main(second), newest).getByRole('button', { name: /gelesen/i }).first().click()
        await expect(bell(second)).toHaveText('1')
        await page.evaluate(() => dispatchEvent(new Event('focus')))
        await expect(bell(page)).toHaveText('1')
        await expect(badge(page)).toHaveText('1')
        await expect(item(main(page), older)).toBeVisible()
        await page.context().setOffline(true)
        await expect(item(main(page), older)).toHaveCount(0)
        await expect(badge(page)).toHaveCount(0)
        await page.goBack()
        await expect(page).toHaveURL(/\/notifications$/)
        await expect(item(main(page), newest)).toHaveCount(0)
        await page.goForward()
        await expect(page).toHaveURL(/\/notifications\?page=2/)
        await expect(item(main(page), older)).toHaveCount(0)
        await button(second, '2').click()
        await item(main(second), older).getByRole('button', { name: /gelesen/i }).first().click()
        await expect(bell(second)).toHaveText('')
        await page.context().setOffline(false)
        await expect(item(main(page), older)).toHaveClass(/opacity-75/)
        await expect.soft(bell(page)).toHaveText('', { timeout: 2500 })
        await page.goBack()
        await expect(item(main(page), newest)).toHaveClass(/opacity-75/)
        await expect(bell(page)).toHaveText('')

        const token = (await page.context().cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
        const logout = await page.context().request.post('/logout', { headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects: 0 })
        expect([302, 303]).toContain(logout.status())
        const other = await page.context().newPage()
        await login(other, A.memberLogin + '@airmius.test', password, true)
        await expect(item(main(other), foreign)).toBeVisible()
        await page.bringToFront()
        await page.evaluate(() => dispatchEvent(new Event('online')))
        await expect(item(main(page), newest)).toHaveCount(0)
        await expect(item(main(page), foreign)).toBeVisible()
        await expect(badge(page)).toHaveText('1')
        const secondActor = person(A.memberLogin)
        await page.waitForFunction(id => channels.has('notifications.user.' + id), secondActor)
        await page.evaluate(({ actor, newest }) => deliver(actor, newest, 'Nicht für dieses Konto'), { actor, newest })
        await bell(page).click()
        await expect(item(popup, newest)).toHaveCount(0)
        await expect(item(popup, foreign)).toBeVisible()
        const sent = page.waitForRequest(r => r.method() === 'POST' && r.url().endsWith('/notifications/read-all'))
        await popup.getByRole('button', { name: /Alle.*gelesen/i }).click()
        expect((await sent).postDataJSON().actor_id).toBe(secondActor)
        await expect(bell(page)).toHaveText('')
        await expect(item(main(page), foreign)).toHaveClass(/opacity-75/)
        await bell(page).click()
        await item(main(page), foreign).getByRole('button', { name: /ungelesen/i }).click()
        await expect(bell(page)).toHaveText('1')
        const readAll = page.waitForRequest(r => r.method() === 'POST' && r.url().endsWith('/notifications/read-all'))
        await main(page).getByRole('button', { name: /Alle.*gelesen/i }).click()
        expect((await readAll).postDataJSON().actor_id).toBe(secondActor)
        await expect(badge(page)).toHaveCount(0)
        await expect(bell(page)).toHaveText('')
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1)
    } finally {
        db.close()
        await second.close()
    }
})
