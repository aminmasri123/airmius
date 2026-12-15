import { useApp, withFlutter } from './flutter-client.mjs'
import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

test('T37-10 Trainerablauf vom Trainingsplan bis zu Feedback und Wochenübersicht', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(withFlutter ? 240_000 : 120_000)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')

    const origin = new URL(baseURL).origin
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
    const submission = randomUUID().replaceAll('-', '')
    const caseId = submission.slice(0, 8)
    const planTitle = `T37-10 Trainingsplan ${caseId}`
    const logTitle = `T37-10 Training dokumentiert ${caseId}`
    const feedback = `T37-10 Rückmeldung ${caseId}: Technik bei den Sprints gut umgesetzt.`
    const teamName = 'QA Team A'
    const planSession = 'Ballkontrolle + Sprints'

    async function login(username) {
        const context = await browser.newContext({
            baseURL, locale: 'de-DE', serviceWorkers: 'block',
            viewport: testInfo.project.use.viewport,
            isMobile: testInfo.project.use.isMobile ?? false,
            hasTouch: testInfo.project.use.hasTouch ?? false,
        })
        contexts.push(context)
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const page = await context.newPage()
        page.setDefaultTimeout(12_000)
        page.setDefaultNavigationTimeout(25_000)
        await page.goto('/login?locale=de')
        await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await page.locator('#email').fill(`${username}@airmius.test`)
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
        return page
    }

    try {
        const trainer = await login('trainer')
        const athlete = await login('sportler')
        const trainerPlan = trainer.locator('article').filter({ has: trainer.getByRole('heading', { name: planTitle, exact: true }) })
        const athletePlan = athlete.locator('article').filter({ has: athlete.getByRole('heading', { name: planTitle, exact: true }) })
        const teamSessions = trainer.locator('article').filter({ has: trainer.getByText(teamName, { exact: true }) })
            .getByText('Einheiten', { exact: true }).locator('..').locator('p').first()
        const feedbackTab = trainer.getByRole('button', { name: /Feedback$/ })

        await test.step('Trainer speichert einen Entwurf und gibt ihn für das Team frei', async () => {
            await trainer.goto('/training?tab=plans&locale=de')
            await trainer.getByRole('button', { name: 'Neuer Plan', exact: true }).click()
            await expect(trainer.getByRole('heading', { name: 'Trainingsplan erstellen', exact: true })).toBeVisible()
            const form = trainer.locator('form').filter({ has: trainer.getByRole('button', { name: 'Zurück', exact: true }) })
            const next = form.getByRole('button', { name: 'Weiter', exact: true })
            await form.getByLabel('Planname', { exact: true }).fill(planTitle)
            await form.getByRole('button', { name: /Wöchentlich$/ }).click()
            await next.click()
            await expect(form.getByRole('heading', { name: 'Ziel und Zeitraum', exact: true })).toBeVisible()
            await next.click()
            await expect(form.getByRole('heading', { name: 'Freigabe', exact: true })).toBeVisible()
            await form.getByRole('combobox', { name: /^Status/ }).selectOption('draft')
            await form.getByRole('combobox', { name: /^Berechtigung/ }).selectOption('read')
            await form.getByRole('button', { name: /Vereinsteam/ }).click()
            await form.getByRole('combobox', { name: /^Vereinsteam/ }).selectOption({ label: teamName })
            await next.click()
            await form.getByRole('button', { name: /^Ballkontrolle \+ Sprints/ }).click()
            await expect(form.getByLabel('Erste Einheit · Titel', { exact: true })).toHaveValue(planSession)
            await next.click()
            await next.click()
            await form.getByRole('button', { name: 'Plan speichern', exact: true }).click()
            await expect(trainer).toHaveURL(/\/training$/, { timeout: 15_000 })
            await trainer.goto('/training?tab=plans&locale=de')
            await expect(trainerPlan.getByText('Entwurf', { exact: true })).toBeVisible()

            await athlete.goto('/training?tab=plans&locale=de')
            await expect(athlete.getByRole('heading', { name: 'Trainingspläne', level: 2, exact: true })).toBeVisible()
            await expect(athletePlan).toHaveCount(0)
            await trainerPlan.getByRole('button', { name: 'Freigeben', exact: true }).click()
            await expect(trainerPlan.getByText('Freigegeben', { exact: true })).toBeVisible()
            await athlete.reload()
            await expect(athletePlan.getByText(teamName, { exact: true })).toBeVisible()
            await expect(athletePlan.getByText('Nur lesen', { exact: true })).toBeVisible()
        })

        await trainer.goto('/trainer-cockpit?locale=de')
        await expect(trainer.getByText('Wochensteuerung', { exact: true })).toBeVisible()
        const previousSessions = Number(await teamSessions.innerText())
        expect(previousSessions).toBeGreaterThanOrEqual(0)

        await test.step('Sportler dokumentiert 54 Minuten zur geplanten Einheit', async () => {
            if (withFlutter) {
                const logId = await useApp(baseURL, submission, 'start', 'training')
                expect(logId).toMatch(/^\d+$/)
                await athlete.goto('/training/logs/' + logId, { waitUntil: 'domcontentloaded' })
            } else {
                await athletePlan.getByRole('button', { name: 'Details', exact: true }).first().click()
                await athlete.getByRole('button', { name: 'Dokumentieren', exact: true }).click()
                if (testInfo.project.use.isMobile) {
                    await athlete.getByText(/^Weitere Angaben/).click()
                }
                const activeField = name => athlete.getByLabel(name, { exact: true }).filter({ visible: true })
                await activeField('Titel').fill(logTitle)
                await activeField('Dauer in Minuten').fill('54')
                const completedAt = new Date(Date.now() - 60_000).toISOString().slice(0, 16)
                await activeField('Zeitpunkt').fill(completedAt)
                await athlete.getByLabel('Sichtbarkeit').selectOption({ label: 'Trainer und berechtigte Betreuer' })
                await athlete.getByRole('button', { name: /^Weiter/ }).click()
                await athlete.getByRole('button', { name: 'Abschließen', exact: true }).click()
                await athlete.getByRole('button', { name: 'Training speichern', exact: true }).filter({ visible: true }).first().click()
            }
            await expect(athlete).toHaveURL(/\/training\/logs\/\d+$/, { timeout: 20_000 })
            const comparison = athlete.getByRole('row').filter({ has: athlete.getByRole('cell', { name: 'Dauer', exact: true }) })
            await expect(comparison.getByRole('cell').nth(1)).toHaveText('60 min')
            await expect(comparison.getByRole('cell').nth(2)).toHaveText('54 min')
            await expect(athlete.getByText(planTitle, { exact: true })).toBeVisible()
        })

        await test.step('Trainer prüft die Woche, antwortet und der Sportler erhält das Feedback', async () => {
            const logPath = new URL(athlete.url()).pathname
            await trainer.reload()
            await expect(teamSessions).toHaveText(String(previousSessions + 1))
            await feedbackTab.click()
            const feedbackQueue = trainer.getByRole('heading', { name: 'Offenes Feedback', exact: true }).locator('..')
            const openLog = feedbackQueue.getByRole('link', { name: new RegExp(logTitle) })
            await expect(openLog).toHaveAttribute('href', new RegExp(`${logPath}$`))
            await openLog.click()
            await expect(trainer).toHaveURL(new RegExp(`${logPath}$`))
            await trainer.getByLabel('Antwort schreiben').fill(feedback)
            await trainer.getByRole('button', { name: 'Feedback senden', exact: true }).click()
            await expect(trainer.getByText(feedback, { exact: true })).toBeVisible()

            await athlete.reload()
            await expect(athlete.getByText(feedback, { exact: true })).toBeVisible()
            if (withFlutter) await useApp(baseURL, submission + ':' + logPath.split('/').at(-1), 'verify', 'training')
            await trainer.goto('/trainer-cockpit?locale=de')
            await expect(teamSessions).toHaveText(String(previousSessions + 1))
            await feedbackTab.click()
            await expect(openLog).toHaveCount(0)
            await expect(trainer.getByRole('link', { name: new RegExp(logTitle) })).toHaveAttribute('href', new RegExp(`${logPath}$`))
        })

        const screenshot = testInfo.outputPath('training-feedback.png')
        await athlete.getByText(feedback, { exact: true }).scrollIntoViewIfNeeded()
        await athlete.screenshot({ path: screenshot, animations: 'disabled' })
        await testInfo.attach('T37-10 Rückmeldung im Sportlerkonto', { path: screenshot, contentType: 'image/png' })
    } catch (error) {
        await Promise.allSettled(contexts.flatMap(context => context.pages()).map(async (page, index) => {
            const body = await page.locator('body').ariaSnapshot({ timeout: 1_000 })
            await testInfo.attach(`Seitenzustand ${index + 1}`, { body, contentType: 'text/yaml' })
        }))
        throw error
    } finally {
        await Promise.allSettled(contexts.map(context => context.close()))
    }
})
