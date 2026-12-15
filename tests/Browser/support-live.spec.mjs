import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { login } from './bridge-session.mjs'
import { useApp, withFlutter } from './flutter-client.mjs'

const run = promisify(execFile)
const tickets = '/api/v1/support/tickets'
const button = (root, name) => root.getByRole('button', { name, exact: true })
const current = (tab, id) => tab.locator('#support-ticket-' + id)
const noOverflow = async tab => expect(await tab.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

test.beforeEach(async ({ baseURL, request }) => {
    test.setTimeout(155_000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
})

test('T39-01 Support and contact options are reachable from the account menu', async ({ browser, page, baseURL }, info) => {
    const accounts = info.project.name === 'desktop' ? ['sportler', 'verein', 'admin']
        : page.viewportSize().width < 768 ? ['kind', 'elternteil'] : ['trainer', 'sponsor']
    for (const name of accounts) await test.step(name, async () => {
        const tab = await account(browser, page, baseURL, name)
        try {
            await tab.goto('/settings?tab=design&locale=de')
            const side = tab.locator('#app-navigation')
            await expect(side).toBeAttached()
            if (page.viewportSize().width < 768) await tab.locator('button[aria-controls="app-navigation"]').click()
            for (const section of await side.locator('nav button[aria-expanded]').all()) {
                if (await section.getAttribute('aria-expanded') === 'false') await section.click()
            }
            const link = side.locator('nav a[href$="/support"]').first()
            await expect(link).toBeVisible()
            await link.click()
            await expect(tab).toHaveURL(url => url.pathname === '/support')
            await expect(tab.locator('#support-title')).toBeVisible()
            await expect(tab.locator('#support-privacy-title')).toBeVisible()
            await expect(tab.getByLabel('Betreff')).toBeVisible()
            await expect(tab.locator('#ticket-history-title')).toBeVisible()
            await noOverflow(tab)
        } finally {
            await tab.context().close()
        }
    })
})

async function checkDenied(tab, id) {
    // Use the signed-in page, including its first-party origin for Sanctum.
    expect(await tab.evaluate(async url => {
        const response = await window.axios.get(url, { validateStatus: () => true })
        return response.status
    }, tickets + '/' + id)).toBe(403)
}

async function account(browser, page, baseURL, name) {
    const session = await browser.newContext({ baseURL, viewport: page.viewportSize() })
    const tab = await session.newPage()
    tab.setDefaultTimeout(9_000)
    await login(tab, baseURL, name + '@airmius.test')
    return tab
}

async function setup(page, baseURL, fixture = 'seed-workspace') {
    page.setDefaultTimeout(9_000)
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', fixture])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs, login: username } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await login(page, baseURL, username + '@airmius.test')
    return clubs
}

async function form(tab, subject, club = null) {
    await tab.goto('/support?locale=de')
    const form = tab.locator('form').filter({ has: tab.getByRole('heading', { name: 'Neue Anfrage' }) })
    await form.getByLabel('Betreff').fill(subject)
    await form.getByLabel('Beschreibung').fill('Meine Testanfrage zum Trainingsbetrieb.')
    if (club) await form.locator('select').nth(2).selectOption(String(club.id))
    return form
}

async function create(tab, form) {
    const saved = tab.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === tickets)
    await button(form, 'Ticket senden').click()
    const result = await saved
    expect(result.status()).toBe(201)
    const { data } = await result.json()
    await expect(tab.getByText('Dein Ticket wurde sicher erstellt.', { exact: false })).toBeVisible()
    await expect(current(tab, data.id)).toBeVisible()
    return data.id
}

// Drop the confirmation after Laravel has committed, not before the POST.
async function loseFirstConfirmation(tab, path) {
    let saved
    await tab.route('**' + path, async route => {
        if (route.request().method() !== 'POST' || saved) return route.continue()
        const res = await route.fetch()
        expect(res.status()).toBe(201)
        saved = (await res.json()).data
        await route.abort()
    })
    return () => saved
}

test('T39-02 T39-03 T39-05 Private support tickets survive a missing confirmation without duplicates', async ({ browser, page, baseURL }) => {
    const { A, B } = await setup(page, baseURL)
    const tab = await account(browser, page, baseURL, A.memberLogin)
    const other = await account(browser, page, baseURL, B.memberLogin)
    try {
        const subject = 'Persönliche Frage ' + randomBytes(6).toString('hex')
        const fields = await form(tab, subject)
        const send = button(fields, 'Ticket senden')
        await fields.getByLabel('Betreff').fill('')
        await send.click()
        await expect(fields.getByLabel('Betreff')).toBeFocused()
        await fields.getByLabel('Betreff').fill(subject)
        await tab.getByLabel('Ausgeblendete Anfragen').check()
        const first = await loseFirstConfirmation(tab, tickets)
        await send.click()
        await expect(fields.getByRole('alert')).toContainText('Bestätigung fehlt')
        await expect(fields.getByLabel('Betreff')).toHaveValue(subject)
        const id = await create(tab, fields)
        expect(id).toBe(first().id)
        await expect(tab.getByLabel('Ausgeblendete Anfragen')).not.toBeChecked()
        await tab.reload()
        await expect(tab.getByRole('heading', { name: subject })).toHaveCount(1)
        const ticket = current(tab, id)
        await expect(ticket).toContainText('Offen')
        await button(ticket, 'Verlauf öffnen').click()
        await expect(ticket).toContainText('Meine Testanfrage zum Trainingsbetrieb.')
        await noOverflow(tab)
        await other.goto('/support?ticket=' + id)
        await expect(other.getByRole('alert').first()).toBeVisible()
        await expect(other.getByText(subject)).toHaveCount(0)
        await checkDenied(other, id)
        await page.goto('/support?tab=operations')
        await expect(page.getByRole('heading', { name: 'Support-Operationen' })).toBeVisible()
        await expect(page.getByText(subject)).toHaveCount(0)
    } finally {
        await tab.context().close()
        await other.context().close()
    }
})

test('T39-04 T39-06 Club reply opens exactly one conversation in the correct account', async ({ browser, page, baseURL }, info) => {
    const { A, B } = await setup(page, baseURL)
    const member = await account(browser, page, baseURL, A.memberLogin)
    const foreign = await account(browser, page, baseURL, 'verein-b')
    try {
        const key = randomBytes(16).toString('hex')
        const subject = 'Frage an den Verein ' + key
        const id = await create(member, await form(member, subject, A))
        await page.goto('/support?tab=operations')
        const card = current(page, id)
        await expect(card).toContainText(subject)
        const filter = page.locator('form').filter({ has: page.getByText('Arbeitsliste filtern') })
        const clubSelect = filter.locator('select').nth(3)
        await clubSelect.selectOption(String(B.id))
        await filter.locator('button[type=submit]').click()
        await expect(card).toHaveCount(0)
        await clubSelect.selectOption(String(A.id))
        await filter.locator('button[type=submit]').click()
        await expect(card).toContainText(subject)
        await button(card, 'Verlauf öffnen').click()
        const reply = 'Die Halle öffnet um acht Uhr.'
        await card.getByPlaceholder('Deine Antwort …').fill(reply)
        const posted = await loseFirstConfirmation(page, tickets + '/' + id + '/messages')
        await button(card, 'Antwort senden').click()
        await expect(card.getByRole('alert')).toContainText('Bestätigung fehlt')
        expect(posted().message.id).toBeGreaterThan(0)
        await button(card, 'Antwort senden').click()
        await expect(card.getByText(reply, { exact: true })).toHaveCount(1)
        await noOverflow(page)
        await member.goto('/notifications')
        const link = member.locator('main a[href$="/support?ticket=' + id + '"]')
        await expect(link).toHaveCount(1)
        await link.click()
        const mine = current(member, id)
        await expect(mine).toBeInViewport()
        await expect(mine.getByText(reply, { exact: true })).toHaveCount(1)
        await expect(mine).toContainText('Wartet auf deine Antwort')
        await expect(mine).toContainText('Anhänge sind in Support-Tickets derzeit nicht verfügbar.')
        await mine.getByPlaceholder('Deine Antwort …').fill('Danke für den Hinweis!')
        await button(mine, 'Antwort senden').click()
        await expect(mine).toContainText('In Bearbeitung')
        if (withFlutter && info.project.name === 'desktop') {
            await useApp(baseURL, key + ':' + id, 'verify', 'support', A.memberLogin + '@airmius.test')
        }
        await page.goto('/support?tab=operations&ticket=' + id)
        await expect(card.getByText('Danke für den Hinweis!', { exact: true })).toHaveCount(1)
        if (withFlutter && info.project.name === 'desktop') {
            await expect(card.getByText('Nachtrag aus der App', { exact: true })).toHaveCount(1)
        }
        await foreign.goto('/support?tab=operations&ticket=' + id)
        await expect(foreign.getByRole('heading', { name: 'Support-Operationen' })).toBeVisible()
        await expect(foreign.getByText(subject)).toHaveCount(0)
        await checkDenied(foreign, id)
    } finally {
        await member.context().close()
        await foreign.context().close()
    }
})

test('T39-07 Confidential reports reach only the safety inbox', async ({ browser, page, baseURL }) => {
    const { A } = await setup(page, baseURL, 'seed-support')
    const member = await account(browser, page, baseURL, A.memberLogin)
    const safety = await account(browser, page, baseURL, A.safetyLogin)
    try {
        const subject = 'Vertraulicher QA-Vorgang ' + randomBytes(6).toString('hex')
        const fields = await form(member, subject)
        await fields.locator('select').first().selectOption('safety')
        await expect(fields).toContainText('Sicherheitsmeldungen werden vertraulich behandelt')
        await button(fields, 'Ticket senden').click()
        await expect(fields).toContainText('betroffenen Verein')
        await fields.locator('select').nth(2).selectOption(String(A.id))
        const id = await create(member, fields)
        await page.goto('/support?tab=operations&ticket=' + id)
        await expect(page.getByRole('heading', { name: 'Support-Operationen' })).toBeVisible()
        await expect(page.getByText(subject)).toHaveCount(0)
        await checkDenied(page, id)
        await safety.goto('/support?tab=operations')
        await expect(safety.getByRole('heading', { name: 'Support-Operationen' })).toBeVisible()
        await expect(safety.getByText(subject)).toHaveCount(0)
        await safety.goto('/support?tab=operations&inbox=safety&ticket=' + id)
        const ticket = current(safety, id)
        await expect(ticket).toContainText(subject)
        await expect(ticket).toContainText('Meine Testanfrage zum Trainingsbetrieb.')
        await noOverflow(safety)
        await safety.goto('/notifications')
        await expect(safety.getByText(subject)).toHaveCount(0)
    } finally {
        await member.context().close()
        await safety.context().close()
    }
})
