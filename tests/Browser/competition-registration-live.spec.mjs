import { randomBytes } from 'node:crypto'
import { readFile, realpath } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { DatabaseSync } from 'node:sqlite'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ lineupFixture: ['browser-qa', { option: true }] })

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fplanning', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/planning(?:[/?]|$)/, { timeout: 20000 })
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

// Add only new synthetic records. Never change roles, licences or passwords on existing accounts.
async function fixture(request, baseURL, directory) {
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    expect(['browser-qa', 'qa13-lineup']).toContain(directory)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL('../../tmp/' + directory + '/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const tag = randomBytes(5).toString('hex')
    const year = new Date().getFullYear() + 2
    const db = new DatabaseSync(file)
    try {
        const owner = db.prepare("SELECT id FROM users WHERE email = 'verein@airmius.test'").get()
        const club = db.prepare("INSERT INTO clubs (name,owner_id,verification_status) VALUES (?,?,'verified')")
            .run('QA Meldungen ' + tag, owner.id).lastInsertRowid
        const members = {}
        for (const [label, role, permissions, until] of [
            ['Alex', 'member', {}, year + '-09-01'],
            ['Sam', 'member', {}, '2020-12-31'],
            ['Coach', 'trainer', {'events.edit': true}, null],
            ['Kasse', 'member', {'finance.edit': true, 'finance.approve': true}, null],
        ]) {
            const login = 'qa-' + label.toLowerCase() + '-' + tag
            const id = db.prepare(`INSERT INTO users
                (name,first_name,last_name,country,gender,email,password,email_verified_at,birth_date,language,athlete_license_number,athlete_license_valid_until)
                SELECT ?,?,'QA','DE','not_specified',?,password,CURRENT_TIMESTAMP,'1990-01-01','de',?,? FROM users WHERE email = 'sportler@airmius.test'`)
                .run(label, label, login + '@airmius.test', until ? 'QA-' + label : null, until).lastInsertRowid
            db.prepare(`INSERT INTO model_has_roles (model_id,model_type,role_id)
                SELECT ?,model_type,role_id FROM model_has_roles WHERE model_id = (SELECT id FROM users WHERE email = ?)`)
                .run(id, (role === 'trainer' ? 'trainer' : 'sportler') + '@airmius.test')
            db.prepare(`INSERT INTO club_user (club_id,user_id,role,membership_status,permission_overrides)
                VALUES (?,?,?,'active',?)`).run(club, id, role, JSON.stringify(permissions))
            members[label] = { id, login }
        }
        return { club, password, members, year, tag }
    } finally {
        db.close()
    }
}

async function competition(page, data, name, names) {
    const body = {
        name: name + ' ' + data.tag, status: 'open', starts_on: data.year + '-09-01',
        ends_on: data.year + '-09-02', registration_deadline_at: data.year + '-08-24T10:00:00Z',
    }
    const cup = await api(page, 'post', '/api/v1/clubs/' + data.club + '/competitions', body, 201)
    const url = '/api/v1/competitions/' + cup.id
    const ids = {}
    for (const label of names) {
        const row = await api(page, 'post', url + '/components/roster', {
            display_name: label, user_id: data.members[label].id,
        }, 201)
        ids[label] = row.id
    }
    return { body, url, ids, id: cup.id, club: data.club }
}

const section = page => page.locator('section').filter({ has: page.getByRole('heading', { name: 'Meldungen', exact: true }) })
const button = (page, name) => section(page).getByRole('button', { name })
const row = (page, id) => section(page).locator('div').filter({ has: page.getByText('#' + id, { exact: true }) }).last()

async function open(page, cup) {
    await page.goto('/planning?locale=de&club_id=' + cup.club, { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: new RegExp(cup.body.name) }).click()
    await expect(section(page)).toBeVisible({ timeout: 10000 })
}

async function post(page, element, url, expected = 200) {
    const result = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === url)
    await element.click()
    const response = await result
    expect(response.status(), url).toBe(expected)
    return response.json()
}

async function nominate(page, cup, person, cents = 0, expected = 201) {
    await page.getByRole('checkbox', { name: person, exact: true }).check()
    await section(page).getByRole('spinbutton').fill(String(cents))
    return post(page, button(page, 'Nominieren (1)'), cup.url + '/registrations', expected)
}

