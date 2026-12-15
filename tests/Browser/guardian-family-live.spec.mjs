import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { randomBytes } from 'node:crypto'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { readFile, realpath } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

async function local(page, baseURL) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
}

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const portal = '/eltern/kinder'
const card = (page, child) => page.getByRole('article').filter({ hasText: child.name })

async function login(page, baseURL, email, password, path = portal) {
    await local(page, baseURL)
    await page.goto('/login?redirect=' + encodeURIComponent(path))
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(email)
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).toHaveURL(new URL(path, baseURL).href, { timeout: 20000 })
}

async function setup(request, baseURL) {
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = 'scripts/browser-qa.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-pdf-qa-family'], { timeout: 20000 })
    const family = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_FAMILY=')).split('=')[1])
    expect(family.guardian_email).toMatch(/^qa-eltern-[0-9a-f]{10}@airmius\.test$/)
    const state = new URL('../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    return { ...family, password, file }
}

async function api(page, method, url, data, status = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, url).toBe(status)
    return response.data
}

async function decision(page, child, action, confirm, expected) {
    const item = card(page, child)
    await item.getByRole('button', { name: action }).click()
    const modal = page.getByRole('dialog').filter({ hasText: child.name })
    await button(modal, confirm).click()
    await expect(modal).toBeHidden()
    await expect(item).toContainText(expected)
}

test('T32-02/03/04/08 – zwei Familien, getrennte Zustimmungen, Widerruf, alte Links und Altersgrenze', async ({ browser, page, request, baseURL }, testInfo) => {
    test.setTimeout(120000)
    const one = await setup(request, baseURL)
    const two = await setup(request, baseURL)
    const { A, B } = one.children
    const db = new DatabaseSync(one.file)
    const token = randomBytes(32).toString('hex')
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const other = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        for (const child of [A, B]) {
            const result = db.prepare("UPDATE users SET guardian_consent_at = NULL, guardian_consent_requested_at = CURRENT_TIMESTAMP, guardian_consent_token = ? WHERE id = ? AND guardian_email = ? AND email LIKE 'qa-kind-%@airmius.test'")
                .run(child === A ? token : randomBytes(32).toString('hex'), child.id, one.guardian_email)
            expect(result.changes).toBe(1)
        }
        await login(page, baseURL, one.guardian_email, one.password)
        await login(other, baseURL, two.guardian_email, two.password)
        for (const own of [A, B]) {
            await expect(card(page, own)).toBeVisible()
            await expect(card(other, own)).toHaveCount(0)
        }
        await expect(card(other, two.children.A)).toBeVisible()
        await expect(card(page, two.children.A)).toHaveCount(0)
        await api(other, 'put', portal + '/' + A.id + '/zustimmen', {}, 422)
        const link = '/guardian-consent/' + token
        expect((await page.request.get(link)).status()).toBe(200)
        expect((await other.request.get(link, { headers: { Accept: 'application/json' } })).status()).toBe(403)
        const chat = status => api(other, 'post', '/api/v1/chat/conversations', {
            type: 'direct', participant_ids: [A.id], message: 'QA Training',
        }, status)
        await chat(403)
        await decision(page, A, /erneut erteilen/, 'Zustimmen', /Zugestimmt/)
        await chat(403)
        const adult = db.prepare('SELECT id FROM users WHERE email = ?').get(two.guardian_email)
        const friendship = db.prepare('INSERT INTO friendships (user_id, friend_id, created_at, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
        friendship.run(adult.id, A.id)
        friendship.run(A.id, adult.id)
        await chat(201)
        await decision(page, B, 'Ablehnen', 'Ablehnen', /Abgelehnt/)
        await page.reload()
        await expect(card(page, A)).toContainText('Zugestimmt')
        await expect(card(page, B)).toContainText('Abgelehnt')
        await decision(page, A, /widerrufen/, 'Zustimmung widerrufen', /Widerrufen/)
        await chat(403)
        expect((await page.request.get(link, { headers: { Accept: 'application/json' } })).status()).toBe(404)
        const state = id => db.prepare('SELECT guardian_consent_at, guardian_consent_revoked_at, guardian_consent_rejected_at FROM users WHERE id = ?').get(id)
        expect(state(A.id).guardian_consent_revoked_at).toBeTruthy()
        expect(state(B.id).guardian_consent_rejected_at).toBeTruthy()
        expect(state(A.id).guardian_consent_at).toBeNull()
        const change = db.prepare("UPDATE users SET birth_date = date('now', '-16 years') WHERE id = ? AND guardian_email = ?")
        expect(change.run(A.id, one.guardian_email).changes).toBe(1)
        await page.reload()
        await expect(card(page, B)).toBeVisible()
        await expect(card(page, A)).toHaveCount(0)
        await api(page, 'put', portal + '/' + A.id + '/zustimmen', {}, 422)
        await api(page, 'get', '/api/v1/guardian/children/' + A.id, null, 404)
    } finally {
        db.close()
        await other.close()
    }
})

