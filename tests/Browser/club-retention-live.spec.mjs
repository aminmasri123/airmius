import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect as baseExpect, test as base } from '@playwright/test'

const expect = baseExpect.configure({ timeout: 15000 })
const test = base.extend({ retentionFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })

async function accounts({ page, browser, baseURL, retentionFixture, request }, scenario) {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(retentionFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = retentionFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated23.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-retention'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_RETENTION=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + retentionFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const loginAs = async (tab,{login},path) => {
        await tab.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
        const consent = button(tab,'Nur notwendige')
        await tab.locator('#email').waitFor()
        if (await consent.isVisible()) await consent.click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        await tab.waitForURL(url => url.pathname === path.split('?')[0], {timeout: 26000})
        await expect(tab.locator('main')).toBeVisible()
    }
    const signIn = async (account, path) => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await loginAs(tab,account,path)
        return tab
    }
    try {
        await scenario({ ...fixture, signIn, password })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data, errors: result.data.errors }
    }, { method, url, data })
    expect(response.status, method + ' ' + url + ' ' + JSON.stringify(response.errors)).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

const main = page => page.locator('main')

const clubPath = club => '/clubs/' + club.id
const statusPath = club => clubPath(club) + '/deletion'
const settingsPath = club => clubPath(club) + '/settings/deletion'
const settings = (page, club) => main(page).locator('a[href$="' + settingsPath(club) + '"]')
const cancel = page => button(main(page), 'Antrag zurücknehmen')
const phrase = 'Ja, ich bin mir sicher'

