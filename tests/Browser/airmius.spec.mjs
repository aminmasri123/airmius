import { randomBytes } from 'node:crypto'
import { useApp, withFlutter } from './flutter-client.mjs'
import { readFile } from 'node:fs/promises'
import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)

test.beforeEach(async ({ baseURL, context, request }) => {
    const origin = new URL(baseURL).origin
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa'], 'Nur die isolierte Airmius-Instanz verwenden').toBe('isolated-sqlite')

    await context.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
})

async function acceptNecessaryCookies(page) {
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
}

async function signIn(page, username) {
    const credentials = new URL('../../tmp/browser-qa/credentials.json', import.meta.url)
    const { password } = JSON.parse(await readFile(credentials, 'utf8'))
    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await acceptNecessaryCookies(page)
    await page.locator('#email').fill(username + '@airmius.test')
    // Keep the password out of Playwright's action titles in the HTML report.
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const [response] = await Promise.all([
        page.waitForResponse(item => item.request().method() === 'POST' && new URL(item.url()).pathname === '/login'),
        page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click(),
    ])
    expect(response.status()).toBe(302)
    await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
}

async function capture(page, testInfo, name) {
    const path = testInfo.outputPath(name + '.png')
    await page.screenshot({ path, animations: 'disabled' })
    await testInfo.attach(name, { path, contentType: 'image/png' })
}

async function startWorkspaces(page) {
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-workspace'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs, login } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await signIn(page, login)
    return clubs
}

async function switchWorkspace(page, club) {
    const menu = page.locator('#app-navigation')
    await expect(menu).toBeAttached()
    if (page.viewportSize().width < 768) await page.locator('button[aria-controls="app-navigation"]').click()
    const toggle = menu.locator('summary')
    if (!await menu.locator('details[open]').count()) await toggle.click()
    const saved = page.waitForResponse(r => r.request().method() === 'POST'
        && new URL(r.url()).pathname === '/workspaces/clubs/' + club.id)
    await menu.getByRole('button', { name: new RegExp(club.name) }).click()
    expect((await saved).status()).toBeLessThan(400)
    await expect(toggle).toContainText(club.name)
    if (page.viewportSize().width < 768) await expect(menu).toBeHidden()
}

async function memberPage(browser, baseURL, page, login) {
    const session = await browser.newContext({ baseURL, viewport: page.viewportSize() })
    await session.route('**/*', route =>
        new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort())
    await session.routeWebSocket('**/*', socket => socket.close())
    const tab = await session.newPage()
    tab.setDefaultTimeout(10_000)
    await signIn(tab, login)
    return tab
}

test('T24-02 The three task steps fit in four interface languages', async ({ page }) => {
    test.setTimeout(85_000)
    const { A } = await startWorkspaces(page)
    for (const [locale, title, plan, extras] of [
        ['de', 'Neue Aufgabe', 'Planung', 'Checkliste & Dateien'],
        ['en', 'New task', 'Planning', 'Checklist & files'],
        ['fr', 'Nouvelle tâche', 'Planification', 'Liste et fichiers'],
        ['ar', 'مهمة جديدة', 'التخطيط', 'قائمة المهام والملفات'],
    ]) {
        await page.goto('/club-cockpit?panel=tasks&club_id=' + A.id + '&locale=' + locale)
        const form = page.locator('form').filter({ has: page.getByRole('heading', { name: title }) })
        await expect(form).toBeVisible()
        await expect(form).not.toHaveAttribute('inert')
        if (locale === 'ar') await expect(form).toHaveCSS('direction', 'rtl')
        for (const label of [plan, extras]) {
            const button = form.getByRole('button', { name: new RegExp(label) })
            await button.click()
            await expect(button).toHaveAttribute('aria-pressed', 'true')
            expect(await form.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
            await expect(form).not.toContainText('clubTaskEditor.')
        }
    }
})

test('T24-12 Personal to-dos do not close membership requests or invoices', async ({ page }) => {
    test.setTimeout(110_000)
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-search'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { search, login, clubs: { A, B } } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await signIn(page, login)
    await switchWorkspace(page, B)
    const dashboard = '/club-cockpit?locale=de&club_id=' + A.id
    const requests = page.getByRole('link', { name: /Anfragen prüfen/ })
    const invoices = page.getByRole('link', { name: /Rechnungen klären/ })
    async function checkSignals() {
        await page.goto(dashboard)
        await expect(requests).toContainText(/1\s*$/)
        await expect(invoices).toContainText(/1\s*$/)
    }
    await checkSignals()
    await page.goto(dashboard + '&panel=tasks')
    const form = page.locator('form').filter({ has: page.getByPlaceholder(/Sommerfest Helferplan/) })
    await form.getByPlaceholder(/Sommerfest Helferplan/).fill('Rückruf beim Vorstand')
    await form.getByRole('combobox', { name: /Sichtbarkeit/ }).selectOption('personal')
    await form.getByRole('button', { name: 'Anlegen' }).click()
    await page.getByRole('button', { name: 'Erledigt – Rückruf beim Vorstand' }).click()
    await expect(page.getByRole('button', { name: 'Wieder öffnen – Rückruf beim Vorstand' })).toBeVisible()
    await checkSignals()
    await requests.click()
    const activeClub = page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })
    await expect(activeClub).toHaveValue(String(A.id))
    await expect(page.getByRole('article').filter({ hasText: A.applicant })
        .getByRole('button', { name: 'Annehmen' })).toBeEnabled()
    await checkSignals()
    await invoices.click()
    await expect(activeClub).toHaveValue(String(A.id))
    const row = page.getByRole('row').filter({ hasText: search.invoice })
    await row.getByRole('button', { name: 'Zahlung erfassen' }).click()
    await expect(page.getByRole('heading', { name: 'Zahlung erfassen' })).toBeVisible()
    await checkSignals()
})