test('T32-01/06 – falscher und abgelaufener Code, Elternkonto mit genau zwei vorhandenen Kindern', async ({ page, request, baseURL }) => {
    test.setTimeout(120000)
    const family = await setup(request, baseURL)
    const db = new DatabaseSync(family.file)
    const suffix = randomBytes(5).toString('hex')
    const email = 'qa-parent-' + suffix + '@airmius.test'
    const ids = []
    const names = ['QA Kind A ' + suffix, 'QA Kind B ' + suffix]
    try {
        for (const [index, name] of names.entries()) {
            const created = db.prepare("INSERT INTO users (name, email, birth_date, guardian_email, password, created_at, updated_at) SELECT ?, ?, birth_date, ?, password, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM users WHERE id = ? AND guardian_email = ?")
                .run(name, 'qa-new-child-' + index + '-' + suffix + '@airmius.test', email, family.children.A.id, family.guardian_email)
            expect(created.changes).toBe(1)
            ids.push(created.lastInsertRowid)
        }
        await local(page, baseURL)
        await page.goto('/eltern-login')
        await button(page, 'Nur notwendige').click()
        await page.locator('#email').fill(email)
        await button(page, 'Code anfordern').click()
        await expect(page.locator('#code')).toBeVisible()
        const submit = async code => {
            await page.locator('#code').fill(code)
            await button(page, 'Zugang öffnen').click()
        }
        await submit('000000')
        await expect(page.getByText('Der Code ist ungültig oder abgelaufen.').first()).toBeVisible()
        // The isolated mailer delivers nothing. Supply a known code only for this fresh test address.
        const { stdout } = await promisify(execFile)('php', ['-n', '-r', 'echo password_hash("642871", PASSWORD_BCRYPT, ["cost"=>4]);'])
        const update = db.prepare("UPDATE guardian_access_codes SET code_hash = ?, expires_at = datetime('now', ?) WHERE email = ? AND used_at IS NULL")
        expect(update.run(stdout, '-1 day', email).changes).toBe(1)
        await submit('642871')
        await expect(page.locator('#code')).toBeEnabled()
        await expect(page.getByText('Der Code ist ungültig oder abgelaufen.').first()).toBeVisible()
        expect(update.run(stdout, '+15 minutes', email).changes).toBe(1)
        await submit('642871')
        await expect(page).toHaveURL(new URL(portal, baseURL).href)
        expect(db.prepare('SELECT used_at FROM guardian_access_codes WHERE email = ?').get(email).used_at).toBeTruthy()
        for (const name of names) await expect(page.getByText(name, { exact: true })).toBeVisible()
        await page.getByRole('link', { name: 'Elternkonto erstellen' }).click()
        await page.locator('#first_name').fill('QA')
        await page.locator('#last_name').fill('Elternteil')
        await page.locator('#birth_date').fill('1989-04-04')
        await page.locator('#country').selectOption('DE')
        const newPassword = 'Qa!8' + randomBytes(12).toString('hex')
        for (const field of ['#password', '#password_confirmation']) {
            await page.locator(field).evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, newPassword)
        }
        await button(page, 'Elternkonto erstellen').click()
        await expect(page).toHaveURL(/\/login(?:\?|$)/)
        const owner = db.prepare('SELECT id, email_verified_at FROM users WHERE email = ?').get(email)
        expect(owner.email_verified_at).toBeTruthy()
        const linked = db.prepare('SELECT id FROM users WHERE guardian_user_id = ? ORDER BY id').all(owner.id)
        expect(linked.map(child => child.id)).toEqual(ids)
        const expired = await page.request.get(portal, { maxRedirects: 0 })
        expect(expired.status()).toBe(302)
    } finally {
        db.close()
    }
})

