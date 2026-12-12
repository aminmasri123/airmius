import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

test('freigegebener Trainingsbericht ermöglicht Trainerfeedback', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const origin = new URL(baseURL).origin
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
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
        const context = trainer.context()
        await trainer.goto('/training?locale=de', { waitUntil: 'domcontentloaded' })
        const pageData = JSON.parse(await trainer.locator('#app').getAttribute('data-page'))
        const team = pageData.props.teams.find(item => item.name === 'QA Team A')
        expect(team).toBeTruthy()
        const csrf = (await context.cookies()).find(cookie => cookie.name === 'XSRF-TOKEN')
        expect(csrf).toBeTruthy()
        const planTitle = `QA Feedback ${Date.now()}`
        const setup = await context.request.post('/training/plans', {
            headers: { 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
            form: { title: planTitle, cadence: 'weekly', status: 'published', share_permission: 'read', target_type: 'team', team_mode: 'all', team_id: String(team.id), item_title: 'QA Feedbackeinheit', item_sport_type: 'fussball' },
            maxRedirects: 0,
        })
        expect(setup.status()).toBe(302)
        const athlete = await login('sportler')
        await athlete.goto('/training?tab=plans&locale=de')
        const plan = athlete.locator('article').filter({ hasText: planTitle })
        await expect(plan).toBeVisible()
        await plan.getByRole('button', { name: 'Details', exact: true }).first().click()
        await athlete.getByRole('button', { name: 'Dokumentieren', exact: true }).click()
        const visibility = athlete.getByLabel('Sichtbarkeit')
        await visibility.selectOption({ label: 'Nur ich' })
        await expect(visibility).toHaveValue('private')
        await visibility.selectOption({ label: 'Trainer und berechtigte Betreuer' })
        await expect(athlete.getByRole('checkbox', { name: /Trainer beim Speichern informieren/ })).toBeVisible()
        await athlete.getByRole('button', { name: /^Weiter/ }).click()
        await athlete.getByRole('button', { name: 'Abschließen', exact: true }).click()
        await athlete.getByRole('button', { name: 'Training speichern', exact: true }).filter({ visible: true }).first().click()
        await expect(athlete).toHaveURL(/\/training\/logs\/\d+$/, { timeout: 20_000 })
        const logPath = new URL(athlete.url()).pathname
        await trainer.goto('/training?locale=de')
        await trainer.getByRole('tab', { name: /Logs/ }).click()
        const reportLink = trainer.getByRole('link', { name: 'Details', exact: true })
            .and(trainer.locator(`a[href$="${logPath}"]`)).filter({ visible: true }).first()
        await expect(reportLink).toBeVisible()
        await reportLink.click()
        await expect(trainer).toHaveURL(new RegExp(`${logPath}$`))
        await trainer.getByLabel('Antwort schreiben').scrollIntoViewIfNeeded()
        if (testInfo.project.name === 'desktop') {
            await trainer.screenshot({ path: 'tmp/browser-qa/feedback-handbuch.png', animations: 'disabled' })
        }
        await trainer.getByLabel('Antwort schreiben').fill('Synthetisches Handbuchfeedback: gut gemacht.')
        await trainer.getByRole('button', { name: 'Feedback senden', exact: true }).click()
        await expect(trainer.getByText('Synthetisches Handbuchfeedback: gut gemacht.')).toBeVisible()
        await athlete.reload()
        await expect(athlete.getByText('Synthetisches Handbuchfeedback: gut gemacht.')).toBeVisible()
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})