test('T34-06 A membership ends between saving a personal task and uploading its attachment', async ({ browser, page, baseURL }) => {
    const { A } = await startWorkspaces(page)
    const tab = await memberPage(browser, baseURL, page, A.memberLogin)
    try {
        await tab.goto('/club-cockpit?locale=de&panel=tasks&club_id=' + A.id)
        const form = tab.locator('form').filter({ has: tab.getByPlaceholder(/Sommerfest Helferplan/) })
        const title = 'Schicht ' + randomBytes(5).toString('hex')
        await form.getByPlaceholder(/Sommerfest Helferplan/).fill(title)
        await form.getByRole('button', { name: /Checkliste/ }).click()
        await form.locator('input[type=file]').setInputFiles({
            name: 'uebergabe.txt', mimeType: 'text/plain', buffer: Buffer.from('Test'),
        })
        await tab.route(baseURL + '/api/v1/clubs/' + A.id + '/tasks/*/attachments', async route => {
            const status = await tab.evaluate(async id =>
                (await window.axios.post('/api/v1/clubs/' + id + '/leave')).status, A.id)
            expect(status).toBe(200)
            await route.continue()
        }, { times: 1 })
        const saved = tab.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/tasks'))
        const rejected = tab.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/attachments'))
        await form.getByRole('button', { name: 'Anlegen' }).click()
        expect((await saved).status()).toBe(201)
        expect((await rejected).status()).toBe(403)
        await expect(tab.getByText('Diese Aufgabe ist nicht mehr verfügbar.', { exact: true })).toBeVisible()
        await expect(form).toHaveCount(0)
        await expect(tab.getByText(title, { exact: true })).toHaveCount(0)
        await expect(tab.getByText('uebergabe.txt', { exact: true })).toHaveCount(0)
        expect(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    } finally {
        await tab.context().close()
    }
})

test('T24-03 T24-04 T24-11 T34-06 Scopes cover the assignment, comment, file link and loss of membership', async ({ page, browser, baseURL }) => {
    test.setTimeout(155_000)
    page.setDefaultTimeout(12_000)
    const { A, B } = await startWorkspaces(page)
    const path = '/club-cockpit?locale=de&panel=tasks&club_id='
    await page.goto(path + B.id)
    const form = tab => tab.locator('form').filter({ has: tab.getByPlaceholder(/Sommerfest Helferplan/) })
    const editor = form(page)
    const files = {}
    const title = scope => 'Dienst ' + scope + ' ' + B.name
    const row = (tab, scope) => tab.getByRole('article').filter({ hasText: title(scope) })
    for (const scope of ['personal', 'shared', 'team', 'club']) {
        await editor.getByPlaceholder(/Sommerfest Helferplan/).fill(title(scope))
        await editor.getByRole('combobox', { name: /Sichtbarkeit/ }).selectOption(scope)
        if (scope === 'shared' || scope === 'team') {
            await editor.getByRole('button', { name: /Planung/ }).click()
            await editor.getByRole('combobox', { name: 'Team', exact: true }).selectOption({ label: B.team })
            if (scope === 'shared') await editor.locator('select[multiple]').selectOption({ label: B.second })
        }
        await editor.getByRole('button', { name: /Checkliste/ }).click()
        await editor.locator('input[type=file]').setInputFiles({
            name: scope + '.txt', mimeType: 'text/plain', buffer: Buffer.from('Liste ' + scope),
        })
        await editor.getByRole('button', { name: 'Anlegen' }).click()
        const card = row(page, scope)
        files[scope] = await card.getByRole('link', { name: scope + '.txt' }).getAttribute('href')
        await card.getByPlaceholder('Kommentar schreiben').fill('Notiz ' + scope)
        await card.getByRole('button', { name: 'Kommentar senden' }).click()
        await expect(card.getByText('Notiz ' + scope, { exact: true })).toBeVisible()
    }
    for (const [login, visible] of [
        [B.memberLogin, ['team', 'club']],
        [B.secondLogin, ['shared', 'club']],
        [A.memberLogin, []],
    ]) {
        const tab = await memberPage(browser, baseURL, page, login)
        try {
            await tab.goto(path + (login === A.memberLogin ? A.id : B.id))
            await expect(form(tab)).not.toHaveAttribute('inert')
            await expect(form(tab).getByRole('combobox', { name: /Sichtbarkeit/ }).locator('option')).toHaveText(['Privat', 'Geteilt'])
            const direct = await tab.request.get('/api/v1/clubs/' + B.id + '/tasks', {
                headers: { Referer: tab.url(), Accept: 'application/json' },
            })
            if (login === A.memberLogin) expect(direct.status()).toBe(403)
            else expect((await direct.json()).data.map(task => task.title).sort()).toEqual(visible.map(title).sort())
            for (const [scope, url] of Object.entries(files)) {
                const card = row(tab, scope)
                const file = await tab.request.get(url)
                if (visible.includes(scope)) {
                    await expect(card.getByText('Notiz ' + scope, { exact: true })).toBeVisible()
                    expect(file.status()).toBe(200)
                    expect(await file.body()).toEqual(Buffer.from('Liste ' + scope))
                    await expect(card.getByRole('button', { name: /Aufgabe bearbeiten|Aufgabe löschen/ })).toHaveCount(0)
                } else {
                    expect(file.status()).toBe(403)
                    await expect(card).toHaveCount(0)
                    await expect(tab.getByText('Notiz ' + scope, { exact: true })).toHaveCount(0)
                }
            }
            if (login !== B.secondLogin) continue
            const assigned = row(tab, 'shared')
            await expect(assigned).toContainText(B.team)
            await expect(assigned).toContainText(B.second)
            await assigned.getByRole('button', { name: 'Annehmen' }).click()
            await expect(assigned.getByRole('button', { name: 'In Arbeit' })).toBeEnabled()
            await form(tab).getByPlaceholder(/Sommerfest Helferplan/).fill('Persönliche Notiz')
            await form(tab).getByRole('button', { name: 'Anlegen' }).click()
            const mine = tab.getByRole('article').filter({ hasText: 'Persönliche Notiz' })
            await mine.getByRole('button', { name: 'Aufgabe bearbeiten' }).click()
            await form(tab).getByPlaceholder(/Kurznotiz/).fill('Alter Entwurf')
            // Simulate leaving from another device using the real local API.
            const left = await tab.evaluate(async clubId => (await window.axios.post('/api/v1/clubs/' + clubId + '/leave')).status, B.id)
            expect(left).toBe(200)
            const rejected = tab.waitForResponse(r => r.request().method() === 'PUT' && /\/tasks\/\d+$/.test(r.url()))
            await form(tab).getByRole('button', { name: 'Speichern' }).click()
            expect((await rejected).status()).toBe(403)
            await expect(form(tab)).toHaveCount(0)
            await expect(mine).toHaveCount(0)
            await expect(assigned).toHaveCount(0)
            expect((await tab.request.get(files.shared)).status()).toBe(403)
        } finally {
            await tab.context().close()
        }
    }
})

test('T24-02 T24-05 T24-06 T24-10 T24-11 Task editor keeps drafts, detects conflicts and synchronizes the calendar', async ({ page }, testInfo) => {
    test.setTimeout(120_000)
    page.setDefaultTimeout(10_000)
    const { A } = await startWorkspaces(page)
    const tasks = '/club-cockpit?locale=de&panel=tasks&club_id=' + A.id
    const calendar = tasks.replace('panel=tasks', 'panel=calendar')
    await page.goto(tasks)
    const date = await page.evaluate(() => new Date().toLocaleDateString('sv-SE'))
    const title = 'Einlass ' + A.name
    const editor = tab => tab.locator('form').filter({ has: tab.getByPlaceholder(/Sommerfest Helferplan/) })
    const form = editor(page)
    const card = tab => tab.getByRole('article').filter({ hasText: title })
    const step = name => form.getByRole('button', { name })
    const name = form.getByPlaceholder(/Sommerfest Helferplan/)
    const description = form.getByPlaceholder(/Kurznotiz für alle Beteiligten/)
    const priority = form.getByRole('combobox', { name: /Priorität/ })
    const due = form.locator('input[type=date]')
    const clock = form.locator('input[type=time]')
    const item = index => form.getByRole('textbox', { name: 'Checkliste ' + index })
    await expect(form).not.toHaveAttribute('inert')
    await step(/Planung/).press('Enter')
    await expect(step(/Planung/)).toHaveAttribute('aria-pressed', 'true')
    await due.fill(date)
    await clock.fill('09:15')
    await step(/Checkliste/).press('Space')
    await step(/Punkt hinzufügen/).click()
    await item(1).fill('Schlüssel')
    await step(/Punkt hinzufügen/).click()
    await item(2).fill('Tür öffnen')
    await step('Anlegen').press('Enter')
    await expect(name).toBeFocused()
    await expect(page.getByRole('alert').filter({ hasText: /Gib der Aufgabe/ })).toBeVisible()
    await name.fill(title)
    await expect(page.getByRole('alert').filter({ hasText: /Gib der Aufgabe/ })).toHaveCount(0)
    await description.fill('Haupteingang')
    await priority.selectOption('high')
    await step(/Planung/).click()
    await expect(due).toHaveValue(date)
    await expect(clock).toHaveValue('09:15')
    await step(/Checkliste/).click()
    await expect(item(1)).toHaveValue('Schlüssel')
    await expect(item(2)).toHaveValue('Tür öffnen')
    const box = form.getByRole('checkbox', { name: 'Erledigt 1' })
    const size = await box.boundingBox()
    expect(size.width).toBe(size.height)
    expect((await box.locator('..').boundingBox()).height).toBeGreaterThanOrEqual(44)
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await capture(page, testInfo, 'task-checklist')
    await step('Anlegen').press('Enter')
    const row = card(page)
    await expect(row).toContainText('Hoch')
    await expect(row).toContainText('09:15')
    await expect(row).toContainText('0/2')
    const first = row.getByRole('checkbox', { name: 'Schlüssel' })
    await first.click()
    await expect(row).toContainText('1/2')
    await page.reload()
    await expect(first).toBeChecked()
    await expect(row.getByRole('checkbox', { name: 'Tür öffnen' })).not.toBeChecked()
    await first.click()
    await expect(row).toContainText('0/2')
    await page.goto(calendar)
    await expect(page.getByText(title, { exact: true }).locator('..')).toContainText('09:15 · Hoch')
    await page.goto(tasks)
    const second = await page.context().newPage()
    await second.goto(tasks)
    await card(second).getByRole('button', { name: 'Aufgabe bearbeiten' }).click()
    const other = editor(second)
    await other.getByPlaceholder(/Kurznotiz/).fill('Seiteneingang')
    await row.getByRole('button', { name: 'Aufgabe bearbeiten' }).click()
    await priority.selectOption('urgent')
    await step(/Planung/).click()
    await clock.fill('11:45')
    await step('Speichern').click()
    await expect(row).toContainText('11:45')
    const conflict = second.waitForResponse(r => r.request().method() === 'PUT' && /\/tasks\/\d+$/.test(r.url()))
    await other.getByRole('button', { name: 'Speichern' }).click()
    expect((await conflict).status()).toBe(409)
    await expect(second.getByRole('alert').filter({ hasText: /inzwischen geändert/ })).toBeVisible()
    await expect(other.getByPlaceholder(/Kurznotiz/)).toHaveValue('Seiteneingang')
    await expect(card(second)).toContainText('11:45')
    await expect(card(second)).toContainText('Haupteingang')
    second.once('dialog', dialog => dialog.accept())
    await other.getByRole('button', { name: 'Abbrechen' }).click()
    await second.reload()
    await expect(card(second)).toContainText('Dringend')
    await expect(card(second)).not.toContainText('Seiteneingang')
    await second.close()
    await page.goto(calendar)
    await expect(page.getByText(title, { exact: true }).locator('..')).toContainText('11:45 · Dringend')
    await page.goto(tasks)
    await row.getByRole('button', { name: 'Aufgabe bearbeiten' }).click()
    await step(/Planung/).click()
    await due.fill('')
    await step('Speichern').click()
    await expect(step('Anlegen')).toBeVisible()
    await expect(row).not.toContainText('11:45')
    await expect(row).toContainText('Tür öffnen')
    await expect(row).toContainText('0/2')
    await page.goto(calendar)
    await expect(page.getByText(/Keine Termine oder Fristen/).first()).toBeVisible()
    await expect(page.getByText(title, { exact: true })).toHaveCount(0)
    await page.goto(tasks)
    const remove = row.getByRole('button', { name: 'Aufgabe löschen' })
    page.once('dialog', dialog => dialog.dismiss())
    await remove.click()
    await expect(row).toBeVisible()
    page.once('dialog', dialog => dialog.accept())
    await remove.click()
    await expect(row).toHaveCount(0)
    await page.reload()
    await expect(page.getByText('Keine offenen Vereinsaufgaben.')).toBeVisible()
    await expect(row).toHaveCount(0)
})

test('T37-05 Task deadline, attachment and comment travel between web and Flutter', async ({ page, baseURL }) => {
    test.skip(!withFlutter, 'Only with the isolated local Flutter bridge')
    test.setTimeout(220_000)
    const { A, B } = await startWorkspaces(page)
    const key = randomBytes(16).toString('hex')
    const name = 'Turnier ' + key
    const tasks = '/club-cockpit?locale=de&panel=tasks&club_id=' + A.id
    await page.goto(tasks)
    const date = await page.evaluate(() => new Date().toLocaleDateString('sv-SE'))
    const form = page.locator('form').filter({ has: page.getByPlaceholder(/Sommerfest Helferplan/) })
    await form.getByPlaceholder(/Sommerfest Helferplan/).fill(name)
    await form.getByRole('combobox', { name: /Sichtbarkeit/ }).selectOption('shared')
    await form.getByRole('button', { name: /Planung/ }).click()
    await form.locator('select[multiple]').selectOption({ label: A.member })
    await form.locator('input[type=date]').fill(date)
    await form.getByRole('button', { name: /Checkliste/ }).click()
    await form.locator('input[type=file]').setInputFiles({
        name: 'Liste.txt', mimeType: 'text/plain', buffer: Buffer.from('Beispiel'),
    })
    await form.getByRole('button', { name: /Anlegen/ }).click()
    await expect(page.getByRole('link', { name: 'Liste.txt' })).toBeVisible()
    await useApp(baseURL, key + ':' + A.id, 'start', 'task', A.memberLogin + '@airmius.test')
    await useApp(baseURL, key + ':' + B.id, 'verify', 'task', B.memberLogin + '@airmius.test')
    await page.reload()
    const done = page.getByRole('article').filter({ hasText: name })
    await expect(done.getByRole('button', { name: 'Wieder öffnen – ' + name })).toBeVisible()
    await done.locator('summary').click()
    await expect(done.getByText('Am Eingang erledigt', { exact: true })).toBeVisible()
    await expect(done.getByRole('link', { name: 'Liste.txt' })).toBeVisible()
    await page.goto(tasks.replace('panel=tasks', 'panel=calendar'))
    const calendar = page.getByText(name, { exact: true })
    await expect(calendar).toHaveCount(1)
    await expect(calendar.locator('..')).toContainText('Aufgabe · Erledigt')
    await expect(calendar.locator('..')).toContainText(date.split('-').reverse().join('.'))
})

test('T24-01 T24-07 T24-08 T24-09 A failed attachment keeps one task with scoped comments and files', async ({ page, browser, baseURL }) => {
    test.setTimeout(120_000)
    page.setDefaultTimeout(12_000)
    const { A, B } = await startWorkspaces(page)
    await page.goto('/club-cockpit?locale=de&panel=tasks&club_id=' + A.id)
    const picker = page.locator('main select').first()
    const title = page.getByPlaceholder(/Sommerfest Helferplan/)
    const description = page.getByPlaceholder(/Kurznotiz für alle Beteiligten/)
    const task = 'Helferliste ' + A.name
    const note = 'Verpflegung ' + A.name
    const submit = page.getByRole('button', { name: /Anlegen/ }).first()
    const creates = []
    const alerts = []
    page.on('request', request => {
        if (request.method() === 'POST' && /\/tasks$/.test(request.url())) creates.push(new URL(request.url()).pathname)
    })
    const dismiss = async dialog => {
        alerts.push(dialog.message())
        await dialog.dismiss()
    }
    page.on('dialog', dismiss)
    await title.fill(task)
    await description.fill(note)
    await picker.selectOption(String(B.id))
    await expect(picker).toHaveValue(String(A.id))
    expect(alerts).toEqual([expect.stringContaining('verwerfen')])
    await expect(title).toHaveValue(task)
    await expect(description).toHaveValue(note)
    expect(creates).toEqual([])
    const file = { name: 'liste.txt', mimeType: 'text/plain', buffer: Buffer.from('Beispiel') }
    await page.getByRole('button', { name: /Checkliste & Dateien/ }).click()
    await page.locator('form input[type=file]').first().setInputFiles(file)
    await page.route('**/tasks/*/attachments', route => route.fulfill({
        status: 422, json: { message: 'Testfehler beim Upload' },
    }), { times: 1 })
    // The server saves the task. Only its confirmation gets dropped.
    const dropConfirmation = async route => {
        const saved = await route.fetch({ maxRedirects: 0 })
        expect(saved.status()).toBe(201)
        expect(route.request().headers()['idempotency-key']).toMatch(/^[a-f0-9]{32}$/)
        await route.abort('connectionreset')
    }
    await page.route('**/clubs/*/tasks', dropConfirmation, { times: 1 })
    await submit.click()
    await expect(page.locator('main [role=alert][tabindex="-1"]').first()).toContainText('Bestätigung fehlt')
    await expect(submit).toBeEnabled()
    await submit.click()
    await expect(page.getByText(/Aufgabe gespeichert.*Anhang/).first()).toBeVisible()
    await expect(page.getByText(task, { exact: true })).toHaveCount(1)
    await expect(title).toHaveValue('')
    await expect(submit).toBeDisabled()
    await expect(page.locator('form input[type=file]').first()).toHaveValue('')
    await page.reload()
    await expect(page.getByText(task, { exact: true })).toHaveCount(1)
    await expect(page.getByText(note, { exact: true })).toBeVisible()
    const attachment = page.getByRole('link', { name: file.name, exact: true })
    const remove = page.getByRole('button', { name: 'Anhang entfernen – ' + file.name })
    const upload = page.waitForResponse(r => r.request().method() === 'POST' && /\/attachments$/.test(r.url()))
    await page.locator('main label').filter({ hasText: /^\s*Anhang\s*$/ }).locator('input[type=file]').first().setInputFiles(file)
    expect((await upload).status()).toBe(201)
    await expect(attachment).toBeVisible()
    const url = await attachment.getAttribute('href')
    const [opened, content] = await Promise.all([
        page.waitForEvent('popup'),
        page.context().waitForEvent('response', r => r.url() === new URL(url, page.url()).href),
        attachment.click(),
    ])
    await opened.waitForLoadState('domcontentloaded')
    expect(content.status()).toBe(200)
    expect(await content.body()).toEqual(file.buffer)
    await opened.close()
    const member = await memberPage(browser, baseURL, page, A.memberLogin)
    const comment = 'Treffpunkt am Eingang'
    await member.goto('/club-cockpit?locale=de&panel=tasks&club_id=' + A.id)
    const memberTask = member.getByRole('article').filter({ hasText: task })
    await expect(memberTask.getByRole('link', { name: file.name })).toBeVisible()
    await expect(memberTask.getByRole('button', { name: /Anhang entfernen|Erledigt|In Arbeit/ })).toHaveCount(0)
    const received = await member.request.get(url)
    expect(received.status()).toBe(200)
    expect(await received.body()).toEqual(file.buffer)
    await memberTask.getByPlaceholder('Kommentar schreiben').fill(comment)
    await member.route('**/tasks/*/comments', dropConfirmation, { times: 1 })
    await memberTask.getByRole('button', { name: 'Kommentar senden' }).click()
    await expect(member.locator('main [role=alert][tabindex="-1"]').first()).toContainText('Bestätigung fehlt')
    await expect(memberTask.getByPlaceholder('Kommentar schreiben')).toHaveValue(comment)
    const posted = member.waitForResponse(r => r.request().method() === 'POST' && /\/comments$/.test(r.url()))
    await memberTask.getByRole('button', { name: 'Kommentar senden' }).click()
    const { data: saved } = await (await posted).json()
    expect(saved.user.name).toBe(A.member)
    await expect(memberTask.getByText(comment, { exact: true })).toBeVisible()
    await page.reload()
    const ownerTask = page.getByRole('article').filter({ hasText: task })
    const thread = ownerTask.getByText(comment, { exact: true }).locator('..')
    await expect(thread.getByText(A.member, { exact: true })).toBeVisible()
    await expect(thread.locator('time')).toHaveAttribute('datetime', saved.created_at)
    await expect(thread.locator('time')).toHaveText(/\d{2}:\d{2}/)
    await remove.click()
    expect(alerts.pop()).toContain('liste.txt')
    await expect(attachment).toBeVisible()
    page.off('dialog', dismiss)
    page.once('dialog', async dialog => dialog.accept())
    await remove.click()
    await expect(attachment).toHaveCount(0)
    expect((await page.request.get(url)).status()).toBe(403)
    expect((await member.request.get(url)).status()).toBe(403)
    await member.context().close()
    const outsider = await memberPage(browser, baseURL, page, B.memberLogin)
    expect((await outsider.request.get(url)).status()).toBe(403)
    await outsider.goto('/club-cockpit?locale=de&panel=tasks&club_id=' + B.id)
    await expect(outsider.getByPlaceholder(/Sommerfest Helferplan/)).toBeVisible()
    await expect(outsider.getByText(comment, { exact: true })).toHaveCount(0)
    await expect(outsider.getByText(task, { exact: true })).toHaveCount(0)
    const denied = await outsider.request.get('/api/v1/clubs/' + A.id + '/tasks', {
        headers: { Referer: outsider.url(), Accept: 'application/json' },
    })
    expect(denied.status()).toBe(403)
    await outsider.context().close()
    await ownerTask.getByRole('button', { name: 'In Arbeit' }).click()
    await expect(ownerTask.getByText('In Arbeit', { exact: true }).first()).toBeVisible()
    await expect(ownerTask.getByRole('button', { name: 'In Arbeit' })).toBeDisabled()
    const open = page.getByRole('heading', { name: 'Offen', exact: true }).locator('..').locator('span')
    const done = page.getByRole('heading', { name: 'Erledigt', exact: true }).locator('..').locator('span')
    await expect(open).toHaveText('1')
    await expect(done).toHaveText('0')
    await ownerTask.getByRole('button', { name: 'Erledigt – ' + task }).click()
    await expect(done).toHaveText('1')
    await expect(open).toHaveText('0')
    await ownerTask.getByRole('button', { name: 'Wieder öffnen – ' + task }).click()
    await expect(open).toHaveText('1')
    await expect(done).toHaveText('0')
    const scope = page.getByRole('combobox', { name: 'Aufgabenbereich' })
    await scope.selectOption('personal')
    await expect(open).toHaveText('0')
    await scope.selectOption('club')
    await expect(open).toHaveText('1')
    await page.reload()
    await expect(ownerTask.getByText('Offen', { exact: true })).toBeVisible()
    await expect(page.getByText(task, { exact: true })).toHaveCount(1)
    await picker.selectOption(String(B.id))
    await expect(picker).toHaveValue(String(B.id))
    await expect(page.getByText(task, { exact: true })).toHaveCount(0)
    expect(creates).toEqual(Array(2).fill('/api/v1/clubs/' + A.id + '/tasks'))
    expect(alerts).toHaveLength(1)
})

async function calendarRecords(page, club, date, marker, total = 1) {
    return page.evaluate(async ({ id, date, marker, total }) => {
        const save = async (path, body) => (await window.axios.post(path, body)).data.data
        const title = 'Besprechung ' + marker
        const event = await save('/api/v1/events', {
            club_id: id, title, type: 'training', visibility: 'organization',
            location_name: 'Halle ' + marker, start_time: date + 'T12:15:00Z', end_time: date + 'T13:15:00Z',
        })
        const tasks = []
        for (let n = 1; n <= total; n++) tasks.push(await save('/api/v1/clubs/' + id + '/tasks', {
            title: 'Frist ' + marker + ' ' + n, description: 'Schlüssel ' + n,
            visibility: 'club', due_at: date, due_time: '10:00',
        }))
        return { id: event.id, title, tasks }
    }, { id: club.id, date, marker, total })
}

test('T25-02 Calendar controls and the event dialog work in each language', async ({ page }) => {
    test.setTimeout(80000)
    page.setDefaultTimeout(7500)
    const { A } = await startWorkspaces(page)
    const today = await page.evaluate(() => new Date().toLocaleDateString('sv-SE'))
    const records = await calendarRecords(page, A, today, A.name)
    const main = page.locator('main')
    for (const [locale, day, now, action] of [
        ['de', 'Tag', 'Heute', 'Termin öffnen'],
        ['en', 'Day', 'Today', 'Open event'],
        ['fr', 'Jour', 'Aujourd’hui', 'Ouvrir l’événement'],
        ['ar', 'يوم', 'اليوم', 'فتح الفعالية'],
    ]) {
        await page.goto('/club-cockpit?panel=calendar&club_id=' + A.id + '&locale=' + locale)
        await main.getByRole('button', { name: day, exact: true }).click()
        await main.getByRole('button', { name: now, exact: true }).click()
        const event = main.locator('button[aria-haspopup="dialog"]').filter({ hasText: records.title })
        await event.click()
        const dialog = page.getByRole('dialog')
        await expect(dialog.getByRole('link', { name: action, exact: true })).toBeVisible()
        await expect(dialog).toHaveCSS('direction', locale === 'ar' ? 'rtl' : 'ltr')
        await expect(main).not.toContainText('clubCalendar.')
        expect(await main.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true)
        await page.keyboard.press('Escape')
        await expect(event).toBeFocused()
    }
})

test('T25-02 T25-03 T44-05 Calendar handles short months, leap years and today', async ({ page }) => {
    test.setTimeout(80000)
    const { A } = await startWorkspaces(page)
    const main = page.locator('main')
    const action = name => main.getByRole('button', { name, exact: true })
    const period = main.locator('strong[aria-live="polite"]')
    const heading = date => period.evaluate((_, parts) => new Date(...parts).toLocaleDateString('de-DE', { dateStyle: 'full' }), date)
    for (const [year, lastDay] of [[2028, 29], [2027, 28]]) {
        await page.clock.setFixedTime(new Date(year, 0, 31, 12))
        await page.goto('/club-cockpit?panel=calendar&locale=de&club_id=' + A.id)
        await expect(action('Woche')).toHaveAttribute('aria-pressed', 'true')
        await action('Monat').click()
        await expect(period).toHaveText('Januar ' + year)
        await action('Weiter').click()
        await expect(period).toHaveText('Februar ' + year)
        await action('Tag').click()
        await expect(period).toHaveText(await heading([year, 1, lastDay]))
        await action('Weiter').click()
        await expect(period).toHaveText(await heading([year, 2, 1]))
        await action('Zurück').click()
        await expect(period).toHaveText(await heading([year, 1, lastDay]))
        await action('Jahr').click()
        await expect(period).toHaveText(String(year))
        await action('Zurück').click()
        await action('November ' + (year - 1)).click()
        await expect(action('Monat')).toHaveAttribute('aria-pressed', 'true')
        await action(await heading([year - 1, 10, 30])).click()
        await expect(period).toHaveText(await heading([year - 1, 10, 30]))
        await action('Heute').click()
        await expect(period).toHaveText(await heading([year, 0, 31]))
        await action('Woche').click()
        await expect(main.locator('article h3')).toHaveCount(7)
    }
})

test('T25-13 A multi-day event crosses DST and midnight without moving a date-only task', async ({ page, browser, baseURL }) => {
    test.setTimeout(80000)
    const { A } = await startWorkspaces(page)
    const year = new Date().getFullYear() + Number(new Date().getMonth() >= 8)
    const sunday = new Date(Date.UTC(year, 2, 31))
    sunday.setUTCDate(31 - sunday.getUTCDay())
    const date = delta => new Date(sunday.getTime() + delta * 86400000).toISOString().slice(0, 10)
    const from = date(-1) + 'T23:30:00Z'
    const until = date(1) + 'T22:00:00Z'
    const title = 'Zeitwechsel ' + A.name
    const task = 'Frist ' + A.name
    await page.evaluate(async ({ id, title, task, day, from, until }) => {
        await window.axios.post('/api/v1/events', {
            club_id: id, title, type: 'training', visibility: 'organization',
            start_time: from, end_time: until, location_name: 'Berlin',
        })
        await window.axios.post('/api/v1/clubs/' + id + '/tasks', {
            title: task, visibility: 'club', due_at: day,
        })
    }, { id: A.id, title, task, day: date(0), from, until })
    for (const [timezoneId, start, end] of [['Europe/Berlin', '00:30', '00:00'], ['America/New_York', '19:30', '18:00']]) {
        const session = await browser.newContext({ baseURL, timezoneId, viewport: page.viewportSize(), serviceWorkers: 'block' })
        try {
            await session.route('**/*', route =>
                new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort())
            await session.routeWebSocket('**/*', socket => socket.close())
            await session.addCookies(await page.context().cookies(baseURL))
            const tab = await session.newPage()
            tab.setDefaultTimeout(7500)
            await tab.clock.setFixedTime(new Date(date(-1) + 'T12:00:00Z'))
            await tab.goto('/club-cockpit?panel=calendar&locale=de&club_id=' + A.id)
            const main = tab.locator('main')
            const action = name => main.getByRole('button', { name, exact: true })
            await action('Tag').click()
            await expect(main.getByRole('button', { name: 'Neue Aufgabe' })).toBeEnabled()
            const event = main.locator('[aria-haspopup="dialog"]').filter({ hasText: title })
            for (const offset of [-1, 0, 1, 2]) {
                if (offset > -1) await action('Weiter').click()
                const present = offset < 2 && (offset >= 0 || timezoneId === 'America/New_York')
                await expect(event).toHaveCount(present ? 1 : 0)
                await expect(main.getByText(task, { exact: true })).toHaveCount(offset === 0 ? 1 : 0)
                if (offset !== 0) continue
                await event.click()
                const modal = tab.getByRole('dialog')
                await expect(modal).toContainText(start)
                await expect(modal).toContainText(end)
                await tab.keyboard.press('Escape')
                await expect(modal).toHaveCount(0)
            }
        } finally {
            await session.close()
        }
    }
})

test('T46-03 Calendar dialogs support keyboard-only use and restore focus', async ({ page, baseURL, browser }, testInfo) => {
    test.setTimeout(95000)
    const { A } = await startWorkspaces(page)
    const today = await page.evaluate(() => new Date().toLocaleDateString('sv-SE'))
    const records = await calendarRecords(page, A, today, A.name)
    const exercise = async tab => {
        tab.setDefaultTimeout(7500)
        await tab.goto('/club-cockpit?panel=calendar&locale=de&club_id=' + A.id)
        const main = tab.locator('main')
        const dialog = tab.getByRole('dialog')
        const tabTo = async (target, limit = 95) => {
            await expect(target).toBeVisible()
            for (let n = 0; n < limit; n++) {
                if (await target.evaluate(el => el === document.activeElement)) break
                await tab.keyboard.press('Tab')
            }
            await expect(target).toBeFocused()
            await expect(target).toBeInViewport()
            await expect.poll(() => target.evaluate(el => {
                const b = el.getBoundingClientRect()
                return el.matches(':focus-visible') && el.contains(document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2))
            })).toBe(true)
        }
        for (const [title, role] of [[records.tasks[0].title, 'button'], [records.title, 'link']]) {
            const trigger = main.locator('button[aria-haspopup="dialog"]').filter({ hasText: title })
            await tabTo(trigger)
            await tab.keyboard.press('Enter')
            await expect(dialog).toHaveAccessibleName(title)
            const action = role === 'button'
                ? dialog.getByRole('button', { name: 'Aufgabe bearbeiten' })
                : dialog.getByRole('link', { name: 'Termin öffnen' })
            await tabTo(action, 4)
            await tab.keyboard.press('Tab')
            await expect.poll(() => dialog.evaluate(el => el.contains(document.activeElement))).toBe(true)
            await tab.keyboard.press('Escape')
            await expect(dialog).toHaveCount(0)
            await expect(trigger).toBeFocused()
            await expect(trigger).toBeInViewport()
        }
    }
    await exercise(page)
    if (testInfo.project.name !== 'desktop') return

    // A separate browser profile applies real Chromium zoom, including responsive breakpoints.
    const { mkdir, mkdtemp, writeFile, rm } = await import('node:fs/promises')
    const { join } = await import('node:path')
    const { tmpdir } = await import('node:os')
    const profile = await mkdtemp(join(tmpdir(), 'airmius-zoom-'))
    await mkdir(join(profile, 'Default'))
    const zoom = Math.log(2) / Math.log(1.2)
    await writeFile(join(profile, 'Default', 'Preferences'), JSON.stringify({
        partition: { default_zoom_level: { x: zoom } }, profile: { default_zoom_level: zoom },
    }))
    const context = await browser.browserType().launchPersistentContext(profile, {
        ...testInfo.project.use.launchOptions, baseURL, viewport: null, locale: 'de-DE', serviceWorkers: 'block',
        args: ['--window-size=1440,900', '--disable-sync', '--disable-background-networking'],
    })
    try {
        await context.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin
            ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        await context.addCookies(await page.context().cookies(baseURL))
        const zoomed = await context.newPage()
        await zoomed.goto('/up')
        expect(await zoomed.evaluate(() => devicePixelRatio)).toBeCloseTo(2, 1)
        await exercise(zoomed)
    } finally {
        await context.clearCookies()
        await context.close()
        // Only this test's newly allocated, private browser profile.
        if (profile.startsWith(join(tmpdir(), 'airmius-zoom-'))) {
            await rm(profile, { recursive: true, maxRetries: 4, retryDelay: 200 })
        }
    }
})

