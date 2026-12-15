import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { useApp } from './flutter-client.mjs'
import { checkBridge, login } from './bridge-session.mjs'

const run = promisify(execFile)

test.beforeEach(checkBridge)

for (const timezoneId of ['Europe/Paris', 'America/New_York']) {
    test(`T09-05 Trainingszeit bleibt bei Entwurf und Abschluss erhalten: ${timezoneId}`, async ({ browser, baseURL }, testInfo) => {
        test.setTimeout(120_000)
        const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-team-role'])
        const member = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TEAM_ROLE=')).slice('BROWSER_QA_TEAM_ROLE='.length))
        const page = await browser.newPage({ baseURL, ...testInfo.project.use, timezoneId, serviceWorkers: 'block' })
        try {
            await login(page, baseURL, member.email)
            for (const localTime of ['2026-01-15T10:30', '2026-07-15T10:30']) {
                await page.goto('/training/logs/create?locale=de')
                if (testInfo.project.use.viewport.width < 768) {
                    await page.locator('summary').filter({ hasText: 'Weitere Angaben' }).click()
                }
                const title = `QA Zeitpunkt ${timezoneId} ${localTime} ${Date.now()}`
                await page.getByRole('textbox', { name: 'Titel', exact: true }).fill(title)
                await page.getByRole('combobox', { name: /^Sichtbarkeit/ }).selectOption('private')
                await page.getByRole('checkbox', { name: /Trainer/ }).uncheck()
                const time = page.locator('input[type="datetime-local"]:visible')
                const saved = page.waitForResponse(response => response.request().method() === 'PUT' && response.url().includes('/draft') && response.ok())
                await time.fill(localTime)
                await saved
                await page.reload()
                if (testInfo.project.use.viewport.width < 768) {
                    await page.locator('summary').filter({ hasText: 'Weitere Angaben' }).click()
                }
                await expect(time).toHaveValue(localTime)
                await expect(page.getByRole('textbox', { name: 'Titel', exact: true })).toHaveValue(title)
                await page.getByRole('button', { name: /Schritt 3 Finish/i }).click()
                await page.getByRole('button', { name: /^(Training speichern|Speichern)$/ }).first().click()
                await expect(page).toHaveURL(/\/training\/logs\/\d+$/)
                const date = localTime.startsWith('2026-01') ? '15.01.2026' : '15.07.2026'
                await expect(page.getByRole('main').getByText(`${date}, 10:30`, { exact: true }).first()).toBeVisible()
            }
        } finally {
            await page.close()
        }
    })
}

test('T20-14 Open member invoice keeps the explanation inside the leave dialog', async ({ page, baseURL }) => {
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-team-debt'])
    const member = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TEAM_ROLE=')).slice('BROWSER_QA_TEAM_ROLE='.length))
    await login(page, baseURL, member.email)
    await page.goto('/teams?locale=de')
    const clubHeader = page.getByRole('link', { name: 'QA Verein A', exact: true }).locator('xpath=../../..')
    await clubHeader.click({ position: { x: 4, y: 4 } })
    const leave = page.getByRole('button', { name: member.name + ': Team verlassen', exact: true })
    await leave.click()
    const dialog = page.getByRole('dialog').filter({ hasText: 'QA Team A' })
    const confirm = dialog.getByRole('button', { name: 'Team verlassen', exact: true })
    await expect(confirm).toBeDisabled()
    await dialog.getByRole('textbox', { name: 'Bestätigung', exact: true }).fill('verlassen')
    await dialog.getByRole('textbox', { name: /^Begründung/ }).fill('QA Teamwechsel')
    await confirm.click()
    const error = dialog.locator('#team-action-error')
    await expect(error).toContainText(/offenen Rechnungen/i)
    await error.scrollIntoViewIfNeeded()
    expect(await error.evaluate(el => {
        const rect = el.getBoundingClientRect()
        return el.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2))
    })).toBe(true)
    await expect(confirm).toBeEnabled()
    await dialog.getByRole('button', { name: 'Abbrechen', exact: true }).click()
    await expect(dialog).not.toBeVisible()
    await leave.click()
    await expect(error).toHaveCount(0)
    await expect(confirm).toBeDisabled()
})

