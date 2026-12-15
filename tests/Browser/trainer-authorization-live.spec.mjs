import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect as baseExpect, test as base } from '@playwright/test'

const expect = baseExpect.configure({ timeout: 15000 })
const test = base.extend({ lifecycleFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })

async function accounts({ page, browser, baseURL, lifecycleFixture, request }, scenario) {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(lifecycleFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = lifecycleFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated24.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-club-lifecycle'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_CLUB_LIFECYCLE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + lifecycleFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const loginAs = async (tab,{login,recovery},path) => {
        await tab.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
        const consent = button(tab,'Nur notwendige')
        await tab.locator('#email').waitFor()
        if (await consent.isVisible()) await consent.click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        if (recovery) {
            await tab.waitForURL(/two-factor-challenge/)
            await button(tab, 'Wiederherstellungscode').click()
            await enterSecret(tab.locator('#recovery_code'), recovery)
            await tab.locator('form button[type="submit"]').click()
            await expect(tab).not.toHaveURL(/two-factor-challenge/)
            await tab.goto('/user/confirm-password?locale=de')
            await enterSecret(tab.locator('#password'),password)
            await tab.locator('form').getByRole('button',{name:/Bestätigen|Confirm/}).click()
            await expect(tab).not.toHaveURL(/confirm-password/)
            await tab.goto(path)
        }
        await tab.waitForURL(url => url.pathname === path.split('?')[0], {timeout: 26000})
        await expect(tab.locator('main')).toBeVisible()
    }
    const signIn = async (account, path) => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await loginAs(tab,account,path)
        return tab
    }
    try {
        await scenario({ ...fixture, signIn, script })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data, errors: result.data.errors }
    }, { method, url, data })
    expect(response.status, method + ' ' + url + ' ' + JSON.stringify(response.errors)).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

const main = page => page.locator('main')

const enterSecret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)

const path = '/settings/roles/trainer-application'
const review = '/admin/trainer-applications'

test('T15-01 | Entscheidung mit zweitem Konto und neue Anmeldung', async ({ page, browser, baseURL, lifecycleFixture, request }) => {
    await accounts({ page, browser, baseURL, lifecycleFixture, request }, async ({ member, applicant, admin, signIn }) => {
        let reviewer
        for (const [person, approve] of [[applicant,true],[member,false]]) {
            const player = await signIn(person, path)
            expect((await api(player, 'get', '/api/v1/me')).roles).not.toContain('coach')
            await api(player, 'get', '/api/v1/trainer-cockpit', undefined, 403)
            await player.getByLabel('Erfahrung').fill('Nicht speichern')
            await main(player).getByRole('link', {name:'Abbrechen', exact:true}).click()
            await expect(player).toHaveURL(url => url.pathname === "/settings" && url.searchParams.get("tab") === "roles")
            await player.goto(path)
            await expect(player.getByLabel('Erfahrung')).toHaveValue('')
            await player.getByLabel('Erfahrung').fill('Übungsleitung 🏀 فريق Équipe')
            await fits(player)
            await button(player, 'Antrag senden').click()
            await expect(player.getByText('Dein Trainerantrag wird bereits geprüft.')).toBeVisible()
            const [application] = await api(player, 'get', '/api/v1/role-applications')
            expect(application.status).toBe('pending')
            expect((await api(player, 'get', '/api/v1/me')).roles).not.toContain('coach')
            await api(player, 'get', '/api/v1/trainer-cockpit', undefined, 403)
            const queue = review + '?application_id=' + application.id
            if (reviewer) await reviewer.goto(queue)
            else reviewer = await signIn(admin, queue)
            const item = main(reviewer).locator('article').filter({ hasText: person.name })
            const note = approve ? 'Angaben bestätigt' : 'Bitte Qualifikation ergänzen'
            await item.getByLabel('Prüfnotiz').fill(note)
            const saved = submitted(reviewer, 'PUT', review + '/' + application.id + (approve ? '/approve' : '/reject'))
            await button(item, approve ? 'Freigeben' : 'Ablehnen').click()
            expect([302,303]).toContain((await saved).status())
            await fits(reviewer)
            const again = await signIn(person, path)
            await expect(main(again).getByText(note, {exact:true})).toBeVisible()
            await expect(main(again).getByText(approve ? 'Dein Trainerantrag wurde freigegeben.' : 'Dein Trainerantrag wurde abgelehnt.')).toBeVisible()
            await expect(button(again,'Antrag senden')).toHaveCount(approve ? 0 : 1)
            await fits(again)
            const [result] = await api(again, 'get', '/api/v1/role-applications')
            expect(result.status).toBe(approve ? 'approved' : 'rejected')
            const roles = (await api(again, 'get', '/api/v1/me')).roles
            expect(roles).toContain('player')
            expect(roles.includes('coach')).toBe(approve)
            await api(again, 'get', '/api/v1/trainer-cockpit', undefined, approve ? 200 : 403)
            const cockpit = await again.goto('/trainer-cockpit')
            expect(cockpit.status()).toBe(approve ? 200 : 403)
            await expect(main(again)).toBeVisible()
            await fits(again)
        }
    })
})

test('T15-12 | Offener Teamplan, Vorlage und private Kopie nach Rollenentzug', async ({ page, browser, baseURL, lifecycleFixture, request }) => {
    await accounts({ page, browser, baseURL, lifecycleFixture, request }, async ({ member, owner, A, B, signIn }) => {
        const plans = '/training?tab=plans'
        const head = await signIn(owner, plans)
        const memberPath = club => '/api/v1/teams/' + club.team + '/members/' + member.id
        for (const club of [A,B]) await api(head,'put',memberPath(club),{role:'Coach'})
        const coach = await signIn(member, plans)
        for (const club of [A,B]) {
            const team = await api(coach,'get','/api/v1/teams/' + club.team)
            await api(coach,'post','/api/v1/team-role-offers/' + team.role_offers[0].id + '/accept',{})
        }
        const create = club => api(coach,'post','/api/v1/training/plans',{
            title: 'Freigabe ' + club.name, cadence:'weekly', share_permission:'read',
            status:'published', team_id:club.team, target_type:'team', team_mode:'all',
        },201)
        const plan = await create(A)
        const other = await create(B)
        const root = '/api/v1/training/plans/' + plan.id
        const draft = await api(coach,'post',root + '/template',{title:'Interner Entwurf'},201)
        const article = main(coach).locator('article').filter({ has: coach.getByRole('heading', { name:plan.title,exact:true }) })
        await coach.reload()
        await expect(button(article,'Als Vorlage kopieren')).toBeVisible()
        await api(head,'put',memberPath(A),{role:'Player'})
        await api(coach,'post','/training/plans/' + plan.id + '/duplicate',{},403)
        for (const operation of ['template','duplicate','handover']) await api(coach,'post', root + '/' + operation,{},403)
        await api(coach,'put',root,{title:'Nicht gespeichert'},403)
        await coach.reload()
        await expect(article.getByText('Nur lesen',{exact:true})).toBeVisible()
        await expect(button(article,'Als Vorlage kopieren')).toHaveCount(0)
        await expect(main(coach).getByText('Interner Entwurf',{exact:true})).toHaveCount(0)
        await fits(coach)
        await api(coach,'get','/api/v1/training/plans/' + draft.id,undefined,404)
        await api(coach,'post','/api/v1/training/templates/' + draft.id + '/instantiate',{},404)
        expect((await api(coach,'get', root)).title).toBe(plan.title)
        await api(coach,'post','/api/v1/training/plans/' + other.id + '/template',{},201)
    })
})