test('T25-05 Moved, completed and deleted deadlines agree across Web and Flutter', async ({ page, baseURL }) => {
    test.skip(!withFlutter, 'Only with the isolated local Flutter bridge')
    test.setTimeout(215000)
    page.setDefaultTimeout(7500)
    const { A } = await startWorkspaces(page)
    const key = randomBytes(16).toString('hex')
    const [today, tomorrow] = await page.evaluate(() => [0, 1].map(delta => {
        const d = new Date()
        d.setDate(d.getDate() + delta)
        return d.toLocaleDateString('sv-SE')
    }))
    const { tasks: [task], title } = await calendarRecords(page, A, today, key)
    const main = page.locator('main')
    await page.goto('/club-cockpit?panel=calendar&locale=de&club_id=' + A.id)
    const button = name => main.getByRole('button', { name, exact: true })
    await button('Tag').click()
    const deadline = main.locator('button[aria-haspopup="dialog"]').filter({ hasText: task.title })
    await expect(deadline).toContainText('Offen')
    const path = '/api/v1/clubs/' + A.id + '/tasks/' + task.id
    const saved = await page.evaluate(async ({ path, task, tomorrow }) =>
        (await window.axios.put(path, { due_at: tomorrow, status: 'done', revision: task.revision })).data.data,
    { path, task, tomorrow })
    expect(saved.due_at).toBe(tomorrow)
    expect(saved.status).toBe('done')
    await button('Aktualisieren').click()
    await expect(deadline).toHaveCount(0)
    await expect(main.getByText(title, { exact: true })).toBeVisible()
    await button('Weiter').click()
    await expect(deadline).toContainText('Erledigt')
    const inspect = phase => useApp(baseURL, key + ':' + A.id, phase, 'calendar', A.memberLogin + '@airmius.test')
    await inspect('start')
    await page.evaluate(async ({ path, revision }) => { await window.axios.delete(path, { data: { revision } }) },
        { path, revision: saved.revision })
    await button('Aktualisieren').click()
    await expect(deadline).toHaveCount(0)
    await expect(main.getByText('Keine Termine oder Fristen.', { exact: true })).toBeVisible()
    await inspect('verify')
})

