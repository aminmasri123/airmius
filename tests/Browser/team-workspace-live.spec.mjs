import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ teamFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })
const suffix = () => randomBytes(5).toString('hex')

async function accounts({ page, browser, baseURL, teamFixture, request }, scenario, seed = 'seed-teams') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(teamFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = teamFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated18.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + teamFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const signIn = async login => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await tab.goto('/login?redirect=%2Fteams', { waitUntil: 'domcontentloaded' })
        await button(tab, 'Nur notwendige').click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        await expect(tab).toHaveURL(/\/teams(?:[/?]|$)/, { timeout: 20000 })
        return tab
    }
    try {
        await scenario({ ...fixture, signIn })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

const dialog = page => page.locator('dialog[open]')
const box = (root, name) => root.getByRole('combobox', { name, exact: true })
const linked = (page, team) => page.getByRole('link', { name: team, exact: true })
const card = (page, team) => linked(page, team).locator('xpath=../../..').locator('..')

async function openClub(page, club) {
    await page.goto('/teams?locale=de&club_id=' + club.id)
    const toggle = button(page, club.name + ' · Teams')
    await expect(toggle).toBeVisible()
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await expect(toggle).toHaveAttribute('aria-expanded', 'true')
}

async function createTeam(page, club, name) {
    await openClub(page, club)
    const container = page.locator('div.space-y-4.rounded-xl.bg-card').filter({ has: button(page, club.name + ' · Teams') })
    await button(container, '+ Team').click()
    const modal = dialog(page)
    await modal.getByPlaceholder('Teamname').fill(name)
    await modal.getByPlaceholder('Sportart suchen').fill('Tennis')
    await modal.getByText('Tennis', { exact: true }).first().click()
    const saved = submitted(page, 'POST', '/teams')
    await button(modal, 'Erstellen').click()
    expect((await saved).status()).toBe(302)
    await expect(modal).toHaveCount(0)
    await expect(linked(page, name)).toBeVisible()
    const id = Number(new URL(await linked(page, name).getAttribute('href')).pathname.split('/').pop())
    const team = await api(page, 'get', '/api/v1/teams/' + id)
    expect(team).toMatchObject({ name, club_id: club.id, sport_type: 'tennis' })
    return team
}

test('T23-01 T23-03 T23-05 | Team erstellen, Kader zuordnen und Rolle im zweiten Konto annehmen', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        const member = await signIn(B.secondLogin)
        await expect(button(member, '+ Team')).toHaveCount(0)
        const name = 'Training ' + suffix()
        const team = await createTeam(page, B, name)
        const target = card(page, name)
        const options = box(target, 'Vereinsmitglied wählen')
        await expect(options).not.toContainText(A.member)
        const id = await options.locator('option').filter({ hasText: B.second }).getAttribute('value')
        await options.selectOption(id)
        await box(target, 'Teamrolle').selectOption('Player')
        const posted = submitted(page, 'POST', '/teams/' + team.id + '/members')
        await button(target, 'Hinzufügen').click()
        expect((await posted).status()).toBe(302)
        await expect(options).not.toContainText(B.second)
        const role = box(target, B.second + ': Teamrolle')
        await expect(role).toHaveValue('Player')
        const offered = submitted(page, 'PUT', '/teams/' + team.id + '/members/' + id)
        await role.selectOption('Coach')
        expect((await offered).status()).toBe(303)
        const endpoint = '/api/v1/teams/' + team.id
        const pending = await api(member, 'get', endpoint)
        expect(pending.users.filter(row => row.id === Number(id)).map(row => row.team_role)).toEqual(['Player'])
        expect(pending.role_offers).toHaveLength(1)
        await member.goto('/teams/' + team.id)
        const accepted = submitted(member, 'POST', '/team-role-offers/' + pending.role_offers[0].id + '/accept')
        await button(member.getByRole('article').filter({ hasText: 'Angebot offen' }), 'Annehmen').click()
        expect((await accepted).status()).toBe(302)
        await openClub(page, B)
        await expect(role).toHaveValue('Coach')
        const current = await api(member, 'get', endpoint)
        expect(current.users.filter(row => row.id === Number(id)).map(row => row.team_role)).toEqual(['Coach'])
        expect(current.can_manage_members).toBe(true)
        expect((await api(member, 'get', '/api/v1/teams/' + B.teamId)).can_manage_members).toBe(false)
        await api(member, 'get', '/api/v1/teams/' + A.teamId, undefined, 404)
        await fits(page)
    })
})