test('T09-01 Flutter private sport → Web edit and public sport → Flutter and independent viewer', async ({ page, browser, baseURL }, testInfo) => {
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-team-role'])
    const member = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TEAM_ROLE=')).slice('BROWSER_QA_TEAM_ROLE='.length))
    const id = randomBytes(16).toString('hex')
    const owner = await useApp(baseURL, id, 'start', 'sport', member.email)
    expect(owner).toMatch(/^\d+$/)
    await login(page, baseURL, member.email)
    await page.goto('/users/' + owner + '?locale=de')
    await page.getByRole('button', { name: /Sportarten$/ }).click()
    const search = page.locator('#profile-sport')
    const form = page.locator('form').filter({ has: search })
    const visibility = form.getByRole('combobox', { name: 'Sichtbarkeit' })
    const card = (view, sport) => view.locator('article').filter({ has: view.getByRole('heading', { name: sport, exact: true }) })
    await expect(search).toBeVisible()
    await card(page, 'Fußball').getByRole('button', { name: /Bearbeiten/ }).click()
    await expect(visibility).toHaveValue('private')
    await expect(form.getByRole('combobox', { name: 'Einordnung' })).toHaveValue('coach')
    const level = form.getByRole('combobox', { name: 'Erfahrung' })
    await expect(level).toHaveValue('elite')
    await level.selectOption('advanced')
    await form.getByRole('button', { name: 'Speichern' }).click()
    await expect(card(page, 'Fußball')).toContainText('Erfahren')
    await search.fill('Tennis')
    await form.getByRole('button', { name: /^Tennis / }).click()
    await expect(visibility).toHaveValue('private')
    await visibility.selectOption('public')
    await form.getByRole('button', { name: 'Hinzufügen' }).click()
    await expect(card(page, 'Tennis')).toContainText('Öffentlich')
    await useApp(baseURL, id + ':' + owner, 'verify', 'sport', member.email)
    const other = await browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    try {
        await login(other, baseURL, 'verein-b@airmius.test')
        await other.goto('/users/' + owner + '?tab=sports&locale=de')
        await expect(card(other, 'Tennis')).toBeVisible()
        await expect(card(other, 'Fußball')).toHaveCount(0)
        await expect(other.locator('#profile-sport')).toHaveCount(0)
    } finally {
        await other.close()
    }
    for (const [locale, heading, label, name] of [
        ['de', 'Sportliches Profil', 'Sichtbarkeit', 'Fußball'],
        ['en', 'Sports Profile', 'Visibility', 'Football'],
        ['fr', 'Profil sportif', 'Visibilité', 'Football'],
        ['ar', 'الملف الرياضي', 'الظهور', 'كرة القدم'],
    ]) {
        await page.goto('/users/' + owner + '?tab=sports&locale=' + locale)
        await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible()
        await expect(form.getByRole('combobox', { name: label })).toBeVisible()
        await expect(card(page, name)).toBeVisible()
        await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr')
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true)
    }
})