test('T44-04 Ten entries, large text and a new deadline on the selected day', async ({ page }) => {
    test.setTimeout(90000)
    const { A } = await startWorkspaces(page)
    const date = await page.evaluate(() => {
        const d = new Date()
        d.setDate(d.getDate() + 1)
        return d.toLocaleDateString('sv-SE')
    })
    const data = await calendarRecords(page, A, date, A.name, 9)
    await page.goto('/club-cockpit?panel=calendar&locale=de&club_id=' + A.id)
    await page.evaluate(() => { document.documentElement.style.fontSize = '150%' })
    const main = page.locator('main')
    const action = name => main.getByRole('button', { name, exact: true })
    await action('Tag').click()
    await action('Weiter').click()
    const bucket = main.locator('article').filter({ hasText: 'Frist ' + A.name })
    for (const view of ['Monat', 'Woche', 'Tag']) {
        await action(view).click()
        await expect(bucket.getByText('10', { exact: true })).toBeVisible()
        const entries = bucket.locator('[aria-haspopup="dialog"]')
        const more = bucket.locator('button[aria-expanded]')
        if (await more.getAttribute('aria-expanded') === 'false') {
            await expect(more).toHaveText('2 weitere anzeigen')
            await more.click()
        }
        await expect(entries).toHaveCount(10)
        await expect(entries.last()).toContainText(data.title)
        await entries.last().click()
        await expect(page.getByRole('dialog')).toContainText(data.title)
        await page.keyboard.press('Escape')
        await expect(page.getByRole('dialog')).toHaveCount(0)
        expect(await main.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1)
    }
    await action('Neue Aufgabe').click()
    await expect(main.locator('form input:not([type]), form input[type=text]').first()).toBeFocused()
    await main.locator('form').getByRole('button', { name: /Planung/ }).click()
    await expect(main.locator('form input[type=date]')).toHaveValue(date)
})

test('T25-06 The event wizard rejects an inverted period and saves the correct club, local time and venue', async ({ page, browser, baseURL }) => {
    test.setTimeout(60_000)
    page.setDefaultTimeout(9_000)
    const { A, B } = await startWorkspaces(page)
    const title = 'Abendtreff ' + A.name
    await page.goto('/events?locale=de')
    await page.getByRole('button', { name: /Event erstellen/ }).first().click()
    await page.locator('#event-title').fill(title)
    await page.locator('#event-visibility').selectOption('organization')
    await page.locator('#event-club').selectOption(String(A.id))
    const next = page.getByRole('button', { name: 'Weiter', exact: true })
    await next.click()
    await page.locator('#event-start').fill('2037-01-13T17:15')
    await page.locator('#event-end').fill('2037-01-13T16:30')
    await expect(next).toBeDisabled()
    await expect(page.getByText('Das Ende darf nicht vor dem Start liegen.').first()).toBeVisible()
    await page.locator('#event-end').fill('2037-01-13T18:45')
    await next.click()
    await page.locator('#event-location-name').fill('Halle 13')
    await page.locator('#event-max-participants').fill('2')
    await next.click()
    await page.getByRole('button', { name: 'Event erstellen', exact: true }).last().click()
    await page.waitForURL(/\/events\/\d+$/, { timeout: 8_000 })
    await expect(page.locator('main').getByRole('heading', { name: title, exact: true })).toBeVisible()
    const path = new URL(page.url()).pathname
    const guest = await memberPage(browser, baseURL, page, A.memberLogin)
    const other = await memberPage(browser, baseURL, page, B.memberLogin)
    try {
        expect((await guest.goto(path)).status()).toBe(200)
        await expect(guest.getByText('Halle 13', { exact: false }).first()).toBeVisible()
        await expect(guest.locator('main')).toContainText('17:15')
        await expect(guest.locator('main')).toContainText('18:45')
        expect([403, 404]).toContain((await other.goto(path)).status())
        await expect(other.getByText(title, { exact: true })).toHaveCount(0)
    } finally {
        await guest.context().close()
        await other.context().close()
    }
})

