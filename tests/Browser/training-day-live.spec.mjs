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
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-team-role'])
        const member = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TEAM_ROLE=')).slice('BROWSER_QA_TEAM_ROLE='.length))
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
            const athlete = await login(member.email)
            const trainer = await login('trainer@airmius.test')
            const outsider = await login('verein-b@airmius.test')
            const profile = await api(athlete, 'get', '/me')
            member.name = [profile.first_name, profile.last_name].filter(Boolean).join(' ') || member.name
            const id = profile.id
            await use({ athlete, trainer, outsider, member, id })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

test('T35-12 gym minimize, explicit discard and profile tab change never save edits', async ({ sessions }) => {
    const { athlete } = sessions
    const writes = []
    athlete.on('request', request => {
        if (request.method() !== 'GET' && /training\/logs|user\/profile-information/.test(request.url())) writes.push(request.method())
    })
    const decision = async (control, discard, expected = 'Ungespeicherte Änderungen verwerfen?') => {
        let question
        athlete.once('dialog', async d => {
            question = d.message()
            if (discard) await d.accept()
            else await d.dismiss()
        })
        await control.click()
        expect(question).toBe(expected)
    }
    const open = button(athlete, 'Airmius Gym Mode')
    const gym = athlete.getByRole('dialog', { name: 'Airmius Gym Mode' })
    const name = gym.getByLabel('Name der Übung')
    await open.click()
    await button(gym, '1').click()
    await name.fill('Übung 🏃')
    await athlete.keyboard.press('Escape')
    await expect(gym).not.toBeVisible()
    await open.click()
    await expect(name).toHaveValue('Übung 🏃')
    await expect(button(gym, '1')).toHaveAttribute('aria-pressed', 'true')
    await button(gym, 'Übung hinzufügen').click()
    await gym.getByRole('button', { name: /Übung hinzufügen/ }).click()
    await name.fill('Entwurf')
    await button(gym, 'Minimieren').click()
    await open.click()
    await expect(name).toHaveValue('Entwurf')
    await decision(button(gym, 'Zurück'), false)
    await expect(name).toHaveValue('Entwurf')
    await decision(button(gym, 'Zurück'), true)
    await gym.getByRole('button', { name: /Satz abschließen/ }).click()
    await button(gym, 'Training abschließen').click()
    await gym.getByLabel('Notizen').fill('Entwurf ohne Versand')
    await button(gym, 'Minimieren').click()
    await open.click()
    await expect(gym.getByLabel('Notizen')).toHaveValue('Entwurf ohne Versand')
    await button(gym, 'Zurück').click()
    const discard = button(gym, 'Training verwerfen')
    await decision(discard, false, 'Training wirklich verwerfen?')
    await expect(gym).toBeVisible()
    await decision(discard, true, 'Training wirklich verwerfen?')
    await expect(gym).not.toBeVisible()
    await athlete.reload()
    await open.click()
    await expect(name).toHaveValue('')
    await athlete.keyboard.press('Escape')
    expect(await api(athlete, 'get', '/training/logs')).toEqual([])

    await athlete.goto('/settings?tab=profile')
    const first = athlete.locator('#first_name')
    const original = await first.inputValue()
    await first.fill('Änderung 🏃')
    const address = athlete.getByRole('tab', { name: 'Adresse', exact: true })
    await decision(address, false)
    await expect(first).toHaveValue('Änderung 🏃')
    await decision(address, true)
    await expect(first).not.toBeVisible()
    await athlete.getByRole('tab', { name: 'Profil', exact: true }).click()
    await expect(first).toHaveValue(original)
    await first.fill('Nochmal')
    await first.fill(original)
    await address.click()
    await expect(first).not.toBeVisible()
    expect(writes).toEqual([])
})