test('T32-05 – Einladung annehmen, zweite ablehnen, Hauptbeziehung wechseln und widerrufen', async ({ browser, page, request, baseURL }, testInfo) => {
    test.setTimeout(120000)
    const target = await setup(request, baseURL)
    const family = await setup(request, baseURL)
    const next = await setup(request, baseURL)
    const first = family.children.A
    const second = next.children.A
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const club = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await login(club, baseURL, 'verein@airmius.test', target.password, '/club-memberships?club_id=' + first.club_id + '&tab=members')
        const url = child => '/api/v1/clubs/' + child.club_id + '/members/' + child.id + '/guardians'
        const invite = child => api(club, 'post', url(child), { guardian_email: target.guardian_email }, 201)
        const accepted = await invite(first)
        const declined = await invite(second)
        const link = url(first) + '/' + accepted.id
        expect(accepted.status).toBe('invited')
        await api(club, 'post', link + '/primary', {}, 422)
        await login(page, baseURL, target.guardian_email, target.password)
        await api(page, 'get', '/api/v1/guardian/children/' + first.id, null, 404)
        await button(card(page, second), 'Ablehnen').click()
        await expect(card(page, second)).toHaveCount(0)
        await button(card(page, first), 'Einladung annehmen').click()
        await expect(card(page, first)).toHaveCount(0)
        const records = (await api(club, 'get', url(second))).relationships
        expect(records.find(item => item.id === declined.id).status).toBe('declined')
        expect((await api(club, 'post', link + '/primary', {})).is_primary).toBe(true)
        await page.reload()
        await expect(card(page, first)).toBeVisible()
        await expect(card(page, second)).toHaveCount(0)
        expect((await api(club, 'post', link + '/revoke', {})).status).toBe('revoked')
        await page.reload()
        await expect(card(page, target.children.A)).toBeVisible()
        await expect(card(page, first)).toHaveCount(0)
        await api(page, 'get', '/api/v1/guardian/children/' + first.id, null, 404)
        await api(page, 'put', portal + '/' + first.id + '/widerrufen', {}, 422)
    } finally {
        await club.close()
    }
})

test('T32-08 – Anmelden vor und am 16. Geburtstag mit zuvor gültigem Freigabelink', async ({ browser, page, request, baseURL }, testInfo) => {
    test.setTimeout(90000)
    const family = await setup(request, baseURL)
    const db = new DatabaseSync(family.file)
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const fresh = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        const child = family.children.A
        const token = randomBytes(32).toString('hex')
        const link = '/guardian-consent/' + token
        const registered = db.prepare("UPDATE users SET birth_date = date('now', '-15 years'), guardian_consent_at = NULL, guardian_consent_requested_at = CURRENT_TIMESTAMP, guardian_consent_token = ?, password = (SELECT password FROM users WHERE email = ?) WHERE id = ? AND guardian_email = ? AND email LIKE 'qa-kind-%@airmius.test'")
            .run(token, family.guardian_email, child.id, family.guardian_email)
        expect(registered.changes).toBe(1)
        const { email } = db.prepare('SELECT email FROM users WHERE id = ?').get(child.id)
        await login(page, baseURL, email, family.password, '/guardian-consent/pending')
        await expect(page.getByText('Elternfreigabe ausstehend', { exact: true })).toBeVisible()
        expect(await api(page, 'get', '/api/v1/guardian/consent')).toMatchObject({ required: true, status: 'pending' })
        expect((await request.get(link)).status()).toBe(200)
        expect(db.prepare("UPDATE users SET birth_date = date('now', '-16 years') WHERE id = ? AND guardian_email = ?").run(child.id, family.guardian_email).changes).toBe(1)
        expect((await request.get(link, { headers: { Accept: 'application/json' } })).status()).toBe(404)
        await login(fresh, baseURL, email, family.password, '/settings?locale=de&tab=billing')
        const status = await api(fresh, 'get', '/api/v1/guardian/consent')
        expect(status).toMatchObject({ required: false, status: 'not_required', guardian_email: null })
        expect(status.privacy).toMatchObject({ profile_visibility: 'private', direct_message_privacy: 'friends' })
        expect(db.prepare('SELECT guardian_consent_token FROM users WHERE id = ?').get(child.id).guardian_consent_token).toBeNull()
    } finally {
        db.close()
        await fresh.close()
    }
})