test('T25-07 T25-08 T25-12 T25-15 Participant responses, discussion, move, calendar export and cancellation stay connected', async ({ page, browser, baseURL }, testInfo) => {
    test.setTimeout(220_000)
    page.setDefaultTimeout(9_000)
    const { A } = await startWorkspaces(page)
    const key = randomBytes(16).toString('hex')
    const { id } = await calendarRecords(page, A, '2037-01-18', key, 0)
    const path = '/events/' + id
    const member = await memberPage(browser, baseURL, page, A.memberLogin)
    const button = (tab, name) => tab.getByRole('button', { name, exact: true })
    const inspect = async phase => {
        if (withFlutter && testInfo.project.name === 'desktop') {
            await useApp(baseURL, key + ':' + id, phase, 'event', A.memberLogin + '@airmius.test')
        }
    }
    const answer = async (label, active) => {
        const response = member.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path + '/join')
        await button(member, label).click()
        expect((await response).status()).toBeLessThan(400)
        await expect(button(member, label)).toBeEnabled()
        await member.reload()
        await expect(button(member, label)).toHaveAttribute('aria-pressed', String(active))
        await page.reload()
        const entry = page.locator('main aside section').last().locator('div.max-h-80 > div')
        if (active) await expect(entry.first()).toContainText(label)
        else await expect(entry).toHaveCount(0)
    }
    const comment = async (tab, content) => {
        const input = tab.getByRole('textbox', { name: 'Kommentar schreiben', exact: true })
        await input.fill('   ')
        await expect(button(tab, 'Senden')).toBeDisabled()
        await input.fill(content)
        await button(tab, 'Senden').click()
        await expect(input).toHaveValue('')
        await expect(tab.getByText(content, { exact: true })).toBeVisible()
    }
    try {
        await page.goto(path)
        await member.goto(path)
        await answer('Zusage', true)
        await answer('Absage', true)
        await answer('Absage', false)
        await answer('Zusage', true)
        await comment(page, 'Bleibt der Eingang gleich?')
        await member.reload()
        await expect(member.getByText('Bleibt der Eingang gleich?')).toBeVisible()
        await comment(member, 'Wir treffen uns am Hintereingang.')
        await page.reload()
        await expect(page.getByText('Wir treffen uns am Hintereingang.')).toBeVisible()
        await page.getByRole('link', { name: /Event bearbeiten/ }).click()
        const fields = page.locator('form input[type=datetime-local]')
        await fields.nth(0).fill('2037-01-18T16:05')
        await fields.nth(1).fill('2037-01-18T17:35')
        await page.getByLabel('Ort / Treffpunkt').fill('Halle Nord')
        const save = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === path)
        await button(page, 'Änderungen speichern').click()
        expect((await save).status()).toBeLessThan(400)
        await page.goto(path)
        await member.reload()
        for (const tab of [page, member]) {
            await expect(tab.locator('main')).toContainText('Halle Nord')
            await expect(tab.locator('main')).toContainText('16:05')
            await expect(tab.locator('main')).toContainText('17:35')
            expect(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
        }
        const download = member.waitForEvent('download')
        await member.locator('a[download][href$="/calendar.ics"]').click()
        const item = await download
        expect(item.suggestedFilename()).toBe('event-' + id + '.ics')
        const before = await readFile(await item.path(), 'utf8')
        expect(before).toContain('STATUS:CONFIRMED')
        expect(before).toContain('LOCATION:Halle Nord')
        await inspect('start')
        await button(page, 'Event absagen').click()
        await page.locator('#cancel-reason').fill('Hallenboden in Reparatur')
        await button(page, 'Event absagen').last().click()
        await expect(page.getByText('Hallenboden in Reparatur')).toBeVisible()
        await member.goto('/notifications')
        const notice = member.locator('main .divide-y > div').filter({ has: member.getByRole('heading', { name: 'Termin abgesagt' }) })
            .locator('a[href$="' + path + '"]')
        await expect(notice).toHaveCount(1)
        await notice.click()
        await expect(member).toHaveURL(url => url.pathname === path)
        await expect(member.getByText('Hallenboden in Reparatur')).toBeVisible()
        await expect(button(member, 'Zusage')).toHaveCount(0)
        const after = await member.request.get(path + '/calendar.ics')
        expect(await after.text()).toContain('STATUS:CANCELLED')
        await inspect('verify')
    } finally {
        await member.context().close()
    }
})

test('T25-12 Only organizers manage event polls and the last vote is final after closing', async ({ page, browser, baseURL }) => {
    test.setTimeout(120_000)
    const { A } = await startWorkspaces(page)
    const { id } = await calendarRecords(page, A, '2037-01-18', randomBytes(8).toString('hex'), 0)
    const member = await memberPage(browser, baseURL, page, A.memberLogin)
    const button = (tab, name) => tab.getByRole('button', { name, exact: true })
    const option = (tab, name) => tab.getByRole('button', { name: new RegExp(name) })
    const open = async tab => {
        await tab.goto('/events/' + id)
        await button(tab, 'Abstimmungen').click()
        await expect(tab.getByRole('region', { name: 'Abstimmungen' }).getByRole('button', { name: 'Aktualisieren' })).toBeEnabled()
    }
    try {
        await open(page)
        await button(page, 'Neue Abstimmung').click()
        await page.getByLabel('Frage', { exact: true }).fill('Welcher Treffpunkt?')
        await page.getByLabel('Antwort 1', { exact: true }).fill('Osttor')
        await page.getByLabel('Antwort 2', { exact: true }).fill('osttor')
        await expect(button(page, 'Abstimmung starten')).toBeDisabled()
        await page.getByLabel('Antwort 2', { exact: true }).fill('Westtor')
        await button(page, 'Abstimmung starten').click()
        await expect(option(page, 'Osttor')).toBeVisible()
        await open(member)
        await expect(button(member, 'Neue Abstimmung')).toHaveCount(0)
        await expect(button(member, 'Abstimmung schließen')).toHaveCount(0)
        await option(member, 'Westtor').click()
        await expect(option(member, 'Westtor')).toHaveAttribute('aria-pressed', 'true')
        await option(member, 'Osttor').click()
        await expect(option(member, 'Osttor')).toHaveAttribute('aria-pressed', 'true')
        await page.getByRole('region', { name: 'Abstimmungen' }).getByRole('button', { name: 'Aktualisieren' }).click()
        await expect(option(page, 'Osttor')).toContainText('1')
        await expect(option(page, 'Westtor')).toContainText('0')
        await button(page, 'Abstimmung schließen').click()
        await expect(page.getByText('Abstimmung geschlossen', { exact: true })).toBeVisible()
        const rejection = member.waitForResponse(r => r.url().endsWith('/vote') && r.request().method() === 'POST')
        await option(member, 'Westtor').click()
        expect((await rejection).status()).toBe(422)
        await expect(member.getByText('Diese Abstimmung ist geschlossen.').first()).toBeVisible()
        await open(member)
        await expect(option(member, 'Westtor')).toBeDisabled()
        await expect(option(member, 'Osttor')).toContainText('1')
        await expect(option(member, 'Osttor')).toHaveAttribute('aria-pressed', 'true')
        expect(await member.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)
    } finally {
        await member.context().close()
    }
})

test('T25-09 Two independent sessions compete for one seat and withdrawing promotes the waiting person', async ({ page, browser, baseURL }) => {
    test.setTimeout(60_000)
    page.setDefaultTimeout(9_000)
    const { A, B } = await startWorkspaces(page)
    const id = await page.evaluate(async () => (await window.axios.post('/api/v1/events', {
        title: 'Gemeinsamer Treff', type: 'training', visibility: 'public', max_participants: 1,
        start_time: '2037-01-20T14:00:00Z', end_time: '2037-01-20T15:00:00Z',
    })).data.data.id)
    const path = '/events/' + id
    const a = await memberPage(browser, baseURL, page, A.memberLogin)
    const b = await memberPage(browser, baseURL, page, B.memberLogin)
    const yes = tab => tab.getByRole('button', { name: 'Zusage', exact: true })
    const wait = tab => tab.getByRole('button', { name: 'Warteliste', exact: true })
    const answer = async tab => {
        const response = tab.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path + '/join')
        await yes(tab).click()
        expect((await response).status()).toBeLessThan(400)
    }
    const statuses = () => page.evaluate(async path => {
        const { data: { data } } = await window.axios.get('/api/v1' + path)
        return [data.yes_count, data.waitlist_count, data.participants_count]
    }, path)
    try {
        await Promise.all([a.goto(path), b.goto(path)])
        await expect(yes(a)).toBeEnabled()
        await expect(yes(b)).toBeEnabled()
        await Promise.all([answer(a), answer(b)])
        expect(await statuses()).toEqual([1, 1, 2])
        await Promise.all([a.reload(), b.reload()])
        await expect(yes(a)).toBeVisible()
        const [accepted, waiting] = await yes(a).getAttribute('aria-pressed') === 'true' ? [a, b] : [b, a]
        await expect(yes(accepted)).toHaveAttribute('aria-pressed', 'true')
        await expect(wait(waiting)).toHaveAttribute('aria-pressed', 'true')
        await expect(yes(waiting)).toBeDisabled()
        await answer(accepted)
        await waiting.reload()
        await expect(yes(waiting)).toHaveAttribute('aria-pressed', 'true')
        expect(await statuses()).toEqual([1, 0, 1])
        await answer(waiting)
        await accepted.reload()
        await expect(yes(accepted)).toBeEnabled()
        await answer(accepted)
        expect(await statuses()).toEqual([1, 0, 1])
    } finally {
        await a.context().close()
        await b.context().close()
    }
})

test('T25-10 T25-11 Club card check-in, attendance history and permissions follow the event', async ({ page, browser, baseURL }) => {
    test.setTimeout(75_000)
    page.setDefaultTimeout(9_000)
    const { A, B } = await startWorkspaces(page)
    const create = club => page.evaluate(async club => (await window.axios.post('/api/v1/events', {
        title: 'Einlass ' + club.name, type: 'training', visibility: 'organization', club_id: club.id,
        start_time: new Date(Date.now() + 1800000).toISOString(),
        end_time: new Date(Date.now() + 5400000).toISOString(), qr_check_in_enabled: true,
    })).data.data.id, { id: club.id, name: club.name })
    const id = await create(A)
    const otherEvent = await create(B)
    const path = '/events/' + id
    const attendance = '/api/v1' + path + '/attendance/corrections'
    const member = await memberPage(browser, baseURL, page, A.memberLogin)
    const action = name => page.getByRole('button', { name, exact: true })
    try {
        await member.goto(path)
        await expect(member.getByRole('button', { name: 'Änderungsverlauf' })).toHaveCount(0)
        expect(await member.evaluate(async url =>
            (await window.axios.get(url, { validateStatus: () => true })).status, attendance)).toBe(403)
        const joined = member.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path + '/join')
        await member.getByRole('button', { name: 'Zusage' }).click()
        await joined
        const cardPath = '/api/v1/clubs/' + A.id + '/member-card'
        const card = await member.evaluate(async url => (await window.axios.get(url)).data.data, cardPath)
        await page.goto(path)
        const verify = async token => {
            const response = page.waitForResponse(r => new URL(r.url()).pathname === cardPath + '/verify')
            await page.getByPlaceholder('QR-Code mit Scanner erfassen oder Code einfügen').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, token)
            await action('Mitglied einchecken').click()
            return response
        }
        const denied = await page.evaluate(async ({ url, token, event_id }) =>
            (await window.axios.post(url, { token, event_id }, { validateStatus: () => true })).status,
        { url: cardPath + '/verify', token: card.token.value, event_id: otherEvent })
        expect([403, 404, 422]).toContain(denied)
        expect((await verify('invalid-qa-code')).status()).toBe(422)
        for (const repeated of [false, true]) {
            const result = await verify(card.token.value)
            expect(result.status()).toBe(200)
            expect((await result.json()).data.event).toMatchObject({ id, already_checked_in: repeated })
            await expect(page.getByText(repeated ? /war bereits eingecheckt/ : /wurde erfolgreich eingecheckt/)).toBeVisible()
            await expect(page.getByRole('combobox', { name: card.member.name })).toHaveValue('present')
        }
        const status = page.getByRole('combobox', { name: card.member.name })
        await status.selectOption('excused')
        const save = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === path + '/attendance')
        await action('Anwesenheit speichern').click()
        expect((await save).status()).toBeLessThan(400)
        await page.reload()
        await expect(status).toHaveValue('excused')
        await action('Änderungsverlauf').click()
        const history = page.locator('#attendance-changes')
        await expect(history).toContainText('Anwesend → Entschuldigt')
        await expect(history).toContainText(card.member.name)
        await expect(history.getByRole('listitem').filter({ hasText: /→ Anwesend/ })).toHaveCount(1)
        const forbidden = await member.evaluate(async ({ url, userId }) => (await window.axios.put(url, {
            attendance: [{ user_id: userId, attendance_status: 'absent' }],
        }, { validateStatus: () => true })).status, { url: '/api/v1' + path + '/attendance', userId: card.member.id })
        expect(forbidden).toBe(403)
        await page.reload()
        await expect(status).toHaveValue('excused')
    } finally {
        await member.context().close()
    }
})

