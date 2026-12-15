import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path)
const card = (page, club) => page.getByRole('link', { name: club.team, exact: true }).locator('xpath=../../../..')
const noOverflow = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

async function api(page, path, method = 'get', code = 200) {
    const result = await page.evaluate(async ({ path, method }) => {
        const { status, data } = await window.axios({
            method, url: '/api/v1' + path, validateStatus: () => true, formFeedback: false,
        })
        return { status, data: data.data, errors: data.errors }
    }, { path, method })
    expect(result.status, method + ' ' + path).toBe(code)
    return code === 422 ? result.errors : result.data
}

async function sessions({ page, browser, request, baseURL }, info, scenario) {
    test.setTimeout(110000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-workspace',
    ])
    const data = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const club = data.clubs.B
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const { viewport, isMobile, hasTouch } = info.project.use
    const member = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    const login = async (tab, account) => {
        await tab.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
        await tab.routeWebSocket('**/*', socket => socket.close())
        await tab.goto('/login?redirect=%2Fteams')
        await button(tab, 'Nur notwendige').click()
        await tab.locator('#email').fill(account + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await button(tab.locator('form'), 'Anmelden').click()
        await expect(tab).toHaveURL(/\/teams(?:[/?]|$)/, { timeout: 20000 })
    }
    const open = async tab => {
        await tab.goto('/teams?locale=de&club_id=' + club.id)
        const toggle = button(tab, club.name + ' · Teams')
        if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    }
    try {
        await login(page, data.login)
        await open(page)
        const team = new URL(await page.getByRole('link', { name: club.team, exact: true }).getAttribute('href')).pathname
        const roster = async name => (await api(page, team)).users.filter(row => row.name === name)
        await scenario({ owner: page, club, member, team, roster, open, signIn: account => login(member, account) })
    } finally { await member.close() }
}

test('T08-06 T08-11 T23-04 old team invitation during removal and objection', async ({ page, browser, request, baseURL }, info) => {
    await sessions({ page, browser, request, baseURL }, info, async ({ owner, member, signIn, club, team, roster }) => {
        const target = card(owner, club)
        await target.getByRole('tab', { name: /Einlad/ }).click()
        const email = club.secondLogin + '@airmius.test'
        await target.getByRole('textbox', { name: 'E-Mail' }).fill(email)
        const sent = submitted(owner, 'POST', team + '/invite')
        await button(target, 'Einladen').click()
        expect((await sent).status()).toBe(302)
        await signIn(club.secondLogin)
        const accept = button(member, 'Annehmen')
        await expect(accept).toBeVisible()
        const invitations = await api(member, '/team-invitations')
        expect(invitations).toHaveLength(1)
        const invitation = '/team-invitations/' + invitations[0].id
        const path = '/club-memberships?club_id=' + club.id + '&tab=members'
        await owner.goto(path)
        const row = owner.locator('article[data-member-id]').filter({ has: owner.getByText(email, { exact: true }) })
        await button(row, 'Aus Verein entfernen').click()
        await button(owner, 'Entfernen').click()
        await owner.getByPlaceholder('Begründung eingeben').fill('Testende in ' + club.name)
        const removal = owner.waitForResponse(r => r.request().method() === 'DELETE' && r.url().includes('/membership/'))
        await button(owner, 'Entfernen').click()
        expect([302, 303]).toContain((await removal).status())

        const blocked = async status => {
            await owner.goto(path)
            const props = JSON.parse(await owner.locator('#app').getAttribute('data-page')).props
            const record = props.clubs.find(c => c.id === club.id).members.find(m => m.email === email)
            expect(record.pivot.membership_status).toBe(status)
            const answered = submitted(member, 'POST', invitation + '/accept')
            await accept.click()
            expect((await answered).status()).toBe(302)
            await expect(accept).toBeVisible()
            await expect(button(member, 'Beitritt anfragen')).toHaveCount(0)
            const message = 'Während eines laufenden Vereinsausschlussverfahrens ist keine neue Teamaufnahme möglich.'
            await expect.soft(member.getByText(message, { exact: false }).first()).toBeVisible()
            await expect.soft(member.getByText('Team-Einladung konnte nicht angenommen werden.', { exact: true })).toHaveCount(0, { timeout: 1000 })
            expect((await api(member, team)).can_request_join).toBe(false)
            const errors = await api(member, invitation + '/accept', 'post', 422)
            expect(errors.team[0]).toContain(message)
            expect((await api(member, invitation)).status).toBe('pending')
            expect(await roster(club.second)).toHaveLength(0)
            await noOverflow(member)
        }
        await blocked('removal_pending')
        await member.goto('/notifications')
        await member.locator('a[href*="/member-removals/"]').first().click()
        await member.getByRole('textbox', { name: /Begründung für deinen Widerspruch/ }).fill('Ich bleibe im Verein')
        await button(member, 'Widersprechen').click()
        await expect(member.getByText(/Widerspruch wurde erfasst/)).toBeVisible()
        await member.goto('/teams')
        await blocked('removal_objected')
    })
})

test('T23-04 cancel and confirm leaving a team then apply again', async ({ page, browser, request, baseURL }, info) => {
    await sessions({ page, browser, request, baseURL }, info, async ({ owner, member, signIn, club, team, roster, open }) => {
        await signIn(club.memberLogin)
        await open(member)
        const [athlete] = await roster(club.member)
        const leave = button(card(member, club), club.member + ': Team verlassen')
        const modal = member.locator('dialog[open]')
        const confirm = button(modal, 'Team verlassen')
        const word = modal.getByPlaceholder('verlassen', { exact: true })
        await leave.click()
        await expect(modal).toContainText(club.team)
        await word.fill('falsch')
        await expect(confirm).toBeDisabled()
        await word.fill('verlassen')
        await modal.locator('textarea').fill('Abgebrochen')
        await button(modal, 'Abbrechen').click()
        await expect(modal).toHaveCount(0)
        expect(await roster(club.member)).toHaveLength(1)
        await leave.click()
        await expect(word).toHaveValue('')
        await expect(modal.locator('textarea')).toHaveValue('')
        await expect(confirm).toBeDisabled()
        await word.fill('verlassen')
        await noOverflow(member)
        const exited = submitted(member, 'DELETE', team + '/members/' + athlete.id)
        await confirm.click()
        expect((await exited).status()).toBe(303)
        await expect(modal).toHaveCount(0)
        await expect(leave).toHaveCount(0)
        expect(await roster(club.member)).toHaveLength(0)
        expect((await api(member, team)).can_request_join).toBe(true)
        await member.reload()
        const apply = button(card(member, club), 'Beitritt anfragen')
        const requested = submitted(member, 'POST', team + '/join-requests')
        await apply.click()
        expect((await requested).status()).toBe(302)
        await expect(apply).toHaveCount(0)
        expect((await api(member, team)).can_request_join).toBe(false)
        expect(await roster(club.member)).toHaveLength(0)
        await open(owner)
        const approval = owner.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('/team-join-requests/') && r.url().endsWith('/approve'))
        await button(card(owner, club), 'Annehmen').click()
        expect((await approval).status()).toBe(302)
        await open(member)
        await expect(leave).toBeVisible()
        expect((await roster(club.member)).map(u => [u.id, u.team_role])).toEqual([[athlete.id, 'Player']])
        await noOverflow(member)
    })
})
