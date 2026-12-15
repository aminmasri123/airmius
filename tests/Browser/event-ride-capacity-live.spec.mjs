import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ capacityFixture: ['', { option: true }] })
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

async function sessions({ page, browser, baseURL, request, capacityFixture }, scenario) {
    test.skip(!capacityFixture, 'Requires the isolated two-worker SQLite fixture with browser_qa_capacity.php.')
    test.setTimeout(150000)
    expect(['browser-qa', 'qa15-nutrition']).toContain(capacityFixture)
    expect(new URL(baseURL).origin).toBe(capacityFixture === 'browser-qa'
        ? 'http://127.0.0.1:43211' : 'http://127.0.0.1:44913')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + capacityFixture + '/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
    const other = async login => {
        const viewport = page.viewportSize()
        const context = await browser.newContext({
            baseURL, viewport, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'Europe/Berlin',
            hasTouch: viewport.width <= 768, isMobile: viewport.width < 500,
        })
        contexts.push(context)
        const tab = await context.newPage()
        await signIn(tab, baseURL, login, password)
        return tab
    }
    try {
        await signIn(page, baseURL, 'verein', password)
        await scenario(page, other)
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
}

async function compete(actions) {
    // Let the login presence update finish before the database barrier.
    await Promise.all(actions.map(([tab]) => tab.waitForLoadState('networkidle')))
    const pair = randomBytes(12).toString('hex')
    const responses = await Promise.all(actions.map(async ([tab, path, action], index) => {
        await tab.route(url => url.pathname === path, route => route.continue({
            headers: { ...route.request().headers(), 'x-qa-pair': pair, 'x-qa-lane': index === 0 ? 'a' : 'b' },
        }), { times: 1 })
        const result = tab.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path)
        await action.click()
        return result
    }))
    const [a, b] = responses.map(response => response.headers())
    expect(a['x-qa-reader']).toBeTruthy()
    expect(a['x-qa-reader']).not.toBe(b['x-qa-reader'])
    expect(a['x-qa-peer']).toBe(b['x-qa-reader'])
    expect(b['x-qa-peer']).toBe(a['x-qa-reader'])
    expect(responses.map(response => response.status())).toEqual([302, 302])
}

test('T38-04 | Zwei unabhängige Anfragen und zwei parallele Freigaben eines Sitzes', async ({
    page, browser, baseURL, request, capacityFixture,
}) => {
    await sessions({ page, browser, baseURL, request, capacityFixture }, async (driver, other) => {
        const label = 'Sitz ' + randomBytes(5).toString('hex')
        const trip = await api(driver, 'post', '/api/v1/rides', {
            from: label, to: 'Zielhalle', visibility: 'public', seats: 2,
            departure_time: '2031-07-14T15:20:00Z', pricing_details: true,
            cost_mode: 'contribution', cost_amount: '5.00', cost_currency: 'EUR',
            address_details: true, pickup_city: 'Koeln', pickup_postal_code: '50667', pickup_country: 'DE',
            destination_city: 'Bonn', destination_postal_code: '53111', destination_country: 'DE',
        }, 201)
        const path = '/rides/' + trip.id
        const passengers = [await other('sportler'), await other('trainer')]
        const messages = ['Anfrage Alpha', 'Anfrage Beta']
        for (const [i, tab] of passengers.entries()) {
            const row = card(tab, label)
            await expect(row).toContainText('Freie Plätze 1')
            await button(row, 'Anfrage senden').click()
            await dialog(tab).locator('textarea').fill(messages[i])
            await dialog(tab).getByRole('checkbox').check()
        }
        await compete(passengers.map(tab => [tab, path + '/join', button(dialog(tab), 'Anfrage senden')]))
        for (const tab of passengers) await expect(button(card(tab, label), 'Anfrage zurückziehen')).toBeVisible()
        await refresh(driver)
        const secondSession = await other('verein')
        const read = tab => api(tab, 'get', '/api/v1' + path)
        const pending = (await read(driver)).pending_requests
        expect(pending).toHaveLength(2)
        await compete([driver, secondSession].map((tab, i) => {
            const block = card(tab, label).locator('p').filter({ hasText: messages[i] }).locator('../..')
            const user = pending.find(user => user.message === messages[i])
            return [tab, path + '/requests/' + user.id + '/approve', button(block, 'Annehmen')]
        }))
        const state = await Promise.all(passengers.map(read))
        expect(state.filter(item => item.is_joined)).toHaveLength(1)
        expect(state.filter(item => item.has_pending_request)).toHaveLength(1)
        for (const item of state) expect(item.available_seats).toBe(0)
        const winner = passengers[state.findIndex(item => item.is_joined)]
        const waiting = passengers.find(item => item !== winner)
        await refresh(driver)
        await expect(button(card(driver, label), 'Annehmen')).toBeDisabled()
        await refresh(winner)
        await button(card(winner, label), 'Verlassen').click()
        await expect(card(winner, label)).toContainText('Freie Plätze 1')
        await refresh(driver)
        await button(card(driver, label), 'Annehmen').click()
        await expect(card(driver, label)).toContainText('Freie Plätze 0')
        expect(await read(waiting)).toMatchObject({ is_joined: true, available_seats: 0 })
        expect(await read(winner)).toMatchObject({ is_joined: false, available_seats: 0 })
    })
})