test('T25-01 T25-04 T25-14 T37-06 Calendar entries belong to the selected club and return to the same date', async ({ page }, testInfo) => {
    test.setTimeout(90000)
    page.setDefaultTimeout(7500)
    const { A, B } = await startWorkspaces(page)
    const today = await page.evaluate(() => new Date().toLocaleDateString('sv-SE'))
    const a = await calendarRecords(page, A, today, A.name)
    const b = await calendarRecords(page, B, today, B.name)
    const main = page.locator('main')
    await navigateFromSidebar(page, '/club-cockpit?panel=calendar')
    const picker = main.locator('select').first()
    await picker.selectOption(String(B.id))
    await expect(picker).toHaveValue(String(B.id))
    const entry = name => main.getByRole('button').filter({ has: page.getByText(name, { exact: true }) })
    await expect(main.getByText(b.title, { exact: true })).toBeVisible()
    await expect(main.getByText(a.title, { exact: true })).toHaveCount(0)
    await expect(main.getByText(a.tasks[0].title, { exact: true })).toHaveCount(0)
    const day = main.getByRole('button', { name: 'Tag', exact: true })
    await day.click()
    const task = entry(b.tasks[0].title)
    await task.click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toContainText('Schlüssel 1')
    await expect(dialog).toContainText('10:00')
    await page.keyboard.press('Escape')
    await expect(dialog).toHaveCount(0)
    await expect(task).toBeFocused()
    const event = entry(b.title)
    await event.click()
    await expect(dialog).toContainText('Halle ' + B.name)
    await capture(page, testInfo, 'calendar-event')
    await expect(dialog.getByRole('link')).toHaveAttribute('href', new RegExp('/events/' + b.id + '$'))
    await dialog.getByRole('link').click()
    await expect(page).toHaveURL(url => url.pathname === '/events/' + b.id)
    await expect(main.getByText(b.title, { exact: true }).first()).toBeVisible()
    await page.goBack()
    await expect(picker).toHaveValue(String(B.id))
    await expect(day).toHaveAttribute('aria-pressed', 'true')
    await expect(task).toBeVisible()
    await main.getByRole('button', { name: 'Übersicht', exact: true }).first().click()
    await main.getByRole('button', { name: 'Kalender öffnen', exact: true }).click()
    await expect(main.getByRole('heading', { name: 'Kalender & Fristen' })).toBeVisible()
    await expect(picker).toHaveValue(String(B.id))
    await expect(event).toBeVisible()
    await page.goto('/club-cockpit?panel=calendar&locale=de&task_scope=all&club_id=' + A.id)
    await day.click()
    await expect(main.getByText(a.tasks[0].title, { exact: true })).toBeVisible()
    await expect(main.getByText(a.title, { exact: true })).toBeVisible()
    await expect(main.getByText(b.title, { exact: true })).toHaveCount(0)
    await expect(main.getByText(b.tasks[0].title, { exact: true })).toHaveCount(0)
    await entry(a.tasks[0].title).click()
    await dialog.getByRole('button', { name: 'Aufgabe bearbeiten', exact: true }).click()
    await expect(dialog).toHaveCount(0)
    await expect(main.getByRole('heading', { name: 'Aufgabe bearbeiten' })).toBeVisible()
    const editor = main.getByPlaceholder(/Sommerfest Helferplan/)
    await expect(editor).toHaveValue(a.tasks[0].title)
    await expect(editor).toBeFocused()
    await expect(picker).toHaveValue(String(A.id))
})

test('T03-05 Club context follows the manager across tasks, people and calendar', async ({ page }) => {
    test.setTimeout(120000)
    const { A, B } = await startWorkspaces(page)
    await page.goto('/club-cockpit?locale=de&panel=tasks&club_id=' + A.id)
    const picker = page.locator('main select').first()
    const title = page.getByPlaceholder(/Sommerfest Helferplan/)
    await expect(picker).toHaveValue(String(A.id))
    await title.fill('Entwurf ' + A.name)
    let dialogText = ''
    page.once('dialog', async dialog => {
        dialogText = dialog.message()
        await dialog.accept()
    })
    await switchWorkspace(page, B)
    expect(dialogText).toContain('verwerfen')
    await expect(picker).toHaveValue(String(B.id))
    await expect(title).toHaveValue('')
    const savedTitle = 'Auftrag ' + B.name
    await title.fill(savedTitle)
    const saved = page.waitForResponse(r => r.request().method() === 'POST' && /\/tasks$/.test(r.url()))
    await page.getByRole('button', { name: /Anlegen/ }).first().click()
    const result = await saved
    expect(new URL(result.url()).pathname).toBe('/api/v1/clubs/' + B.id + '/tasks')
    expect(result.ok()).toBe(true)
    await expect(page.getByText(savedTitle, { exact: true }).first()).toBeVisible()
    await page.goto('/club-memberships?locale=de')
    const members = page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })
    await expect(members).toHaveValue(String(B.id))
    await expect(page.locator('main')).toContainText(B.member)
    await expect(page.locator('main')).toContainText('von 3 verknüpften Personen')
    await expect(page.locator('main')).not.toContainText(A.member)
    await switchWorkspace(page, A)
    await expect(members).toHaveValue(String(A.id))
    await expect(page.locator('main')).toContainText(A.member)
    await expect(page.locator('main')).toContainText('von 2 verknüpften Personen')
    await expect(page.locator('main')).not.toContainText(B.member)
    await page.goto('/club-cockpit?panel=tasks&locale=de')
    await expect(picker).toHaveValue(String(A.id))
    await expect(title).toBeVisible()
    await expect(page.getByText(savedTitle, { exact: true })).toHaveCount(0)
    await picker.selectOption(String(B.id))
    await expect(page.getByText(savedTitle, { exact: true }).first()).toBeVisible()
    await expect(page.locator('#app-navigation summary')).toContainText(B.name)
    await page.goto('/club-cockpit?panel=calendar&locale=de')
    await expect(picker).toHaveValue(String(B.id))
    await expect(page.locator('main button[aria-current="page"]').first()).toContainText('Kalender')
    await switchWorkspace(page, A)
    await expect(picker).toHaveValue(String(A.id))
    await expect(page.locator('main button[aria-current="page"]').first()).toContainText('Kalender')
})


test('T03-06 Empty club stays isolated across teams, calendar, invoices and search', async ({ page }) => {
    test.setTimeout(110000)
    const { A, B, C } = await startWorkspaces(page)
    await page.goto('/teams?locale=de')
    const main = page.locator('main')
    await switchWorkspace(page, A)
    await expect(main).toContainText(A.team)
    const toggle = main.getByRole('button', { name: A.name + ' · Teams' })
    await expect(toggle).toHaveAttribute('aria-expanded', 'true')
    await toggle.press('Enter')
    await expect(main).not.toContainText(A.team)
    await toggle.press('Space')
    await expect(main).toContainText(A.team)
    await expect(main).not.toContainText(B.team)
    await switchWorkspace(page, C)
    await expect(main).toContainText('Noch keine Teams')
    await expect(main).not.toContainText(A.team)
    await expect(main).not.toContainText(B.team)
    await page.goto('/club-cockpit?panel=calendar&locale=de')
    await expect(main.locator('select').first()).toHaveValue(String(C.id))
    await expect(main.getByText('Keine Termine oder Fristen.', { exact: true }).first()).toBeVisible()
    await page.goto('/club-memberships?tab=invoices&locale=de')
    await expect(page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })).toHaveValue(String(C.id))
    await expect(main).toContainText('Keine passenden Rechnungen.')
    await expect(main).toContainText('0 offene Rechnung(en)')
    await expect(main).toContainText('von 1 verknüpften Personen')
    await expect(main).not.toContainText(A.member)
    await expect(main).not.toContainText(B.member)
    await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
    const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    await search.getByRole('searchbox').fill('qa-kein-treffer-' + C.id)
    await expect(search.getByText('Keine passenden Ergebnisse.')).toBeVisible()
})


test('T03-10 A personal search keeps its filters when renamed, reopened and deleted', async ({ page }) => {
    const { A } = await startWorkspaces(page)
    await page.goto('/feed?locale=de')
    const open = page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ })
    const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    const button = name => search.getByRole('button', { name, exact: true })
    const name = search.getByRole('textbox', { name: 'Name der Ansicht' })
    await open.click()
    await search.getByRole('searchbox').fill(A.team)
    await button('Ansicht speichern').click()
    await name.fill('Teamfilter')
    await button('Speichern').click()
    await button('Gespeicherte Ansicht Teamfilter umbenennen').click()
    await expect(name).toHaveValue('Teamfilter')
    await name.fill('Abbrechen')
    await name.press('Escape')
    await expect(button('Teamfilter')).toBeVisible()
    await button('Gespeicherte Ansicht Teamfilter umbenennen').click()
    await name.fill('Meine Teams')
    const updated = page.waitForRequest(r => r.method() === 'PUT' && r.url().includes('/saved-views/'))
    await name.press('Enter')
    expect((await updated).postDataJSON()).toEqual({ name: 'Meine Teams' })
    await expect(button('Meine Teams')).toBeVisible()
    await page.reload()
    await open.click()
    await button('Meine Teams').click()
    await expect(search.getByRole('searchbox')).toHaveValue(A.team)
    await button('Gespeicherte Ansicht Meine Teams löschen').click()
    await expect(button('Meine Teams')).toHaveCount(0)
    await page.reload()
    const loaded = page.waitForResponse(r => r.url().includes('/saved-views?'))
    await open.click()
    expect((await (await loaded).json()).data).toEqual([])
})

