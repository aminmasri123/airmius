import { execFile } from 'node:child_process'
import { createHash } from 'node:crypto'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, password, state, db
const email = role => 'qa-erasure-' + role + '-' + fixture.id + '@airmius.test'
const account = role => db.prepare('select id,email,city from users where id=?').get(fixture.accounts[role])
const post = role => db.prepare('select content from posts where id=? and user_id=?').get(fixture.posts[role], fixture.accounts[role])
const present = role => {
    expect(fixture.id).toMatch(/^[a-f0-9]{12}$/)
    expect(account(role)).toEqual({ id: fixture.accounts[role], email: email(role), city: 'Bonn' })
}
const access = async (request, role, expected = 200) => {
    const response = await request.get('/api/v1/me', {
        headers: { Authorization: 'Bearer ' + fixture.tokens[role], Accept: 'application/json', 'X-Airmius-QA-Account-Erasure': 'local' },
        maxRedirects: 0,
    })
    expect(response.status()).toBe(expected)
    if (expected === 200) expect((await response.json()).data.id).toBe(fixture.accounts[role])
}
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const secret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), new URL(page.url()).pathname.split('/')[1]).toBeLessThanOrEqual(1)
const prepare = async (page, baseURL) => {
    await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Account-Erasure': 'local' })
    await page.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
}
const fresh = async (browser, baseURL, info) => {
    const { viewport, isMobile, hasTouch } = info.project.use
    const page = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    await prepare(page, baseURL)
    return page
}
const mailbox = async (role, kind) => {
    const file = new URL(createHash('sha256').update(email(role)).digest('hex') + '.' + kind + '.erasure', state)
    let result
    await expect.poll(async () => {
        result = await readFile(file, 'utf8').catch(() => '')
        return Boolean(result)
    }, { message: 'Testpostfach ' + kind }).toBe(true)
    return result
}
const login = async (page, role, target = '/feed') => {
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(email(role))
    await secret(page.locator('#password'), password)
    await button(page.locator('form'), 'Anmelden').click()
    if (fixture.codes[role]) {
        await expect(page).toHaveURL(/two-factor-challenge/)
        await button(page, 'Wiederherstellungscode').click()
        const code = fixture.codes[role].shift()
        expect(Boolean(code)).toBe(true)
        await secret(page.locator('#recovery_code'), code)
        await page.locator('form button[type="submit"]').click()
        await expect(page).not.toHaveURL(/two-factor-challenge/)
        await page.goto('/user/confirm-password?locale=de')
        await secret(page.locator('#password'), password)
        await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
        await expect(page).not.toHaveURL(/confirm-password/)
    } else await expect(page).toHaveURL(/\/feed/)
    if (target !== '/feed') await page.goto(target)
    return page
}
test.beforeAll(async ({ request, baseURL }, info) => {
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-account-erasure',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ACCOUNT_ERASURE=')).slice('BROWSER_QA_ACCOUNT_ERASURE='.length))
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
    db = new DatabaseSync(file, { readOnly: true })
})
test.afterAll(() => db?.close())
test.beforeEach(async ({ page, baseURL }) => {
    test.setTimeout(160000)
    await prepare(page, baseURL)
})

