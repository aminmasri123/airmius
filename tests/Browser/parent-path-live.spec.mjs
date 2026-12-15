import { execFile } from 'node:child_process'
import { createHash } from 'node:crypto'
import { readFile, realpath, writeFile } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, password, state, db
const email = role => 'qa-family-' + role + '-' + fixture.id + '@airmius.test'
const byEmail = role => db.prepare('select id,email_verified_at,first_name,birth_date,profile_visibility,guardian_email from users where email=?').all(email(role))
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const secret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), new URL(page.url()).pathname.split('/')[1]).toBeLessThanOrEqual(1)
const prepare = async (page, baseURL) => {
    await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Parent-Path': 'local' })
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
    const file = new URL(createHash('sha256').update(email(role)).digest('hex') + '.' + kind + '.parent-path', state)
    let result
    await expect.poll(async () => {
        result = await readFile(file, 'utf8').catch(() => '')
        return Boolean(result)
    }, { message: 'Testpostfach ' + kind }).toBe(true)
    return result
}
const follow = async (page, url) => {
    expect(new URL(url).origin).toBe(new URL(page.url()).origin)
    return page.goto(url)
}
const open = async (page, path) => {
    await page.goto(path)
    await button(page, 'Nur notwendige').click()
    await fits(page)
}
const login = async (page, role, pass = password) => {
    await page.locator('#email').fill(email(role))
    await secret(page.locator('#password'), pass)
    await button(page.locator('form'), 'Anmelden').click()
}
const start = async (page, role, path = '/feed') => {
    await open(page, '/login?redirect=' + encodeURIComponent(path))
    await login(page, role)
    await expect(page).toHaveURL(url => url.pathname + url.search === path, { timeout: 15000 })
}
const registration = async (page, role, day) => {
    await page.locator('#first_name').fill('Jona')
    await page.locator('#last_name').fill('Reise')
    await page.locator('#email').fill(email(role))
    await page.locator('#birth_date').fill(day)
    await page.locator('#gender').selectOption('not_specified')
    await page.getByRole('combobox', { name: 'Land' }).selectOption('DE')
    await secret(page.locator('#password'), password)
    await secret(page.locator('#password_confirmation'), password)
    await page.locator('#terms').check()
}
const register = page => button(page.locator('form'), 'Registrieren').click()

test.beforeAll(async ({ request, baseURL }, info) => {
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-parent-path',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_PARENT_PATH=')).split('=')[1])
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
    db = new DatabaseSync(file, { readOnly: true })
})
test.afterAll(() => db?.close())
test.beforeEach(async ({ page, baseURL }) => {
    test.setTimeout(160000)
    await prepare(page, baseURL)
})

const call = async (page, method, url, data, expected) => {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, url).toBe(expected)
    return response.data
}
const samples = {}
const status = async (page, expected) => {
    const result = await call(page, 'get', '/api/v1/guardian/consent', null, 200)
    expect(result).toMatchObject({
        required: true, status: expected, guardian_email: email('parent'),
        privacy: {
            profile_visibility: 'private', direct_message_privacy: 'friends',
            friend_request_privacy: 'friends', direct_messages_enabled: expected === 'approved',
        },
    })
    expect(result).not.toHaveProperty('guardian_consent_token')
    const user = await call(page, 'get', '/api/v1/me', null, 200)
    expect(user.id).toBe(childId())
    expect(user.roles).toContain(expected === 'approved' ? 'minor_player' : 'minor_pending_consent')
    expect(user).not.toHaveProperty('guardian_consent_token')
    if (process.env.AIRMIUS_QA_PARENT_SNAPSHOT === '1' && test.info().project.name === 'desktop') {
        const fields = ['id', 'role', 'roles', 'first_name', 'last_name', 'name', 'birth_date',
            'gender', 'country', 'email', 'email_verified', 'guardian_email']
        const consentFields = ['required', 'status', 'guardian_email', 'resend_available_in', 'privacy']
        const pick = (source, keys) => Object.fromEntries(keys.map(key => [key, source[key]]))
        samples[expected] = { user: pick(user, fields), consent: pick(result, consentFields) }
    }
}
const childId = () => byEmail('child')[0].id
const membership = club => db.prepare('select membership_status,role from club_user where club_id=? and user_id=?').all(club.id, childId())
const applications = club => db.prepare("select id,status,reviewed_by,applied_at from club_membership_requests where club_id=? and user_id=? and type='membership'").all(club.id, childId())
const visitRequests = (tab, club) => tab.goto('/club-memberships?club_id=' + club.id + '&tab=requests')
const apply = async (page, club) => {
    await page.goto('/clubs/' + club.id + '?locale=de')
    await button(page, 'Mitgliedschaft anfragen').click()
    for (const step of ['Personendaten', 'Kontaktdaten', 'Wohndaten', 'Weitere Angaben', 'Zahlung', 'Dokumente & Abschluss']) {
        await button(page, 'Weiter').click()
        await expect(page.getByRole('tab', { name: new RegExp('^' + step) })).toHaveAttribute('aria-selected', 'true')
        if (step === 'Wohndaten') {
            for (const [label, value] of [['Straße', 'Testweg'], ['Hausnummer', '1'], ['PLZ', '10115'], ['Stadt', 'Berlin']]) {
                await page.getByLabel(new RegExp('^' + label)).fill(value)
            }
        }
    }
    await page.getByLabel('Nachricht', { exact: true }).fill('Aufnahme ' + club.name)
    await page.locator('label').filter({ hasText: 'Datenschutz im Testverein' }).getByRole('checkbox').check()
    await button(page, 'Anfrage senden').click()
    await expect(page.getByText('Anfrage gesendet', { exact: true })).toBeVisible()
    await fits(page)
    expect(applications(club)).toHaveLength(1)
    expect(applications(club)[0].status).toBe('pending')
    expect(membership(club)).toHaveLength(0)
}