test('T35-01 T35-02 gym exercise, notes and personal profile keep the final emoji', async ({ sessions }) => {
    const { athlete } = sessions
    await button(athlete, 'Airmius Gym Mode').click()
    const gym = athlete.getByRole('dialog', { name: 'Airmius Gym Mode' })
    const name = gym.getByLabel('Name der Übung')
    const title = 'Ö'.repeat(159) + '🏃'
    await button(gym, '1').click()
    for (const invalid of [' \u00a0\u200b', title + 'X']) {
        await name.fill(invalid)
        await button(gym, 'Übung hinzufügen').click()
        await expect(name).toHaveValue(invalid)
        expect(await name.evaluate(el => el.validity.valid)).toBe(false)
    }
    await name.fill(title)
    await button(gym, 'Übung hinzufügen').click()
    await gym.getByRole('button', { name: /Satz abschließen/ }).click()
    await button(gym, 'Training abschließen').click()
    await expect(gym.getByText(title, { exact: true })).toBeVisible()
    const note = gym.getByLabel('Notizen')
    const text = 'É'.repeat(4999) + '🎽'
    await note.fill(text + 'X')
    await button(gym, 'Privat speichern').click()
    await expect(note).toHaveValue(text + 'X')
    expect(await note.evaluate(el => el.validationMessage)).toContain('5000')
    await expect(gym.getByRole('alert')).toContainText('5000')
    await note.fill(text)
    await expect(gym.getByRole('alert')).toHaveCount(0)
    await capture(athlete, note, 'T35-02-gym')
    const posted = athlete.waitForResponse(r => r.url().endsWith('/api/v1/training/logs') && r.request().method() === 'POST')
    await button(gym, 'Privat speichern').click()
    expect((await posted).status()).toBe(201)
    await expect(gym).not.toBeVisible()
    await athlete.reload()
    const [log] = await api(athlete, 'get', '/training/logs')
    expect(log.entries[0].title).toBe(title)
    expect(log.notes).toBe(text)
    await athlete.goto('/settings?tab=profile')
    const profile = athlete.locator('form:has(#first_name)')
    const first = profile.locator('#first_name')
    const personal = 'Ä'.repeat(119) + '🏃'
    await first.fill(personal + 'X')
    await profile.locator('button[type=submit]').click()
    await expect(profile.getByRole('alert').filter({ hasText: '120' })).toBeVisible()
    await first.fill('\u200b' + personal + '\u00a0')
    await profile.locator('#last_name').fill('É')
    await profile.locator('button[type=submit]').click()
    await expect(profile.getByText('Profilinformationen wurden gespeichert.')).toBeVisible()
    await athlete.reload()
    await expect(first).toHaveValue(personal)
})

test('T09-08 availability periods, private note and trainer access', async ({ sessions }) => {
    const { athlete, trainer, outsider, member, id } = sessions
    const path = '/training/availability'
    const target = path + '?user_id=' + id
    const note = 'Persönliche Notiz ' + id
    await athlete.goto(path)
    await trainer.goto(path)
    await api(outsider, 'get', target, undefined, 403)
    await trainer.getByLabel('Sportler suchen').fill(member.name)
    await button(trainer, member.name).click()
    await expect(trainer.getByText('Für diesen Sportler sind keine geteilten Zeiträume vorhanden.')).toBeVisible()
    const form = athlete.locator('form').filter({ has: athlete.getByLabel('Startdatum') })
    const save = async (status, visibility, start, end) => {
        await form.getByLabel(/^Status/).selectOption(status)
        await form.getByLabel(/^Sichtbarkeit/).selectOption(visibility)
        await form.getByLabel('Startdatum').fill(start)
        await form.getByLabel('Enddatum').fill(end)
        await form.getByLabel('Private Notiz').fill(note)
        await button(form, 'Speichern').click()
        await expect(form).toBeHidden()
        await expect(athlete.getByText(note, { exact: true }).first()).toBeVisible()
    }
    await button(athlete, '+ Status setzen').click()
    await save('available', 'private', date(-1), date(1))
    expect((await api(trainer, 'get', target)).history).toHaveLength(0)
    await button(athlete, 'Bearbeiten').click()
    await save('available', 'trainer', date(-1), date(1))
    const shared = (await api(trainer, 'get', target)).current
    expect(shared).toMatchObject({ status: 'available', note: null, is_active: true })
    await api(trainer, 'delete', path + '/' + shared.id, undefined, 403)
    await button(athlete, '+ Status setzen').click()
    await save('unavailable', 'trainer', date(2), date(3))
    const schedule = await api(athlete, 'get', path)
    expect(schedule.current?.id).toBe(shared.id)
    expect(schedule.history.find(s => s.status === 'unavailable').is_active).toBe(false)
    await trainer.reload()
    await button(trainer, member.name).click()
    const current = trainer.locator('article').filter({ hasText: 'Aktuell' })
    await expect(current).toContainText('Verfügbar')
    await expect(trainer.getByRole('heading', { name: 'Nicht verfügbar', exact: true })).toBeVisible()
    await expect(trainer.getByText(note)).toHaveCount(0)
    await expect(button(trainer, 'Bearbeiten')).toHaveCount(0)
    await capture(trainer, current, 'T09-08-Trainer')
    const future = athlete.locator('article').filter({ hasText: 'Nicht verfügbar' })
    await button(future, 'Status beenden').click()
    await button(athlete.getByRole('dialog'), 'Abbrechen').click()
    await button(future, 'Status beenden').click()
    await button(athlete.getByRole('dialog'), 'Status beenden').click()
    await expect(future).toContainText('Beendet')
    const updated = await api(trainer, 'get', target)
    expect(updated.current.id).toBe(shared.id)
    expect(updated.history.find(s => s.status === 'unavailable').cleared_at).toBeTruthy()
})