const security = '/settings?tab=security'
const refused = async (page, role) => {
    const response = await page.request.get(security, { headers: { 'X-Airmius-QA-Account-Erasure': 'local' }, maxRedirects: 0 })
    expect(response.status()).toBe(302)
    expect(new URL(response.headers().location, page.url()).pathname).toBe('/login')
    const signIn = await fresh(page.context().browser(), test.info().project.use.baseURL, test.info())
    await signIn.goto('/login?locale=de')
    await button(signIn, 'Nur notwendige').click()
    page = signIn
    await page.locator('#email').fill(email(role))
    await secret(page.locator('#password'), password)
    const attempted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await button(page.locator('form'), 'Anmelden').click()
    await attempted
    await expect(page.locator('form')).toContainText(/Anmeldedaten|Zugangsdaten|Benutzerdaten|nicht korrekt|ungültig|nicht überein|credentials do not match/)
    await expect(page).toHaveURL(/\/login/)
    await signIn.close()
}
const removed = async (request, role) => {
    expect(account(role)).toBeUndefined()
    present('control')
    await access(request, role, 401)
    await access(request, 'control')
    for (const [table, column] of [['personal_access_tokens', 'tokenable_id'], ['sessions', 'user_id']]) {
        expect(db.prepare('select count(*) as n from ' + table + ' where ' + column + '=?').get(fixture.accounts[role]).n, table).toBe(0)
    }
}
test('T02-08 Persönliche Beiträge entfernen und Konto mit bisherigen Anmeldedaten wieder öffnen', async ({ browser, page, request, baseURL }, info) => {
    present('partial')
    await login(page, 'partial', '/settings?tab=privacy')
    await page.locator('a[href$="/settings/daten-loeschen"]').click()
    expect(post('partial').content).toContain(fixture.id)
    await page.locator('input[value="content"]').check()
    await secret(page.locator('#data-erasure-identity'), password)
    await button(page, 'Bestätigungscode senden').click()
    const code = await mailbox('partial', 'erase')
    await expect(page.locator('#data-erasure-identity')).toHaveValue('')
    const field = page.locator('#data-erasure-code')
    await field.fill('000000')
    await button(page, 'Ausgewählte Daten endgültig löschen').click()
    await expect(page.getByRole('alert').filter({ hasText: 'Der Code ist ungültig' }).first()).toBeVisible()
    expect(post('partial')).toBeDefined()
    await secret(field, code)
    await fits(page)
    const sent = page.waitForRequest(r => r.method() === 'POST' && new URL(r.url()).pathname === '/settings/daten-loeschen')
    await button(page, 'Ausgewählte Daten endgültig löschen').click()
    expect(await mailbox('partial', 'erased')).toBe('done')
    await expect(field).toBeHidden()
    expect(post('partial')).toBeUndefined()
    expect(post('control').content).toContain(fixture.id)
    present('partial')
    await access(request, 'partial')
    const again = await fresh(browser, baseURL, info)
    try {
        await login(again, 'partial', security)
        await expect(button(again, 'Konto löschen')).toBeVisible()
    } finally { await again.close() }
    expect(Object.keys((await sent).postDataJSON()).sort()).toEqual(['categories', 'code'])
})
test('T02-09 Vollständige Löschung sperrt Code, weitere Sitzung, App und erneute Anmeldung', async ({ browser, page, request, baseURL }, info) => {
    present('full')
    const other = await fresh(browser, baseURL, info)
    try {
        await login(other, 'full')
        await login(page, 'full', security)
        await access(request, 'full')
        await button(page, 'Konto löschen').click()
        await secret(page.locator('dialog input[type="password"]'), password)
        await button(page, 'Code senden').click()
        const code = await mailbox('full', 'delete')
        const input = page.locator('dialog input[autocomplete="one-time-code"]')
        await input.fill('000000')
        await button(page, 'Konto endgültig löschen').click()
        await expect(page.getByRole('dialog', { name: 'Konto löschen' })).toContainText('ungültig')
        present('full')
        await fits(page)
        await secret(input, code)
        await button(page, 'Konto endgültig löschen').click()
        await expect(page).toHaveURL(url => url.pathname === '/')
        expect(await mailbox('full', 'deleted')).toBe('done')
        await refused(other, 'full')
        await removed(request, 'full')
    } finally { await other.close() }
})
test('T33-06 Hinweis, gleichnamige Konten, verweigerte Selbstlöschung und gezielte Adminlöschung', async ({ browser, page, request, baseURL }, info) => {
    present('notice')
    await login(page, 'admin', '/admin/members?tab=inactivity&inactive_search=' + encodeURIComponent(email('notice')))
    const row = page.locator('tr').filter({ hasText: email('notice') })
    await button(row, '12M-Mail').click()
    await expect.poll(() => db.prepare("select recipient_email,status from mail_deliveries where recipient_id=? and mail_type='inactive_account.first'").all(fixture.accounts.notice))
        .toEqual([{ recipient_email: email('notice'), status: 'sent' }])
    const other = await fresh(browser, baseURL, info)
    try {
        await login(other, 'notice')
        await access(request, 'notice')
        await page.goto('/admin/members?search=' + fixture.id)
        const self = await page.evaluate(async id => (await window.axios.delete('/admin/members/' + id, { validateStatus: () => true })).status, fixture.accounts.admin)
        expect(self).toBe(403)
        present('admin')
        present('notice')
        await expect(button(page.locator('tr').filter({ hasText: email('admin') }), 'Löschen')).toHaveCount(0)
        await button(row, 'Löschen').click()
        const dialog = page.getByRole('dialog').filter({ has: page.locator('#delete-confirmation') })
        await expect(dialog).toContainText(email('notice'))
        await expect(dialog).not.toContainText(email('control'))
        await expect(button(dialog, 'delete')).toBeDisabled()
        await page.locator('#delete-confirmation').fill('delete')
        await fits(page)
        await button(page, 'delete').click()
        await expect.poll(() => account('notice')).toBeUndefined()
        await refused(other, 'notice')
        await removed(request, 'notice')
        present('admin')
    } finally { await other.close() }
})