test('T37-12 Vom neuen Kinderkonto über die Elternfreigabe zur Aufnahme und zum Widerruf', async ({ page, browser, baseURL }, info) => {
    const { A, B } = fixture.clubs
    const parent = await fresh(browser, baseURL, info)
    const owner = await fresh(browser, baseURL, info)
    try {
        await open(page, '/register?locale=de')
        await registration(page, 'child', '10.05.2013')
        await page.locator('#guardian_email').fill(email('parent'))
        await register(page)
        await expect(page).toHaveURL(/guardian-consent\/pending/)
        await follow(page, await mailbox('child', 'verify'))
        expect(byEmail('child')).toHaveLength(1)
        expect(byEmail('child')[0].email_verified_at).toBeTruthy()
        await page.goto('/clubs/' + A.id)
        await expect(page).toHaveURL(/guardian-consent\/pending/)
        await expect(page.getByRole('heading', { name: 'Elternfreigabe ausstehend' })).toBeVisible()
        await status(page, 'pending')
        await call(page, 'post', '/api/v1/clubs/' + A.id + '/membership-requests', { type: 'membership' }, 403)
        expect(applications(A)).toHaveLength(0)
        await fits(page)

        const review = await mailbox('parent', 'review')
        expect(new URL(review).origin).toBe(baseURL)
        await parent.goto(review)
        const consent = parent.locator('.approve-form')
        await expect(parent.locator('body')).toContainText('Jona Reise')
        await consent.getByRole('checkbox').check()
        await consent.locator('button[type="submit"]').click()
        await expect(parent).toHaveURL(/\/login/)
        await status(page, 'approved')
        expect((await parent.request.get(review, { headers: { Accept: 'application/json' } })).status()).toBe(404)
        const refresh = button(page, 'Status aktualisieren')
        if (await refresh.isVisible()) await refresh.click()
        await expect(page).not.toHaveURL(/guardian-consent\/pending/)
        await apply(page, A)
        await apply(page, B)
        await start(owner, 'owner')
        await visitRequests(owner, A)
        const requestCard = club => owner.locator('article').filter({ hasText: 'Aufnahme ' + club.name })
        await expect(requestCard(A)).toHaveCount(1)
        await button(requestCard(A), 'Annehmen').click()
        await expect(requestCard(A)).toHaveCount(0)
        expect(applications(A)[0].status).toBe('approved')
        expect(membership(A)).toEqual([{ membership_status: 'active', role: 'member' }])
        await page.goto('/clubs/' + A.id)
        await expect(button(page, 'Mitgliedschaft anfragen')).toHaveCount(0)
        await call(page, 'get', '/api/v1/clubs/' + A.id, null, 200)
        const memberCard = '/api/v1/clubs/' + A.id + '/member-card'
        const card = await call(page, 'get', memberCard, null, 200)
        expect(card.member.membership_status).toBe('active')
        expect(card.member).not.toHaveProperty('guardian_email')
        const scan = expected => call(owner, 'post', memberCard + '/verify', { token: card.token.value }, expected)
        const verified = await scan(200)
        expect(verified.member.id).toBe(childId())
        await visitRequests(owner, B)
        await expect(button(requestCard(B), 'Annehmen')).toBeVisible()
        await fits(owner)

        await open(parent, '/eltern-login?locale=de')
        await parent.locator('#email').fill(email('parent'))
        await button(parent, 'Code anfordern').click()
        await expect(parent.locator('#code')).toBeVisible()
        await secret(parent.locator('#code'), await mailbox('parent', 'code'))
        await button(parent, 'Zugang öffnen').click()
        const child = parent.getByRole('article').filter({ hasText: 'Jona Reise' })
        await expect(child).toContainText('Zugestimmt')
        await child.getByRole('button', { name: /widerrufen/ }).click()
        await button(parent.getByRole('dialog').filter({ hasText: 'Jona Reise' }), 'Zustimmung widerrufen').click()
        await expect(child).toContainText('Widerrufen')
        await fits(parent)
        expect((await parent.request.get(review, { headers: { Accept: 'application/json' } })).status()).toBe(404)
        await status(page, 'revoked')
        await call(page, 'get', '/api/v1/clubs/' + A.id, null, 403)
        await call(page, 'get', memberCard, null, 403)
        await scan(422)
        await page.reload()
        await expect(page).toHaveURL(/guardian-consent\/pending/)
        await expect(page.getByRole('heading', { name: 'Elternfreigabe zurückgenommen' })).toBeVisible()
        await fits(page)
        expect(membership(A)).toEqual([{ membership_status: 'active', role: 'member' }])
        const waiting = applications(B)[0]
        const refusal = owner.waitForResponse(r => r.url().endsWith('/membership-requests/' + waiting.id + '/approve'))
        await button(requestCard(B), 'Annehmen').click()
        expect((await refusal).status()).toBe(422)
        await expect(owner.getByText(/Bis zur Zustimmung/).first()).toBeVisible()
        expect(applications(B)).toEqual([waiting])
        expect(membership(B)).toHaveLength(0)
        await call(owner, 'post', '/club-membership-requests/' + waiting.id + '/approve', {}, 422)
        expect(applications(B)).toEqual([waiting])
        expect(membership(B)).toHaveLength(0)
        if (samples.revoked) await writeFile(new URL('parent-path.json', state), JSON.stringify(samples))
    } finally { await owner.close(); await parent.close() }
})
