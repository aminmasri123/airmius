import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const directory = '/sport-matching'

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fsport-matching', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = responseFor(page, 'POST', '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/sport-matching(?:[/?]|$)/, { timeout: 20000 })
}

function responseFor(page, method, path) {
    return page.waitForResponse(response =>
        response.request().method() === method && new URL(response.url()).pathname === path)
}

async function api(page, method, path, data, expected = 200) {
    const result = await page.evaluate(async ({ method, path, data }) => {
        const response = await window.axios({ method, url: '/api/v1' + path, data, validateStatus: () => true })
        return { status: response.status, data: response.data.data }
    }, { method, path, data })
    expect(result.status, method + ' ' + path).toBe(expected)
    return result.data
}

const test = base.extend({
    matchingFixture: ['browser-qa', { option: true }],
    scenario: async ({ browser, page, request, baseURL, matchingFixture }, use) => {
        test.setTimeout(120000)
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.status()).toBe(200)
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + matchingFixture + '/credentials.json', import.meta.url), 'utf8'))
        const contexts = []
        const newSession = async login => {
            const viewport = page.viewportSize()
            const context = await browser.newContext({
                baseURL, viewport, isMobile: viewport.width < 500, hasTouch: viewport.width <= 768,
                serviceWorkers: 'block', locale: 'de-DE',
            })
            contexts.push(context)
            const tab = await context.newPage()
            await signIn(tab, baseURL, login, password)
            return tab
        }
        try {
            await signIn(page, baseURL, 'trainer', password)
            const athlete = await newSession('sportler')
            const foreign = await newSession('verein-b')
            const sports = await page.evaluate(async () => (await window.axios.get('/api/v1/sport-matching')).data.meta.sports)
            expect(sports.length).toBeGreaterThan(0)
            await use({ host: page, athlete, foreign, sport: sports[0] })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const cardFor = (page, title) => page.getByRole('article').filter({ hasText: title })
const detail = id => directory + '?matching_id=' + id
const offers = (page, id) => api(page, 'get', detail(id))
const notices = async (page, id, type) => (await api(page, 'get', '/notifications'))
    .filter(row => row.type === 'sport_matching.' + type && row.data.matching_id === id)

async function open(page, offer) {
    await page.goto(detail(offer.id), { waitUntil: 'domcontentloaded' })
    const card = cardFor(page, offer.title)
    await expect(card).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true)
    return card
}

async function record(card, name) {
    const path = test.info().outputPath(name + '.png')
    await card.screenshot({ path, animations: 'disabled' })
    await test.info().attach(name, { path, contentType: 'image/png' })
}

async function interact(page, parent, label, method, path) {
    const sent = responseFor(page, method, path)
    await button(parent, label).click()
    expect([302, 303]).toContain((await sent).status())
}

async function publish(host, sport, city) {
    const title = 'Partnertraining ' + city
    await host.getByRole('link', { name: 'Erstellen', exact: true }).click()
    const wizard = host.locator('form').filter({ hasText: 'Sportpartner-Suche erstellen' })
    await wizard.getByPlaceholder('Sportart suchen').fill(sport.name)
    await button(wizard, sport.name).click()
    await wizard.getByLabel('Titel', { exact: true }).fill(title)
    await wizard.getByLabel('Gesuchte Personen').fill('1')
    await button(wizard, 'Weiter').click()
    await wizard.getByLabel('Stadt / Ort').fill(city)
    await wizard.getByLabel('PLZ').fill('10115')
    await wizard.getByLabel('Adresse').fill('Testweg 4')
    await button(wizard, 'Weiter').click()
    const date = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10)
    await wizard.getByLabel('Datum').first().fill(date)
    await wizard.getByLabel('Uhrzeit').first().fill('13:15')
    await interact(host, wizard, 'Erstellen', 'POST', directory)
    await expect(host).toHaveURL(/\/sport-matching\?mode=partner/)
    const [offer] = await api(host, 'get', directory + '?location=' + city)
    expect(offer).toMatchObject({ title, city, mine: true, sport: { id: sport.id }, participants_needed: 1, accepted_count: 0, address: 'Testweg 4' })
    expect(await host.evaluate(iso => new Date(iso).toTimeString().slice(0, 5), offer.starts_at)).toBe('13:15')
    return offer
}

