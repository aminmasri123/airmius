import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ teamFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const link = (root, name) => root.getByRole('link', { name, exact: true })
const saved = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path)

async function checkText(locator, name) {
    await expect(locator).toHaveText(name)
    const clipped = await locator.evaluate(element => {
        const range = document.createRange()
        range.selectNodeContents(element)
        const text = range.getBoundingClientRect()
        for (let parent = element; parent; parent = parent.parentElement) {
            const rect = parent.getBoundingClientRect()
            const style = getComputedStyle(parent)
            if (style.overflowX !== 'visible' && (text.left < rect.left - 1 || text.right > rect.right + 1)) return parent.tagName
            if (style.overflowY === 'hidden' && (text.top < rect.top - 1 || text.bottom > rect.bottom + 1)) return parent.tagName
        }
        return text.left < -1 || text.right > innerWidth + 1 ? 'viewport' : ''
    })
    expect.soft(clipped, 'Clipped ' + name.slice(0, 10)).toBe('')
}

async function fits(page) {
    const width = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
    expect.soft(width, new URL(page.url()).pathname).toBeLessThanOrEqual(1)
}

async function signIn(page, origin, login, password) {
    await page.context().route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Fteams')
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(/\/teams(?:[/?]|$)/, { timeout: 20000 })
    await page.addInitScript(() => document.addEventListener('DOMContentLoaded', () => {
        document.documentElement.style.setProperty('font-size', '150%', 'important')
    }))
}

test('T35-02 T35-04 | club and team names, creation dialog and profiles at large text', async ({ page, browser, request, baseURL, teamFixture }) => {
    test.setTimeout(150000)
    const origin = new URL(baseURL).origin
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    expect(['browser-qa', 'qa15-nutrition']).toContain(teamFixture)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = teamFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated33.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-members'])
    const { login, clubs: { B } } = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + teamFixture + '/credentials.json', import.meta.url), 'utf8'))
    await signIn(page, origin, login, password)
    const club = 'MünchenÉ' + 'Verein'.repeat(13) + 'Süd🏅'
    const team = 'ÖquipeÉ' + 'Kader'.repeat(15) + 'Nord🏆'
    const first = 'Zoë'
    const last = 'Müller' + 'É'.repeat(83) + 'Nord🏃'
    const person = first + ' ' + last
    const clubPath = '/clubs/' + B.id
    await page.goto('/settings?tab=profile')
    const form = page.locator('form:has(#first_name)')
    await form.locator('#first_name').fill(first)
    await form.locator('#last_name').fill(last)
    await form.locator('button[type=submit]').click()
    await expect(form.getByText('Profilinformationen wurden gespeichert.')).toBeVisible()
    await page.goto('/settings?tab=privacy')
    const [download] = await Promise.all([
        page.waitForEvent('download'), page.locator('a[href*="privacy/export"]').first().click(),
    ])
    const data = JSON.parse(await readFile(await download.path(), 'utf8'))
    expect(data.profile).toMatchObject({ first_name: first, last_name: last, name: person })
    await page.goto(clubPath)
    await expect(page.locator('html')).toHaveCSS('font-size', '24px')
    const name = page.getByLabel('Vereinsname', { exact: true })
    await expect(name).toHaveValue(B.name)
    await name.fill(club)
    const update = saved(page, 'PUT', clubPath)
    await button(page, 'Vereinsdaten speichern').click()
    expect((await update).status()).toBe(303)
    await page.reload()
    await expect(name).toHaveValue(club)
    await checkText(page.locator('section h1').filter({ hasText: club }), club)
    const identities = page.locator('aside a span').filter({ hasText: person })
    await expect(identities.first()).toBeVisible()
    for (const identity of await identities.all()) await checkText(identity, person)
    await fits(page)
    await page.goto('/teams?locale=de&club_id=' + B.id)
    const toggle = button(page, club + ' · Teams')
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    const container = page.locator('div.space-y-4.rounded-xl.bg-card').filter({ has: toggle })
    await button(container, '+ Team').click()
    const dialog = page.locator('dialog[open]')
    await dialog.getByPlaceholder('Teamname').focus()
    await page.keyboard.press('Escape')
    await expect(dialog).toHaveCount(0)
    await button(container, '+ Team').click()
    await dialog.getByPlaceholder('Teamname').fill(team)
    await dialog.getByPlaceholder('Sportart suchen').fill('Tennis')
    await dialog.getByText('Tennis', { exact: true }).first().click()
    expect.soft(await dialog.evaluate(el => el.scrollWidth - el.clientWidth), 'Dialog').toBeLessThanOrEqual(1)
    const created = saved(page, 'POST', '/teams')
    await button(dialog, 'Erstellen').click()
    expect((await created).status()).toBe(302)
    await expect(dialog).toHaveCount(0)
    await checkText(link(page, team), team)
    await fits(page)
    await link(page, team).click()
    await checkText(page.locator('section h1').filter({ hasText: team }), team)
    await checkText(link(page, club), club)
    await fits(page)
    await link(page, club).click()
    await expect(page).toHaveURL(new RegExp(clubPath + '$'))
    await checkText(page.locator('section h1').filter({ hasText: club }), club)
    await checkText(page.locator('aside a p').filter({ hasText: team }), team)
    const member = await browser.newPage({ baseURL, viewport: page.viewportSize(), locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await signIn(member, origin, B.memberLogin, password)
        await member.goto('/teams?locale=de&club_id=' + B.id)
        await expect(button(member, '+ Team')).toHaveCount(0)
        await member.goto(clubPath)
        await checkText(member.locator('section h1').filter({ hasText: club }), club)
        await checkText(member.locator('aside a span').filter({ hasText: person }).first(), person)
        await expect(button(member, 'Vereinsdaten speichern')).toHaveCount(0)
        await fits(member)
    } finally {
        await member.context().close()
    }
})
