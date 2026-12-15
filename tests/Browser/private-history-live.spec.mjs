import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const main = page => page.locator('main')
const club = page => page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })
const render = page => page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))

async function checkHistory(page, invoice) {
    const stored = await page.evaluate(number => {
        const entry = history.state?.page
        return {
            invoice: JSON.stringify(history.state ?? {}).includes(number),
            authenticated: Boolean(entry?.props?.auth?.user),
            csrf: Boolean(entry?.props?.csrf_token),
        }
    }, invoice)
    expect.soft(stored).toEqual({ invoice: false, authenticated: false, csrf: false })
}

async function openInvoice(page, invoice) {
    await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
    const panel = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    await panel.getByRole('searchbox').fill(invoice)
    await panel.getByRole('link').filter({ hasText: invoice }).click()
    await expect(page.locator('dd').filter({ hasText: invoice }).first()).toBeVisible()
    await button(page.getByRole('dialog'), 'Schließen').click()
}

async function login(page, login, password, path, first = false) {
    await page.goto('/login?redirect=' + encodeURIComponent(path))
    if (first) await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(url => url.pathname === path.split('?')[0], { timeout: 20000 })
}

async function switchClub(page, target) {
    const menu = page.locator('#app-navigation')
    await expect(menu).toBeAttached()
    if (!await menu.isVisible()) await page.locator('button[aria-controls="app-navigation"]').click()
    if (!await menu.locator('details[open]').count()) await menu.locator('summary').click()
    const changed = page.waitForResponse(r => r.request().method() === 'POST'
        && new URL(r.url()).pathname === '/workspaces/clubs/' + target.id)
    await menu.getByRole('button', { name: new RegExp(target.name) }).click()
    expect((await changed).status()).toBeLessThan(400)
    await expect(menu.locator('details[open]')).toHaveCount(0)
    await expect(menu.locator('summary')).toContainText(target.name)
    await expect(club(page)).toHaveValue(String(target.id))
}

async function logout(page) {
    await page.locator('header button:visible').filter({ hasText: 'QA Leitung' }).first().click()
    const done = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/logout')
    await button(page, 'Abmelden').first().click()
    expect([302, 303]).toContain((await done).status())
    await expect(page).toHaveURL(url => ['/', '/login'].includes(url.pathname))
}

async function prepare(context, request, baseURL, info) {
    const isolated = baseURL === 'http://127.0.0.1:44939' && info.project.use.teamFixture === 'qa39history'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const root = new URL(isolated ? '../../tmp/qa39history/' : '../../tmp/browser-qa/', import.meta.url)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa39history/isolated33.mjs' : 'scripts/browser-qa.mjs', 'seed-search',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const seed = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', root), 'utf8'))
    await context.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
    return { ...seed, password }
}

function denyStorage() {
    for (const key of ['sessionStorage', 'localStorage']) Object.defineProperty(window, key, {
        get() { throw new DOMException('Restricted storage', 'SecurityError') },
    })
}