async function requestPlace(page, card, offer, message) {
    await card.getByRole('textbox').fill(message)
    await interact(page, card, 'Interesse senden', 'POST', directory + '/' + offer.id + '/apply')
    await expect(card).toContainText('Anfrage ausstehend')
}

test('T12-05 only participants see an ongoing offer and can correct a no-show', async ({ scenario }) => {
    const { host, athlete, foreign, sport } = scenario
    const start = Date.now() + 12000
    const offer = await api(host, 'post', directory, {
        mode: 'partner', sport_id: sport.id, title: 'Training ' + randomUUID().slice(0, 8),
        city: 'Berlin', country_code: 'DE', radius_km: 25, participants_needed: 2, skill_level: 'all',
        starts_at: new Date(start).toISOString(), ends_at: new Date(start + 3600000).toISOString(),
    }, 201)
    const path = directory + '/' + offer.id
    const entry = await api(athlete, 'post', path + '/apply', {})
    await api(host, 'put', path + '/applications/' + entry.id, { status: 'accepted' })
    await api(athlete, 'put', path + '/attendance', { action: 'confirm' })
    const owner = await open(host, offer)
    await interact(host, owner, 'Ich komme', 'PUT', path + '/attendance')
    await expect(button(owner, 'Angekommen')).toBeVisible()
    await expect.poll(() => Date.now() >= start, { timeout: 18000 }).toBe(true)
    await open(host, offer)
    expect(await offers(foreign, offer.id)).toHaveLength(0)
    await api(foreign, 'post', path + '/attendance/no-show', { target_user_id: entry.user_id }, 403)
    host.once('dialog', dialog => dialog.accept())
    await interact(host, owner, 'Nicht erschienen melden', 'POST', path + '/attendance/no-show')
    await expect(owner.getByText('Nicht erschienen', { exact: true })).toBeVisible()
    const card = await open(athlete, offer)
    await expect(card).toContainText('Nicht erschienen')
    expect(await notices(athlete, offer.id, 'no_show_reported')).toHaveLength(1)
    await record(card, 'T12-05 eigene Teilnahme korrigieren')
    await interact(athlete, card, 'Ich komme', 'PUT', path + '/attendance')
    await expect(card).toContainText('Teilnahme bestätigt')
    await interact(athlete, card, 'Angekommen', 'PUT', path + '/attendance')
    await expect(card).toContainText('Angekommen')
    await api(host, 'post', path + '/attendance/no-show', { target_user_id: entry.user_id }, 422)
    expect((await offers(host, offer.id))[0].applications[0].attendance).toMatchObject({
        status: 'checked_in', no_show_reported_at: null, no_show_reported_by: null, no_show_reason: null,
    })
})