test('T23-04 | Beitritt ablehnen und nach neuem Antrag genau einmal aufnehmen', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { B } }) => {
        await signIn(login)
        const member = await signIn(B.secondLogin)
        const path = '/teams/' + B.teamId
        const membership = async () => (await api(page, 'get', '/api/v1' + path)).users.filter(row => row.name === B.second)
        for (const [label, action] of [['Ablehnen', 'decline'], ['Annehmen', 'approve']]) {
            await member.goto(path)
            const sent = submitted(member, 'POST', path + '/join-requests')
            await button(member, 'Beitritt anfragen').click()
            expect((await sent).status()).toBe(302)
            await expect(button(member, 'Beitritt anfragen')).toHaveCount(0)
            await openClub(page, B)
            const target = card(page, B.team)
            const result = page.waitForResponse(r => r.request().method() === 'POST'
                && r.url().includes('/team-join-requests/') && r.url().endsWith('/' + action))
            await button(target, label).click()
            expect((await result).status()).toBe(302)
            await expect(button(target, label)).toHaveCount(0)
            expect(await membership()).toHaveLength(action === 'approve' ? 1 : 0)
        }
        expect((await membership())[0].team_role).toBe('Player')
        await member.goto(path)
        await expect(button(member, 'Beitritt anfragen')).toHaveCount(0)
        await fits(member)
    })
})

test('T23-06 | Teamwechsel beantragen, ablehnen und wirksam freigeben', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        const member = await signIn(B.memberLogin)
        const team = await createTeam(page, B, 'Wechsel ' + suffix())
        const path = '/api/v1/teams/' + team.id
        const apply = source_team_id => ({ source_team_id, role: 'Player' })
        await api(member, 'post', path + '/transfer-requests', apply(A.teamId), 422)
        for (const action of ['decline', 'approve']) {
            const transfer = await api(member, 'post', path + '/transfer-requests', apply(B.teamId), 201)
            expect(transfer.status).toBe('pending')
            const decision = '/api/v1/team-transfer-requests/' + transfer.id + '/' + action
            await api(member, 'post', decision, {}, 403)
            const answer = await api(page, 'post', decision, {})
            expect(answer).toMatchObject({ status: action === 'approve' ? 'applied' : 'declined', effective_on: transfer.effective_on })
            await api(page, 'post', decision, {}, 422)
            const count = async id => (await api(page, 'get', '/api/v1/teams/' + id)).users.filter(row => row.id === B.memberId).length
            expect(await count(B.teamId)).toBe(action === 'approve' ? 0 : 1)
            expect(await count(team.id)).toBe(action === 'approve' ? 1 : 0)
        }
        await openClub(page, B)
        await expect(box(card(page, team.name), B.member + ': Teamrolle')).toHaveValue('Player')
        await fits(page)
    })
})

test('T23-07 | Team entfernen sperrt Chat, Dateibereich und Training bei fortbestehendem Verein', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { B } }) => {
        await signIn(login)
        const member = await signIn(B.memberLogin)
        const chat = '/api/v1/chat/conversations/' + B.chatId
        const files = '/api/v1/files?scope=team&team_id=' + B.teamId
        const event = '/api/v1/events/' + B.trainingId
        await api(member, 'get', chat)
        expect((await api(member, 'get', files)).files.map(row => row.id)).toContain(B.fileId)
        await api(member, 'get', event)
        await openClub(page, B)
        await button(card(page, B.team), B.member + ': Entfernen').click()
        await dialog(page).getByPlaceholder('entfernen').fill('entfernen')
        const removed = submitted(page, 'DELETE', '/teams/' + B.teamId + '/members/' + B.memberId)
        await button(dialog(page), 'Mitglied entfernen').click()
        expect((await removed).status()).toBe(303)
        await expect(dialog(page)).toHaveCount(0)
        expect((await api(page, 'get', '/api/v1/teams/' + B.teamId)).users).toHaveLength(0)
        await api(member, 'get', chat, undefined, 404)
        await api(member, 'get', files, undefined, 404)
        await api(member, 'get', event, undefined, 404)
        await openClub(member, B)
        await expect(linked(member, B.team)).toBeVisible()
        await fits(member)
    })
})

