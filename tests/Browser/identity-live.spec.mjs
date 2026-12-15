import { execFile } from 'node:child_process'
import { createHash, createHmac, randomBytes } from 'node:crypto'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, password, state, db
const email = role => 'qa-identity-' + role + '-' + fixture.id + '@airmius.test'
const byEmail = role => db.prepare('select id,email_verified_at,first_name,birth_date,profile_visibility,guardian_email from users where email=?').all(email(role))
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const submit = parent => parent.locator('button[type="submit"]').first().click()
const secret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), new URL(page.url()).pathname.split('/')[1]).toBeLessThanOrEqual(1)
const clock = (page, seconds = 0) => page.setExtraHTTPHeaders({
    'X-Airmius-QA-Identity': 'local', 'X-Airmius-QA-Elapsed': String(seconds),
})
const prepare = async (page, baseURL) => {
    await clock(page)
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
    const file = new URL(createHash('sha256').update(email(role)).digest('hex') + '.' + kind + '.identity', state)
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
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-identity',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_IDENTITY=')).split('=')[1])
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
    db = new DatabaseSync(file, { readOnly: true })
})
test.afterAll(() => db?.close())
test.beforeEach(async ({ page, baseURL }) => {
    test.setTimeout(125000)
    await prepare(page, baseURL)
})

test('T01-01 T01-02 T01-04 Registrierung und E-Mail-Link mit abgelaufener und fremder Sitzung', async ({ page, browser, baseURL }, info) => {
    await open(page, '/register?locale=de')
    await registration(page, 'registered', '01.09.1988')
    await page.locator('#last_name').fill('')
    await register(page)
    await expect(page.locator('#last_name:invalid')).toBeVisible()
    await page.locator('#last_name').fill('Reise')
    await page.locator('#email').fill('falsch')
    await register(page)
    await expect(page.locator('#email:invalid')).toBeVisible()
    await page.locator('#email').fill(email('owner'))
    await register(page)
    await expect(page.getByText(/Dieses Konto existiert bereits/).first()).toBeVisible()
    expect(byEmail('owner')).toHaveLength(1)
    await page.locator('#email').fill(email('registered'))
    await secret(page.locator('#password_confirmation'), 'different')
    await register(page)
    await expect(page.getByText(/stimmt nicht|übereinstimmen|Bestätigung.*[Pp]asswort/).first()).toBeVisible()
    await expect(page.locator('#last_name')).toHaveValue('Reise')
    expect(byEmail('registered')).toHaveLength(0)
    await secret(page.locator('#password_confirmation'), password)
    await register(page)
    await expect(page).toHaveURL(/\/email\/verify/)
    expect(byEmail('registered')).toHaveLength(1)
    expect(byEmail('registered')[0].email_verified_at).toBeNull()
    await button(page, 'Abmelden').click()
    await page.goto('/login')
    await login(page, 'registered')
    await expect(page).toHaveURL(/\/email\/verify/)
    await button(page, 'Bestätigungs-E-Mail erneut senden').click()
    await expect(page.getByText(/Ein neuer Bestätigungslink/)).toBeVisible()
    const link = await mailbox('registered', 'verify')
    const other = await fresh(browser, baseURL, info)
    try {
        await start(other, 'friend')
        expect((await follow(other, link)).status()).toBe(403)
        expect(byEmail('registered')[0].email_verified_at).toBeNull()
    } finally { await other.close() }
    await clock(page, 3700)
    expect((await follow(page, link)).status()).toBe(403)
    expect(byEmail('registered')[0].email_verified_at).toBeNull()
    await clock(page)
    await follow(page, link)
    await expect(page).toHaveURL(/\/feed/)
    const verified = byEmail('registered')[0].email_verified_at
    expect(verified).toBeTruthy()
    await follow(page, link)
    expect(byEmail('registered')[0].email_verified_at).toBe(verified)
    await fits(page)
})