test('T44-01 coach, nominated athlete and finance use the same registration after reopening', async ({
    page, browser, baseURL, request, lineupFixture,
}) => {
    test.setTimeout(150000)
    const data = await fixture(request, baseURL, lineupFixture)
    const sessions = []
    const member = async label => {
        const context = await browser.newContext({
            baseURL, viewport: page.viewportSize(), serviceWorkers: 'block', locale: 'de-DE',
            hasTouch: page.viewportSize().width <= 768, isMobile: page.viewportSize().width < 500,
        })
        sessions.push(context)
        const tab = await context.newPage()
        await signIn(tab, baseURL, data.members[label].login, data.password)
        return tab
    }
    try {
        await signIn(page, baseURL, data.members.Coach.login, data.password)
        const cup = await competition(page, data, 'Vereinsmeisterschaft', ['Alex'])
        await open(page, cup)
        const { data: registration } = await nominate(page, cup, 'Alex', 1500)
        const id = registration.id
        const url = cup.url + '/registrations/' + id
        await expect(row(page, id)).toContainText('Nominiert')
        await expect(row(page, id)).toContainText('Alex')
        await expect(row(page, id)).not.toContainText('1500')
        const athlete = await member('Alex')
        const finance = await member('Kasse')
        await open(athlete, cup)
        await expect(row(athlete, id)).not.toContainText('1500')
        await api(finance, 'post', url + '/accept', {}, 403)
        const reply = await post(athlete, button(athlete, 'Teilnahme zusagen'), url + '/accept')
        expect(reply.data).toEqual({id, status: 'nominated', my_nomination_accepted: true})
        await expect(row(athlete, id)).toContainText('Du hast zugesagt.')
        await expect(button(athlete, 'Teilnahme zusagen')).toHaveCount(0)
        await api(athlete, 'post', url + '/eligibility', {}, 403)
        await open(page, cup)
        await expect(row(page, id)).toContainText('Zusagen · 1')
        await post(page, button(page, 'Startberechtigung prüfen'), url + '/eligibility')
        await expect(row(page, id)).toContainText('Lizenz gültig')
        await api(page, 'post', url + '/paid', {}, 403)
        await open(finance, cup)
        await expect(row(finance, id)).toContainText('1500 Cent')
        await expect(button(finance, 'Meldung bestätigen')).toBeDisabled()
        await api(finance, 'post', url + '/confirm', {}, 422)
        await post(finance, button(finance, 'Startgeld als bezahlt markieren'), url + '/paid')
        await expect(button(finance, 'Meldung bestätigen')).toBeEnabled({ timeout: 10000 })
        await post(finance, button(finance, 'Meldung bestätigen'), url + '/confirm')
        await expect(row(finance, id)).toContainText('Bestätigt')
        await open(athlete, cup)
        await expect(row(athlete, id)).toContainText('Bestätigt')
        await expect(row(athlete, id)).toContainText('Du hast zugesagt.')
        await open(page, cup)
        await expect(row(page, id)).toContainText('Alex')
        await expect(row(page, id)).toContainText('Bestätigt')
        await api(page, 'post', cup.url + '/registrations', { roster_ids: [cup.ids.Alex], start_fee_cents: 1500 }, 422)
        const detail = await api(finance, 'get', cup.url)
        expect(detail.registrations).toHaveLength(1)
        expect(detail.registrations[0]).toMatchObject({id, status: 'confirmed', start_fee_cents: 1500})
        expect(detail.registrations[0].start_fee_paid_at).toBeTruthy()
        const messages = await api(page, 'get', '/api/v1/notifications?per_page=50')
        const events = messages.filter(message => message.data?.competition_registration_id === id)
        expect(events.map(message => message.type).sort()).toEqual([
            'competition.registration.confirmed', 'competition.registration.eligible', 'competition.registration.nominated',
        ])
        expect(events.every(message => message.data.competition_id === cup.id)).toBe(true)
        const target = events[0].data.url
        expect(target).toBe('/planning?club_id=' + cup.club + '&competition_id=' + cup.id)
        await page.goto(target, { waitUntil: 'domcontentloaded' })
        await expect(row(page, id)).toContainText('Bestätigt', { timeout: 10000 })
    } finally {
        await Promise.all(sessions.map(session => session.close()))
    }
})

test('T44-02 expired and valid licences before and after the registration deadline', async ({
    page, baseURL, request, lineupFixture,
}) => {
    test.setTimeout(120000)
    const data = await fixture(request, baseURL, lineupFixture)
    await signIn(page, baseURL, data.members.Coach.login, data.password)
    const early = await competition(page, data, 'Vor Frist', ['Alex', 'Sam'])
    await open(page, early)
    for (const [name, status, reason] of [['Sam', 'Abgelehnt', 'Lizenz ungültig oder fehlend'], ['Alex', 'Bestätigung ausstehend', 'Lizenz gültig']]) {
        const { data: { id } } = await nominate(page, early, name)
        const registration = row(page, id)
        await expect(registration).toContainText('Nominiert')
        await post(page, registration.getByRole('button', { name: 'Startberechtigung prüfen' }),
            early.url + '/registrations/' + id + '/eligibility')
        await expect(registration).toContainText(status)
        await expect(registration).toContainText(reason)
        await expect(registration).toContainText(name)
    }
    const late = await competition(page, data, 'Nach Frist', ['Alex', 'Sam'])
    await open(page, late)
    // The form is still open when the organiser moves the deadline into the past.
    await api(page, 'put', late.url, { ...late.body, registration_deadline_at: '2021-08-24T10:00:00Z' })
    for (const name of ['Sam', 'Alex']) {
        const result = await nominate(page, late, name, 0, 422)
        expect(result.errors.registration_deadline_at).toContain('Die Meldefrist ist abgelaufen.')
        await expect(page.getByRole('alert').filter({ hasText: /^Die Meldefrist ist abgelaufen\.$/ })).toBeVisible()
        await page.getByRole('checkbox', { name, exact: true }).uncheck()
    }
    await open(page, late)
    await expect(section(page)).toContainText('Die Meldefrist ist abgelaufen.')
    await expect(button(page, /Nominieren/)).toHaveCount(0)
    expect((await api(page, 'get', late.url)).registrations).toEqual([])
})
