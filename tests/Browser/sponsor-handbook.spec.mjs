import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

test('Verein findet eine offene Partnerschaftsanfrage in seiner Übersicht', async ({ browser, baseURL, request }, testInfo) => {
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
        const club = await login('verein')
        await club.goto('/teams?locale=de')
        const clubHeader = club.getByRole('link', { name: 'QA Verein A', exact: true }).locator('xpath=../../..')
        await clubHeader.click({ position: { x: 4, y: 4 } })
        const openRequests = club.getByRole('link', { name: 'Offene Partnerschaftsanfragen', exact: true })
        await expect(openRequests).toBeVisible()
        const route = new URL(await openRequests.getAttribute('href'), baseURL)
        expect(route.origin).toBe(origin)
        const [, clubId] = route.pathname.match(/^\/clubs\/(\d+)\/sponsor-partnerships$/) ?? []
        expect(clubId).toBeTruthy()
        await openRequests.click()
        await expect(club.getByRole('heading', { name: 'Offene Partnerschaftsanfragen' })).toBeVisible()
        const row = club.locator('li').filter({ has: club.getByText('QA Sponsor B', { exact: true }) })
        if (!(await row.count())) {
            const sponsor = await login('sponsor-b')
            await sponsor.goto('/sponsor-cockpit?locale=de')
            const pageData = JSON.parse(await sponsor.locator('#app').getAttribute('data-page'))
            const organization = pageData.props.workspace.current_organization
            expect(organization.name).toBe('QA Sponsor B')
            const csrf = (await sponsor.context().cookies()).find(cookie => cookie.name === 'XSRF-TOKEN')
            expect(csrf).toBeTruthy()
            const response = await sponsor.context().request.post('/sponsor-cockpit/partnerships', {
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
                form: { sponsor_id: String(organization.id), club_id: clubId, package_code: 'QA Handbuch Partnerschaft' },
                maxRedirects: 0,
            })
            expect(response.status()).toBe(302)
            await club.reload()
        }
        await expect(row).toBeVisible()
        await row.scrollIntoViewIfNeeded()
        const shot = testInfo.outputPath('offene-partnerschaftsanfragen.png')
        await club.screenshot({ path: shot, animations: 'disabled' })
        await testInfo.attach('Vereinsübersicht · offene Partnerschaftsanfragen', { path: shot, contentType: 'image/png' })
        await row.getByRole('link', { name: 'Anfrage prüfen – QA Sponsor B', exact: true }).click()
        await expect(club.getByRole('heading', { name: 'Partnerschaftsanfrage', exact: true })).toBeVisible()
        await expect(club.getByText('Status: Vereinsfreigabe ausstehend')).toBeVisible()
        await club.getByRole('radio', { name: 'Ablehnen' }).check()
        await club.getByRole('button', { name: 'Entscheidung bestätigen' }).click()
        await expect(club.getByText('Status: Abgelehnt')).toBeVisible()
        await club.getByRole('link', { name: 'Zu offenen Anfragen' }).click()
        await expect(row).toHaveCount(0)
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})