test('T01-03 Altersgrenze, Zustimmung vor dem Geburtstag und selbständige Registrierung ab 16', async ({ page, browser, baseURL }, info) => {
    for (const role of ['before', 'on', 'after']) {
        const tab = role === 'before' ? page : await fresh(browser, baseURL, info)
        try {
            await open(tab, '/register?locale=de')
            await registration(tab, role, fixture[role])
            if (role === 'before') {
                await expect(tab.locator('#guardian_email')).toBeVisible()
                await register(tab)
                await expect(tab.locator('#guardian_email:invalid')).toBeVisible()
                await tab.locator('#guardian_email').fill(email('before').toUpperCase())
                await register(tab)
                await expect(tab.getByText(/von deiner eigenen unterscheiden/).first()).toBeVisible()
                expect(byEmail(role)).toHaveLength(0)
                await tab.locator('#guardian_email').fill(email('owner'))
            } else {
                await expect(tab.locator('#guardian_email')).toHaveCount(0)
            }
            await register(tab)
            await expect(tab).toHaveURL(role === 'before' ? /guardian-consent\/pending/ : /\/email\/verify/)
            await follow(tab, await mailbox(role, 'verify'))
            if (role === 'before') {
                await expect(tab).toHaveURL(/guardian-consent\/pending/)
                expect(byEmail(role)[0]).toMatchObject({ guardian_email: email('owner'), profile_visibility: 'private' })
                await tab.goto('/settings?tab=security')
                await expect(tab).toHaveURL(/guardian-consent\/pending/)
            } else {
                await expect(tab).toHaveURL(/\/feed/)
                expect(byEmail(role)[0].guardian_email).toBeNull()
            }
            await fits(tab)
        } finally { if (tab !== page) await tab.close() }
    }
})

test('T01-06 Gleiches Fehlerbild, Sperre und Wiederanmeldung nach Ablauf', async ({ page }) => {
    await open(page, '/login')
    const attempt = async (role, pass) => {
        const reply = page.waitForResponse(r => r.url().endsWith('/login') && r.request().method() === 'POST')
        await login(page, role, pass)
        await reply
        await expect(button(page.locator('form'), 'Anmelden')).toBeEnabled()
        return page.locator('form .text-readable-red').first().innerText()
    }
    const unknown = await attempt('unknown', 'Invalid-password1!')
    expect(unknown.length).toBeGreaterThan(8)
    for (let i = 1; i < 5; i++) expect(await attempt('limit', 'Invalid-password1!')).toBe(unknown)
    const blocked = await attempt('limit', 'Invalid-password1!')
    expect(blocked).toMatch(/1[78][0-9]/)
    expect(await attempt('limit', password)).toMatch(/1[678][0-9]/)
    await clock(page, 181)
    await login(page, 'limit')
    await expect(page).toHaveURL(/\/feed/)
})

test('T01-13 Gesperrte und unvollständige Konten auch bei Direktlinks', async ({ page, browser, baseURL }, info) => {
    await open(page, '/login')
    await login(page, 'locked')
    await expect(page.locator('body')).toContainText(/gesperrt/i)
    await page.goto('/settings?tab=security')
    await expect(page.locator('body')).toContainText(/gesperrt/i)
    await expect(page.locator('#current_password')).toHaveCount(0)
    const other = await fresh(browser, baseURL, info)
    try {
        await open(other, '/login')
        await login(other, 'incomplete')
        await expect(other).toHaveURL(/profile-completion/)
        await other.goto('/settings?tab=security')
        await expect(other).toHaveURL(/profile-completion/)
        await expect(other.locator('#birth_date')).toBeVisible()
        await fits(other)
    } finally { await other.close() }
})

const security = '/settings?tab=security'
const profile = '/settings?tab=profile'
const logout = async (page, role) => {
    await page.locator('button:visible').filter({ hasText: 'Mara ' + role + ' ' + fixture.id }).first().click()
    await button(page, 'Abmelden').first().click()
    await expect(page).toHaveURL(url => ['/', '/login'].includes(url.pathname))
}
const requestReset = async (page, role) => {
    await page.locator('#email').fill(email(role))
    await submit(page.locator('form'))
    await expect(page.locator('.text-readable-green').first()).toBeVisible()
    return mailbox(role, 'reset')
}
const reset = async (page, url, pass) => {
    await follow(page, url)
    await secret(page.locator('#password'), pass)
    await secret(page.locator('#password_confirmation'), pass)
    await submit(page.locator('form'))
}

