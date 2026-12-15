import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { DatabaseSync } from 'node:sqlite'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const response = (page, method, path) => page.waitForResponse(r => r.request().method() === method && new URL(r.url()).pathname === path)
async function capture(page, locator, title) {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function send(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: path, data, validateStatus: () => true })
        return { status: res.status, data: res.data, errors: res.data?.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}
const api = async (page, method, path, data, status) => (await send(page, method, '/api/v1' + path, data, status))?.data
async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    adminCareFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, adminCareFixture }, use, testInfo) => {
        test.setTimeout(300000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + adminCareFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = adminCareFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + adminCareFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-admin'])
        const prefix = 'BROWSER_QA_ADMIN='
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        const contexts = []
        const login = async role => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            page.setDefaultNavigationTimeout(35000)
            await page.goto('/login?redirect=%2Ffeed', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill('qa-admin-' + role + '-' + fixture.id + '@airmius.test')
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            if (role === 'admin') {
                await expect(page).toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
                await fillSecret(page, '#recovery_code', fixture.codes.admin[0])
                await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
                await expect(page).not.toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.goto('/user/confirm-password?locale=de')
                await fillSecret(page, '#password', password)
                await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
                await expect(page).not.toHaveURL(/\/user\/confirm-password/, { timeout: 20000 })
            } else {
                await expect(page).toHaveURL(/\/feed(?:[/?]|$)/, { timeout: 20000 })
            }
            return page
        }
        try {
            await use({ login, ...fixture, state: resolve("tmp", adminCareFixture) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})


async function flutter(baseURL, sessions, ticket, decide) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const args = [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--concurrency=1', '--reporter', 'expanded',
        'test_qa/admin_care_bridge_test.dart']
    const result = await promisify(execFile)(dart, args, {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 110000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: sessions.state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: sessions.state, QA_ADMIN_TICKET: String(ticket),
            QA_ADMIN_KEY: sessions.id, QA_ADMIN_DECIDE: decide ? '1' : '0',
            QA_ADMIN_RECOVERY: sessions.codes.admin[1],
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').replaceAll(sessions.codes.admin[1], '[code]').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

async function moderation({ author, other, admin, key }, sessions, ticket, baseURL) {
    await author.goto('/feed')
    const title = 'QA Trainingsrunde ' + key
    const note = 'QA Vertraulich ' + key
    const reason = 'QA Entscheidung zur Trainingsrunde ' + key
    const appeal = 'QA Bitte nochmals prüfen ' + key
    const decision = 'QA Beitrag wieder sichtbar ' + key
    const feed = page => page.getByRole('article').filter({ hasText: title })
    await author.getByRole('button', { name: /Was gibt es Neues/ }).click()
    const composer = author.locator('form').filter({ has: author.getByPlaceholder('Was gibt es Neues?') })
    await composer.getByPlaceholder('Was gibt es Neues?').fill(title)
    await composer.getByRole('button', { name: /Zielgruppe/ }).click()
    await composer.getByRole('combobox').first().selectOption('public')
    await button(composer, 'Posten').click()
    await expect(feed(author)).toBeVisible()
    await other.goto('/feed')
    await button(feed(other), 'Beitrag melden').click()
    const report = other.locator('form').filter({ has: button(other, 'Meldung senden') })
    await report.locator('textarea').fill(note)
    const sent = response(other, 'POST', '/reports')
    await button(report, 'Meldung senden').click()
    expect([302, 303]).toContain((await sent).status())
    await expect(report).toBeHidden()
    expect((await other.request.get('/admin/moderation', { maxRedirects: 0 })).status()).toBe(403)
    await admin.goto('/admin/moderation')
    const metric = admin.getByText('Offene Meldungen', { exact: true })
    await expect(metric).toBeVisible()
    expect(await metric.evaluate(label => label.clientHeight / parseFloat(getComputedStyle(label).lineHeight))).toBeLessThanOrEqual(3)
    const card = admin.locator('article').filter({ hasText: note })
    await expect(card).toContainText(title)
    await expect(card).toContainText('Sonstiges')
    await expect(card).toContainText('Offen')
    const field = card.locator('[id^="report-reason-"]')
    const id = Number((await field.getAttribute('id')).split('-').at(-1))
    expect(id).toBeGreaterThan(0)
    await field.fill(reason)
    await capture(admin, field, 'review-report')
    await button(card, 'Inhalt entfernen').click()
    await expect(admin.getByText(/kann Einspruch einlegen/)).toBeVisible()
    await button(admin, 'Abbrechen').last().click()
    await expect(field).toHaveValue(reason)
    await button(card, 'Inhalt entfernen').click()
    await button(admin, 'Beitrag ausblenden').click()
    await expect(field).toBeHidden()
    await expect(card).toContainText(reason)
    await other.reload()
    await expect(feed(other)).toHaveCount(0)
    const decisionPath = '/reports/' + id + '/decision'
    await author.goto('/notifications')
    const notice = author.locator('main a[href$="' + decisionPath + '"]')
    await expect(notice).toHaveCount(1)
    await notice.click()
    await expect(author.locator('main')).toContainText(reason)
    await expect(author.locator('main')).not.toContainText(note)
    await author.locator('#appeal-reason').fill(appeal)
    await button(author, 'Einspruch einreichen').click()
    await expect(author.getByText('Einspruch in Prüfung')).toBeVisible()
    await expect(author.locator('#appeal-reason')).toHaveCount(0)
    await admin.reload()
    await expect(card).toContainText(appeal)
    const submit = button(card, 'Einspruch annehmen')
    await expect(submit).toBeDisabled()
    await card.locator('#appeal-decision-' + id).fill(decision)
    await capture(admin, submit, 'appeal')
    const app = process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1'
    const decideInApp = app && admin.viewportSize().width === 768
    if (app) await flutter(baseURL, sessions, ticket, decideInApp)
    if (decideInApp) await admin.reload()
    else await submit.click()
    await expect(card).toContainText('Einspruch angenommen')
    await author.reload()
    await expect(author.locator('main')).toContainText(decision)
    await expect(author.locator('main')).not.toContainText(note)
    await other.reload()
    await expect(feed(other)).toBeVisible()
    await capture(author, author.locator('main'), 'restored')
    await author.goto('/notifications')
    await expect(notice).toHaveCount(2)
    return id
}

async function support({ author, other, admin, key }, sessions) {
    const tickets = '/api/v1/support/tickets'
    const title = 'QA Trainingskalender ' + key
    const reply = 'QA Antwort zum Kalender ' + key
    await author.goto('/support?locale=de')
    const form = author.locator('form').filter({ has: author.getByRole('heading', { name: 'Neue Anfrage' }) })
    await form.getByLabel('Betreff').fill(title)
    await form.getByLabel('Beschreibung').fill('Meine Testanfrage zum Trainingskalender.')
    const created = response(author, 'POST', tickets)
    await button(form, 'Ticket senden').click()
    const res = await created
    expect(res.status()).toBe(201)
    const { data: { id } } = await res.json()
    await admin.goto('/support?tab=operations')
    const card = admin.locator('#support-ticket-' + id)
    await expect(card).toContainText(title)
    await button(card, 'Verlauf öffnen').click()
    await card.getByPlaceholder('Deine Antwort …').fill(reply)
    await button(card, 'Antwort senden').click()
    await expect(card.getByText(reply, { exact: true })).toHaveCount(1)
    await capture(admin, card, 'support-replied')
    await author.goto('/notifications')
    const link = author.locator('main a[href$="/support?ticket=' + id + '"]')
    await expect(link).toHaveCount(1)
    await link.click()
    const mine = author.locator('#support-ticket-' + id)
    await expect(mine).toContainText('Wartet auf deine Antwort')
    await expect(mine.getByText(reply, { exact: true })).toHaveCount(1)
    await capture(author, mine, 'support-received')
    await other.goto('/notifications')
    await expect(other.locator('main a[href$="/support?ticket=' + id + '"]')).toHaveCount(0)
    await send(other, 'get', tickets + '/' + id, undefined, 403)
    await send(other, 'post', tickets + '/' + id + '/messages', { message: 'Nicht zugelassen' }, 403)
    await api(other, 'get', '/admin/mail', undefined, 403)
    await admin.goto('/admin/mail-center')
    const testMail = button(admin, 'Testmail').first()
    await expect(testMail).toBeVisible()
    await capture(admin, testMail, 'mail')
    const confirm = admin.waitForResponse(r => r.request().method() === 'POST'
        && new URL(r.url()).pathname.endsWith('/test'))
    await testMail.click()
    expect([302, 303]).toContain((await confirm).status())
    const db = new DatabaseSync(join(sessions.state, 'airmius.sqlite'), { readOnly: true })
    try {
        const rows = db.prepare('select action, "after" as result from mail_sender_audits where actor_id=?').all(sessions.accounts.admin)
        expect(rows).toHaveLength(1)
        expect(rows[0].action).toBe('sender.test_sent')
        expect(JSON.parse(rows[0].result).test_recipient).toBe('qa-admin-admin-' + key + '@airmius.test')
    } finally { db.close() }
    return id
}

async function settings({ admin, other, key }) {
    expect((await other.request.get('/admin/settings', { maxRedirects: 0 })).status()).toBe(403)
    await send(other, 'put', '/admin/settings', { maintenance_title: 'Nicht zugelassen' }, 403)
    await api(other, 'get', '/admin/system', undefined, 403)
    await api(other, 'put', '/admin/system/settings', {}, 403)
    await admin.goto('/admin/settings')
    const title = admin.locator('#maintenance_title')
    const message = admin.locator('#maintenance_message')
    const form = admin.locator('form').filter({ has: title })
    const sendSettings = async () => {
        const save = response(admin, 'POST', '/admin/settings')
        await form.locator('button[type="submit"]').click()
        expect([302, 303]).toContain((await save).status())
    }
    const before = (await api(admin, 'get', '/admin/system')).settings.maintenance
    expect(before.enabled).toBe(false)
    const updated = 'QA Wartungsplan ' + key
    const text = 'QA Nur Vorschau ' + key
    const date = form.getByPlaceholder('2026-11-05T10:00:00+01:00')
    const originalDate = await date.inputValue()
    await title.fill(updated)
    await message.fill(text)
    await date.fill('kein-datum')
    await sendSettings()
    await expect(date.locator('xpath=following-sibling::*[1][self::p]')).toBeVisible()
    await expect.poll(async () => (await api(admin, 'get', '/admin/system')).settings.maintenance.title).toBe(before.title)
    await date.fill(originalDate)
    await sendSettings()
    await expect.poll(async () => (await api(admin, 'get', '/admin/system')).settings.maintenance.title).toBe(updated)
    await admin.reload()
    await expect(title).toHaveValue(updated)
    await expect(message).toHaveValue(text)
    await expect(admin.getByText(updated, { exact: true })).toBeVisible()
    await capture(admin, title, 'settings')
    return { before, sendSettings, title, message }
}

test('T33-09 T33-17 T33-20 Moderation, Support und Administration', async ({ sessions, baseURL }) => {
    const people = {
        author: await sessions.login('player'), other: await sessions.login('target'),
        admin: await sessions.login('admin'), key: sessions.id,
    }
    const ticket = await support(people, sessions)
    const snapshot = await settings(people)
    try {
        await moderation(people, sessions, ticket, baseURL)
    } finally {
        await people.admin.goto('/admin/settings')
        await snapshot.title.fill(snapshot.before.title)
        await snapshot.message.fill(snapshot.before.message)
        await snapshot.sendSettings()
        await expect.poll(async () => (await api(people.admin, 'get', '/admin/system')).settings.maintenance)
            .toMatchObject({ title: snapshot.before.title, message: snapshot.before.message, enabled: false })
    }
})
