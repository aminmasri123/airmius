import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const date = offset => new Date(Date.now() + offset * 86400000).toISOString().slice(0, 10)
const capture = async (page, locator, title) => {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function api(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: '/api/v1' + path, data, validateStatus: () => true })
        return { status: res.status, data: res.data.data, errors: res.data.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}

const test = base.extend({
    trainingFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, trainingFixture }, use, testInfo) => {
        test.setTimeout(150000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + trainingFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = trainingFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + trainingFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-trainer-cockpit'])
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TRAINER_COCKPIT=')).slice('BROWSER_QA_TRAINER_COCKPIT='.length))
        const contexts = []
        const login = async email => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(11000)
            await page.goto('/login?redirect=%2Ftraining', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(email)
            await page.locator('#password').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(page).toHaveURL(/\/training(?:[/?]|$)/, { timeout: 20000 })
            return page
        }
        try {
            await use({ ...fixture, login: account => login(account.email) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

test('T15-02 T15-10 T15-11 cockpit filters, sensitive data and coach feedback', async ({ sessions }) => {
    const { login, coach, athlete, first, second, other, foreign } = sessions
    const trainer = await login(coach)
    const player = await login(athlete)
    const teammate = await login(other)
    const log = (user, team, title, days, minutes, privacy = 'trainer') => api(user, 'post', '/training/logs', {
        title, team_id: team.id, status: 'completed', privacy_scope: privacy, wellness: { rpe: 6 },
        sport_type: team === first ? 'fussball' : 'laufen', duration_minutes: minutes,
        performed_at: days ? date(days) + 'T09:00:00Z' : new Date(Date.now() - 60000).toISOString(),
    }, 201)
    const current = await log(player, first, 'Aktueller Sprint', 0, 37)
    await log(player, first, 'Früherer Sprint', -12, 21)
    const hidden = await log(player, first, 'Privater Sprint', 0, 101, 'private')
    await log(teammate, second, 'Zweiter Kader', 0, 58)
    await api(player, 'post', '/training/availability', {
        starts_on: date(0), status: 'limited', visibility: 'trainer', note: 'Privater Vermerk',
    }, 201)
    const url = '/trainer-cockpit'
    await api(trainer, 'get', url + '?team_id=' + foreign.id, undefined, 403)
    await api(trainer, 'get', url + '?team_id=' + first.id + '&athlete_id=' + other.id, undefined, 403)
    await api(trainer, 'get', '/training/logs/' + hidden.id, undefined, 404)
    await trainer.goto(url)
    const teams = trainer.getByRole('combobox', { name: 'Alle Teams' })
    const players = trainer.getByRole('combobox', { name: 'Alle Sportler' })
    const stats = trainer.locator('[aria-live="polite"] strong').first()
    await expect(teams.locator('option')).toHaveCount(3)
    await expect(stats).toContainText('95 Minuten')
    await teams.selectOption(String(first.id))
    await expect(stats).toContainText('37 Minuten')
    await players.selectOption(String(athlete.id))
    await expect(trainer).toHaveURL(new RegExp('athlete_id=' + athlete.id + '(?:&|$)'))
    await button(trainer, '30 Tage').click()
    await expect(stats).toContainText('58 Minuten')
    await expect(stats).toContainText('Einheiten 2')
    await expect(stats).not.toContainText('diese Woche')
    const details = trainer.locator('details').filter({ hasText: 'Aktueller Sprint' })
    await details.locator('summary').click()
    await expect(details).toContainText('Früherer Sprint')
    await expect(details).not.toContainText('Privater Sprint')
    await trainer.getByLabel('Kalenderwoche').fill(date(-12))
    await expect(stats).toContainText('21 Minuten')
    await expect(trainer.getByRole('link', { name: /Aktueller Sprint/ })).toHaveCount(0)
    await button(trainer, '7 Tage').click()
    await expect(stats).toContainText('37 Minuten')
    await teams.selectOption(String(second.id))
    await expect(stats).toContainText('58 Minuten')
    await expect(players).toHaveValue('')
    await expect(players.locator('option').filter({ hasText: athlete.name })).toHaveCount(0)
    await teams.selectOption(String(first.id))
    await expect(stats).toContainText('37 Minuten')
    await capture(trainer, stats, 'T15-02-Teamauswahl')
    await trainer.getByRole('button', { name: /Feedback$/ }).first().click()
    const queue = trainer.getByRole('heading', { name: 'Offenes Feedback', exact: true }).locator('..')
    const open = queue.getByRole('link', { name: /Aktueller Sprint/ })
    await expect(open).toHaveAttribute('href', new RegExp('/training/logs/' + current.id + '$'))
    await expect(queue).not.toContainText('Zweiter Kader')
    await expect(queue).not.toContainText('Privater Sprint')
    await open.click()
    const response = 'Nächste Einheit mit lockerem Auslaufen'
    await trainer.getByLabel('Antwort schreiben').fill(response)
    await button(trainer, 'Feedback senden').click()
    await expect(trainer.getByText(response, { exact: true })).toBeVisible()
    await player.goto('/training/logs/' + current.id)
    await expect(player.getByText(response, { exact: true })).toBeVisible()
    await trainer.goto(url + '?team_id=' + first.id + '&athlete_id=' + athlete.id)
    await trainer.getByRole('button', { name: /Feedback$/ }).first().click()
    await expect(queue).toBeVisible()
    await expect(open).toHaveCount(0)
    await trainer.getByRole('link', { name: 'Verfügbarkeit', exact: true }).click()
    await button(trainer, athlete.name).click()
    await expect(trainer.locator('article').filter({ hasText: 'Aktuell' })).toContainText('Eingeschränkt')
    await expect(trainer.getByText('Privater Vermerk')).toHaveCount(0)
    expect((await api(trainer, 'get', '/training/availability?user_id=' + athlete.id)).current.note).toBeNull()
})

test('T15-03 T15-04 T15-05 T15-06 T15-10 draft, copy, revise, publish and record a missed session', async ({ sessions }) => {
    const { login, coach, athlete, first, outsider } = sessions
    const trainer = await login(coach)
    const player = await login(athlete)
    const guest = await login(outsider)
    const title = 'Schnelligkeit ' + athlete.id
    const plan = view => view.locator('article').filter({ has: view.getByRole('heading', { name: title, exact: true }) })
    await trainer.goto('/training?tab=plans')
    await button(trainer, 'Neuer Plan').click()
    const wizard = trainer.locator('form').filter({ has: button(trainer, 'Zurück') })
    const next = button(wizard, 'Weiter')
    await wizard.getByLabel('Planname', { exact: true }).fill(title)
    await wizard.getByRole('button', { name: /Wöchentlich$/ }).click()
    await next.click()
    await expect(wizard.getByRole('heading', { name: 'Ziel und Zeitraum', exact: true })).toBeVisible()
    await next.click()
    await wizard.getByRole('combobox', { name: /^Status/ }).selectOption('draft')
    await wizard.getByRole('combobox', { name: /^Berechtigung/ }).selectOption('read')
    await wizard.getByRole('button', { name: /Vereinsteam/ }).click()
    await wizard.getByRole('combobox', { name: /^Vereinsteam/ }).selectOption({ label: first.name })
    await next.click()
    await wizard.getByRole('button', { name: /^Ballkontrolle \+ Sprints/ }).click()
    await next.click()
    await next.click()
    await button(wizard, 'Plan speichern').click()
    await expect(trainer).toHaveURL(/\/training$/)
    await trainer.goto('/training?tab=plans')
    await expect(plan(trainer).getByText('Entwurf', { exact: true })).toBeVisible()
    const [original] = await api(trainer, 'get', '/training/plans?include_items=1')
    expect(original).toMatchObject({ title, status: 'draft', team_id: first.id, cadence: 'weekly' })
    const path = '/training/plans/' + original.id
    await api(player, 'get', path, undefined, 404)
    await button(plan(trainer), 'Kopie').first().click()
    await expect(button(plan(trainer), 'Kopie')).toHaveCount(2)
    const copied = (await api(trainer, 'get', path)).items
    expect(copied[1]).toMatchObject({ title: copied[0].title + ' Kopie', scheduled_at: null })
    await trainer.goto(path + '/items/' + copied[1].id + '/edit')
    const minutes = trainer.getByLabel('Dauer', { exact: true })
    await minutes.fill('31')
    await trainer.locator('form').filter({ has: minutes }).locator('button[type="submit"]').click()
    await expect(trainer).toHaveURL(new RegExp('/items/' + copied[1].id + '$'))
    await trainer.goto('/training?tab=plans')
    const draft = await api(trainer, 'get', path)
    expect(draft.items.map(item => item.duration_minutes)).toEqual([60, 31])
    await player.goto('/training?tab=plans')
    await expect(player.getByRole('heading', { name: 'Trainingspläne', level: 2, exact: true })).toBeVisible()
    await expect(plan(player)).toHaveCount(0)
    await button(plan(trainer), 'Freigeben').click()
    await expect(plan(trainer).getByText('Freigegeben', { exact: true })).toBeVisible()
    await player.reload()
    await expect(plan(player).getByText('Nur lesen', { exact: true })).toBeVisible()
    await expect(button(plan(player), 'Details')).toHaveCount(2)
    await capture(player, plan(player), 'T15-05-Freigabe')
    await api(guest, 'get', path, undefined, 404)
    const published = await api(player, 'get', path)
    expect(published.items.map(i => [i.id, i.duration_minutes])).toEqual(draft.items.map(i => [i.id, i.duration_minutes]))
    const missed = await api(player, 'post', path + '/items/' + copied[1].id + '/missed', { reason: 'keine_zeit' }, 201)
    expect(missed).toMatchObject({ status: 'missed', user_id: athlete.id })
    expect((await api(trainer, 'get', '/trainer-cockpit?team_id=' + first.id)).coachPeriod.current)
        .toMatchObject({ duration_minutes: 0, session_count: 0 })
    const template = await api(trainer, 'post', path + '/template', { title: 'Neutrale Vorlage' }, 201)
    const copy = await api(trainer, 'post', '/training/templates/' + template.id + '/instantiate', {
        title: 'Neue Trainingswoche', starts_on: date(7), ends_on: date(13),
    }, 201)
    expect(copy).toMatchObject({ status: 'draft', team_id: null, assignments: [] })
    expect(copy.items.map(i => i.duration_minutes)).toEqual([60, 31])
    expect(copy.items.every(i => !i.scheduled_at)).toBe(true)
    expect((await api(trainer, 'get', path)).status).toBe('published')
    await api(player, 'get', '/training/plans/' + copy.id, undefined, 404)
})

test('T15-07 T15-12 substitute coach, team resignation and stale editor', async ({ sessions }) => {
    const { login, coach, backup, athlete, first, second, outsider } = sessions
    const trainer = await login(coach)
    const substitute = await login(backup)
    const player = await login(athlete)
    const guest = await login(outsider)
    const create = team => api(trainer, 'post', '/training/plans', {
        title: 'Technik ' + team.name, status: 'published', share_permission: 'read', cadence: 'weekly',
        team_id: team.id, team_mode: 'all', target_type: 'team',
        item_title: 'Grundtechnik', item_duration_minutes: 25, item_sport_type: 'fussball',
    }, 201)
    const original = await create(first)
    const other = await create(second)
    const path = '/training/plans/' + original.id
    const item = path + '/items/' + original.items[0].id
    const show = account => api(account, 'get', path)
    expect((await show(substitute)).can_write).toBe(false)
    await api(trainer, 'post', path + '/handover', { to_user_id: outsider.id }, 422)
    await api(trainer, 'post', path + '/handover', { to_user_id: athlete.id }, 422)
    await api(guest, 'get', path, undefined, 404)
    const note = 'Interne Aufteilung ' + first.id
    await api(trainer, 'post', path + '/handover', {
        to_user_id: backup.id, handover_note: note, responsibilities: ['Aufwärmen'],
    }, 201)
    const assigned = await show(substitute)
    expect(assigned.can_write).toBe(true)
    expect(assigned.handovers[0].handover_note).toBe(note)
    expect(assigned.created_by).toBe(coach.id)
    const member = await show(player)
    expect(member.can_write).toBe(false)
    expect(JSON.stringify(member)).not.toContain(note)
    const card = page => page.locator('article').filter({ has: page.getByRole('heading', { name: original.title, exact: true }) })
    await substitute.goto('/training?tab=plans')
    await expect(button(card(substitute), 'Kopie')).toBeVisible()
    await trainer.goto(item + '/edit')
    const duration = trainer.getByLabel('Dauer', { exact: true })
    await expect(duration).toHaveValue('25')
    const resign = await trainer.context().newPage()
    await resign.goto('/trainer-resignation')
    const firstTeam = resign.getByRole('heading', { name: first.name, exact: true })
    await button(firstTeam.locator('..'), 'Als Trainer dieses Teams zurücktreten').click()
    const confirm = button(resign, 'Verbindlich bestätigen')
    await expect(confirm).toBeDisabled()
    await resign.getByRole('checkbox', { name: /Rücktritt bestätigen/ }).check()
    await confirm.click()
    await expect(firstTeam).toHaveCount(0)
    await expect(resign.getByRole('heading', { name: second.name, exact: true })).toBeVisible()
    await capture(resign, button(resign, 'Trainerrolle aufgeben'), 'T15-12-Ruecktritt')
    await duration.fill('44')
    const rejected = trainer.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === item)
    const refreshed = trainer.waitForResponse(r => r.request().method() === 'GET' && new URL(r.url()).pathname === item + '/edit')
    await trainer.locator('form').filter({ has: duration }).locator('button[type="submit"]').click()
    // Forbidden web writes redirect back to the editor, whose GET is then refused.
    expect((await rejected).status()).toBe(303)
    expect((await refreshed).status()).toBe(403)
    await resign.goto('/training?tab=plans')
    await expect(card(resign).getByText('Nur lesen', { exact: true })).toBeVisible()
    await expect(button(card(resign), 'Kopie')).toHaveCount(0)
    const retained = await show(resign)
    expect(retained).toMatchObject({ can_write: false, can_delete: false })
    expect(retained.items[0].duration_minutes).toBe(25)
    expect(JSON.stringify(retained)).not.toContain(note)
    await api(resign, 'post', path + '/duplicate', {}, 403)
    await api(resign, 'post', path + '/template', {}, 403)
    await api(resign, 'post', path + '/publish', {}, 403)
    await api(resign, 'get', '/trainer-cockpit?team_id=' + first.id, undefined, 403)
    expect((await api(resign, 'get', '/training/plans/' + other.id)).can_write).toBe(true)
    expect((await show(substitute)).can_write).toBe(true)
})

test('T15-08 T15-09 library snapshot, scheduled session, athlete log', async ({ sessions }) => {
    const { login, coach, athlete, first } = sessions
    const trainer = await login(coach)
    const player = await login(athlete)
    const library = '/training/exercises'
    const exercise = await api(trainer, 'post', library, {
        name: 'Ballkontrolle', scope: 'personal', sport_type: 'fussball', difficulty: 'beginner',
    }, 201)
    const name = 'Ballkontrolle im Kreis ' + first.id
    const exercisePath = library + '/' + exercise.id
    await api(trainer, 'put', exercisePath, { name, sport_type: 'fussball', difficulty: 'intermediate' })
    const session = await api(trainer, 'post', '/training/sessions', {
        scope: 'team', team_id: first.id, title: 'Technik im Kreis', duration_minutes: 24, status: 'draft',
    }, 201)
    const revision = await api(trainer, 'put', '/training/sessions/' + session.id, {
        title: 'Technik im Kreis', duration_minutes: 32, status: 'ready',
    })
    expect(revision.revision).toBe(2)
    const plan = await api(trainer, 'post', '/training/plans', {
        title: 'Technikplan ' + athlete.id, status: 'draft', share_permission: 'read', cadence: 'weekly',
        team_id: first.id, team_mode: 'individual', target_type: 'team', user_ids: [athlete.id],
        item_title: revision.title, item_duration_minutes: 32, item_sport_type: 'fussball',
        item_scheduled_at: date(-1) + 'T09:00:00Z', item_training_session_id: session.id,
    }, 201)
    const path = '/training/plans/' + plan.id
    await trainer.goto(library)
    const search = trainer.locator('input[type="search"]').first()
    await search.fill('Nicht vorhanden')
    const card = trainer.locator('article').filter({ has: trainer.getByRole('heading', { name, exact: true }) })
    await expect(card).toHaveCount(0)
    await search.fill(name)
    await card.getByRole('combobox').selectOption(String(plan.id))
    await capture(trainer, card, 'T15-08-Uebung')
    await card.locator('button[type="submit"]').click()
    await expect(trainer).toHaveURL(new RegExp(path + '/items/\\d+$'))
    await api(trainer, 'delete', exercisePath)
    await trainer.goto(library)
    await expect(search).toBeVisible()
    await expect(card).toHaveCount(0)
    const item = plan.items[0]
    await api(trainer, 'put', path + '/items/' + item.id, {
        title: item.title, scheduled_at: date(-1) + 'T10:00:00Z', duration_minutes: 32,
        training_session_id: session.id, sport_type: 'fussball',
    })
    await api(trainer, 'post', path + '/publish', {})
    const published = await api(player, 'get', path)
    expect(published.items.some(i => i.title === name && i.source_exercise_id === exercise.id)).toBe(true)
    const active = published.items.find(i => i.id === item.id)
    expect(active.scheduled_at).toContain('T10:00')
    expect(active.training_session).toMatchObject({ id: session.id, revision: 2 })
    const log = await api(player, 'post', '/training/logs', {
        training_plan_item_id: item.id, team_id: first.id, title: 'Durchführung Technik', status: 'completed',
        performed_at: date(-1) + 'T10:00:00Z', duration_minutes: 29, privacy_scope: 'trainer',
    }, 201)
    expect(log).toMatchObject({ training_plan_id: plan.id, training_plan_item_id: item.id, duration_minutes: 29 })
    await player.goto('/training/logs/' + log.id)
    const row = player.getByRole('row').filter({ has: player.getByRole('cell', { name: 'Dauer', exact: true }) })
    await expect(row.getByRole('cell').nth(1)).toHaveText('32 min')
    await expect(row.getByRole('cell').nth(2)).toHaveText('29 min')
    await capture(player, row, 'T15-09-Soll-Ist')
})

test('T15-09 T15-12 published plan recipient change and administrative coach removal', async ({ sessions }) => {
    const { login, coach, athlete, other, first, second } = sessions
    const [owner, trainer, previous, next] = await Promise.all([
        login({ email: 'verein@airmius.test' }), login(coach), login(athlete), login(other),
    ])
    const teamPath = '/teams/' + first.id
    await api(owner, 'post', teamPath + '/members', { user_id: other.id, role: 'Player' }, 201)
    const session = await api(trainer, 'post', '/training/sessions', {
        scope: 'team', team_id: first.id, title: 'Technikwechsel', duration_minutes: 32, status: 'ready',
    }, 201)
    const plan = await api(trainer, 'post', '/training/plans', {
        title: 'Einsatz ' + first.id, status: 'published', share_permission: 'read', cadence: 'weekly',
        team_id: first.id, team_mode: 'individual', target_type: 'team', user_ids: [athlete.id],
        item_title: session.title, item_duration_minutes: 32, item_sport_type: 'fussball',
        item_scheduled_at: date(-1) + 'T09:00:00Z', item_training_session_id: session.id,
    }, 201)
    const path = '/training/plans/' + plan.id
    const item = plan.items[0]
    const itemPath = path + '/items/' + item.id
    expect((await api(previous, 'get', path)).items[0].id).toBe(item.id)
    await api(next, 'get', path, undefined, 404)
    await api(trainer, 'put', itemPath, {
        title: item.title, scheduled_at: date(-1) + 'T10:00:00Z', duration_minutes: 32,
        training_session_id: session.id, sport_type: 'fussball',
    })
    await trainer.goto('/training?tab=plans')
    const card = page => page.locator('article').filter({ has: page.getByRole('heading', { name: plan.title, exact: true }) })
    // The first button edits the item. The plan action edits its audience.
    await button(card(trainer), 'Bearbeiten').last().click()
    const recipient = user => trainer.locator('label').filter({ hasText: user.name }).getByRole('checkbox')
    await expect(recipient(athlete)).toBeChecked()
    await expect(recipient(other)).not.toBeChecked()
    await recipient(other).check()
    await recipient(athlete).uncheck()
    const form = trainer.locator('form').filter({ has: recipient(other) })
    await capture(trainer, form.locator('button[type="submit"]'), 'T15-09-Wechsel')
    const saved = trainer.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === path)
    await form.locator('button[type="submit"]').click()
    expect((await saved).status()).toBe(303)
    await expect(form).toHaveCount(0)
    await api(previous, 'get', path, undefined, 404)
    const published = await api(next, 'get', path)
    expect(published.items[0]).toMatchObject({ id: item.id, training_session: { id: session.id } })
    expect(published.items[0].scheduled_at).toContain('T10:00')
    const logData = {
        training_plan_item_id: item.id, team_id: first.id, title: 'Technik nach Wechsel', status: 'completed',
        performed_at: date(-1) + 'T10:00:00Z', duration_minutes: 29, privacy_scope: 'trainer',
    }
    await api(previous, 'post', '/training/logs', logData, 403)
    const log = await api(next, 'post', '/training/logs', logData, 201)
    expect(log).toMatchObject({ training_plan_id: plan.id, training_plan_item_id: item.id, user_id: other.id, duration_minutes: 29 })
    await next.goto('/training/logs/' + log.id)
    const durationRow = next.getByRole('row').filter({ has: next.getByRole('cell', { name: 'Dauer', exact: true }) })
    await expect(durationRow.getByRole('cell').nth(1)).toHaveText('32 min')
    await expect(durationRow.getByRole('cell').nth(2)).toHaveText('29 min')

    const secondPlan = await api(trainer, 'post', '/training/plans', {
        title: 'Weiterhin erlaubt ' + second.id, status: 'published', share_permission: 'read', cadence: 'weekly',
        team_id: second.id, team_mode: 'all', target_type: 'team',
    }, 201)
    await trainer.goto(itemPath + '/edit')
    const minutes = trainer.getByLabel('Dauer', { exact: true })
    await expect(minutes).toHaveValue('32')
    await owner.goto('/teams?locale=de&club_id=' + first.club_id)
    const toggle = button(owner, first.name.replace('QA first ', 'QA Training A ') + ' · Teams')
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    const team = owner.getByRole('link', { name: first.name, exact: true }).locator('xpath=../../../..')
    const role = team.getByRole('combobox', { name: coach.name + ': Teamrolle', exact: true })
    await expect(role).toHaveValue('Coach')
    const changed = owner.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === teamPath + '/members/' + coach.id)
    await role.selectOption('Player')
    expect((await changed).status()).toBe(303)
    await expect(role).toHaveValue('Player')
    await capture(owner, role, 'T15-12-Adminentzug')
    const verify = await trainer.context().newPage()
    await verify.goto('/training?tab=plans')
    await expect(button(card(verify), 'Bearbeiten')).toHaveCount(0)
    await api(verify, 'get', '/trainer-cockpit?team_id=' + first.id, undefined, 403)
    await api(verify, 'post', path + '/duplicate', {}, 403)
    await api(verify, 'post', path + '/template', {}, 403)
    await api(verify, 'post', path + '/publish', {}, 403)
    expect((await api(verify, 'get', '/training/plans/' + secondPlan.id)).can_write).toBe(true)
    await minutes.fill('48')
    const rejected = trainer.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === itemPath)
    const refreshed = trainer.waitForResponse(r => r.request().method() === 'GET' && new URL(r.url()).pathname === itemPath + '/edit')
    await trainer.locator('form').filter({ has: minutes }).locator('button[type="submit"]').click()
    expect((await rejected).status()).toBe(303)
    expect((await refreshed).status()).toBe(403)
    expect((await api(next, 'get', path)).items[0].duration_minutes).toBe(32)
})
