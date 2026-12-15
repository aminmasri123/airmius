import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ ridesFixture: ['browser-qa', { option: true }] })
test.use({ timezoneId: 'Europe/Berlin' })

const button = (root, name) => root.getByRole('button', { name, exact: true })
const dialog = page => page.locator('dialog[open]')
const card = (page, label) => page.locator('article').filter({ hasText: label })

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Frides', { waitUntil: 'domcontentloaded' })
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await button(page.locator('form'), 'Anmelden').click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/rides(?:[/?]|$)/, { timeout: 20000 })
    await expect(button(page, 'Fahrt anbieten')).toBeVisible()
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

async function refresh(page) {
    await page.goto('/rides?locale=de', { waitUntil: 'domcontentloaded' })
    await expect(button(page, 'Fahrt anbieten')).toBeVisible()
}

async function offer(page, label, eventId, clubId, unrelatedId) {
    await button(page, 'Fahrt anbieten').click()
    const form = dialog(page).locator('form')
    await form.locator('select:has(option[value="club"])').selectOption('club')
    await form.locator('select:has(option:text-is("QA Verein A"))').selectOption(String(clubId))
    await form.locator('select:has(option[value="free"])').selectOption('free')
    const eventSelect = form.getByLabel('Termin optional')
    await expect(eventSelect.locator('option[value="' + unrelatedId + '"]')).toHaveCount(0)
    await eventSelect.selectOption(String(eventId))
    const seats = form.locator('#ride-seats')
    await seats.fill('-1')
    expect(await seats.evaluate(input => input.validity.rangeUnderflow)).toBe(true)
    await seats.fill('2')
    const locations = form.locator('input[autocomplete="off"][maxlength="200"]')
    await locations.nth(0).fill(label)
    await locations.nth(1).fill('Zielhalle')
    const departure = form.locator('input[type="datetime-local"]')
    await departure.fill('2001-07-14T17:20')
    await form.getByPlaceholder('Stadt', { exact: true }).fill('Koeln')
    await form.getByPlaceholder('PLZ', { exact: true }).fill('50667')
    await form.getByPlaceholder('Straße', { exact: true }).fill('Privater Startweg')
    await form.getByPlaceholder('Nr.', { exact: true }).fill('78')
    await form.getByPlaceholder(/Eingang Nord/).fill('Nur Seiteneingang')
    const destination = form.locator('fieldset').filter({ hasText: 'Zieladresse' })
    await destination.getByLabel('PLZ *').fill('53111')
    await destination.getByLabel('Stadt *').fill('Bonn')
    await destination.getByLabel('Straße (optional)').fill('Privater Zielweg')
    await destination.getByLabel('Hausnummer (optional)').fill('9')
    await form.locator('textarea').fill('Kontaktabrede Rot')
    await button(form, 'Fahrt anbieten').click()
    expect(await departure.evaluate(input => input.validity.rangeUnderflow)).toBe(true)
    await expect(departure).toBeFocused()
    await expect(card(page, label)).toHaveCount(0)
    await departure.fill('2031-07-14T17:20')
    // Submit before delayed location suggestions finish. Validation must survive the redirect.
    await locations.nth(1).fill(label)
    const redirect = page.waitForResponse(r => r.request().method() === 'GET' && new URL(r.url()).pathname === '/rides')
    await button(form, 'Fahrt anbieten').click()
    const { props } = await (await redirect).json()
    expect(props.errors).toMatchObject({ from: expect.any(String), to: expect.any(String) })
    await expect(form.locator('p.text-readable-red').first()).toBeVisible()
    await expect(form.locator('textarea')).toHaveValue('Kontaktabrede Rot')
    await expect(card(page, label)).toHaveCount(0)
    await locations.nth(1).fill('Zielhalle')
    await button(form, 'Fahrt anbieten').click()
    await expect(dialog(page)).toHaveCount(0, { timeout: 10000 })
    const row = card(page, label)
    await expect(row).toContainText('Freie Plätze 1')
    await expect(row).toContainText('17:20')
    await expect(row).toContainText('Nur Verein')
    await expect(row).toContainText('Zielhalle')
    expect(await row.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
    const ride = (await api(page, 'get', '/api/v1/rides')).rides.find(r => r.from === label)
    expect(ride.event_id).toBe(eventId)
    expect(new Date(ride.departure_time).toISOString()).toBe('2031-07-14T15:20:00.000Z')
    return ride.id
}

async function requestSeat(page, label, message, free = 1) {
    const row = card(page, label)
    await expect(row).not.toContainText(/Privater Startweg|Privater Zielweg|Kontaktabrede|Nur Seiteneingang/)
    await button(row, 'Anfrage senden').click()
    const modal = dialog(page)
    await expect(button(modal, 'Anfrage senden')).toBeDisabled()
    await modal.locator('textarea').fill(message)
    await modal.getByRole('checkbox').check()
    await button(modal, 'Anfrage senden').click()
    await expect(modal).toHaveCount(0)
    await expect(button(row, 'Anfrage zurückziehen')).toBeVisible()
    await expect(row).toContainText('Freie Plätze ' + free)
}

test('T43-01/02 renewed consent for a reserved seat and withdrawal of a stale request', async ({
    page: driver, baseURL, browser, request, ridesFixture,
}) => {
    test.setTimeout(120000)
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + ridesFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const payments = []
    const watch = page => page.on('request', request => {
        if (request.method() === 'POST' && /checkout|payment|stripe|paypal|commerce/.test(request.url())) payments.push(request.url())
    })
    async function passenger(login) {
        const viewport = driver.viewportSize()
        const session = await browser.newContext({
            baseURL, viewport, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'Europe/Berlin',
            hasTouch: viewport.width <= 768, isMobile: viewport.width < 500,
        })
        sessions.push(session)
        const page = await session.newPage()
        watch(page)
        await signIn(page, baseURL, login, password)
        return page
    }

    try {
        watch(driver)
        await signIn(driver, baseURL, 'verein', password)
        const label = 'Preisfahrt ' + randomBytes(5).toString('hex')
        const trip = await api(driver, 'post', '/api/v1/rides', {
            from: label, to: 'Zielhalle', visibility: 'public', seats: 3,
            departure_time: '2031-07-14T15:20:00Z', pricing_details: true,
            cost_mode: 'contribution', cost_amount: '5.00', cost_currency: 'EUR',
            address_details: true, pickup_city: 'Koeln', pickup_postal_code: '50667', pickup_country: 'DE',
            destination_city: 'Bonn', destination_postal_code: '53111', destination_country: 'DE',
        }, 201)
        const path = '/api/v1/rides/' + trip.id
        const row = card(driver, label)
        const accepted = await passenger('sportler')
        const pending = await passenger('trainer')
        await expect(card(accepted, label)).toContainText('5,00 EUR')
        await requestSeat(accepted, label, 'Fest', 2)
        await refresh(driver)
        await button(row, 'Annehmen').click()
        await expect(row).toContainText('Freie Plätze 1')
        await refresh(pending)
        await requestSeat(pending, label, 'Offen')
        await refresh(driver)
        const [requestUser] = (await api(driver, 'get', path)).pending_requests
        await button(row, 'Bearbeiten').click()
        const edit = dialog(driver)
        await edit.locator('input[inputmode="decimal"]').fill('7,00')
        await button(edit, 'Änderungen speichern').click()
        await expect(edit).toHaveCount(0)
        await expect(button(row, 'Annehmen')).toBeDisabled()
        await api(driver, 'post', path + '/requests/' + requestUser.id + '/approve', {}, 422)
        const review = 'Neue Konditionen bestätigen'
        for (const page of [accepted, pending]) {
            await refresh(page)
            const ride = card(page, label)
            await expect(ride).toContainText('Freie Plätze 1')
            await expect(ride).toContainText('Bisher vereinbart: 5,00 EUR')
            await expect(ride).toContainText('7,00 EUR')
            await expect(ride).toContainText('Keine Zahlung über Airmius.')
            await button(ride, review).click()
            await expect(button(dialog(page), review)).toBeDisabled()
        }
        await dialog(accepted).getByRole('checkbox').check()
        await button(dialog(accepted), review).click()
        await expect(dialog(accepted)).toHaveCount(0)
        await expect(card(accepted, label)).not.toContainText('5,00 EUR')
        expect(await api(accepted, 'get', path)).toMatchObject({
            is_joined: true, available_seats: 1, pricing: { requires_confirmation: false, agreed: { amount_minor: 700 } },
        })
        await button(dialog(pending), 'Änderung ablehnen und Platz freigeben').click()
        await expect(dialog(pending)).toHaveCount(0)
        expect(await api(pending, 'get', path)).toMatchObject({ has_pending_request: false, available_seats: 1 })
        const next = await passenger('verein-b')
        await expect(card(next, label)).toContainText('7,00 EUR')
        await requestSeat(next, label, 'Zum neuen Preis')
        await refresh(driver)
        await expect(row).toContainText('Zum neuen Preis')
        await button(row, 'Annehmen').click()
        await expect(row).toContainText('Freie Plätze 0')
        expect(await api(next, 'get', path)).toMatchObject({
            is_joined: true, available_seats: 0, pricing: { agreed: { amount_minor: 700 } },
        })
        expect(payments).toEqual([])
    } finally {
        for (const session of sessions) await session.close()
    }
})

test('T38-01–07 real ride offer, requests, last seat, update, withdrawal and cancellation', async ({
    page, browser, baseURL, request, ridesFixture,
}) => {
    test.setTimeout(150000)
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + ridesFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const errors = []
    const listen = tab => tab.on('pageerror', error => errors.push(error.message))
    async function other(login) {
        const viewport = page.viewportSize()
        const session = await browser.newContext({
            baseURL, viewport, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'Europe/Berlin',
            hasTouch: viewport.width <= 768, isMobile: viewport.width < 500,
        })
        sessions.push(session)
        const tab = await session.newPage()
        listen(tab)
        await signIn(tab, baseURL, login, password)
        return tab
    }

    try {
        listen(page)
        await signIn(page, baseURL, 'verein', password)
        const label = 'Treffpunkt ' + randomBytes(5).toString('hex')
        const club = (await api(page, 'get', '/api/v1/rides')).clubs.find(c => c.name === 'QA Verein A')
        const event = await api(page, 'post', '/api/v1/events', {
            club_id: club.id, title: 'Auswärtsspiel ' + label, type: 'meeting', visibility: 'organization',
            start_time: '2031-07-14T18:00:00Z', event_timezone: 'Europe/Berlin',
        })
        const unrelated = await api(page, 'post', '/api/v1/events', {
            title: 'Freies Training ' + label, type: 'training', visibility: 'public',
            start_time: '2031-07-15T18:00:00Z', event_timezone: 'Europe/Berlin',
        })
        await refresh(page)
        await expect(page.getByLabel('Termin filtern').locator('option[value="' + unrelated.id + '"]')).toHaveCount(1)
        const id = await offer(page, label, event.id, club.id, unrelated.id)
        const path = '/api/v1/rides/' + id
        const driver = card(page, label)
        const passenger = await other('sportler')
        const rival = await other('trainer')
        const stranger = await other('verein-b')
        const first = card(passenger, label)
        const second = card(rival, label)
        await expect(card(stranger, label)).toHaveCount(0)
        await api(stranger, 'get', path, undefined, 403)
        await passenger.getByLabel('Termin filtern').selectOption(String(unrelated.id))
        await expect(first).toHaveCount(0)
        await passenger.getByLabel('Termin filtern').selectOption(String(event.id))
        await passenger.getByRole('textbox', { name: 'Start: PLZ oder Stadt' }).fill('50667')
        await passenger.getByRole('textbox', { name: 'Ziel: PLZ oder Stadt' }).fill('Bonn')
        await button(passenger, 'Fahrten suchen').click()
        await expect(passenger).toHaveURL(/from_q=50667/)
        await expect(passenger.getByLabel('Termin filtern')).toHaveValue(String(event.id))
        await expect(first).toContainText(event.title)
        await expect(first).toContainText('17:20')
        await expect(first).toContainText('Freie Plätze 1')
        await requestSeat(passenger, label, 'Anfrage zuerst')
        await requestSeat(rival, label, 'Anfrage danach')
        await refresh(page)
        const pending = message => driver.locator('p').filter({ hasText: message }).locator('../..')
        await button(pending('Anfrage zuerst'), 'Annehmen').click()
        await expect(driver).toContainText('Freie Plätze 0')
        await expect(button(driver, 'Annehmen')).toBeDisabled()
        expect(await driver.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
        await button(driver, 'Ablehnen').click()
        await expect(driver).not.toContainText('Anfrage danach')
        await refresh(passenger)
        await refresh(rival)
        for (const value of ['Privater Startweg', 'Privater Zielweg', 'Kontaktabrede Rot', 'Nur Seiteneingang']) {
            await expect(first).toContainText(value)
            await expect(second).not.toContainText(value)
        }
        await expect(second).toContainText('Freie Plätze 0')
        await expect(button(second, 'Anfrage senden')).toHaveCount(0)
        await button(driver, 'Bearbeiten').click()
        const edit = dialog(page)
        await expect(edit.locator('input[type="datetime-local"]')).toHaveValue('2031-07-14T17:20')
        await edit.locator('input[type="datetime-local"]').fill('2031-07-14T17:45')
        await edit.locator('textarea').fill('Kontaktabrede Blau')
        await button(edit, 'Änderungen speichern').click()
        await expect(edit).toHaveCount(0)
        await refresh(passenger)
        await expect(first).toContainText('Kontaktabrede Blau')
        await expect(first).toContainText('17:45')
        await button(first, 'Verlassen').click()
        await expect(first).toContainText('Freie Plätze 1')
        await expect(first).not.toContainText(/Privater Startweg|Privater Zielweg|Kontaktabrede|Nur Seiteneingang/)
        await refresh(passenger)
        await expect(first).toContainText('Freie Plätze 1')
        await expect(first).not.toContainText(/Privater Startweg|Privater Zielweg|Kontaktabrede|Nur Seiteneingang/)
        await requestSeat(passenger, label, 'Erneut angefragt')
        await refresh(page)
        await button(driver, 'Annehmen').click()
        await expect(driver).toContainText('Freie Plätze 0')
        await refresh(passenger)
        await expect(first).toContainText('Kontaktabrede Blau')
        await button(driver, 'Löschen').click()
        const cancel = dialog(page)
        await expect(cancel).toContainText(label)
        await cancel.getByPlaceholder('DELETE').fill('DELETE')
        await button(cancel, 'Endgültig löschen').click()
        await expect(driver).toHaveCount(0)
        await refresh(passenger)
        await expect(first).toHaveCount(0)
        await api(passenger, 'get', path, undefined, 404)
        await api(rival, 'post', path + '/join', {}, 404)
        expect(errors).toEqual([])
    } finally {
        for (const session of sessions) await session.close()
    }
})