test('T01-08 Rücksetzlink bei Verfall und erneuter Nutzung ungültig', async ({ page }) => {
    await open(page, '/forgot-password')
    const link = await requestReset(page, 'reset')
    const pass = 'Reset-' + randomBytes(14).toString('hex') + '!'
    await clock(page, 3700)
    await reset(page, link, pass)
    await expect(page.locator('form .text-readable-red').first()).toBeVisible()
    await clock(page)
    await reset(page, link, pass)
    await expect(page).toHaveURL(/\/login/)
    await reset(page, link, password)
    await expect(page.locator('form .text-readable-red').first()).toBeVisible()
    await page.goto('/login')
    await login(page, 'reset', pass)
    await expect(page).toHaveURL(/\/feed/)
})

test('T01-08 T01-13 T02-01 Gastbuchung, Rücksetzung, Verifikation und Profilabschluss', async ({ page }) => {
    const path = '/e-learning/courses/' + fixture.course
    await open(page, path)
    const form = page.locator('[data-guest-form]')
    await form.locator('summary').click()
    await form.locator('[autocomplete="given-name"]').fill('Mara')
    await form.locator('[autocomplete="family-name"]').fill('Gast')
    await form.locator('[autocomplete="email"]').fill(email('guest'))
    await submit(form)
    await expect(form.locator('[autocomplete="one-time-code"]')).toBeVisible()
    await secret(form.locator('[autocomplete="one-time-code"]'), await mailbox('guest', 'guest'))
    await submit(form)
    await form.locator('a[href$="/forgot-password"]').click()
    const original = byEmail('guest')[0]
    const link = await requestReset(page, 'guest')
    const pass = 'Guest-' + randomBytes(12).toString('hex') + '!'
    await reset(page, link, pass)
    await expect(page).toHaveURL(/\/login/)
    await login(page, 'guest', pass)
    await expect(page).toHaveURL(/\/email\/verify/)
    await button(page, 'Bestätigungs-E-Mail erneut senden').click()
    await expect(page.getByText(/Ein neuer Bestätigungslink/)).toBeVisible()
    await follow(page, await mailbox('guest', 'verify'))
    await expect(page).toHaveURL(/profile-completion/)
    await page.locator('#first_name').fill('Mara')
    await page.locator('#last_name').fill('Gast')
    await page.locator('#birth_date').fill('03.04.1990')
    await page.locator('#gender').selectOption('not_specified')
    await page.getByRole('combobox', { name: 'Land' }).selectOption('DE')
    await submit(page.locator('form'))
    await expect(page).toHaveURL(/\/feed/)
    await page.goto(path)
    expect(byEmail('guest')).toHaveLength(1)
    expect(byEmail('guest')[0]).toMatchObject({ id: original.id, first_name: 'Mara' })
    expect(db.prepare('select count(*) as n from learning_enrollments where user_id=? and learning_course_id=? and status=?')
        .get(original.id, fixture.course, 'active').n).toBe(1)
    await fits(page)
})

test('T01-07 T01-09 Neues Passwort, Abmeldung und Rückkehr im Browser', async ({ page }) => {
    await start(page, 'owner', security)
    const form = page.locator('form').filter({ has: page.locator('#current_password') })
    const changed = 'Changed-' + randomBytes(14).toString('hex') + '!'
    const update = async current => {
        await secret(form.locator('#current_password'), current)
        await secret(form.locator('#password'), changed)
        await secret(form.locator('#password_confirmation'), changed)
        await submit(form)
    }
    await update('wrong-password!')
    await expect(form.locator('.text-readable-red').first()).toBeVisible()
    await update(password)
    await expect(form.locator('#current_password')).toHaveValue('')
    await expect(form.locator('.text-readable-red:visible')).toHaveCount(0)
    await logout(page, 'owner')
    await page.goBack()
    await expect(page.locator('#current_password')).toHaveCount(0)
    await page.goto(security)
    await expect(page).toHaveURL(/login/)
    await login(page, 'owner')
    await expect(page.locator('form .text-readable-red').first()).toBeVisible()
    await login(page, 'owner', changed)
    await expect(page).toHaveURL(/\/settings|\/feed/)
    await fits(page)
})

