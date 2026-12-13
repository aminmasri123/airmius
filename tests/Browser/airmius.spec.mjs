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
    test.skip(testInfo.project.name !== 'desktop', 'Sprachprüfung einmal auf Desktop')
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
    test.skip(testInfo.project.name !== 'desktop', 'Statusübergang wird einmal auf Desktop geprüft')
    await signIn(page, 'trainer')
    await page.goto('/events?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: /Liste/ }).click()
    await page.getByRole('button', { name: 'Alle', exact: true }).click()
    await page.locator('#event-search').fill('QA Abschluss Regression')
    await page.getByRole('button', { name: 'Suchen', exact: true }).click()
    await page.waitForURL(/search=QA/)
    const existing = page.getByRole('link', { name: 'QA Abschluss Regression', exact: true })
    if (await existing.count() === 0) {
        await page.getByRole('button', { name: /Event erstellen/ }).first().click()
        await page.locator('#event-title').fill('QA Abschluss Regression')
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
