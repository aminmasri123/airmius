import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ isolationFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })

async function accounts({ page, browser, baseURL, isolationFixture, request }, scenario) {
    test.setTimeout(240000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(isolationFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = isolationFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated22.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-isolation'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ISOLATION=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + isolationFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const loginAs = async (tab,{login},path) => {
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
        await tab.waitForURL(url => url.pathname === path.split('?')[0], {timeout: 26000})
        await expect(tab.locator('main')).toBeVisible()
    }
    const signIn = async (account, path='/training?tab=logs') => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await loginAs(tab,account,path)
        return tab
    }
    try {
        await scenario({ ...fixture, signIn, loginAs })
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

const root = '/api/v1/training/logs'
const web = id => '/training/logs/' + id
const feedback = async (page, message) => {
    await page.getByLabel('Antwort schreiben').fill(message)
    await button(page, 'Feedback senden').click()
    await expect(page.getByText(message, { exact: true })).toBeVisible()
    await fits(page)
}

test('T09-07 T15-12 T37-04 | Private, Trainer- und Teamberichte sowie Rückmeldungen vor und nach Rollenentzug', async ({ page, browser, baseURL, isolationFixture, request }) => {
    await accounts({ page, browser, baseURL, isolationFixture, request }, async ({ A, B, shared, signIn }) => {
        const athlete = await signIn(shared)
        const create = (privacy_scope, team_id) => api(athlete, 'post', root, {
            title: 'Freigabe ' + privacy_scope + ' ' + team_id, privacy_scope, team_id, status: 'completed',
            duration_minutes: 30, wellness: { pain: 6, sleep_hours: 5 }, notes: 'Persönliche Notiz',
        }, 201)
        const own = await create('private', A.teamId)
        const coached = await create('trainer', A.teamId)
        const team = await create('team', A.teamId)
        const second = await create('trainer', B.teamId)
        const coach = await signIn(A.coach)
        const peer = await signIn(A.player)
        const other = await signIn(B.coach)
        const visible = async (user, yes, no) => {
            const ids = (await api(user, 'get', root)).map(item => item.id)
            for (const log of yes) expect(ids).toContain(log.id)
            for (const log of no) {
                expect(ids).not.toContain(log.id)
                await api(user, 'get', root + '/' + log.id, null, 404)
                expect((await user.request.get(web(log.id), { maxRedirects: 0 })).status()).toBe(403)
            }
        }
        await visible(athlete, [own, coached, team, second], [])
        await visible(coach, [coached, team], [own, second])
        await visible(peer, [team], [own, coached, second])
        await visible(other, [second], [own, coached, team])
        await coach.goto(web(coached.id))
        await feedback(coach, 'Ruhige Intervalle empfohlen.')
        await athlete.goto(web(coached.id))
        await expect(athlete.getByText('Ruhige Intervalle empfohlen.')).toBeVisible()
        await feedback(athlete, 'Danke für die Rückmeldung.')
        await coach.reload()
        await expect(coach.getByText('Danke für die Rückmeldung.')).toBeVisible()
        await coach.goto(web(team.id))
        await feedback(coach, 'Vertraulicher Trainingshinweis')
        await peer.goto(web(team.id))
        await expect(peer.getByText(team.title).filter({ visible: true }).first()).toBeVisible()
        await expect(peer.getByText('Vertraulicher Trainingshinweis')).toHaveCount(0)
        await expect(peer.getByText('Persönliche Notiz')).toHaveCount(0)
        await expect(peer.getByLabel('Antwort schreiben')).toHaveCount(0)
        const publicLog = await api(peer, 'get', root + '/' + team.id)
        expect(publicLog.can_feedback).toBe(false)
        expect(publicLog.feedbacks).toEqual([])
        expect(publicLog.metrics.wellness).toBeUndefined()
        expect(publicLog.athlete).not.toHaveProperty('email')
        await api(peer, 'post', root + '/' + team.id + '/feedback', {body: 'Keine Berechtigung'}, 403)
        const owner = await signIn(A.owner)
        await api(owner, 'put', '/api/v1/teams/' + A.teamId + '/members/' + A.coach.id, {role: 'Player'})
        await api(coach, 'post', web(team.id) + '/feedback', {body: 'Veraltetes Formular'}, 403)
        await coach.reload()
        await expect(coach.getByLabel('Antwort schreiben')).toHaveCount(0)
        await expect(coach.getByText('Vertraulicher Trainingshinweis')).toHaveCount(0)
        await visible(coach, [team], [coached])
        await visible(other, [second], [team])
        await athlete.goto(web(team.id))
        await feedback(athlete, 'Antwort nach dem Entzug')
        const after = await api(athlete, 'get', root + '/' + team.id)
        expect(after.feedbacks.map(item => item.body)).toEqual(expect.arrayContaining(['Vertraulicher Trainingshinweis', 'Antwort nach dem Entzug']))
    })
})

test('T37-04 | Beim Teilen eines freien Berichts ein eindeutiges Team wählen', async ({ page, browser, baseURL, isolationFixture, request }) => {
    await accounts({ page, browser, baseURL, isolationFixture, request }, async ({ A, B, shared, signIn }) => {
        const athlete = await signIn(shared, '/training/logs/create')
        const privacy = athlete.getByLabel('Sichtbarkeit')
        await privacy.selectOption('private')
        await expect(athlete.getByRole('checkbox', { name: /Trainer beim Speichern informieren/ })).toHaveCount(0)
        await privacy.selectOption('team')
        const team = athlete.locator('#training-log-team')
        const next = athlete.getByRole('button', { name: /^Weiter/ })
        await expect(next).toBeDisabled()
        for (const club of [A, B]) {
            await expect(team.locator('option[value="' + club.teamId + '"]')).toContainText(club.name)
        }
        await team.selectOption(String(A.teamId))
        await expect(next).toBeEnabled()
        await fits(athlete)
        await next.click()
        await button(athlete, 'Abschließen').click()
        await button(athlete, 'Training speichern').filter({ visible: true }).first().click()
        await expect(athlete).toHaveURL(/\/training\/logs\/\d+$/, { timeout: 20000 })
        const log = await api(athlete, 'get', '/api/v1' + new URL(athlete.url()).pathname)
        expect(log.team_id).toBe(A.teamId)
        expect(log.metrics.privacy_scope).toBe('team')
    })
})

test('T15-01 | Trainerantrag, Status und Zugriff während der Prüfung', async ({ page, browser, baseURL, isolationFixture, request }) => {
    await accounts({ page, browser, baseURL, isolationFixture, request }, async ({ A, signIn }) => {
        const path = '/settings/roles/trainer-application'
        const player = await signIn(A.player, path)
        await player.getByLabel('Erfahrung').fill('Übungsleitung im lokalen Trainingsbeispiel')
        await button(player, 'Antrag senden').click()
        await expect(player.getByText('Dein Trainerantrag wird bereits geprüft.')).toBeVisible()
        const [application] = await api(player, 'get', '/api/v1/role-applications')
        expect(application.status).toBe('pending')
        await api(player, 'put', '/api/v1/admin/trainer-applications/' + application.id + '/approve', {}, 403)
        const again = await signIn(A.player, path)
        await api(again, 'get', '/api/v1/trainer-cockpit', undefined, 403)
        await expect(again.getByText('Dein Trainerantrag wird bereits geprüft.')).toBeVisible()
        await fits(again)
    })
})