test('T01-11 T01-12 Zwei Sitzungen, offener Entwurf und Widerruf auf dem zweiten Gerät', async ({ page, browser, baseURL }, info) => {
    await start(page, 'session', security)
    const second = await fresh(browser, baseURL, info)
    try {
        await start(second, 'session', profile)
        await second.locator('#first_name').fill('Nicht speichern')
        await page.reload()
        const action = 'Andere Browser-Sitzungen abmelden'
        await button(page, action).first().click()
        await secret(page.locator('input[placeholder="Passwort"]:visible').last(), password)
        await button(page, action).last().click()
        await expect(page.getByText('Erledigt.', { exact: true }).first()).toBeVisible()
        await submit(second.locator('form').filter({ has: second.locator('#first_name') }))
        await expect(second).toHaveURL(/login/)
        expect(byEmail('session')[0].first_name).toBe('Mara')
        await page.reload()
        await expect(page.locator('#current_password')).toBeVisible()
        await login(second, 'session')
        await expect(second).toHaveURL(/\/settings|\/feed/)
        expect(byEmail('session')[0].first_name).toBe('Mara')
    } finally { await second.close() }
})

// Produce the disposable test account's authenticator code from the
// enrolment key shown by the first-party setup screen.
const otp = (key, time) => {
    const bits = Array.from(key.replaceAll(' ', ''), letter =>
        'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(letter).toString(2).padStart(5, '0')).join('')
    const counter = Buffer.alloc(8)
    counter.writeBigUInt64BE(BigInt(Math.floor(time / 30000)))
    const digest = createHmac('sha1', Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)))).update(counter).digest()
    const offset = digest.at(-1) & 15
    return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0')
}

test('T01-10 Zwei Faktoren, falscher und abgelaufener Code, Wiederherstellung nur einmal', async ({ page, browser, baseURL }, info) => {
    await start(page, 'security', security)
    await button(page, '2FA einrichten').click()
    await button(page, 'Code per E-Mail senden').click()
    await secret(page.locator('input[aria-label="E-Mail-Code"]'), await mailbox('security', 'change'))
    await button(page, 'Bestätigen').click()
    const setup = page.locator('input[placeholder="Authenticator-Code"]')
    await expect(setup).toBeVisible()
    const key = await page.locator('p.break-all.font-mono').innerText()
    await secret(setup, otp(key, Date.now() - 180000))
    await button(page, 'Einrichtung bestätigen').click()
    await expect(page.locator('p[role="alert"]').first()).toBeVisible()
    await secret(setup, otp(key, Date.now()))
    await button(page, 'Einrichtung bestätigen').click()
    const codes = (await page.locator('pre').first().innerText()).trim().split('\n')
    expect(codes.length).toBe(8)
    await fits(page)
    const challenge = async (replay) => {
        const tab = await fresh(browser, baseURL, info)
        try {
            await open(tab, '/login')
            await login(tab, 'security')
            await expect(tab).toHaveURL(/two-factor-challenge/)
            if (!replay) {
                for (const failed of ['11111', otp(key, Date.now() - 180000)]) {
                    await secret(tab.locator('#code'), failed)
                    const rejected = tab.waitForResponse(r => r.url().endsWith('/two-factor-challenge') && r.request().method() === 'POST')
                    await submit(tab.locator('form'))
                    await rejected
                    await expect(tab.locator('form .text-readable-red').first()).toBeVisible()
                    await expect(tab.locator('form button[type="submit"]').first()).toBeEnabled()
                    await expect(tab).toHaveURL(/two-factor-challenge/)
                }
            }
            await button(tab, 'Wiederherstellungscode').click()
            await secret(tab.locator('#recovery_code'), codes[0])
            await submit(tab.locator('form'))
            if (replay) {
                await expect(tab.locator('form .text-readable-red').first()).toBeVisible()
                await button(tab, 'E-Mail-Code').click()
                await button(tab, 'Code per E-Mail senden').click()
                await secret(tab.locator('#email_code'), await mailbox('security', 'login'))
                await submit(tab.locator('form'))
            }
            await expect(tab).toHaveURL(/\/feed/)
        } finally { await tab.close() }
    }
    await challenge(false)
    await challenge(true)
})

