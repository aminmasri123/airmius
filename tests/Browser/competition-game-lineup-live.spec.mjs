import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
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

async function prepare(page, label, names) {
    const { clubs } = await api(page, 'get', '/api/v1/planning/workspace')
    const club = clubs.find(c => c.name === 'QA Verein ' + label)
    const team = club.teams.find(t => t.name === 'QA Team ' + label)
    const name = 'Aufstellung ' + label + ' ' + randomBytes(5).toString('hex')
    const cup = await api(page, 'post', '/api/v1/clubs/' + club.id + '/competitions', {
        name, team_id: team.id, status: 'open', starts_on: '2031-09-01', ends_on: '2031-09-02',
    }, 201)
    const url = '/api/v1/competitions/' + cup.id
    const ids = []
    for (const display_name of names) {
        const row = await api(page, 'post', url + '/components/roster', { display_name }, 201)
        ids.push(row.id)
    }
    await api(page, 'post', url + '/registrations', { team_id: team.id, roster_ids: ids, start_fee_cents: 0 }, 201)
    const game = await api(page, 'post', url + '/games', { opponent: 'City' }, 201)
    return { club: club.id, name, url, ids, game: game.id, write: url + '/games/' + game.id + '/lineup' }
}

const shirt = (page, name) => page.getByLabel('Trikotnummer: ' + name)
const position = (page, name) => page.getByLabel('Position: ' + name)
const add = page => page.getByRole('combobox', { name: 'Person hinzufügen' })

async function open(page, cup) {
    await page.goto('/planning?locale=de&club_id=' + cup.club, { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: new RegExp(cup.name) }).click()
    await page.getByRole('button', { name: /^City/ }).click()
    await expect(page.getByRole('group', { name: 'Spielfeld' })).toBeVisible()
}

async function enter(page, name, number, role) {
    await add(page).selectOption({ label: name })
    await shirt(page, name).fill(number)
    await position(page, name).fill(role)
}

async function save(page, cup) {
    const response = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === cup.write)
    await page.getByRole('button', { name: 'Aufstellung speichern' }).click()
    expect((await response).status()).toBe(200)
    await expect(page.getByText('Aufstellung gespeichert.', { exact: true })).toBeVisible()
}

test('T44-03 two signed-in clubs persist separate lineups against the same opponent', async ({
    page, browser, baseURL, request, lineupFixture,
}) => {
    test.setTimeout(120000)
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + lineupFixture + '/credentials.json', import.meta.url), 'utf8'))
    const session = await browser.newContext({
        baseURL, viewport: page.viewportSize(), serviceWorkers: 'block', locale: 'de-DE',
        hasTouch: page.viewportSize().width <= 768, isMobile: page.viewportSize().width < 500,
    })
    try {
        const other = await session.newPage()
        await signIn(page, baseURL, 'verein', password)
        await signIn(other, baseURL, 'verein-b', password)
        const first = await prepare(page, 'A', ['Alex', 'Sam'])
        const second = await prepare(other, 'B', ['Mika'])
        await open(page, first)
        await enter(page, 'Alex', '09', 'Tor')
        await page.getByRole('button', { name: 'Hier platzieren' }).press('Enter')
        await page.getByRole('button', { name: 'Alex #09' }).press('ArrowRight')
        await enter(page, 'Sam', '0', 'Abwehr')
        await save(page, first)
        await open(page, first)
        await expect(shirt(page, 'Alex')).toHaveValue('9')
        await expect(position(page, 'Alex')).toHaveValue('Tor')
        await expect(shirt(page, 'Sam')).toHaveValue('0')
        await expect(position(page, 'Sam')).toHaveValue('Abwehr')
        await expect(page.getByRole('button', { name: 'Alex #9' })).toHaveAttribute('style', /left: 52%/)
        await open(other, second)
        await expect(other.locator('input[aria-label^="Trikotnummer:"]')).toHaveCount(0)
        await expect(add(other).locator('option')).toHaveText(['Aus Kader wählen', 'Mika'])
        await enter(other, 'Mika', '9', 'Sturm')
        await save(other, second)
        await api(page, 'get', second.url, undefined, 403)
        await api(other, 'get', first.url, undefined, 403)
        const foreign = { entries: [{ competition_roster_entry_id: first.ids[0], role: 'substitute', shirt_number: '8' }] }
        await api(other, 'put', first.write, foreign, 403)
        await api(other, 'put', second.write, foreign, 422)
        await open(other, second)
        await expect(shirt(other, 'Mika')).toHaveValue('9')
        await expect(position(other, 'Mika')).toHaveValue('Sturm')
        await expect(position(other, 'Sam')).toHaveCount(0)
        await open(page, first)
        await expect(shirt(page, 'Alex')).toHaveValue('9')
        await expect(position(page, 'Sam')).toHaveValue('Abwehr')
        await expect(position(page, 'Mika')).toHaveCount(0)
    } finally {
        await session.close()
    }
})