test('T25-08 | Antwort, Rückzug, veraltete Auswahl und Ersatz von der Warteliste', async ({
    page, browser, baseURL, request, capacityFixture,
}) => {
    await sessions({ page, browser, baseURL, request, capacityFixture }, async (owner, other) => {
        const club = (await api(owner, 'get', '/api/v1/rides')).clubs.find(c => c.name === 'QA Verein A')
        const event = await api(owner, 'post', '/api/v1/events', {
            club_id: club.id, title: 'Ersatz ' + randomBytes(5).toString('hex'), type: 'meeting',
            visibility: 'organization', max_participants: 1, start_time: '2031-07-14T18:00:00Z',
        })
        const path = '/events/' + event.id
        const read = () => api(owner, 'get', '/api/v1' + path)
        const original = await other('sportler')
        const waiting = await other('trainer')
        const answer = async (tab, label, active = true) => {
            const result = tab.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path + '/join')
            await button(tab, label).click()
            expect((await result).status()).toBe(302)
            await tab.reload()
            await expect(button(tab, label)).toHaveAttribute('aria-pressed', String(active))
        }
        const roster = owner.locator('main aside section div.max-h-80 > div')
        const check = async (statuses, yes, queue) => {
            await owner.goto(path)
            await expect(owner.locator('main')).toContainText('Plätze belegt')
            await expect(roster).toHaveCount(statuses.length)
            for (const [name, status] of statuses) await expect(roster.filter({ hasText: name })).toContainText(status)
            expect(await read()).toMatchObject({ yes_count: yes, waitlist_count: queue, participants_count: statuses.length })
        }
        await original.goto(path)
        await answer(original, 'Zusage')
        await check([['QA sportler', 'Zusage']], 1, 0)
        await answer(original, 'Absage')
        await check([['QA sportler', 'Absage']], 0, 0)
        await answer(original, 'Absage', false)
        await check([], 0, 0)
        await answer(original, 'Zusage')
        await waiting.goto(path)
        await answer(waiting, 'Warteliste')
        await check([['QA sportler', 'Zusage'], ['QA trainer', 'Warteliste']], 1, 1)
        const transfer = async expected => {
            await original.reload()
            const action = button(original, 'Platz übertragen')
            await expect(action).toBeDisabled()
            await original.getByLabel('Ersatzperson von der Warteliste').selectOption({ label: 'QA trainer' })
            if (expected === 422) await answer(waiting, 'Warteliste', false)
            const sent = original.waitForResponse(r => new URL(r.url()).pathname === '/api/v1' + path + '/participation/substitute')
            await action.click()
            expect((await sent).status()).toBe(expected)
        }
        await transfer(422)
        await expect(original.getByText(/Übertragung nicht möglich/)).toBeVisible()
        await check([['QA sportler', 'Zusage']], 1, 0)
        await answer(waiting, 'Warteliste')
        await transfer(200)
        await expect(original.getByText(/Platz übertragen. Deine Teilnahme ist beendet/)).toBeVisible()
        await expect(button(original, 'Zusage')).toBeDisabled()
        await waiting.reload()
        await expect(button(waiting, 'Zusage')).toHaveAttribute('aria-pressed', 'true')
        await check([['QA sportler', 'Absage'], ['QA trainer', 'Zusage']], 1, 0)
    })
})

test('T25-09 | Parallele Zusage, Warteliste, Nachrücken und Neubuchung', async ({
    page, browser, baseURL, request, capacityFixture,
}) => {
    await sessions({ page, browser, baseURL, request, capacityFixture }, async (owner, other) => {
        const club = (await api(owner, 'get', '/api/v1/rides')).clubs.find(c => c.name === 'QA Verein A')
        const event = await api(owner, 'post', '/api/v1/events', {
            club_id: club.id, title: 'Sitz ' + randomBytes(5).toString('hex'), type: 'meeting',
            visibility: 'organization', max_participants: 1, start_time: '2031-07-14T18:00:00Z',
        })
        const path = '/events/' + event.id
        const tabs = [await other('sportler'), await other('trainer')]
        const yes = tab => button(tab, 'Zusage')
        const read = () => api(owner, 'get', '/api/v1' + path)
        const respond = async tab => {
            const result = tab.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path + '/join')
            await yes(tab).click()
            expect((await result).status()).toBe(302)
        }
        for (const tab of tabs) {
            await tab.goto(path)
            await expect(yes(tab)).toBeEnabled()
        }
        await compete(tabs.map(tab => [tab, path + '/join', yes(tab)]))
        expect(await read()).toMatchObject({ yes_count: 1, waitlist_count: 1, participants_count: 2 })
        for (const tab of tabs) {
            await tab.reload()
            await expect(yes(tab)).toBeVisible()
        }
        const [accepted, waiting] = await yes(tabs[0]).getAttribute('aria-pressed') === 'true' ? tabs : [...tabs].reverse()
        await expect(yes(accepted)).toHaveAttribute('aria-pressed', 'true')
        await expect(button(waiting, 'Warteliste')).toHaveAttribute('aria-pressed', 'true')
        await expect(yes(waiting)).toBeDisabled()
        await respond(accepted)
        await waiting.reload()
        await expect(yes(waiting)).toHaveAttribute('aria-pressed', 'true')
        expect(await read()).toMatchObject({ yes_count: 1, waitlist_count: 0, participants_count: 1 })
        await respond(waiting)
        expect(await read()).toMatchObject({ yes_count: 0, waitlist_count: 0, participants_count: 0 })
        await accepted.reload()
        await respond(accepted)
        expect(await read()).toMatchObject({ yes_count: 1, waitlist_count: 0, participants_count: 1 })
    })
})