async function upload(page, id, label, color, size, selector) {
    const data = await page.evaluate(({ color, size }) => {
        const canvas = document.createElement('canvas')
        canvas.width = size
        canvas.height = 64
        const context = canvas.getContext('2d')
        context.fillStyle = color
        context.fillRect(0, 0, size, 64)
        return canvas.toDataURL('image/png').split(',')[1]
    }, { color, size })
    const chooser = page.waitForEvent('filechooser')
    await page.getByRole('button', { name: label }).click()
    const saved = submitted(page, 'POST', '/teams/' + id + '/images')
    await (await chooser).setFiles({ name: 'team.png', mimeType: 'image/png', buffer: Buffer.from(data, 'base64') })
    expect((await saved).status()).toBe(302)
    const image = page.locator(selector)
    await expect(image).toHaveJSProperty('naturalWidth', size, { timeout: 12500 })
    return image.getAttribute('src')
}

test('T23-02 T23-08 | Teamprofil, Bilder und Statistik mit Einzelterminen abgleichen', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        const member = await signIn(B.memberLogin)
        await openClub(page, B)
        const target = card(page, B.team)
        const name = 'Profil ' + suffix()
        const path = '/teams/' + B.teamId
        await button(target, 'Bearbeiten').click()
        await target.getByPlaceholder('Teamname').fill(name)
        const saved = submitted(page, 'PUT', path)
        await button(target, 'Speichern').click()
        expect((await saved).status()).toBe(303)
        await linked(page, name).click()
        await expect(page).toHaveURL(new RegExp(path + '$'))
        const logo = await upload(page, B.teamId, 'Teamlogo ändern', '#10aa55', 64, 'main img[width="96"]')
        const cover = await upload(page, B.teamId, 'Titelbild', '#00aa88', 160, 'main img[width="1200"]')
        await member.goto(path)
        await expect(member.locator('main img[width="96"]')).toHaveAttribute('src', logo)
        await expect(member.locator('main img[width="1200"]')).toHaveAttribute('src', cover)
        await expect(button(member, 'Teamlogo ändern')).toHaveCount(0)
        await expect(button(member, 'Titelbild')).toHaveCount(0)
        const view = await api(member, 'get', '/api/v1' + path)
        expect(view.name).toBe(name)
        expect(view.users[0]).not.toHaveProperty('email')
        expect(view).not.toHaveProperty('attendance_stats')
        await api(member, 'get', '/api/v1/teams/' + A.teamId, undefined, 404)
        await api(member, 'get', '/api/v1' + path + '/attendance-stats?days=7', undefined, 403)
        await expect(box(member, 'Zeitraum')).toHaveCount(0)
        for (const session of B.sessions) {
            const rows = await api(page, 'get', '/api/v1/events/' + session.id + '/attendance')
            expect(rows.find(row => row.id === B.memberId).attendance_status).toBe(session.attendance)
        }
        const stats = page.locator('section').filter({ has: box(page, 'Zeitraum') }).last()
        await expect(stats).toContainText('66.7%')
        for (const [period, count, rate] of [['30', 2, 50], ['7', 1, 100], ['90', 3, 66.7], ['', 3, 66.7]]) {
            const result = submitted(page, 'GET', path + '/attendance-stats')
            await box(page, 'Zeitraum').selectOption(period)
            const { data } = await (await result).json()
            expect(data.trainings_total).toBe(count)
            expect(data.members).toHaveLength(1)
            expect(data.members[0]).toMatchObject({ user_id: B.memberId, attendance_rate: rate })
            await expect(stats).toContainText(rate + '%')
            await expect(stats).not.toContainText(A.member)
        }
        await fits(page)
        await fits(member)
    })
})