test('T12-02 and T12-01 publish, filter and protect a partner offer, T12-03 decide and T12-05 confirm attendance', async ({ scenario }) => {
    const { host, athlete, foreign, sport } = scenario
    const city = 'QA' + randomUUID().slice(0, 8)
    const offer = await publish(host, sport, city)
    const path = directory + '/' + offer.id

    await athlete.getByPlaceholder('Ort, PLZ oder Sportstätte').fill(city)
    await athlete.locator('#sport-matching-filter-sport').fill(sport.name)
    await button(athlete, sport.name).click()
    const date = await athlete.evaluate(iso => new Date(iso).toLocaleDateString('sv-SE'), offer.starts_at)
    await athlete.getByLabel('Start · Datum').fill(date)
    await athlete.getByLabel('Ende · Datum').fill(date)
    await button(athlete, 'Suchen').click()
    await expect(athlete).toHaveURL(url => url.searchParams.get('sport_id') === String(sport.id)
        && url.searchParams.get('location') === city && url.searchParams.has('starts_from') && url.searchParams.has('starts_before'))
    await expect(athlete.getByRole('article')).toHaveCount(1)
    const card = cardFor(athlete, offer.title)
    await expect(card).not.toContainText('Testweg 4')
    await requestPlace(athlete, card, offer, 'Private Anfrage ' + city)
    const [visible] = await offers(foreign, offer.id)
    expect(visible).not.toHaveProperty('applications')
    expect(visible.address).toBeNull()
    const outsider = await open(foreign, offer)
    await expect(outsider).not.toContainText('Private Anfrage')
    const [application] = (await offers(host, offer.id))[0].applications
    const decision = path + '/applications/' + application.id
    await api(foreign, 'put', decision, { status: 'accepted' }, 403)
    const owner = await open(host, offer)
    await expect(owner).toContainText('Private Anfrage ' + city)
    await interact(host, owner, 'Annehmen', 'PUT', decision)
    await expect(host).toHaveURL(/\/conversations\/[0-9a-f-]{36}$/)
    await api(host, 'put', decision, { status: 'accepted' })
    expect(await notices(athlete, offer.id, 'decision')).toHaveLength(1)
    expect(await offers(foreign, offer.id)).toHaveLength(0)
    expect(await api(foreign, 'get', detail(offer.id) + '&status=matched')).toHaveLength(0)
    expect((await offers(host, offer.id))[0]).toMatchObject({ status: 'matched', accepted_count: 1 })
    await api(foreign, 'post', path + '/apply', {}, 422)

    await open(athlete, offer)
    await expect(card).toContainText('Anfrage angenommen')
    await expect(card).toContainText('Testweg 4')
    await interact(athlete, card, 'Ich komme', 'PUT', path + '/attendance')
    await expect(card).toContainText('Teilnahme bestätigt')
    await record(card, 'T12-03 Zusage und Teilnahme')
    await api(foreign, 'put', path + '/attendance', { action: 'confirm' }, 403)
    const report = { target_user_id: application.user.id }
    await api(foreign, 'post', path + '/attendance/no-show', report, 403)
    await api(host, 'post', path + '/attendance/no-show', report, 422)
    expect((await offers(host, offer.id))[0].applications[0].attendance.status).toBe('confirmed')
    await interact(athlete, card, 'Absagen', 'PUT', path + '/attendance')
    await expect(button(card, 'Interesse senden')).toBeVisible()
    await expect(card).not.toContainText('Testweg 4')
    expect((await offers(foreign, offer.id))[0]).toMatchObject({ status: 'open', accepted_count: 0 })
    expect(await notices(host, offer.id, 'attendance')).toHaveLength(2)
})

test('T12-03 decline, T12-04 withdraw, reapply and notify only active applicants on closure', async ({ scenario }) => {
    const { host, athlete, foreign, sport } = scenario
    const offer = await publish(host, sport, 'QA' + randomUUID().slice(0, 8))
    const path = directory + '/' + offer.id
    const applicant = await open(athlete, offer)
    await requestPlace(athlete, applicant, offer, 'Erste Anfrage')
    const owner = await open(host, offer)
    await expect(owner).toContainText('Erste Anfrage')
    await api(foreign, 'post', path + '/withdraw', {}, 404)
    await interact(athlete, applicant, 'Anfrage zurückziehen', 'POST', path + '/withdraw')
    await expect(button(applicant, 'Interesse senden')).toBeVisible()
    expect((await offers(host, offer.id))[0].applications).toHaveLength(0)
    const other = await open(foreign, offer)
    await requestPlace(foreign, other, offer, 'Andere Anfrage')
    await open(host, offer)
    const [application] = (await offers(host, offer.id))[0].applications
    await interact(host, owner, 'Ablehnen', 'PUT', path + '/applications/' + application.id)
    await expect(owner).toContainText('Anfrage abgelehnt')
    await open(foreign, offer)
    await expect(other).toContainText('Anfrage abgelehnt')
    expect(await notices(foreign, offer.id, 'decision')).toHaveLength(1)
    await requestPlace(athlete, applicant, offer, 'Zweite Anfrage')
    await open(host, offer)
    await expect(owner).toContainText('Zweite Anfrage')
    await record(owner, 'T12-04 aktive und abgelehnte Anfragen')
    await api(athlete, 'post', path + '/cancel', {}, 403)
    await interact(host, owner, 'Suche schließen', 'POST', path + '/cancel')
    await expect(owner).toBeHidden()
    await api(host, 'post', path + '/cancel', {})
    expect(await offers(athlete, offer.id)).toHaveLength(0)
    const messages = await notices(athlete, offer.id, 'closed')
    expect(messages).toHaveLength(1)
    expect(messages[0].body).toContain(offer.title)
    expect(await notices(host, offer.id, 'closed')).toHaveLength(0)
    expect(await notices(foreign, offer.id, 'closed')).toHaveLength(0)
})