test('T13-01–05 Private Web invitation → Flutter participation and check-in → Web comment and cancellation', async ({ page, baseURL }) => {
    await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat'])
    await login(page, baseURL, 'trainer@airmius.test')
    const id = randomBytes(16).toString('hex')
    const title = 'QA Steps ' + id
    await page.goto('/challenges?locale=de')
    await page.getByRole('button', { name: /Challenge erstellen/ }).click()
    const editor = page.locator('form').filter({ hasText: 'Grundlagen' })
    const next = editor.getByRole('button', { name: 'Weiter' })
    await editor.locator('input[name="title"]').fill(title)
    await next.click()
    await expect(editor.locator('input[type=number]')).toHaveValue('10000')
    await next.click()
    const start = await editor.locator('input[type=date]').first().inputValue()
    const end = await editor.locator('input[type=date]').last().inputValue()
    await expect(editor.locator('input[value=anytime]')).toBeChecked()
    await next.click()
    const friend = editor.locator('label').filter({ hasText: 'QA sportler' }).last()
    await friend.click()
    await expect(friend.locator('input[type=checkbox]')).toBeChecked()
    const created = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/api/v1/challenges'))
    await editor.locator('button[type=submit]').click()
    const response = await created
    expect(response.status()).toBe(201)
    const { data } = await response.json()
    expect(data).toMatchObject({ title, visibility: 'invite_only', starts_on: start, ends_on: end, status: 'published' })
    const card = page.locator('article').filter({ hasText: title })
    await expect(card).toBeVisible()
    await useApp(baseURL, id + ':' + data.id, 'start', 'challenge')
    await page.reload()
    await page.getByRole('button', { name: 'Meine', exact: true }).click()
    await card.getByRole('button', { name: /Details & Kommentare/ }).click()
    await expect(card.getByText('App ' + id, { exact: true })).toBeVisible()
    await expect(card.locator('input[name=amount]')).toHaveValue('')
    const comment = card.getByPlaceholder(/Kommentar/)
    await comment.fill('Web ' + id)
    await comment.press('Enter')
    await expect(card.getByText('Web ' + id, { exact: true })).toBeVisible()
    const cancelled = page.waitForResponse(r => r.url().endsWith('/' + data.id + '/cancel'))
    await card.getByRole('button', { name: 'Challenge abbrechen' }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toContainText('Bisherige Einträge bleiben erhalten')
    await dialog.getByRole('button', { name: 'Abbrechen', exact: true }).click()
    await expect(card.locator('input[name=amount]')).toBeVisible()
    await card.getByRole('button', { name: 'Challenge abbrechen' }).click()
    await dialog.getByRole('button', { name: 'Challenge abbrechen', exact: true }).click()
    expect((await cancelled).status()).toBe(200)
    await expect(card.locator('input[name=amount]')).toHaveCount(0)
    await useApp(baseURL, id + ':' + data.id, 'verify', 'challenge')
})

async function motivationFixture(command, ...args) {
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', command, ...args])
    const line = stdout.split(/\r?\n/).find(value => value.startsWith('BROWSER_QA_MOTIVATION='))
    if (!line) throw new Error('Missing local motivation fixture')
    return JSON.parse(line.slice('BROWSER_QA_MOTIVATION='.length))
}

test('T46-01 Dropped creation and comment confirmations never duplicate a challenge or an entry', async ({ page, baseURL }, testInfo) => {
    page.setDefaultTimeout(15000)
    const sample = await motivationFixture('seed-motivation')
    await login(page, baseURL, sample.email)
    const id = randomBytes(16).toString('hex')
    // toBeVisible() alone also passes when the fixed phone navigation covers
    // the notice. Check the actual hit targets before Playwright scrolls them.
    const expectRetryInView = async container => {
        for (const element of [container.getByRole('alert'), container.getByRole('button', { name: 'Erneut versuchen' })]) {
            await expect.poll(() => element.evaluate(node => {
                const rect = node.getBoundingClientRect()
                return [rect.top + 6, rect.bottom - 6].every(y =>
                    node.contains(document.elementFromPoint(rect.left + rect.width / 2, y)))
            }), { timeout: 3500 }).toBe(true)
        }
    }
    const title = 'QA Netz ' + id.slice(0, 10)
    const message = 'Web ' + id.slice(0, 10)
    const requests = []
    const created = []
    const responses = []
    // Forward to the isolated Laravel server, then cut only the reply. The third
    // comment attempt is interrupted before it can reach the server.
    await page.route(baseURL + '/api/v1/challenges**', async route => {
        const req = route.request()
        const path = new URL(req.url()).pathname
        if (req.method() !== 'POST' || !(path === '/api/v1/challenges' || path.endsWith('/comments'))) return route.fallback()
        requests.push({ path, key: req.headers()['idempotency-key'] })
        if (requests.length === 5) return route.abort('internetdisconnected')
        const response = await route.fetch({ maxRedirects: 0 })
        responses.push([response.status(), response.headers()['x-idempotent-replay']])
        if (response.status() === 201) created.push((await response.json()).data.id)
        if ([1, 3].includes(requests.length)) return route.abort('connectionreset')
        return route.fulfill({ response })
    })
    await page.goto('/challenges?locale=de')
    await page.getByRole('button', { name: /Challenge erstellen/ }).click()
    const editor = page.locator('form').filter({ hasText: 'Grundlagen' })
    await editor.locator('input[name="title"]').fill(title)
    for (let i = 0; i < 3; i++) await editor.getByRole('button', { name: 'Weiter' }).click()
    await editor.locator('button[type=submit]').dblclick()
    await expect(editor.getByRole('alert')).toContainText('Bestätigung fehlt')
    await expectRetryInView(editor)
    await expect(editor.getByRole('button', { name: /Grundlagen/ })).toBeDisabled()
    await editor.getByRole('button', { name: 'Erneut versuchen' }).click()
    const card = page.locator('article').filter({ hasText: title })
    await expect(card).toHaveCount(1)
    await expect(editor).toHaveCount(0)
    expect(created.slice(0, 2)).toEqual([expect.any(Number), created[0]])
    const details = card.getByRole('button', { name: /Details & Kommentare/ })
    await details.click()
    const comment = card.getByPlaceholder(/Kommentar/)
    await comment.fill(message)
    await comment.press('Enter')
    await expect(card.getByRole('alert')).toContainText('Bestätigung fehlt')
    await expectRetryInView(card)
    await expect(comment).toHaveValue(message)
    await expect(comment).toHaveAttribute('readonly', '')
    await card.getByRole('alert').screenshot({ path: testInfo.outputPath('unconfirmed.png') })
    await page.getByRole('button', { name: 'Meine', exact: true }).click()
    await details.click()
    await expect(card.getByText(message, { exact: true })).toHaveCount(1)
    await card.getByRole('button', { name: 'Erneut versuchen' }).click()
    await expect(comment).toHaveValue('')
    await expect(card.getByText(message, { exact: true })).toHaveCount(1)
    // An intentional second copy after confirmation must receive a fresh key.
    await comment.fill(message)
    await comment.press('Enter')
    await expect(card.getByRole('alert')).toContainText('Bestätigung fehlt')
    await expectRetryInView(card)
    await card.getByRole('button', { name: 'Erneut versuchen' }).click()
    await expect(card.getByText(message, { exact: true })).toHaveCount(2)
    expect(requests).toHaveLength(6)
    for (const i of [0, 2, 4]) {
        expect(requests[i].key).toMatch(/^[a-f0-9]{32}$/)
        expect(requests[i + 1]).toEqual(requests[i])
    }
    expect(new Set(requests.map(r => r.key))).toHaveProperty('size', 3)
    expect(responses).toEqual([[201, undefined], [201, 'true'], [201, undefined], [201, 'true'], [201, undefined]])
    expect(created[2]).toBe(created[3])
    expect(created[4]).not.toBe(created[2])
    await useApp(baseURL, id + ':' + created[0], 'start', 'retry', sample.email)
    await page.reload()
    await page.getByRole('button', { name: 'Meine', exact: true }).click()
    await expect(card).toHaveCount(1)
    const draft = page.locator('article').filter({ hasText: 'QA Entwurf ' + id.slice(0, 10) })
    await expect(draft).toHaveCount(1)
    await expect(draft).toContainText('Entwurf')
    await details.click()
    await expect(card.getByText('App ' + id.slice(0, 10), { exact: true })).toHaveCount(1)
    await expect(card.getByText(message, { exact: true })).toHaveCount(2)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
})

test('T13-02 T13-03 T13-04 T13-05 Join, correct a past day, check privacy and cross the deadline', async ({ browser, page, baseURL }, testInfo) => {
    page.setDefaultTimeout(15000)
    const sample = await motivationFixture('seed-motivation')
    await login(page, baseURL, sample.email)
    const open = page.locator('article').filter({ hasText: 'QA Offen ' + sample.key })
    const privateCard = view => view.locator('article').filter({ hasText: sample.title })
    const card = privateCard(page)
    const path = '/api/v1/challenges/' + sample.challenge
    const requests = []
    page.on('request', req => {
        if (['PUT', 'POST'].includes(req.method()) && req.url().includes('/api/v1/challenges/')) {
            requests.push(new URL(req.url()).pathname)
        }
    })
    await page.goto('/challenges?locale=de')
    await expect(open).toBeVisible()
    await expect(card).toHaveCount(0)
    await open.getByRole('button', { name: 'Teilnehmen', exact: true }).dblclick()
    await expect(open.locator('input[name=amount]')).toBeVisible()
    await open.getByRole('button', { name: 'Details & Kommentare' }).click()
    await expect(open.getByText(sample.name + ' · dabei', { exact: true })).toHaveCount(1)
    expect(requests.filter(p => p === '/api/v1/challenges/' + sample.public + '/join')).toHaveLength(1)

    const invitations = page.getByRole('button', { name: /Teilnahme & Einladungen/ })
    await invitations.click()
    await card.getByRole('button', { name: 'Annehmen' }).dblclick()
    const amount = card.locator('input[name=amount]')
    await expect(amount).toBeVisible()
    await card.getByRole('button', { name: 'Details & Kommentare' }).click()
    await expect(card.getByText(sample.name + ' · dabei', { exact: true })).toHaveCount(1)
    await expect(card.getByText('QA trainer · dabei', { exact: true })).toBeVisible()
    expect(requests.filter(p => p === path + '/invitation')).toHaveLength(1)
    const date = card.locator('input[type=date]')
    const save = card.getByRole('button', { name: 'Speichern', exact: true })
    for (const invalid of ['2000-01-01', sample.tomorrow, '']) {
        await date.fill(invalid)
        await expect(save).toBeDisabled()
        await expect(card.getByRole('alert')).toContainText('Datum')
    }
    await date.fill(sample.yesterday)
    await expect(save).toBeEnabled()
    for (const [value, result] of [[10000, '1/2 · 50%'], [10000, '1/2 · 50%'], [4000, '0/2 · 0%'], [12000, '1/2 · 50%']]) {
        await amount.fill(String(value))
        const fresh = page.waitForResponse(r => r.url().endsWith(path) && r.request().method() === 'GET')
        await save.click()
        expect((await fresh).status()).toBe(200)
        await expect(card.getByText(result, { exact: true })).toBeVisible()
        await expect(save).toBeEnabled()
    }
    expect(requests.filter(p => p.includes('/check-ins/'))).toEqual(Array(4).fill(path + '/check-ins/' + sample.yesterday))
    const message = 'Privater Fortschritt ' + sample.key
    await card.getByPlaceholder(/Kommentar/).fill(message)
    await card.getByRole('button', { name: 'Kommentar senden' }).dblclick()
    await expect(card.getByText(message, { exact: true })).toHaveCount(1)
    expect(requests.filter(p => p === path + '/comments')).toHaveLength(1)
    const other = await browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    try {
        await login(other, baseURL, 'verein-b@airmius.test')
        await other.goto('/challenges?locale=de')
        await other.getByRole('button', { name: /Teilnahme & Einladungen/ }).click()
        await expect(other.getByRole('button', { name: /Teilnahme & Einladungen/ })).toHaveAttribute('aria-pressed', 'true')
        for (const suffix of ['', '/comments']) {
            const response = await other.request.get(path + suffix, { headers: { Referer: other.url(), Accept: 'application/json' } })
            expect(response.status()).toBe(404)
            expect(await response.text()).not.toContain(message)
        }
        await expect(privateCard(other)).toHaveCount(0)
    } finally { await other.close() }

    const result = await motivationFixture('finish-challenge', sample.key)
    expect(result).toEqual({ participants: 2, completed: true, value: 12000 })
    await page.reload()
    await invitations.click()
    await expect(card.getByText('Beendet', { exact: true })).toBeVisible()
    await card.screenshot({path: testInfo.outputPath('finished.png')})
    await expect(card.getByText('1/1 · 100%', { exact: true })).toBeVisible()
    await expect(amount).toHaveCount(0)
    await card.getByRole('button', { name: 'Details & Kommentare' }).click()
    await expect(card.getByText(message, { exact: true })).toHaveCount(1)
    await expect(card.getByRole('button', { name: 'Challenge abbrechen' })).toHaveCount(0)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
})

test('T13-06 Complete a private plan item, open the badge and replay the real event once', async ({ browser, page, baseURL }, testInfo) => {
    page.setDefaultTimeout(15000)
    const sample = await motivationFixture('seed-motivation')
    await login(page, baseURL, sample.email)
    await page.goto('/training/logs/create?locale=de&plan_item_id=' + sample.item)
    if (testInfo.project.use.viewport.width < 768) {
        await page.locator('summary').filter({ hasText: 'Weitere Angaben' }).click()
    }
    const field = name => page.getByLabel(name, { exact: true }).filter({ visible: true })
    const title = 'Privater Lauf ' + sample.key
    await field('Titel').fill(title)
    await field('Dauer in Minuten').fill('30')
    await field('Zeitpunkt').fill(new Date(Date.now() - 3_600_000).toISOString().slice(0, 16))
    await page.getByRole('combobox', { name: /^Sichtbarkeit/ }).selectOption('private')
    await page.getByRole('checkbox', { name: /Trainer/ }).uncheck()
    await page.getByRole('button', { name: /Schritt 3 Finish/i }).click()
    await page.getByRole('button', { name: /^(Training speichern|Speichern)$/ }).first().click()
    await expect(page).toHaveURL(/\/training\/logs\/\d+$/, { timeout: 20000 })
    await page.goto('/challenges?locale=de')
    await page.getByRole('link', { name: 'Meine Badges', exact: true }).last().click()
    const award = page.getByRole('link').filter({ hasText: 'QA Trainingsstart' })
    await expect(award).toHaveCount(1)
    await expect(award).toContainText('Training abgeschlossen')
    await award.click()
    await expect(page.getByRole('heading', { name: 'QA Trainingsstart' })).toBeVisible()
    await expect(page.getByText('Training abgeschlossen', { exact: true })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.locator('section').filter({ has: page.getByRole('heading', { name: 'QA Trainingsstart' }) }).last().screenshot({ path: testInfo.outputPath('badge.png') })
    const awardId = new URL(page.url()).pathname.split('/').pop()
    expect(awardId).toMatch(/^\d+$/)
    const result = await motivationFixture('replay-training', sample.key)
    expect(result.before).toMatchObject({ awards: 1, events: 1, notifications: 1 })
    expect(result.before.xp).toBeGreaterThanOrEqual(8)
    expect(result.after).toEqual(result.before)
    await page.locator('main').getByRole('link', { name: 'Meine Badges', exact: true }).click()
    await expect(award).toHaveCount(1)
    await useApp(baseURL, randomBytes(16).toString('hex') + ':' + sample.challenge, 'start', 'award', sample.email)
    const other = await browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    try {
        await login(other, baseURL, 'verein-b@airmius.test')
        for (const url of ['/badges/', '/api/v1/badges/']) {
            const response = await other.request.get(url + awardId, { headers: { Referer: other.url(), Accept: 'application/json' } })
            expect(response.status()).toBe(403)
            expect(await response.text()).not.toContain(title)
        }
    } finally { await other.close() }
})

test('T05-01/02/07 Web request → Flutter acceptance and mute → Web counts → Flutter read', async ({ browser, page, baseURL }, testInfo) => {
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat-request'])
    const row = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_CHAT_REQUEST='))
    const pair = JSON.parse(row.slice('BROWSER_QA_CHAT_REQUEST='.length))
    const id = randomBytes(16).toString('hex')
    const recipient = await browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    try {
        await login(page, baseURL, pair.sender_email)
        await login(recipient, baseURL, pair.recipient_email)
        await page.goto('/users/' + pair.recipient_id + '?locale=de')
        await page.getByRole('button', { name: /Nachricht/ }).click()
        const send = async text => {
            await page.getByPlaceholder('Nachricht schreiben...').fill(text)
            const response = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/messages')
            await page.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
            expect((await response).ok()).toBe(true)
            await expect(page.getByText(text, { exact: true })).toBeVisible()
        }
        await send('Request ' + id)
        await expect(page.getByText('Anfrage gesendet.', { exact: false })).toBeVisible()
        await recipient.goto('/conversations?locale=de')
        await expect(recipient.getByRole('button', { name: /Nachrichtenanfragen/ })).toHaveText(/1$/)
        await expect(recipient.getByRole('button', { name: /Alle\s*0$/ })).toBeVisible()
        await useApp(baseURL, id, 'start', 'chat', pair.recipient_email)
        await page.reload()
        await expect(page.getByText('Reply ' + id, { exact: true })).toBeVisible()
        await send('Muted ' + id)

        await recipient.reload()
        const chat = recipient.locator('a').filter({ hasText: pair.sender_name })
        const header = recipient.getByRole('link', { name: 'Chats öffnen', exact: true }).locator('span')
        await expect(chat.locator('i.la-bell-slash')).toBeVisible()
        await expect(chat.locator('span.bg-gray-200')).toHaveText('1')
        await expect(header).toHaveText('1')
        await useApp(baseURL, id, 'verify', 'chat', pair.recipient_email)
        await recipient.reload()
        await expect(chat).toContainText('Muted ' + id)
        await expect(chat.locator('i.la-bell-slash, span.bg-gray-200, span.bg-error')).toHaveCount(0)
        await expect(header).toHaveCount(0)
        await page.reload()
        await expect(page.getByTitle('Gelesen von 1/1', { exact: true })).toHaveCount(2)
        await send('Red ' + id)
        await recipient.reload()
        await expect(chat.locator('span.bg-error')).toHaveText('1')
        await chat.click()
        await expect(recipient.getByText('Red ' + id, { exact: true })).toBeVisible()
        await expect(header).toHaveCount(0, { timeout: 15000 })
    } finally {
        await recipient.close()
    }
})