test('T03-10 Membership filters stay with the selected club', async ({ page }) => {
    const { A, B } = await startWorkspaces(page)
    await page.goto('/club-memberships?locale=de')
    await switchWorkspace(page, A)
    const main = page.locator('main')
    const input = main.getByPlaceholder('Mitglied suchen')
    await input.fill(A.member)
    await main.getByRole('button', { name: 'Ansicht speichern' }).click()
    const draft = page.getByRole('textbox', { name: /Name der Ansicht/ })
    await draft.fill('Kader')
    await draft.press('Enter')
    await main.getByRole('button', { name: 'Gespeicherte Ansicht Kader umbenennen' }).click()
    const rename = main.getByRole('textbox', { name: /Name der Ansicht/ })
    await rename.fill('Mein Kader')
    await rename.press('Enter')
    const apply = main.getByRole('button', { name: 'Mein Kader', exact: true })
    await expect(apply).toBeVisible()
    await switchWorkspace(page, B)
    await expect(main).toContainText(B.member)
    await expect(apply).toHaveCount(0)
    await switchWorkspace(page, A)
    await expect(input).toHaveValue('')
    await apply.click()
    await expect(input).toHaveValue(A.member)
    await main.getByRole('button', { name: /Gespeicherte Ansicht Mein Kader löschen/ }).click()
    await expect(apply).toHaveCount(0)
})


test('T03-07 Global search opens the eight corresponding records', async ({ page }) => {
    test.setTimeout(155000)
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-search'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { search: rows, login, clubs } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await signIn(page, login)
    const overlay = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    const term = overlay.getByRole('searchbox')
    const typed = []
    page.on('request', r => {
        const url = new URL(r.url())
        if (url.pathname === '/search') typed.push(url.searchParams.get('q'))
    })
    for (const type of ['invoice', 'file', 'team', 'club', 'user', 'event', 'course', 'product']) {
        await page.goto('/feed?locale=de')
        await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
        if (type === 'invoice') {
            await term.fill('Q')
            const two = page.waitForResponse(r => new URL(r.url()).pathname === '/search'
                && new URL(r.url()).searchParams.get('q') === 'QA')
            await term.fill('QA')
            expect((await two).ok()).toBe(true)
            expect(typed).not.toContain('Q')
        }
        const label = rows[type]
        const loaded = page.waitForResponse(r => new URL(r.url()).pathname === '/search'
            && new URL(r.url()).searchParams.get('q') === label)
        await term.fill(label)
        const result = (await (await loaded).json()).results.find(row => row.title === label && row.type === type)
        expect(result?.url, type).toBeTruthy()
        const link = overlay.getByRole('link').filter({ hasText: label }).first()
        await expect(link).toBeVisible()
        if (type === 'file') {
            const opened = page.context().waitForEvent('page')
            await link.click()
            const preview = await opened
            await expect(preview.locator('body')).toContainText(label)
            await preview.close()
            continue
        }
        await link.click()
        const dest = new URL(result.url, page.url())
        await expect(page).toHaveURL(url => url.origin === dest.origin && url.pathname === dest.pathname
            && [...dest.searchParams].every(([key, value]) => url.searchParams.get(key) === value), { timeout: 10000 })
        if (type === 'invoice') {
            expect(result.club_id).toBe(clubs.A.id)
            await expect(page.getByText('Rechnung & Zahlungen', { exact: true })).toBeVisible()
            await expect(page.locator('dd').filter({ hasText: label }).first()).toBeVisible()
        } else {
            await expect(page.locator('body'), type).toContainText(label)
        }
    }
})


async function navigateFromSidebar(page, target) {
    await page.goto('/settings?tab=design&locale=de')
    const open = page.getByRole('button', { name: 'Navigation öffnen', exact: true })
    const side = page.locator('#app-navigation')
    await expect(side).toBeAttached()
    const mobile = await page.evaluate(() => !window.matchMedia('(min-width: 48rem)').matches)
    if (mobile) {
        await open.click()
        await expect(open).toHaveAttribute('aria-expanded', 'true')
    }
    await expect(side).toBeInViewport()
    for (const section of await side.locator('nav button[aria-expanded]').all()) {
        if (await section.getAttribute('aria-expanded') === 'false') await section.click()
    }
    const destination = side.locator('nav a[href$="' + target + '"]').first()
    await expect(destination, target).toBeVisible()
    await destination.click()
    const url = new URL(target, page.url())
    await expect(page).toHaveURL(actual => actual.pathname === url.pathname
        && [...url.searchParams].every(([key, value]) => actual.searchParams.get(key) === value))
    await expect(page.locator('body')).not.toContainText(/Du hast dafür keine Berechtigung|Server Error|Page Not Found/i)
    await expect(page.locator('main').first()).not.toBeEmpty()
    if (url.pathname === '/club-cockpit') {
        await expect(page.locator('main button[aria-current="page"]').first())
            .toContainText(url.searchParams.get('panel') === 'tasks' ? 'To-dos' : 'Kalender')
    }
    if (mobile) await expect(side).toBeHidden()
    if (!['/marketplace', '/blog', '/learning/my-courses'].includes(target)) {
        await expect(destination).toHaveAttribute('aria-current', 'page')
    }
}

test('T03-02 Sportler erreicht Training, Ernährung und Teams über die Navigation', async ({ page }) => {
    await signIn(page, 'sportler')
    for (const target of ['/training', '/nutrition', '/teams']) await navigateFromSidebar(page, target)
})

test('T03-03 Verein erreicht Fachmodule und die beiden direkten Cockpit-Ansichten', async ({ page }) => {
    test.setTimeout(180000)
    await signIn(page, 'verein')
    for (const target of [
        '/support', '/events', '/learning/my-courses', '/feed', '/teams', '/challenges', '/files',
        '/marketplace', '/blog', '/club-cockpit?panel=tasks&task_scope=all', '/club-cockpit?panel=calendar',
    ]) await navigateFromSidebar(page, target)
})

test('T03-01 Geschlossene Navigation auf dem Handy nimmt keinen Fokus an', async ({ page }, testInfo) => {
    const locale = ({ desktop: 'en', tablet: 'ar' })[testInfo.project.name] ?? 'de'
    await page.setViewportSize({ width: 390, height: 844 })
    await signIn(page, 'sportler')
    await page.goto('/settings?tab=design&locale=' + locale)
    const open = page.locator('button[aria-controls="app-navigation"]')
    const menu = page.locator('#app-navigation')
    await expect(open).toBeVisible()
    await page.locator('.skip-link').first().focus()
    await page.keyboard.press('Tab')
    await expect(open).toBeFocused()
    await page.keyboard.press('Enter')
    await expect(menu).toBeInViewport()
    await expect(menu.locator('button').first()).toBeFocused()
    await page.keyboard.press('Escape')
    await expect(open).toBeFocused()
    await expect(open).toHaveAttribute('aria-expanded', 'false')
    await open.click()
    await page.setViewportSize({ width: 1024, height: 844 })
    await expect(page.locator('body')).not.toHaveCSS('overflow', 'hidden')
    const training = menu.locator('nav a[href$="/training"]').first()
    await expect(training).toBeVisible()
    if (locale === 'de') await expect(training).toHaveAccessibleName('Training')
    await expect(training).not.toHaveAccessibleName(/[\uE000-\uF8FF]/)
    await page.setViewportSize({ width: 390, height: 844 })
    await expect(open).toHaveAttribute('aria-expanded', 'false')
})

test('T03-08 Globale Suche zeigt leere Ergebnisse und behandelt Sonderzeichen', async ({ page }) => {
    await signIn(page, 'sportler')
    await page.goto('/feed?locale=de')
    await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
    const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    const input = search.getByRole('searchbox')
    const searches = []
    const isSearch = request => new URL(request.url()).pathname === '/search'
    page.on('request', request => {
        if (isSearch(request)) searches.push(new URL(request.url()).searchParams.get('q'))
    })
    const responseFor = term => page.waitForResponse(response => isSearch(response.request())
        && new URL(response.url()).searchParams.get('q') === term)

    await input.fill('qa-such')
    const noMatches = responseFor('qa-suche-ohne-treffer')
    await input.fill('qa-suche-ohne-treffer')
    expect((await noMatches).ok()).toBe(true)
    await expect(search.getByText('Keine passenden Ergebnisse.')).toBeVisible()
    const symbols = responseFor('%_+~')
    await input.fill('%_+~')
    expect((await symbols).ok()).toBe(true)
    await expect(search.getByText('Keine passenden Ergebnisse.')).toBeVisible()
    await input.fill('x'.repeat(101))
    await expect(search.getByRole('alert')).toHaveText(/höchstens 100 Zeichen/)

    const extraRequest = page.waitForRequest(isSearch, { timeout: 650 }).then(() => true, () => false)
    await input.fill('qa-noch-eine-suche')
    await input.clear()
    await expect(search.getByText('Mindestens 2 Zeichen eingeben.')).toBeVisible()
    expect(await extraRequest).toBe(false)
    expect(searches).toEqual(['qa-suche-ohne-treffer', '%_+~', 'x'.repeat(101)])
})

test('T03-08 Direkte Modulziele aus der globalen Suche öffnen', async ({ page }) => {
    await signIn(page, 'sportler')
    await page.goto('/feed?locale=de')
    for (const [term, label, path] of [
        ['Familie', 'Familienkalender', '/family-calendar'],
        ['Übungen', 'Übungsbibliothek', '/training/exercises'],
        ['Glocke', 'Benachrichtigungen', '/notifications'],
    ]) {
        await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
        const dialog = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
        await dialog.getByRole('searchbox').fill(term)
        await Promise.all([
            page.waitForURL(url => url.pathname === path, { waitUntil: 'domcontentloaded' }),
            dialog.getByText(label, { exact: true }).click(),
        ])
        await expect(dialog).toBeHidden()
    }
})

test('Privatsphäre im Web speichern und erneut prüfen', async ({ page }, testInfo) => {
    await signIn(page, 'sportler')
    await page.goto('/settings?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByRole('tab', { name: 'Privatsphäre', exact: true }).click()
    await expect(page.getByRole('tab', { name: 'Privatsphäre', exact: true })).toHaveAttribute('aria-selected', 'true')
    const visibility = page.getByRole('combobox', { name: /Profil-Sichtbarkeit/ })
    await expect(visibility).toBeVisible()
    const original = await visibility.inputValue()
    if (original === 'private') {
        await visibility.selectOption('friends')
        await page.getByRole('button', { name: 'Privatsphäre speichern', exact: true }).click()
        await expect(page.getByText('Privatsphäre-Einstellungen gespeichert')).toBeVisible()
        await page.reload()
        await expect(visibility).toHaveValue('friends')
    }
    await visibility.selectOption('private')
    if (testInfo.project.name === 'desktop') {
        await visibility.scrollIntoViewIfNeeded()
        await page.screenshot({ path: 'tmp/browser-qa/profil-privatsphaere-handbuch.png', animations: 'disabled' })
    }
    const [submission] = await Promise.all([
        page.waitForRequest(request => request.method() === 'PUT' && new URL(request.url()).pathname === '/settings'),
        page.getByRole('button', { name: 'Privatsphäre speichern', exact: true }).click(),
    ])
    expect(submission.postDataJSON().profile_visibility).toBe('private')
    await expect(page.getByText('Privatsphäre-Einstellungen gespeichert')).toBeVisible()
    await page.reload()
    await expect(visibility).toHaveValue('private')
    if (original !== 'private') {
        await visibility.selectOption(original)
        await page.getByRole('button', { name: 'Privatsphäre speichern', exact: true }).click()
        await expect(page.getByText('Privatsphäre-Einstellungen gespeichert')).toBeVisible()
    }
})

test('Privatsphäre zeigt Erfolg und Validierungsfehler in vier Sprachen', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop' && process.env.AIRMIUS_QA_ALL_WIDTHS !== '1', 'Sprachprüfung einmal auf Desktop')
    test.setTimeout(120_000)
    await signIn(page, 'sportler')
    const catalog = JSON.parse(await readFile(new URL('../../resources/js/i18n/settingsPrivacyLocalization.json', import.meta.url), 'utf8'))
    for (const locale of ['de', 'en', 'fr', 'ar']) {
        const copy = catalog[locale].privacy
        await page.goto(`/settings?tab=privacy&locale=${locale}`, { waitUntil: 'domcontentloaded' })
        const save = page.getByRole('button', { name: copy.save_button, exact: true })
        await expect(save).toBeVisible()
        if (locale === 'ar') await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
        await page.route('**/settings', async route => {
            if (route.request().method() !== 'PUT') return route.fallback()
            const body = route.request().postDataJSON()
            await route.continue({ postData: JSON.stringify({ ...body, country: '' }) })
        }, { times: 1 })
        await save.click()
        await expect(page.getByText(copy.save_failed, { exact: true })).toBeVisible()
        await save.click()
        await expect(page.getByText(copy.saved, { exact: true })).toBeVisible()
    }
})