test('T09-03 T09-04 T09-05 T09-06 T09-07 T09-09 team plan to draft, feedback and progress', async ({ sessions }, testInfo) => {
    const { athlete, trainer, outsider, id } = sessions
    const planTitle = 'Wochenplan ' + id
    const title = 'Trainingsprotokoll ' + id
    const feedback = 'Deine Sprints waren sehr kontrolliert ' + id
    const plan = page => page.locator('article').filter({ has: page.getByRole('heading', { name: planTitle, exact: true }) })
    const summary = async (count, minutes, days = 7) => {
        const stats = await api(athlete, 'get', '/training/analytics?days=' + days)
        expect(stats.summary).toMatchObject({ sessions: count, duration_minutes: minutes })
    }
    await summary(0, 0)
    await trainer.goto('/training?tab=plans&locale=de')
    await button(trainer, 'Neuer Plan').click()
    const form = trainer.locator('form').filter({ has: button(trainer, 'Zurück') })
    const next = button(form, 'Weiter')
    await form.getByLabel('Planname', { exact: true }).fill(planTitle)
    await form.getByRole('button', { name: /Wöchentlich$/ }).click()
    await next.click()
    await next.click()
    await form.getByRole('combobox', { name: /^Status/ }).selectOption('draft')
    await form.getByRole('combobox', { name: /^Berechtigung/ }).selectOption('read')
    await form.getByRole('button', { name: /Vereinsteam/ }).click()
    await form.getByRole('combobox', { name: /^Vereinsteam/ }).selectOption({ label: 'QA Team A' })
    await next.click()
    await form.getByRole('button', { name: /^Ballkontrolle \+ Sprints/ }).click()
    await next.click()
    await next.click()
    await button(form, 'Plan speichern').click()
    await expect(trainer).toHaveURL(/\/training$/)
    await trainer.goto('/training?tab=plans')
    await athlete.goto('/training?tab=plans')
    await expect(athlete.getByRole('heading', { name: 'Trainingspläne', level: 2, exact: true })).toBeVisible()
    await expect(plan(athlete)).toHaveCount(0)
    await button(plan(trainer), 'Freigeben').click()
    await expect(plan(trainer).getByText('Freigegeben', { exact: true })).toBeVisible()
    await athlete.reload()
    await expect(plan(athlete).getByText('Nur lesen', { exact: true })).toBeVisible()
    await button(plan(athlete), 'Details').first().click()
    await expect(athlete.getByText('Dribbling-Parcours', { exact: true }).first()).toBeVisible()
    await expect(athlete.getByText('8 x 20m Sprint', { exact: true }).first()).toBeVisible()
    await capture(athlete, button(athlete, 'Dokumentieren'), 'T09-03-Einheit')
    await button(athlete, 'Dokumentieren').click()
    const expand = async () => {
        if (testInfo.project.use.viewport.width < 768) {
            await athlete.locator('summary').filter({ hasText: 'Weitere Angaben' }).click()
        }
    }
    await expand()
    const field = name => athlete.getByLabel(name, { exact: true }).filter({ visible: true })
    const time = new Date(Date.now() - 60000).toISOString().slice(0, 16)
    await field('Titel').fill(title)
    await field('Dauer in Minuten').fill('54')
    await athlete.getByLabel('Sichtbarkeit').selectOption({ label: 'Trainer und berechtigte Betreuer' })
    const saved = athlete.waitForResponse(r => r.request().method() === 'PUT' && r.url().includes('/draft') && r.ok())
    await field('Zeitpunkt').fill(time)
    await saved
    await summary(0, 0)
    await athlete.reload()
    await expand()
    await expect(field('Titel')).toHaveValue(title)
    await expect(field('Dauer in Minuten')).toHaveValue('54')
    await expect(field('Zeitpunkt')).toHaveValue(time)
    await athlete.getByRole('button', { name: /^Weiter/ }).click()
    await button(athlete, 'Abschließen').click()
    await button(athlete, 'Training speichern').filter({ visible: true }).first().click()
    await expect(athlete).toHaveURL(/\/training\/logs\/\d+$/)
    const path = new URL(athlete.url()).pathname
    await athlete.reload()
    const row = athlete.getByRole('row').filter({ has: athlete.getByRole('cell', { name: 'Dauer', exact: true }) })
    await expect(row.getByRole('cell').nth(1)).toHaveText('60 min')
    await expect(row.getByRole('cell').nth(2)).toHaveText('54 min')
    await expect(athlete.getByText(planTitle, { exact: true })).toBeVisible()
    await summary(1, 54)
    await api(outsider, 'get', path, undefined, 404)
    await api(outsider, 'put', path, { title: 'Fremder Eintrag' }, 403)
    await api(outsider, 'delete', path, undefined, 403)
    await trainer.goto(path)
    await trainer.getByLabel('Antwort schreiben').fill(feedback)
    await button(trainer, 'Feedback senden').click()
    await expect(trainer.getByText(feedback, { exact: true })).toBeVisible()
    await athlete.goto('/notifications')
    const link = athlete.locator('a[href$="' + path + '"]').first()
    await expect(athlete.getByRole('heading', { name: 'Neues Training-Feedback' })).toBeVisible()
    await link.click()
    await expect(athlete).toHaveURL(new RegExp(path + '$'))
    await expect(athlete.getByText(feedback, { exact: true })).toBeVisible()
    await capture(athlete, athlete.getByText(feedback, { exact: true }), 'T09-07-Feedback')
    await outsider.goto('/notifications')
    await expect(outsider.getByRole('main').getByRole('heading', { name: 'Benachrichtigungen', exact: true })).toBeVisible()
    await expect(outsider.locator('a[href$="' + path + '"]')).toHaveCount(0)
    await button(athlete, 'Bearbeiten').click()
    const editor = athlete.locator('form').filter({ hasText: 'Trainingsdokumentation bearbeiten' })
    await editor.getByLabel('Dauer in Minuten').fill('49')
    await button(editor, 'Speichern').click()
    await expect(row.getByRole('cell').nth(2)).toHaveText('49 min')
    await summary(1, 49)
    await api(athlete, 'post', '/training/logs', {
        title: 'Zweiter Lauf ' + id, sport_type: 'laufen', status: 'completed', privacy_scope: 'private',
        performed_at: date(-11) + 'T09:00:00Z', duration_minutes: 27, distance_km: 4.5,
    }, 201)
    await summary(1, 49)
    await summary(2, 76, 28)
    await athlete.goto('/training?tab=analysis')
    const docs = athlete.locator('#analysis-documents')
    const range = athlete.getByRole('combobox', { name: /^Zeitraum/ })
    await range.selectOption('30')
    await expect(docs.getByRole('link')).toHaveCount(2)
    const running = athlete.getByText('1 · 50 % · 27 min', { exact: true })
    await expect(running).toBeVisible()
    await expect(athlete.getByText('1 · 50 % · 49 min', { exact: true })).toBeVisible()
    await running.locator('../..').getByRole('link', { name: 'Dokumentationen ansehen' }).click()
    await expect(docs.getByRole('link')).toHaveCount(1)
    await expect(docs).toContainText('Zweiter Lauf ' + id)
    await expect(athlete.getByText('1 · 100 % · 27 min', { exact: true })).toBeVisible()
    await range.selectOption('7')
    await expect(docs).toContainText('Keine Dokumentationen im gewählten Zeitraum.')
    await button(docs, 'Sportfilter zurücksetzen').click()
    await expect(docs.getByRole('link')).toHaveCount(1)
    await expect(athlete.getByText('1 · 100 % · 49 min', { exact: true })).toBeVisible()
    await capture(athlete, docs, 'T09-09-Analyse')
    await docs.getByRole('link', { name: title }).click()
    await button(athlete, 'Löschen').click()
    await button(athlete, 'Endgültig löschen').click()
    await expect(athlete).not.toHaveURL(new RegExp(path + '$'))
    await summary(0, 0)
    await summary(1, 27, 28)
})