test('T32-07 – Kontakt im Profil, zugelassener Direktchat und Widerruf bei offenem Chat', async ({ browser, page, request, baseURL }, testInfo) => {
    test.setTimeout(120000)
    const family = await setup(request, baseURL)
    const adult = await setup(request, baseURL)
    const child = family.children.A
    const db = new DatabaseSync(family.file)
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const stranger = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        expect(db.prepare("UPDATE users SET guardian_consent_at = NULL, direct_message_privacy = 'friends', friend_request_privacy = 'friends', profile_visibility = 'private' WHERE id = ? AND guardian_email = ? AND email LIKE 'qa-kind-%@airmius.test'")
            .run(child.id, family.guardian_email).changes).toBe(1)
        await login(page, baseURL, family.guardian_email, family.password)
        await login(stranger, baseURL, adult.guardian_email, adult.password)
        const profile = async permitted => {
            await stranger.goto('/users/' + child.id + '?locale=de')
            await expect(stranger.getByRole('main').getByRole('heading', { name: child.name, exact: true })).toBeVisible()
            const props = JSON.parse(await stranger.locator('#app').getAttribute('data-page')).props
            expect(props.viewer.can_send_message).toBe(permitted)
            if (!permitted) {
                expect(props.viewer.can_send_friend_request).toBe(false)
                expect(props.profileUser.email).toBeNull()
            }
            await expect(stranger.locator('button').filter({ hasText: /^\s*Nachricht\s*$/ })).toHaveCount(permitted ? 1 : 0)
        }
        await profile(false)
        await decision(page, child, /erneut erteilen/, 'Zustimmen', /Zugestimmt/)
        await profile(false)
        const id = db.prepare('SELECT id FROM users WHERE email = ?').get(adult.guardian_email).id
        const friendship = db.prepare('INSERT INTO friendships (user_id, friend_id, created_at, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
        friendship.run(id, child.id)
        friendship.run(child.id, id)
        await profile(true)
        await stranger.locator('button').filter({ hasText: /^\s*Nachricht\s*$/ }).click()
        const send = async text => {
            await stranger.getByPlaceholder('Nachricht schreiben...').fill(text)
            const saved = stranger.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/messages')
            await button(stranger, 'Nachricht senden').click()
            return saved
        }
        const accepted = 'QA Trainingszeit ' + child.id
        const denied = 'QA nach Widerruf ' + child.id
        expect((await send(accepted)).ok()).toBe(true)
        await expect(stranger.getByText(accepted, { exact: true }).first()).toBeVisible()
        await decision(page, child, /widerrufen/, 'Zustimmung widerrufen', /Widerrufen/)
        expect((await send(denied)).status()).toBe(403)
        const stored = db.prepare('SELECT count(*) AS total FROM messages WHERE message = ?')
        expect(stored.get(accepted).total).toBe(1)
        expect(stored.get(denied).total).toBe(0)
        await profile(false)
    } finally {
        db.close()
        await stranger.close()
    }
})