test('Kostenlosen Kurs finden und Lektion abschließen', async ({ page }, testInfo) => {
    test.setTimeout(120_000)
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-learning'])
    const fixtureLine = stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_COURSE='))
    expect(fixtureLine).toBeTruthy()
    const course = JSON.parse(fixtureLine.slice('BROWSER_QA_COURSE='.length))
    await signIn(page, 'sportler')
    await page.goto('/e-learning?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByLabel('Kurse suchen').fill(course.title)
    await page.getByRole('button', { name: 'Filtern', exact: true }).click()
    const card = page.locator('article').filter({ hasText: course.title })
    await expect(card).toBeVisible()
    await card.getByRole('link', { name: 'Ansehen', exact: true }).click()
    await expect(page.getByRole('heading', { name: course.title })).toBeVisible()
    await page.getByRole('button', { name: 'Kostenlos einschreiben', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
    if (testInfo.project.name !== 'desktop') {
        await expect(page.locator('#course-plan')).toBeHidden()
        await page.locator('[aria-controls="course-plan"]').click()
    }
    await page.getByRole('button', { name: /QA Grundlagen/ }).click()
    await expect(page.getByText('Synthetischer Inhalt für den Handbuchtest.')).toBeVisible()
    const room = page.locator('#learning-room')
    await expect(room).not.toContainText('Wähle eine Lektion')
    await expect(room.getByText('Optional · Offen')).toBeVisible()
    const answer = room.locator('article textarea')
    await answer.fill('Kurzes Einlaufen und Mobilisation')
    await room.getByRole('button', { name: 'Nächste Lektion' }).click()
    await expect(room).toContainText('Zweiter Abschnitt')
    await room.getByRole('button', { name: 'Vorherige Lektion' }).click()
    await expect(answer).toHaveValue('Kurzes Einlaufen und Mobilisation')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    if (testInfo.project.name === 'desktop') {
        expect((await room.boundingBox()).width).toBeGreaterThan(800)
        await page.locator('[aria-controls="course-plan"]').click()
        await expect(page.locator('#course-plan')).toBeHidden()
        await page.locator('[aria-controls="course-plan"]').click()
    }
    await page.getByRole('button', { name: 'Lektion abschließen', exact: true }).scrollIntoViewIfNeeded()
    await page.screenshot({ path: testInfo.outputPath('lernkurs.png'), animations: 'disabled' })
    await page.getByRole('button', { name: 'Lektion abschließen', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Lektion abgeschlossen', exact: true })).toBeDisabled()
    await room.getByRole('button', { name: 'Nächste Lektion' }).click()
    await room.getByRole('button', { name: 'Lektion abschließen', exact: true }).click()
    await expect(room.getByRole('button', { name: 'Lektion abgeschlossen', exact: true })).toBeDisabled()
    await page.goto('/learning/my-courses?locale=de', { waitUntil: 'domcontentloaded' })
    const enrollment = page.locator('article').filter({ hasText: course.title })
    await expect(enrollment).toContainText('100%')
})

test('Gast wird zur Anmeldung weitergeleitet', async ({ page }, testInfo) => {
    await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    await expect(page).toHaveURL(/\/login(?:[/?]|$)/)
    await acceptNecessaryCookies(page)
    await expect(page.locator('#email')).toBeVisible()
    await expect(page.locator('form').getByRole('button', { name: 'Anmelden', exact: true })).toBeVisible()
    const cookiePreferences = page.getByRole('button', { name: 'Cookie-Einstellungen öffnen' })
    const passwordReset = page.getByRole('link', { name: 'Passwort vergessen?' })
    await expect(cookiePreferences).toBeVisible()
    await expect(passwordReset).toBeVisible()
    const [cookie, reset] = await Promise.all([cookiePreferences.boundingBox(), passwordReset.boundingBox()])
    expect(cookie && reset).toBeTruthy()
    const overlaps = cookie.x < reset.x + reset.width && reset.x < cookie.x + cookie.width
        && cookie.y < reset.y + reset.height && reset.y < cookie.y + cookie.height
    expect(overlaps, 'Cookie-Schaltfläche und Passwort-Link bleiben getrennt bedienbar').toBe(false)
    await capture(page, testInfo, 'anmeldung')
    await passwordReset.click()
    await expect(page).toHaveURL(/\/forgot-password$/)
    await expect(page.locator('#email')).toBeVisible()
    await cookiePreferences.click()
    await expect(page.getByRole('dialog', { name: 'Cookie-Einstellungen' })).toBeVisible()
})

test('Sprachwechsel aktualisiert die URL und bleibt auf der Folgeseite aktiv', async ({ page }) => {
    await page.goto('/?locale=de&ref=qa', { waitUntil: 'domcontentloaded' })
    await acceptNecessaryCookies(page)
    await page.locator('#nav').getByRole('button', { name: 'DE', exact: true }).click()
    await page.getByRole('button', { name: 'العربية', exact: true }).click()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
    const params = new URL(page.url()).searchParams
    expect(params.get('locale')).toBe('ar')
    expect(params.get('ref')).toBe('qa')

    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
    await expect(page.locator('form').getByRole('button', { name: 'تسجيل الدخول', exact: true })).toBeVisible()
})

test('Sportler kann sich anmelden und erhält keinen Zugriff auf die Mitgliederverwaltung', async ({ page }) => {
    await signIn(page, 'sportler')
    const response = await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    expect(response.status()).toBe(403)
    await expect(page).toHaveURL(/\/club-memberships$/)
})

test('Event-Teilnahmezustände erscheinen in vier Sprachen', async ({ page }) => {
    await signIn(page, 'sportler')
    await page.goto('/events?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: /Liste/ }).click()
    const search = page.locator('#event-search')
    await search.fill('QA Sprachprüfung Event')
    await page.getByRole('button', { name: 'Suchen', exact: true }).click()
    await page.waitForURL(/search=QA/)
    const existing = page.getByRole('link', { name: 'QA Sprachprüfung Event', exact: true })
    if (await existing.count() === 0) {
        await page.getByRole('button', { name: /Event erstellen/ }).first().click()
        await page.locator('#event-title').fill('QA Sprachprüfung Event')
        await page.locator('#event-team').selectOption({ label: 'QA Team A' })
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.locator('#event-start').fill('2099-12-20T10:00')
        await page.locator('#event-end').fill('2099-12-20T11:00')
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.getByRole('button', { name: 'Event erstellen', exact: true }).last().click()
        await page.waitForURL(/\/events\/\d+$/)
    } else {
        await existing.first().click()
        await page.waitForURL(/\/events\/\d+$/)
    }
    const eventPath = new URL(page.url()).pathname
    for (const [locale, heading, statuses, unlimited] of [
        ['de', 'Teilnahme', ['Zusage', 'Verspätet', 'Vielleicht', 'Absage', 'Warteliste'], 'Ohne Teilnehmerlimit'],
        ['en', 'Attendance', ['Going', 'Late', 'Maybe', 'Decline', 'Waitlist'], 'No participant limit'],
        ['fr', 'Participation', ['Présent', 'En retard', 'Peut-être', 'Refuser', 'Liste d’attente'], 'Places illimitées'],
        ['ar', 'المشاركة', ['موافق', 'متأخر', 'ربما', 'اعتذار', 'قائمة الانتظار'], 'بلا حد للمشاركين'],
    ]) {
        await page.goto(`${eventPath}?locale=${locale}`, { waitUntil: 'domcontentloaded' })
        await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible()
        for (const status of statuses) await expect(page.getByRole('button', { name: status, exact: true })).toBeVisible()
        await expect(page.getByText(unlimited, { exact: false })).toBeVisible()
    }
})

test('abgeschlossenes Training zeigt den Abschlussstatus', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop' && process.env.AIRMIUS_QA_ALL_WIDTHS !== '1', 'Statusübergang wird einmal auf Desktop geprüft')
    const trainingTitle = 'QA Abschluss Regression ' + testInfo.project.name
    await signIn(page, 'trainer')
    await page.goto('/events?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: /Liste/ }).click()
    await page.getByRole('button', { name: 'Alle', exact: true }).click()
    await page.locator('#event-search').fill(trainingTitle)
    await page.getByRole('button', { name: 'Suchen', exact: true }).click()
    await page.waitForURL(/search=QA/)
    const existing = page.getByRole('link', { name: trainingTitle, exact: true })
    if (await existing.count() === 0) {
        await page.getByRole('button', { name: /Event erstellen/ }).first().click()
        await page.locator('#event-title').fill(trainingTitle)
        await page.locator('#event-team').selectOption({ label: 'QA Team A' })
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.locator('#event-start').fill('2020-01-10T10:00')
        await page.locator('#event-end').fill('2020-01-10T11:00')
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.getByRole('button', { name: 'Weiter', exact: true }).click()
        await page.getByRole('button', { name: 'Event erstellen', exact: true }).last().click()
        await page.waitForURL(/\/events\/\d+$/)
    } else {
        await existing.first().click()
        await page.waitForURL(/\/events\/\d+$/)
    }
    const finish = page.getByRole('button', { name: 'Training abschließen', exact: true })
    if (await finish.count()) {
        await expect(page.getByText('Geplant', { exact: true })).toBeVisible()
        const selects = page.getByRole('combobox')
        for (let i = 0; i < await selects.count(); i++) await selects.nth(i).selectOption({ label: 'Anwesend' })
        await page.getByRole('button', { name: 'Anwesenheit speichern', exact: true }).click()
        await expect(page.getByRole('button', { name: 'Anwesenheit speichern', exact: true })).toBeEnabled()
        await finish.click()
        await expect(page.getByText('Anwesenheit geprüft und Training abgeschlossen', { exact: true })).toBeVisible()
    }
    await page.reload({ waitUntil: 'domcontentloaded' })
    await expect(page.getByText('Abgeschlossen', { exact: true })).toBeVisible()
    await expect(page.getByText('Geplant', { exact: true })).toHaveCount(0)
})

test('Vereinsverantwortlicher sieht nur den eigenen Verein', async ({ page }, testInfo) => {
    await signIn(page, 'verein')
    const response = await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    expect(response.status()).toBe(200)
    const inertia = JSON.parse(await page.locator('#app').getAttribute('data-page'))
    expect(inertia.props.clubs.map(club => club.name)).toEqual(['QA Verein A'])
    const clubSelector = page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })
    await expect(clubSelector).toBeVisible()
    await expect(clubSelector.locator('option:checked')).toHaveText('QA Verein A')
    await capture(page, testInfo, 'mitgliederverwaltung')
})