test('T23-09 | Nur Kassenberechtigte buchen Regel, Barstatus und Storno', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { B } }) => {
        await signIn(login)
        const member = await signIn(B.memberLogin)
        const path = '/teams/' + B.teamId
        await page.goto(path)
        const title = 'Teamdienst ' + suffix()
        const rule = page.locator('form').filter({ has: page.getByPlaceholder('Zu spät zum Training') })
        await rule.getByPlaceholder('Zu spät zum Training').fill(title)
        await rule.locator('select').nth(1).selectOption('fixed')
        await rule.getByPlaceholder('1.00').fill('3.50')
        const created = submitted(page, 'POST', path + '/penalty-rules')
        await button(rule, 'Regel anlegen').click()
        const response = await created
        expect(response.status()).toBe(201)
        const item = (await response.json()).data
        const form = page.locator('form').filter({ has: button(page, 'Strafe buchen') })
        const posted = []
        for (const [label, action, status] of [['Bezahlt', 'paid', 'paid'], ['Storno', 'cancel', 'cancelled']]) {
            await form.locator('select').first().selectOption(String(B.memberId))
            await form.locator('select').nth(1).selectOption(String(item.id))
            const booking = submitted(page, 'POST', path + '/penalty-fees')
            await button(form, 'Strafe buchen').click()
            const booked = await booking
            expect(booked.status()).toBe(201)
            const fee = (await booked.json()).data
            expect(fee.status).toBe('open')
            expect(Number(fee.amount)).toBe(3.5)
            const url = path + '/penalty-fees/' + fee.id + '/' + action
            await api(member, 'post', '/api/v1' + url, {}, 403)
            const changed = submitted(page, 'POST', url)
            if (action === 'cancel') page.once('dialog', d => d.accept())
            await button(page, label).click()
            expect((await changed).status()).toBe(200)
            posted.unshift({ id: fee.id, status })
            const current = await api(member, 'get', '/api/v1' + path + '/penalties')
            expect(current.can_manage).toBe(false)
            expect(current.fees.map(({ id, status }) => ({ id, status }))).toEqual(posted)
            expect(current.summary.open_count).toBe(0)
            await expect(button(page, label)).toHaveCount(0)
        }
        await member.goto(path)
        await expect(member.getByText(title, { exact: false }).first()).toBeVisible()
        await expect(button(member, 'Strafe buchen')).toHaveCount(0)
        await fits(page)
        await fits(member)
    })
})

test('T23-10 | Löschdialog abbrechen und Team mit Abhängigkeiten geschützt bestätigen', async ({ page, browser, baseURL, request, teamFixture }) => {
    await accounts({ page, browser, baseURL, request, teamFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        await openClub(page, B)
        const target = card(page, B.team)
        const path = '/teams/' + B.teamId
        const attempts = []
        page.on('request', r => {
            if (r.method() === 'DELETE' && new URL(r.url()).pathname === path) attempts.push(r.method())
        })
        await button(target, 'Löschen').click()
        await expect(button(dialog(page), 'Endgültig löschen')).toBeDisabled()
        await button(dialog(page), 'Abbrechen').click()
        await expect(dialog(page)).toHaveCount(0)
        expect(attempts).toEqual([])
        await button(target, 'Löschen').click()
        await dialog(page).getByPlaceholder('delete').fill('delete')
        const response = submitted(page, 'DELETE', path)
        await button(dialog(page), 'Endgültig löschen').click()
        expect((await response).status()).toBe(303)
        await expect(dialog(page).locator('#team-action-error')).toContainText('Team hat noch verknüpfte Daten')
        expect(attempts).toEqual(['DELETE'])
        await button(dialog(page), 'Abbrechen').click()
        for (const club of [A, B]) {
            const team = await api(page, 'get', '/api/v1/teams/' + club.teamId)
            expect(team.name).toBe(club.team)
            expect(team.users.map(row => row.id)).toEqual([club.memberId])
            expect(team.events_count).toBe(5)
            expect((await api(page, 'get', '/api/v1/files?scope=team&team_id=' + club.teamId)).files.map(row => row.id)).toContain(club.fileId)
        }
        await fits(page)
    })
})
