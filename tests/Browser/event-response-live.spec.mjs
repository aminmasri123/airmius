import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const response = (page, method, path) => page.waitForResponse(r => r.request().method() === method && new URL(r.url()).pathname === path)
async function capture(page, locator, title) {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function send(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: path, data, validateStatus: () => true })
        return { status: res.status, data: res.data, errors: res.data?.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}
const api = async (page, method, path, data, status) => (await send(page, method, '/api/v1' + path, data, status))?.data
async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    eventResponseFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, eventResponseFixture }, use, testInfo) => {
        test.setTimeout(300000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + eventResponseFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = eventResponseFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + eventResponseFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-workspace'])
        const prefix = 'BROWSER_QA_WORKSPACE='
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        const contexts = []
        const login = async role => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            page.setDefaultNavigationTimeout(35000)
            await page.goto('/login?redirect=%2Ffeed', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(role + '@airmius.test')
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(page).toHaveURL(/\/feed(?:[/?]|$)/, { timeout: 20000 })
            return page
        }
        try {
            await use({ ...fixture, loginName: fixture.login, login, state: resolve("tmp", eventResponseFixture) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})


async function flutter(baseURL, sessions, email, id, key, phase) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const args = [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--concurrency=1', '--reporter', 'expanded',
        'test_qa/event_response_bridge_test.dart']
    const result = await promisify(execFile)(dart, args, {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 110000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: sessions.state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: sessions.state, QA_BRIDGE_ID: key + ':' + id,
            QA_BRIDGE_ACCOUNT: email + '@airmius.test', QA_BRIDGE_PHASE: phase,
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}


test('T25-07 T25-08 Required team replies clear on withdrawal and cancellation reaches both calendars', async ({ sessions, baseURL }, testInfo) => {
    const { A, B } = sessions.clubs
    const owner = await sessions.login(sessions.loginName)
    const member = await sessions.login(A.memberLogin)
    const key = randomBytes(16).toString('hex')
    const title = 'Teamrunde ' + key.slice(0, 7)
    const day = new Date(Date.now() + 4 * 86400000).toISOString().slice(0, 10)
    const path = '/events?calendar_month=' + day.slice(0, 7) + '&search=' + encodeURIComponent(title)
    const { clubs } = await api(owner, 'get', '/planning/workspace')
    const team = clubs.find(c => c.id === A.id).teams.find(t => t.name === A.team)
    await api(owner, 'post', '/clubs/' + A.id + '/competitions', {
        name: title, team_id: team.id, status: 'open', starts_on: day, ends_on: day,
        calendar_enabled: true, calendar_scope: 'team', calendar_start_time: '15:00', calendar_end_time: '17:00',
    }, 201)
    const row = (await api(owner, 'get', path)).find(item => item.title === title)
    expect(row).toMatchObject({ participant_response_required: true, status: 'scheduled', visibility: 'private' })
    const detail = '/events/' + row.id
    const app = async (account, phase) => {
        if (testInfo.project.name === 'desktop' && process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1') {
            await flutter(baseURL, sessions, account, row.id, key, phase)
        }
    }
    const calendar = async (page, cancelled = false) => {
        await page.goto(path)
        const badge = page.locator('main button span').filter({ hasText: title }).last()
        await expect(badge).toBeVisible()
        await badge.click()
        const card = page.locator('main aside article').filter({ hasText: title })
        await expect(card).toBeVisible()
        if (cancelled) {
            await expect(badge).toHaveClass(/line-through/)
            await expect(card).toContainText('Abgesagt')
            await expect(card).not.toContainText('Zusagen')
        }
        await capture(page, card, (page === owner ? 'owner' : 'member') + (cancelled ? '-cancelled' : '-scheduled'))
        await card.getByRole('link', { name: title }).click()
        await expect(page.locator('main').getByRole('heading', { name: title, exact: true })).toBeVisible()
    }
    await calendar(owner)
    await calendar(member)
    const reason = member.locator('#decline-reason')
    const decline = button(member, 'Absage')
    const yes = button(member, 'Zusage')
    const respond = async (control, value) => {
        const sent = response(member, 'POST', detail + '/join')
        await control.click()
        expect((await sent).status()).toBe(302)
        await expect(yes).toBeEnabled()
        await expect(control).toHaveAttribute('aria-pressed', String(value))
    }
    await reason.fill('  ')
    await expect(decline).toBeDisabled()
    await reason.fill('Andere Teamrunde')
    await respond(decline, true)
    await expect(reason).toHaveCount(0)
    await owner.reload()
    const roster = owner.locator('main aside section').last().locator('div.max-h-80 > div')
    await expect(roster).toContainText(['Absage'])
    const state = async () => await api(member, 'get', detail)
    expect((await state()).my_participation_status).toBe('no')
    await respond(decline, false)
    await expect(reason).toHaveValue('')
    await expect(decline).toBeDisabled()
    await capture(member, reason, 'withdrawn')
    await owner.reload()
    await expect(roster).toHaveCount(0)
    expect(await state()).toMatchObject({ my_participation_status: null, participants: [] })
    await app(A.memberLogin, 'start')
    await member.reload()
    await expect(reason).toHaveValue('')
    await respond(yes, true)
    await owner.reload()
    await expect(roster).toContainText(['Zusage'])
    await app(sessions.loginName, 'start')
    await button(owner, 'Event absagen').click()
    await owner.locator('#cancel-reason').fill('Halle geschlossen')
    await button(owner, 'Event absagen').last().click()
    await expect(owner.getByText('Halle geschlossen')).toBeVisible()
    for (const page of [owner, member]) {
        await calendar(page, true)
        await expect(page.getByText('Halle geschlossen')).toBeVisible()
        await expect(button(page, 'Zusage')).toHaveCount(0)
        await expect(page.locator('#decline-reason')).toHaveCount(0)
        expect(await api(page, 'get', detail)).toMatchObject({ status: 'cancelled', can_join: false, my_participation_status: null })
        const ics = await page.request.get(detail + '/calendar.ics')
        expect(await ics.text()).toContain('STATUS:CANCELLED')
        await app(page === owner ? sessions.loginName : A.memberLogin, 'verify')
    }
    const other = await sessions.login(B.memberLogin)
    expect([403, 404]).toContain((await other.goto(detail)).status())
    expect(await api(other, 'get', path)).toHaveLength(0)
})