test('T09-01 sport level, skill and visibility across accounts', async ({ sessions }) => {
    const { athlete, outsider, trainer, id } = sessions
    const profile = '/users/' + id + '?tab='
    await athlete.goto(profile + 'sports')
    const search = athlete.locator('#profile-sport')
    const form = athlete.locator('form').filter({ has: search })
    const visibility = form.getByRole('combobox', { name: 'Sichtbarkeit' })
    const card = (view, sport) => view.locator('article').filter({ has: view.getByRole('heading', { name: sport, exact: true }) })
    await search.fill('Fußball')
    await form.getByRole('button', { name: /^Fußball / }).click()
    await expect(visibility).toHaveValue('private')
    await form.getByRole('combobox', { name: 'Erfahrung' }).selectOption('advanced')
    await button(form, 'Hinzufügen').click()
    await expect(card(athlete, 'Fußball')).toContainText('Erfahren')
    await search.fill('Tennis')
    await form.getByRole('button', { name: /^Tennis / }).click()
    await visibility.selectOption('public')
    await button(form, 'Hinzufügen').click()
    await expect(card(athlete, 'Tennis')).toContainText('Öffentlich')
    await athlete.goto(profile + 'skills')
    const football = card(athlete, 'Fußball')
    const edit = football.locator('form').first()
    const note = 'Persönliche Technik ' + id
    await edit.getByRole('combobox').selectOption('strong')
    await edit.getByRole('textbox').fill(note)
    const saved = athlete.waitForResponse(r => r.request().method() === 'PUT' && r.url().includes('/skills/'))
    await button(edit, 'Speichern').click()
    expect((await saved).status()).toBeLessThan(400)
    await athlete.reload()
    await expect(edit.getByRole('combobox')).toHaveValue('strong')
    await expect(edit.getByRole('textbox')).toHaveValue(note)
    await capture(athlete, edit, 'T09-01-Skills')
    for (const other of [trainer, outsider]) {
        await other.goto(profile + 'sports')
        await expect(card(other, 'Tennis')).toBeVisible()
        await expect(card(other, 'Fußball')).toHaveCount(0)
        const res = await other.goto(profile + 'skills')
        await expect(card(other, 'Tennis')).toBeVisible()
        await expect(card(other, 'Fußball')).toHaveCount(0)
        expect(await res.text()).not.toContain(note)
    }
})