test('T34-05 | Private Rechnungen im Verlauf nach Vereins- und Kontowechsel', async ({ page, context, request, baseURL }, info) => {
    test.setTimeout(110000)
    const { login: owner, clubs: { A, B }, search, password } = await prepare(context, request, baseURL, info)
    const cryptoUnavailable = info.project.name === 'landscape'
    const storageUnavailable = info.project.name === 'tablet'
    if (cryptoUnavailable) await context.addInitScript(() => Object.defineProperty(window.crypto, 'subtle', { value: undefined }))
    if (storageUnavailable) await context.addInitScript(denyStorage)
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    await login(page, owner, password, '/feed', true)
    await openInvoice(page, search.invoice)
    await checkHistory(page, search.invoice)
    // Same actor, same workspace. Normal offline back/forward must still work.
    await context.setOffline(true)
    await page.goBack()
    await expect(page).toHaveURL(/\/feed/)
    await expect(main(page)).not.toContainText(search.invoice)
    await page.goForward()
    await expect(main(page)).toContainText(search.invoice)
    await checkHistory(page, search.invoice)
    const dismiss = button(page.getByRole('dialog'), 'Schließen')
    if (await dismiss.isVisible()) await dismiss.click()
    await context.setOffline(false)
    if (cryptoUnavailable || storageUnavailable) {
        // A full reload drops the in-memory map. Back must fetch a new feed
        // from Laravel even for the same actor and workspace.
        const previous = await page.evaluate(() => history.state.page.airmiusPrivateEntry)
        expect(previous).toBeTruthy()
        await page.reload()
        await expect(main(page)).toContainText(search.invoice)
        await checkHistory(page, search.invoice)
        expect(await page.evaluate(() => history.state.page.airmiusPrivateEntry)).not.toBe(previous)
        const refreshed = page.waitForResponse(r => r.request().isNavigationRequest() && new URL(r.url()).pathname === '/feed', { timeout: 15000 })
        await page.goBack()
        expect((await refreshed).status()).toBe(200)
        await expect(main(page)).not.toContainText(search.invoice)
        await openInvoice(page, search.invoice)
    }
    await switchClub(page, A)
    await switchClub(page, B)
    await expect(main(page)).not.toContainText(search.invoice)
    expect(await page.evaluate(() => history.state.page instanceof ArrayBuffer))
        .toBe(!cryptoUnavailable && !storageUnavailable)
    await context.setOffline(true)
    await page.goBack()
    await render(page)
    await expect.soft(main(page)).not.toContainText(search.invoice, { timeout: 1200 })
    await checkHistory(page, search.invoice)
    await page.goForward()
    await render(page)
    await expect(main(page)).not.toContainText(search.invoice)
    await context.setOffline(false)
    await page.reload()
    await expect(club(page)).toHaveValue(String(B.id))
    await switchClub(page, A)
    await expect(main(page)).toContainText(search.invoice)
    await logout(page)
    await context.setOffline(true)
    await page.goBack()
    await render(page)
    await expect.soft(page.locator('body')).not.toContainText(search.invoice, { timeout: 1200 })
    await expect.soft(page.locator('#app-navigation')).toHaveCount(0, { timeout: 1200 })
    await checkHistory(page, search.invoice)
    await page.goForward()
    await render(page)
    await expect(page.locator('#app-navigation')).toHaveCount(0)
    await context.setOffline(false)
    await login(page, owner, password, '/feed')
    await openInvoice(page, search.invoice)
    await page.goBack()
    await expect(main(page)).not.toContainText(search.invoice)
    // A separate, unmodified tab must actually refresh after the account
    // changes. Only the original tab simulates a failed session probe.
    const regular = await context.newPage()
    regular.on('pageerror', e => errors.push(e.message))
    await regular.goto('/club-memberships?club_id=' + A.id + '&tab=invoices')
    await expect(main(regular)).toContainText(search.invoice)
    await page.route('**/session-status', route => route.abort())
    // The five-second notification refresh would also detect a new session.
    // Delay only these partial reads in the offline tab, never document GETs.
    let resume
    const suspended = new Promise(resolve => { resume = resolve })
    await page.route('**/feed*', async route => {
        if (route.request().headers()['x-inertia-partial-data']) await suspended
        await route.continue().catch(() => {})
    })
    // Replace the session independently of the app's local logout signal.
    const token = (await context.cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
    const ended = await context.request.post('/logout', {
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects: 0,
    })
    expect([302, 303]).toContain(ended.status())
    const other = await context.newPage()
    const check = regular.waitForResponse(r => new URL(r.url()).pathname === '/session-status' && r.status() === 204)
    const authorized = regular.waitForResponse(r => r.request().isNavigationRequest())
    await login(other, B.secondLogin, password, '/feed')
    await expect(other.locator('#app-navigation')).toBeAttached()
    await regular.bringToFront()
    await check
    await authorized
    await expect(regular.locator('body')).not.toContainText(search.invoice)
    await checkHistory(regular, search.invoice)
    await regular.close()
    await context.setOffline(true)
    await page.goForward()
    await render(page)
    await expect.soft(main(page)).not.toContainText(search.invoice, { timeout: 1200 })
    await checkHistory(page, search.invoice)
    await page.unroute('**/session-status')
    const fresh = page.waitForResponse(r => r.request().isNavigationRequest())
    await context.setOffline(false)
    await page.bringToFront()
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await fresh
    resume()
    await page.waitForLoadState('domcontentloaded')
    await expect(page.locator('body')).not.toContainText(search.invoice)
    await other.close()
    expect(errors).toEqual([])
})

test('T34-05 T34-10 | Speicher fällt während der Abmeldung und vor einer 401 aus', async ({ page, context, request, baseURL }, info) => {
    test.setTimeout(75000)
    const { login: owner, search, password } = await prepare(context, request, baseURL, info)
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    await page.addInitScript(() => { delete window.BroadcastChannel })
    await login(page, owner, password, '/feed', true)
    await openInvoice(page, search.invoice)
    expect(await page.evaluate(() => history.state.page instanceof ArrayBuffer)).toBe(true)
    await page.route('**/logout', async route => {
        await page.evaluate(denyStorage)
        await route.continue()
    }, { times: 1 })
    await logout(page)
    await expect(page.locator('#app-navigation')).toHaveCount(0)
    await context.setOffline(true)
    await page.goBack()
    await render(page)
    await expect(page.locator('body')).not.toContainText(search.invoice)
    await expect(page.locator('#app-navigation')).toHaveCount(0)
    await context.setOffline(false)
    await login(page, owner, password, '/feed')
    await expect(page.locator('#app-navigation')).toBeAttached()
    await page.evaluate(denyStorage)
    const token = (await context.cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
    const ended = await context.request.post('/logout', {
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects: 0,
    })
    expect([302, 303]).toContain(ended.status())
    const expired = page.waitForResponse(r => new URL(r.url()).pathname === '/session-status' && r.status() === 401)
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await expired
    await expect(page).toHaveURL(url => url.pathname === '/login')
    await expect(page.locator('#email')).toBeVisible()
    expect(errors).toEqual([])
})