test('T02-01 T02-02 T02-05 Stammdaten, Foto und Sichtbarkeit aus vier Perspektiven', async ({ page, browser, baseURL }, info) => {
    await start(page, 'profile', profile)
    const bio = 'Privater Text ' + fixture.id
    const form = page.locator('form').filter({ has: page.locator('#first_name') })
    const user = fixture.users.profile
    const url = '/users/' + user
    const file = () => db.prepare('select profile_photo_path from users where id=?').get(user).profile_photo_path
    const upload = async color => {
        const previous = file()
        const image = await page.evaluate(fill => {
            const canvas = document.createElement('canvas')
            canvas.width = canvas.height = 96
            const context = canvas.getContext('2d')
            context.fillStyle = fill
            context.fillRect(0, 0, canvas.width, canvas.height)
            return canvas.toDataURL('image/png').split(',')[1]
        }, color)
        await form.locator('input[type="file"]').setInputFiles({ name: 'portrait.png', mimeType: 'image/png', buffer: Buffer.from(image, 'base64') })
        await submit(form)
        await expect.poll(file).not.toBe(previous)
        await page.reload()
        await expect(form.locator('#first_name')).toHaveValue('Nora')
        await expect(form.locator('#bio')).toHaveValue(bio)
        await expect.poll(() => form.locator('img[alt="Foto"]').evaluate(img => img.naturalWidth)).toBeGreaterThan(0)
        return file()
    }
    await form.locator('#first_name').fill('Nora')
    await form.locator('#bio').fill(bio)
    await form.locator('#profile_visibility').selectOption('friends')
    const first = await upload('#8a231d')
    const friend = await fresh(browser, baseURL, info)
    const stranger = await fresh(browser, baseURL, info)
    const guest = await fresh(browser, baseURL, info)
    try {
        await start(friend, 'friend', url)
        await start(stranger, 'other', url)
        await guest.goto(url)
        await expect(guest).toHaveURL(/login/)
        const view = async tab => {
            await tab.goto(url)
            await fits(tab)
            return JSON.parse(await tab.locator('#app').getAttribute('data-page')).props.profileUser
        }
        const allowed = await view(friend)
        expect(allowed.bio).toBe(bio)
        const status = (tab, photo) => tab.evaluate(async src => (await fetch(src)).status, photo)
        expect(first).toContain('private-files/profile/avatars/')
        expect(new URL(allowed.profile_photo_url).pathname).toMatch(/^\/profile-photos\/\d+\/[a-f0-9]{32}\/avatar$/)
        expect(await status(friend, allowed.profile_photo_url)).toBe(200)
        expect(await status(stranger, allowed.profile_photo_url)).toBe(404)
        expect(await status(guest, allowed.profile_photo_url)).toBe(404)
        const denied = await view(stranger)
        expect(denied.bio).toBeNull()
        expect(denied.email).toBeNull()
        expect(denied.profile_photo_url).toBeNull()
        const search = async tab => tab.evaluate(async q => (await window.axios.get('/search', { params: { q } })).data.results, 'Nora profile ' + fixture.id)
        const hit = (await search(friend)).find(item => item.type === 'user' && item.id === user)
        expect(hit?.title).toBe('Nora profile ' + fixture.id)
        expect(hit.avatar_url).toMatch(/\/thumb$/)
        expect(await status(friend, hit.avatar_url)).toBe(200)
        expect(await status(stranger, hit.avatar_url)).toBe(404)
        expect(await status(guest, hit.avatar_url)).toBe(404)
        expect(JSON.stringify(await search(stranger))).not.toContain('Nora profile ' + fixture.id)
        const second = await upload('#004dae')
        const updated = await view(friend)
        expect(second).not.toBe(first)
        expect(updated.profile_photo_url).not.toBe(allowed.profile_photo_url)
        expect(await status(friend, allowed.profile_photo_url)).toBe(404)
        expect(await status(friend, hit.avatar_url)).toBe(404)
        expect(await status(friend, updated.profile_photo_url)).toBe(200)
        await form.locator('#profile_visibility').selectOption('private')
        await submit(form)
        await expect.poll(() => byEmail('profile')[0].profile_visibility).toBe('private')
        expect((await view(friend)).bio).toBeNull()
        expect(JSON.stringify(await search(friend))).not.toContain('Nora profile ' + fixture.id)
        expect(await status(friend, updated.profile_photo_url)).toBe(404)
        expect(await status(page, updated.profile_photo_url)).toBe(200)
        await button(form, 'Foto entfernen').click()
        await expect.poll(file).toBeNull()
        expect((await view(friend)).profile_photo_url).toBeNull()
        expect(await status(page, updated.profile_photo_url)).toBe(404)
    } finally { await Promise.all([friend.close(), stranger.close(), guest.close()]) }
})

