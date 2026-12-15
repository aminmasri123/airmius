import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ lineupFixture: ['browser-qa', { option: true }] })

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fevents', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/events(?:[/?]|$)/, { timeout: 20000 })
}

test.use({ timezoneId: 'Europe/Berlin' })

async function readSeries(page, title) {
    return page.evaluate(async search => {
        const response = await window.axios.get('/api/v1/events', { params: { search, period: 'all' } })
        return response.data.data.map(event => ({
            id: event.id, title: event.title, location: event.location_name, start: event.start_time, end: event.end_time,
            series: event.recurrence_series_id, rule: event.recurrence_rule_version_id,
            days: event.recurrence_days, until: event.recurrence_ends_at, snapshot: event.recurrence_snapshot,
        }))
    }, title)
}

test('T25-15 editing one weekly event preserves the next date and exports one occurrence', async ({
    page, baseURL, request, lineupFixture,
}) => {
    test.setTimeout(100000)
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + lineupFixture + '/credentials.json', import.meta.url), 'utf8'))
    await signIn(page, baseURL, 'verein', password)
    const title = 'Montagstraining ' + randomBytes(5).toString('hex')
    await page.goto('/events?locale=de', {waitUntil: 'domcontentloaded'})
    await page.getByRole('button', { name: /Event erstellen/ }).first().click()
    await page.locator('#event-title').fill(title)
    await page.locator('#event-visibility').selectOption('organization')
    await page.locator('#event-club').selectOption({label: 'QA Verein A'})
    const next = page.getByRole('button', { name: 'Weiter', exact: true })
    await next.click()
    await page.locator('#event-start').fill('2037-01-05T17:15')
    await page.locator('#event-end').fill('2037-01-05T18:45')
    await next.click()
    await page.locator('#event-recurring').selectOption('weekly')
    await page.locator('#event-recurrence-end').fill('2037-01-12')
    await page.getByRole('button', { name: 'Mo', exact: true }).click()
    await page.locator('#event-location-name').fill('Halle A')
    await next.click()
    await page.getByRole('button', { name: 'Event erstellen', exact: true }).last().click()
    await page.waitForURL(/\/events\/\d+$/)
    const initial = await readSeries(page, title)
    expect(initial).toHaveLength(2)
    const [first, second] = initial
    expect(first.series).toBeTruthy()
    expect(first.rule).toBeTruthy()
    expect(first.days.map(Number)).toEqual([1])
    expect(first.until).toContain('2037-01-12')
    expect(second).toMatchObject({series: first.series, rule: first.rule, location: 'Halle A'})
    expect(second.start).toContain('2037-01-12T16:15:00')
    const path = '/events/' + first.id
    expect(new URL(page.url()).pathname).toBe(path)

    await page.getByRole('link', { name: /Event bearbeiten/ }).click()
    const form = page.locator('form[aria-describedby="single-event-hint"]')
    await expect(page.getByText('Du bearbeitest nur diesen Termin.', { exact: false })).toBeVisible()
    await expect(form).toContainText('Wöchentlich')
    await expect(form).toContainText('Montag')
    await expect(form).toContainText('12.1.2037')
    await expect(form.locator('select:has(option[value="weekly"]), input[type="date"]')).toHaveCount(0)
    await expect(form.getByRole('button', { name: 'Mo', exact: true })).toHaveCount(0)
    expect(await form.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true)
    const times = form.locator('input[type=datetime-local]')
    await times.nth(0).fill('2037-01-05T16:05')
    await times.nth(1).fill('2037-01-05T17:35')
    await page.getByLabel('Ort / Treffpunkt').fill('Halle Nord')
    const saved = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === path)
    await form.getByRole('button', { name: 'Änderungen speichern' }).click()
    const response = await saved
    expect(response.status()).toBeLessThan(400)
    const sent = response.request().postDataJSON()
    for (const key of ['recurring', 'recurrence_days', 'recurrence_ends_at', 'update_scope']) {
        expect(sent).not.toHaveProperty(key)
    }
    await page.goto(path)
    await expect(page.locator('main')).toContainText('Halle Nord')
    const updated = await readSeries(page, title)
    expect(updated).toHaveLength(2)
    expect(updated[1]).toEqual(second)
    expect(updated[0]).toEqual({
        ...first, location: 'Halle Nord', start: expect.stringContaining('2037-01-05T15:05:00'),
        end: expect.stringContaining('2037-01-05T16:35:00'),
    })
    const download = page.waitForEvent('download')
    await page.locator('a[download][href$="/calendar.ics"]').click()
    const item = await download
    expect(item.suggestedFilename()).toBe('event-' + first.id + '.ics')
    const ics = await readFile(await item.path(), 'utf8')
    expect(ics.match(/BEGIN:VEVENT/g)).toHaveLength(1)
    expect(ics).toContain('UID:' + first.id + '@airmius.local')
    expect(ics).toContain('DTSTART:20370105T150500Z')
    expect(ics).toContain('LOCATION:Halle Nord')
    expect(ics).not.toContain('RRULE')
    await page.goto('/events/' + second.id)
    await expect(page.locator('main')).toContainText('Halle A')
    await expect(page.locator('main')).toContainText('17:15')
})
