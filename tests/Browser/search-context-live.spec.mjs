import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const panel = page => page.getByRole('dialog', { name: 'Airmius durchsuchen' })
const term = page => panel(page).getByRole('searchbox')
const name = page => panel(page).getByRole('textbox', { name: 'Name der Ansicht' })
const open = page => page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
const saved = page => page.waitForResponse(r => r.request().method() === 'GET' && new URL(r.url()).pathname === '/saved-views')

async function login(page, login, password, first = false) {
    await page.goto('/login?redirect=%2Ffeed')
    if (first) await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(/\/feed$/, { timeout: 20000 })
}

async function switchClub(page, club) {
    const menu = page.locator('#app-navigation')
    await expect(menu).toBeAttached()
    if (!await menu.isVisible()) await page.locator('button[aria-controls="app-navigation"]').click()
    if (!await menu.locator('details[open]').count()) await menu.locator('summary').click()
    const changed = page.waitForResponse(r => r.request().method() === 'POST'
        && new URL(r.url()).pathname === '/workspaces/clubs/' + club.id)
    await menu.getByRole('button', { name: new RegExp(club.name) }).click()
    expect((await changed).status()).toBeLessThan(400)
    await expect(menu.locator('details[open]')).toHaveCount(0)
    await expect(menu.locator('summary')).toContainText(club.name)
}

async function save(page, title) {
    await button(panel(page), 'Ansicht speichern').click()
    await name(page).fill(title)
    await button(panel(page), 'Speichern').click()
    await expect(button(panel(page), title)).toBeVisible()
}