test('T02-07 persönliche Datenauskunft direkt über die Einstellungen', async ({ page, browser, baseURL }, info) => {
    await start(page, 'other', '/settings?tab=privacy')
    const link = page.locator('a[href*="privacy/export"]').first()
    const href = await link.getAttribute('href')
    const [download] = await Promise.all([page.waitForEvent('download'), link.click()])
    expect(download.suggestedFilename()).toContain('datenauskunft-' + fixture.users.other)
    const content = JSON.parse(await readFile(await download.path(), 'utf8'))
    expect(content.profile.email).toBe(email('other'))
    expect(JSON.stringify(content)).not.toContain(email('profile'))
    const guest = await fresh(browser, baseURL, info)
    try {
        await guest.goto(href)
        await expect(guest).toHaveURL(/login/)
    } finally { await guest.close() }
})

test('T01-04 T02-01 E-Mail-Wechsel erst nach Bestätigung im gleichen Konto', async ({ page, browser, baseURL }, info) => {
    await start(page, 'address', profile)
    const form = page.locator('form').filter({ has: page.locator('#first_name') })
    await form.locator('#email').fill(email('changed'))
    await submit(form)
    await expect(form.getByText(/Bitte bestätige die neue E-Mail-Adresse/)).toBeVisible()
    await expect(form.locator('#email')).toHaveValue(email('address'))
    const link = await mailbox('changed', 'address')
    expect(byEmail('changed')).toHaveLength(0)
    const foreign = await fresh(browser, baseURL, info)
    try {
        await start(foreign, 'other')
        expect((await follow(foreign, link)).status()).toBe(410)
        expect(byEmail('changed')).toHaveLength(0)
        await follow(page, link)
        await expect.poll(() => byEmail('changed').length).toBe(1)
        expect(byEmail('changed')[0].id).toBe(fixture.users.address)
        expect(byEmail('changed')[0].email_verified_at).toBeTruthy()
        expect((await follow(page, link)).status()).toBe(410)
    } finally { await foreign.close() }
})

test('T01-12 Ablauf im offenen Profilformular speichert keinen Entwurf', async ({ page }) => {
    await start(page, 'expiry', profile)
    const form = page.locator('form').filter({ has: page.locator('#first_name') })
    await form.locator('#first_name').fill('Verfallener Entwurf')
    await clock(page, 14400)
    await submit(form)
    await expect(page.getByRole('alert').filter({ hasText: /Sitzung ist abgelaufen/ }).first()).toBeVisible()
    await expect(form.locator('#first_name')).toHaveValue('Verfallener Entwurf')
    expect(byEmail('expiry')[0].first_name).toBe('Mara')
    await page.goto('/login')
    await login(page, 'expiry')
    await expect(page).toHaveURL(/\/settings|\/feed/)
    await page.goto(profile)
    await expect(form.locator('#first_name')).toHaveValue('Mara')
    await fits(page)
})

test('T02-03 Adressen mit anderen Schriftsystemen und optionaler Postleitzahl', async ({ page }) => {
    await start(page, 'friend', '/settings?tab=address')
    const country = page.getByRole('button', { name: 'Land', exact: true })
    const save = page.getByRole('button', { name: /Adresse.*speichern/ })
    const field = key => page.locator('#settings-address-' + key)
    const addresses = [
        ['Japan', { street: '試験通り', city: '千代田区', state: '東京都', house_number: '1-2-3', postal_code: '100-0001' }],
        ['Irland', { street: 'Bóthar na Triaile', city: 'Gaillimh', state: 'Gaillimh', house_number: '2A', postal_code: '' }],
    ]
    for (const [label, address] of addresses) {
        await country.click()
        const search = page.getByRole('combobox', { name: 'Land suchen' })
        await search.fill(label)
        await search.press('Enter')
        await expect(country).toContainText(label)
        for (const [key, value] of Object.entries(address)) await field(key).fill(value)
        await field('postal_code').fill('z'.repeat(31))
        await save.click()
        await expect(field('postal_code')).toHaveAttribute('aria-invalid', 'true')
        await expect(field('city')).toHaveValue(address.city)
        await field('postal_code').fill(address.postal_code)
        await save.click()
        await expect(field('postal_code')).toHaveAttribute('aria-invalid', 'false')
        await expect(save).toBeEnabled()
        await page.reload()
        await expect(country).toContainText(label)
        for (const [key, value] of Object.entries(address)) await expect(field(key)).toHaveValue(value)
        await fits(page)
    }
})