test('T02-08 T37-12 Kinderprofil löschen, erneut vervollständigen und Freigabe prüfen', async ({ page, request }) => {
    present('child')
    await login(page, 'child', '/settings/daten-loeschen')
    const status = async () => {
        const response = await request.get('/api/v1/guardian/consent', {
            headers: { Authorization: 'Bearer ' + fixture.tokens.child, Accept: 'application/json', 'X-Airmius-QA-Account-Erasure': 'local' },
        })
        expect(response.status()).toBe(200)
        return (await response.json()).data
    }
    expect(await status()).toMatchObject({ required: true, status: 'approved' })
    await page.locator('input[value="profile"]').check()
    await secret(page.locator('#data-erasure-identity'), password)
    await button(page, 'Bestätigungscode senden').click()
    await secret(page.locator('#data-erasure-code'), await mailbox('child', 'erase'))
    await button(page, 'Ausgewählte Daten endgültig löschen').click()
    expect(await mailbox('child', 'erased')).toBe('done')
    await expect(page).toHaveURL(/profile-completion/)
    expect(account('child')).toMatchObject({ city: null, email: email('child') })
    expect(await status()).toMatchObject({ required: true, status: 'pending', guardian_email: null, privacy: { direct_messages_enabled: false } })
    await page.goto('/feed')
    await expect(page).toHaveURL(/profile-completion/)
    await page.locator('#first_name').fill('Jona')
    await page.locator('#last_name').fill('Test')
    await page.locator('#birth_date').fill('03.04.1990')
    await page.locator('#gender').selectOption('not_specified')
    await page.getByRole('combobox', { name: 'Land' }).selectOption('DE')
    const submit = page.locator('form button[type="submit"]')
    await submit.click()
    await expect(page.locator('form')).toContainText(/Geburtsdatum|birth date|Geburtsdatums/i)
    await expect(page).toHaveURL(/profile-completion/)
    expect(db.prepare('select birth_date from users where id=?').get(fixture.accounts.child).birth_date).toBeNull()
    await page.locator('#birth_date').fill('03.04.' + (new Date().getFullYear() - 13))
    await page.locator('#guardian_email').fill(email('control'))
    await submit.click()
    await expect(page).toHaveURL(/guardian-consent\/pending/)
    expect(await status()).toMatchObject({ required: true, status: 'pending', guardian_email: email('control') })
    await fits(page)
})