test('T34-05 | Globale Suche, Vereinswechsel, Verlauf und zweites Konto', async ({ page, context, request, baseURL }, info) => {
    test.setTimeout(110000)
    const isolated = baseURL === 'http://127.0.0.1:44913' && info.project.use.teamFixture === 'qa15-nutrition'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const root = new URL(isolated ? '../../tmp/qa15-nutrition/' : '../../tmp/browser-qa/', import.meta.url)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-nutrition/isolated33.mjs' : 'scripts/browser-qa.mjs', 'seed-search',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { login: owner, clubs: { A, B }, search } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', root), 'utf8'))
    await context.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
    const errors = []
    page.on('pageerror', e => errors.push(e.message))
    const ownerView = 'Rechnungsübersicht Leitung'
    const secret = 'Entwurf nur für die Leitung'
    const memberView = 'Ansicht des Mitglieds'
    // Keep one tab without cross-tab messaging to exercise the server fallback.
    await page.addInitScript(() => { delete window.BroadcastChannel })
    await login(page, owner, password, true)
    await switchClub(page, A)
    await open(page)
    await term(page).fill(search.invoice)
    const invoice = panel(page).getByRole('link').filter({ hasText: search.invoice })
    await expect(invoice).toBeVisible()
    await button(panel(page), 'Rechnung').click()
    await save(page, ownerView)
    await button(panel(page), 'Ansicht speichern').click()
    await name(page).fill(secret)
    await name(page).press('Escape')
    await switchClub(page, B)
    await open(page)
    await expect(button(panel(page), ownerView)).toBeVisible()
    await expect(term(page)).toHaveValue('')
    await expect(name(page)).toHaveCount(0)
    await term(page).fill(search.file)
    await expect(panel(page).getByRole('link').filter({ hasText: search.file })).toBeVisible()
    await button(panel(page), ownerView).click()
    await expect(invoice).toBeVisible()
    expect(new URL(await invoice.getAttribute('href'), baseURL).searchParams.get('club_id')).toBe(String(A.id))
    await invoice.click()
    await expect(page.getByText('Rechnung & Zahlungen', { exact: true })).toBeVisible()
    await expect(page.locator('dd').filter({ hasText: search.invoice }).first()).toBeVisible()
    await button(page.getByRole('dialog'), 'Schließen').click()
    await open(page)
    await expect(button(panel(page), ownerView)).toBeVisible()
    await page.goBack()
    await expect(panel(page)).toHaveCount(0)
    await expect(page).toHaveURL(/\/feed/)
    await open(page)
    await expect(button(panel(page), ownerView)).toBeVisible()
    await term(page).fill(search.file)
    await expect(panel(page).getByRole('link').filter({ hasText: search.file })).toBeVisible()
    await context.setOffline(true)
    await expect(panel(page)).toHaveCount(0)
    await open(page)
    await expect(page.getByText(secret, { exact: true })).toHaveCount(0)
    await expect(button(panel(page), ownerView)).toHaveCount(0)
    await expect(term(page)).toHaveValue('')
    expect(await page.evaluate(token =>
        [localStorage, sessionStorage].some(storage => JSON.stringify(storage).includes(token)), secret)).toBe(false)
    await page.keyboard.press('Escape')
    await context.setOffline(false)
    await open(page)
    await expect(button(panel(page), ownerView)).toBeVisible()

    // Hold a real search response after HTTP completed. Closing the overlay
    // must also invalidate results which have already passed the network layer.
    const delayed = await context.newPage()
    await delayed.goto('/feed')
    const originalList = saved(delayed)
    await open(delayed)
    const originalRequest = (await originalList).request()
    await expect(button(panel(delayed), ownerView)).toBeVisible()
    await delayed.evaluate(() => {
        window.axios.interceptors.response.use(response => {
            if (new URL(response.config.url, location.origin).pathname !== '/search') return response
            window.pendingTitles = response.data.results.map(row => row.title)
            return new Promise(resolve => { window.completeSearch = () => resolve(response) })
        })
    })
    await term(delayed).fill(search.file)
    await delayed.waitForFunction(title => window.pendingTitles?.includes(title), search.file)

    // Keep the stale tabs alive until the search endpoint itself has
    // rejected their requests. Normally the session check reloads them first.
    let release
    const gate = new Promise(resolve => { release = resolve })
    const holdPartial = async route => {
        if (route.request().headers()['x-inertia-partial-data']) await gate
        await route.continue().catch(() => {})
    }
    for (const stale of [page, delayed]) {
        await stale.route('**/feed*', holdPartial)
        await stale.route('**/session-status', async route => {
            await gate
            await route.continue().catch(() => {})
        })
    }
    await term(page).fill(search.invoice)
    await expect(invoice).toBeVisible()
    await button(panel(page), 'Ansicht speichern').click()
    await name(page).fill(secret)
    const token = (await context.cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
    const logout = await context.request.post('/logout', { headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects: 0 })
    expect([302, 303]).toContain(logout.status())
    const other = await context.newPage()
    try {
        await login(other, B.secondLogin, password)
        await expect(panel(delayed)).toHaveCount(0)
        await delayed.evaluate(() => window.completeSearch())
        await expect(panel(delayed)).toHaveCount(0)
        await open(other)
        await term(other).fill(B.team)
        await save(other, memberView)
        await page.bringToFront()
        const fresh = page.waitForResponse(r => r.request().isNavigationRequest() && new URL(r.url()).pathname === '/feed')
        const attempted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/saved-views')
        await button(panel(page), 'Speichern').click()
        const denied = await attempted
        expect(denied.status()).toBe(409)
        expect(denied.request().headers()['x-airmius-search-actor']).toMatch(/^\d+$/)
        expect((await fresh).status()).toBe(200)
        // The stale document is now covered until the server confirms the session.
        // Repeat its original request explicitly with the new session cookie.
        await expect(delayed.locator('[data-session-cover]')).toBeVisible()
        await expect(delayed.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ })).toBeHidden()
        const actor = originalRequest.headers()['x-airmius-search-actor']
        expect(actor).toMatch(/^\d+$/)
        const oldList = await delayed.request.get(originalRequest.url(), {
            headers: { Accept: 'application/json', 'X-Airmius-Search-Actor': actor }, maxRedirects: 0,
        })
        expect(oldList.status()).toBe(409)
    } finally {
        release()
    }
    await expect(panel(page)).toHaveCount(0)
    await delayed.close()
    await open(page)
    await expect(button(panel(page), memberView)).toBeVisible()
    await expect(button(panel(page), ownerView)).toHaveCount(0)
    await expect(name(page)).toHaveCount(0)
    await expect(button(panel(page), secret)).toHaveCount(0)
    await expect(term(page)).toHaveValue('')
    for (const q of [search.invoice, search.file]) {
        const done = page.waitForResponse(r => new URL(r.url()).pathname === '/search' && new URL(r.url()).searchParams.get('q') === q)
        await term(page).fill(q)
        expect((await (await done).json()).results).toEqual([])
        await expect(panel(page).getByText('Keine passenden Ergebnisse.')).toBeVisible()
    }
    await button(panel(page), memberView).click()
    await expect(term(page)).toHaveValue(B.team)
    const team = panel(page).getByRole('link').filter({ hasText: B.team })
    await expect(team).toBeVisible()
    const joined = page.waitForResponse(r => new URL(r.url()).pathname === '/teams/' + B.teamId + '/join-requests')
    await team.locator('..').getByRole('button').click()
    const submission = await joined
    expect(submission.status()).toBe(302)
    expect(submission.request().headers()['x-airmius-search-actor']).toMatch(/^\d+$/)
    await expect(panel(page)).toHaveCount(0)
    await open(page)
    await button(panel(page), memberView).click()
    await team.click()
    await expect(page.locator('main')).toContainText(B.team)
    await other.close()
    expect(errors).toEqual([])
})