test('T09-02 manual activity validates input, persists, renames and deletes', async ({ sessions }) => {
    const { athlete, outsider, id } = sessions
    const title = 'Morgenlauf ' + id
    const activities = async page => (await api(page, 'get', '/sport-integrations')).activities
    await athlete.goto('/settings?tab=integrations')
    const form = athlete.locator('form').filter({ hasText: 'Manuell eintragen' })
    const save = button(form, 'Training speichern')
    await form.getByLabel('Name', { exact: true }).fill(title)
    await form.getByLabel(/^Sportart/).selectOption('Laufen')
    await form.locator('[type="datetime-local"]').fill(date(-1) + 'T09:30')
    await form.getByLabel('Dauer in Minuten').fill('-1')
    await form.getByLabel('Distanz in km').fill('5.25')
    await form.getByLabel('Kalorien').fill('310')
    await save.click()
    expect(await form.getByLabel('Dauer in Minuten').evaluate(input => input.validity.rangeUnderflow)).toBe(true)
    expect(await activities(athlete)).toHaveLength(0)
    await form.getByLabel('Dauer in Minuten').fill('38')
    await save.click()
    const row = name => athlete.getByRole('row').filter({ hasText: name })
    await expect(row(title)).toBeVisible()
    await athlete.reload()
    await expect(row(title)).toContainText('310')
    const [activity] = await activities(athlete)
    expect(activity).toMatchObject({
        title, activity_type: 'Laufen', provider: 'manual', calories: 310,
        duration_seconds: 2280, distance_meters: 5250,
    })
    expect(activity.started_at).toContain(date(-1) + 'T09:30')
    expect((await activities(outsider)).some(a => a.id === activity.id)).toBe(false)
    await capture(athlete, row(title), 'T09-02-Aktivitaet')
    await button(row(title), 'Umbenennen').click()
    const input = athlete.locator('#sport-activity-title')
    const renamed = 'Abendlauf ' + id
    await input.fill(renamed)
    await button(athlete.locator('form').filter({ has: input }), 'Speichern').click()
    await expect(row(renamed)).toBeVisible()
    expect((await activities(athlete))[0]).toMatchObject({ title: renamed, id: activity.id, duration_seconds: 2280 })
    await button(row(renamed), 'Löschen').click()
    const dialog = athlete.getByRole('dialog')
    await dialog.getByRole('textbox').fill('Löschen')
    await button(dialog, 'Löschen').click()
    await expect(row(renamed)).toHaveCount(0)
    await athlete.reload()
    await expect(save).toBeVisible()
    await expect(row(renamed)).toHaveCount(0)
    expect(await activities(athlete)).toHaveLength(0)
})
