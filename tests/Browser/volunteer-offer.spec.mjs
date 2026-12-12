import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

async function verifyOffer({ browser, baseURL, request }, testInfo, audience) {
    test.setTimeout(120_000)
    const publicOffer = audience === 'public'
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const origin = new URL(baseURL).origin
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const sample = randomUUID().slice(0, 8)
    const title = `QA Ehrenamt beim Vereinsturnier ${sample}`
    const athleteEmail = 'sportler@airmius.test'
    const guestEmail = `ehrenamt-${sample}@example.test`
    const contexts = []

    async function openPage(path, username) {
        const { viewport, isMobile = false, hasTouch = false } = testInfo.project.use
        const context = await browser.newContext({ baseURL, locale: 'de-DE', serviceWorkers: 'block', viewport, isMobile, hasTouch })
        contexts.push(context)
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const page = await context.newPage()
        await page.goto(username ? '/login?locale=de' : path, { waitUntil: 'domcontentloaded' })
        await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        if (username) {
            await page.locator('#email').fill(`${username}@airmius.test`)
            await page.locator('#password').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, password)
            await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
            await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
            await page.goto(path, { waitUntil: 'domcontentloaded' })
        }
        return page
    }

    async function applyOnJobsPage(page, email, guest = false) {
        await page.getByRole('button', { name: `Jetzt für ${title} bewerben`, exact: true }).click()
        const form = page.getByRole('form', { name: 'Interesse melden' })
        const emailField = form.getByLabel(/^E-Mail/)
        if (guest) {
            await expect(emailField).toHaveValue('')
            await form.getByLabel(/^Name/).fill('QA Externe Person')
            await emailField.fill(email)
        } else {
            await expect(emailField).toHaveValue(email)
        }
        await form.getByRole('checkbox', { name: /Ich stimme der Verarbeitung/ }).check()
        const responsePromise = page.waitForResponse(item =>
            item.request().method() === 'POST' && /^\/jobs\/\d+\/interest$/.test(new URL(item.url()).pathname))
        await form.getByRole('button', { name: 'Interesse senden' }).click()
        const response = await responsePromise
        expect(response.status()).toBe(302)
        await expect(page.getByText(`Dein Interesse für "${title}" wurde an den Verein gesendet.`, { exact: true })).toBeVisible({ timeout: 20_000 })
        return new URL(response.url()).pathname.split('/')[2]
    }

    async function expectMembersOfferUnavailable(page, jobId, email) {
        await expect(page.getByRole('heading', { name: /Jobs und Ehrenamtsangebote im Sport/ })).toBeVisible()
        await expect(page.getByRole('button', { name: `Jetzt für ${title} bewerben`, exact: true })).toHaveCount(0)
        const csrf = (await page.context().cookies(origin)).find(cookie => cookie.name === 'XSRF-TOKEN')
        expect(csrf, 'Die autorisierte synthetische Browsersitzung hat einen CSRF-Cookie.').toBeTruthy()
        const response = await page.context().request.post(`/jobs/${jobId}/interest`, {
            form: { name: 'Synthetische Bewerbung', email, accepted_privacy: '1' },
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
            maxRedirects: 0,
        })
        expect(response.status(), 'Das Mitgliederangebot ist für diese Rolle nicht erreichbar.').toBe(404)
    }

    try {
        const owner = await openPage('/teams?locale=de', 'verein')
        await test.step('Verein erstellt und veröffentlicht das Ehrenamtsangebot', async () => {
            const clubHeader = owner.getByRole('link', { name: 'QA Verein A', exact: true }).locator('xpath=../../..')
            await clubHeader.click({ position: { x: 4, y: 4 } })
            const jobs = owner.getByRole('heading', { name: 'Jobs & Ehrenamt', exact: true }).locator('xpath=../../..')
            await jobs.getByRole('button', { name: 'Eintrag hinzufügen', exact: true }).click()
            const form = owner.getByRole('form', { name: 'Jobs- oder Ehrenamtsangebot erstellen' })
            await form.getByLabel(/^Titel/).fill(title)
            await form.getByLabel('Kategorie').selectOption('volunteer')
            await form.getByLabel('Sichtbarkeit und Bewerbung').selectOption(audience)
            await form.getByLabel(/^Beschreibung/).fill('Synthetisches Testangebot für die Turnierorganisation.')
            await form.getByRole('checkbox', { name: /Auf Webseite veröffentlichen/ }).check()
            const [response] = await Promise.all([
                owner.waitForResponse(item => item.request().method() === 'POST' && /^\/clubs\/\d+\/jobs$/.test(new URL(item.url()).pathname)),
                form.getByRole('button', { name: 'Eintrag erstellen', exact: true }).click(),
            ])
            expect(response.status(), 'Das Vereinsangebot wurde gespeichert und die Rückleitung ausgelöst.').toBe(302)
            await expect(form).toBeHidden({ timeout: 20_000 })
            await expect(jobs.getByText(title, { exact: true })).toBeVisible({ timeout: 20_000 })
        })

        const publicJobs = '/jobs?type=volunteer&locale=de'
        const jobId = await test.step('Angemeldeter Sportler bewirbt sich über die öffentliche Jobs-Seite', async () => {
            const athlete = await openPage(publicJobs, 'sportler')
            return applyOnJobsPage(athlete, athleteEmail)
        })
        await test.step(publicOffer ? 'Gast meldet Interesse' : 'Gast sieht das Mitgliederangebot nicht und kann sich nicht bewerben', async () => {
            const guest = await openPage(publicJobs)
            if (publicOffer) {
                expect(await applyOnJobsPage(guest, guestEmail, true)).toBe(jobId)
            } else {
                await expectMembersOfferUnavailable(guest, jobId, guestEmail)
            }
        })
        if (!publicOffer) {
            await test.step('Mitglied eines anderen Vereins sieht das Angebot nicht und kann sich nicht bewerben', async () => {
                const foreignMember = await openPage(publicJobs, 'verein-b')
                await expectMembersOfferUnavailable(foreignMember, jobId, 'verein-b@airmius.test')
            })
        }
        await test.step('Verein sieht die erwarteten Bewerbungen zum Angebot', async () => {
            await owner.goto(`/recruiting-pipeline?job_id=${jobId}&locale=de`, { waitUntil: 'domcontentloaded' })
            await expect(owner.getByRole('link', { name: athleteEmail, exact: true })).toBeVisible()
            await expect(owner.getByRole('link', { name: guestEmail, exact: true })).toHaveCount(publicOffer ? 1 : 0)
            if (!publicOffer) await expect(owner.getByRole('link', { name: 'verein-b@airmius.test', exact: true })).toHaveCount(0)
            const shot = testInfo.outputPath('ehrenamt-bewerbungen.png')
            await owner.screenshot({ path: shot, animations: 'disabled', fullPage: true })
            await testInfo.attach('Bewerbungen beim Verein', { path: shot, contentType: 'image/png' })
        })
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
}

test('Öffentliches Ehrenamtsangebot erhält Bewerbungen vom Sportler und Gast', async ({ browser, baseURL, request }, testInfo) => {
    await verifyOffer({ browser, baseURL, request }, testInfo, 'public')
})

test('Ehrenamtsangebot für Vereinsmitglieder lässt eigene Mitglieder zu und weist Gäste sowie fremde Vereinsmitglieder ab', async ({
    browser, baseURL, request,
}, testInfo) => {
    await verifyOffer({ browser, baseURL, request }, testInfo, 'members')
})