async function enterSecret(input, secret) {
    await input.evaluate((field, value) => {
        field.value = value
        field.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

async function start(page, club, password, checkErrors = false) {
    const identity = page.locator('#club-deletion-identity')
    const send = button(main(page), 'E-Mail-Code anfordern')
    await expect(identity).toBeVisible()
    await expect(main(page)).toContainText('30-tägige Bedenkzeit')
    if (checkErrors) {
        await expect(send).toBeDisabled()
        await identity.fill('falsch')
        const rejected = submitted(page, 'POST', statusPath(club) + '-code')
        await send.click()
        expect((await rejected).status()).toBe(422)
        await expect(main(page)).toContainText('nicht korrekt')
        await expect(page.locator('#club-deletion-code')).toHaveCount(0)
    }
    await enterSecret(identity, password)
    const sending = submitted(page, 'POST', statusPath(club) + '-code')
    await send.click()
    const response = await sending
    expect(response.status()).toBe(200)
    const code = response.headers()['x-airmius-qa-test-code']
    expect(/^\d{6}$/.test(code)).toBe(true)
    const submit = button(main(page), 'Löschung beantragen')
    const otp = page.locator('#club-deletion-code')
    const text = page.locator('#club-deletion-phrase')
    await expect(otp).toBeVisible()
    await expect(main(page)).toContainText('Der neueste Code ist 15 Minuten gültig')
    await expect(identity).toHaveValue('')
    await expect(main(page)).toContainText(phrase)
    await fits(page)
    if (checkErrors) {
        await otp.fill('000000')
        await expect(submit).toBeDisabled()
        await text.fill('falsch')
        await expect(submit).toBeDisabled()
        await text.fill(phrase)
        const rejected = submitted(page, 'POST', statusPath(club))
        await submit.click()
        expect((await rejected).status()).toBe(422)
        await expect(main(page)).toContainText('ungültig')
        expect((await api(page, 'get', '/api/v1' + statusPath(club))).requested_at).toBeNull()
    }
    await text.fill(phrase)
    await enterSecret(otp, code)
    const applying = submitted(page, 'POST', statusPath(club))
    await submit.click()
    const result = await applying
    expect(result.status()).toBe(202)
    await expect(cancel(page)).toBeVisible()
    await expect(otp).toHaveCount(0)
    await fits(page)
    return (await result.json()).data
}

async function undo(page, club) {
    const cancelling = submitted(page, 'DELETE', statusPath(club))
    await cancel(page).click()
    expect((await cancelling).status()).toBe(200)
    await expect(page.locator('#club-deletion-identity')).toBeVisible()
    await expect(page.locator('#club-deletion-code')).toHaveCount(0)
    const state = await api(page, 'get', '/api/v1' + statusPath(club))
    expect(state.requested_at).toBeNull()
    expect(state.scheduled_at).toBeNull()
    expect(state.can_request).toBe(true)
}

function fullPeriod(state) {
    expect(state.blocked).toBe(false)
    expect(Math.abs(Date.parse(state.scheduled_at) - Date.parse(state.requested_at) - 30 * 86400000)).toBeLessThanOrEqual(1000)
}

test('T28-01 T28-03 T28-05 T28-06 | Profil, Bestätigung, Frist, Wiederholung, neuer Antrag', async ({page, browser, baseURL, retentionFixture, request}) => {
    await accounts({page, browser, baseURL, retentionFixture, request}, async ({owner, signIn, password, A}) => {
        await signIn(owner, clubPath(A))
        await settings(page, A).click()
        await page.waitForURL(url => url.pathname === settingsPath(A), {timeout: 26000})
        const state = await start(page, A, password, true)
        fullPeriod(state)
        const date = await page.evaluate(value => new Intl.DateTimeFormat('de', {
            dateStyle: 'long', timeStyle: 'short',
        }).format(new Date(value)), state.scheduled_at)
        await expect(main(page)).toContainText('Frühester Löschtermin · ' + date)
        await page.reload()
        await expect(main(page)).toContainText('Frühester Löschtermin · ' + date)
        const replay = await api(page, 'post', statusPath(A), { confirmation: phrase, code: '000000' }, 202)
        expect(replay.scheduled_at).toBe(state.scheduled_at)
        expect(replay.requested_at).toBe(state.requested_at)
        await undo(page, A)
        const fresh = await start(page, A, password)
        fullPeriod(fresh)
        expect(Date.parse(fresh.requested_at)).toBeGreaterThan(Date.parse(state.requested_at))
        await undo(page, A)
    })
})

test('T28-07 | Finanzunterlagen sperren die Terminierung und erlauben die Rücknahme', async ({page, browser, baseURL, retentionFixture, request}) => {
    await accounts({page, browser, baseURL, retentionFixture, request}, async ({owner, signIn, password, A, B}) => {
        await signIn(owner, settingsPath(B))
        await expect(main(page)).toContainText('Aktueller Finanzexport erforderlich')
        const state = await start(page, B, password)
        expect(state.blocked).toBe(true)
        expect(state.scheduled_at).toBeNull()
        await page.reload()
        await expect(main(page)).toContainText('Löschtermin steht noch aus')
        await expect(main(page)).toContainText('Sichere die aktuellen Finanzdaten und Belege')
        await expect(main(page).getByRole('link',{ name: 'Finanzdaten und Belege herunterladen' })).toHaveAttribute('href', new RegExp(settingsPath(B) + '/financial-export$'))
        await expect(main(page)).not.toContainText('Frühester Löschtermin')
        const overview = await api(page, 'get', '/api/v1' + clubPath(B))
        expect(overview.deletion_requested_at).toBe(state.requested_at)
        expect(overview.deletion_scheduled_at).toBeNull()
        const other = await api(page, 'get', '/api/v1' + statusPath(A))
        expect(other.requested_at).toBeNull()
        expect(other.has_financial_records).toBe(false)
        await undo(page, B)
        expect((await api(page, 'get', '/api/v1' + clubPath(B))).deletion_requested_at).toBeNull()
        await expect(main(page)).toContainText('Aktueller Finanzexport erforderlich')
    })
})

async function notice(page, club, title, body) {
    await page.goto('/notifications')
    const row = main(page).locator('[data-notification-id]').filter({ hasText: club.name }).filter({ hasText: title })
    await expect(row).toHaveCount(1)
    await expect(row).toContainText(body)
    const link = row.getByRole('link', {name:'Öffnen'})
    await expect(link).toHaveAttribute('href', new RegExp(clubPath(club) + '$'))
    await fits(page)
    await link.click()
    await page.waitForURL(url => url.pathname === clubPath(club))
    await expect(main(page)).toContainText(club.name)
}

test('T28-02 T28-04 T37-13 | Besitzer, Vorstand, abgelaufenes Amt und Rücknahme', async ({page, browser, baseURL, retentionFixture, request}) => {
    await accounts({page, browser, baseURL, retentionFixture, request}, async ({owner, board, former, signIn, password, A}) => {
        await signIn(owner, settingsPath(A))
        const admin = await signIn(board, clubPath(A))
        await expect(main(admin)).toContainText(A.name)
        await expect(settings(admin, A)).toHaveCount(0)
        await api(admin, 'get', '/api/v1' + statusPath(A), undefined, 403)
        await api(admin, 'post', statusPath(A) + '-code', { identity: 'test' }, 403)
        await api(admin, 'post', statusPath(A), { confirmation: phrase, code: '000000' }, 403)
        const state = await start(page, A, password)
        fullPeriod(state)
        await api(page, 'post', statusPath(A) + '-code', { identity: password }, 422)
        await api(admin, 'delete', '/api/v1' + statusPath(A), undefined, 403)
        const date = new Date(state.scheduled_at).toISOString().slice(0,16).replace('T', ' ') + ' UTC'
        await notice(admin, A, 'Vereinslöschung vorgemerkt', date)
        await expect(settings(admin, A)).toHaveCount(0)
        const inactive = await signIn(former, '/notifications')
        await expect(main(inactive)).not.toContainText(A.name)
        await notice(page, A, 'Vereinslöschung vorgemerkt', date)
        await settings(page, A).click()
        await undo(page, A)
        await notice(admin, A, 'Vereinslöschung zurückgenommen', 'bleiben erhalten')
        await notice(page, A, 'Vereinslöschung zurückgenommen', 'bleiben erhalten')
        await inactive.reload()
        await expect(main(inactive)).not.toContainText(A.name)
    })
})
