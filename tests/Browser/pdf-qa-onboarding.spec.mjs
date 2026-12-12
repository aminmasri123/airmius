import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)
const credentials = new URL('../../tmp/browser-qa/credentials.json', import.meta.url)

test.use({ actionTimeout: 15_000 })

async function guardLocalBrowser(context, baseURL) {
    const origin = new URL(baseURL).origin
    await context.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
}

test.beforeEach(async ({ baseURL, context, request }) => {
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    await guardLocalBrowser(context, baseURL)
})

async function secretInput(page, selector, password) {
    // Keep the synthetic password out of the action titles in the report.
    await page.locator(selector).evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
}

async function pageData(page) {
    return JSON.parse(await page.locator('#app').getAttribute('data-page'))
}

async function signIn(page, username) {
    const { password } = JSON.parse(await readFile(credentials, 'utf8'))
    await page.goto('/login?locale=de', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(`${username}@airmius.test`)
    await secretInput(page, '#password', password)
    const [submission] = await Promise.all([
        page.waitForResponse(item => item.request().method() === 'POST' && new URL(item.url()).pathname === '/login'),
        page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click(),
    ])
    expect(submission.status()).toBe(302)
    await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
    // Login is an Inertia visit. Refresh to read the server's current bootstrap payload.
    await page.reload({ waitUntil: 'domcontentloaded' })
}

const loginCases = [
    { username: 'sportler', role: 'player', home: '/feed', modules: ['athlete'], clubs: ['QA Verein A'] },
    { username: 'trainer', role: 'coach', home: '/trainer-cockpit', modules: ['athlete', 'coach'], clubs: ['QA Verein A'] },
    { username: 'verein', role: 'club_admin', home: '/workspaces', modules: ['athlete', 'coach', 'club'], clubs: ['QA Verein A'] },
    { username: 'verein-b', role: 'club_admin', home: '/workspaces', modules: ['athlete', 'coach', 'club'], clubs: ['QA Verein B'] },
    { username: 'sponsor', role: 'sponsor', home: '/sponsor-cockpit', modules: ['athlete'], clubs: [] },
]

for (const { username, role, home, modules, clubs } of loginCases) {
    test(`T01-05 Anmeldung, Rolle und Arbeitsbereich (${username})`, async ({ page }) => {
        await signIn(page, username)
        await expect(page).toHaveURL(url => url.pathname === home)
        const { auth, workspaceContext } = (await pageData(page)).props
        expect(auth.user.email).toBe(`${username}@airmius.test`)
        expect(auth.user.roles).toEqual([role])
        expect(auth.user.navigation_modules.available).toEqual(modules)
        expect(auth.user.navigation_modules.enabled).toEqual(modules)
        expect(workspaceContext.clubs.map(club => club.name)).toEqual(clubs)
        if (workspaceContext.current) expect(clubs).toContain(workspaceContext.current.name)

        await page.reload({ waitUntil: 'domcontentloaded' })
        const next = (await pageData(page)).props
        expect(next.auth.user.id).toBe(auth.user.id)
        expect(next.workspaceContext).toEqual(workspaceContext)

        if (home === '/workspaces') {
            expect(workspaceContext.current).toBeNull()
            await page.getByRole('main').locator('a[href$="/club-cockpit"]').click()
            await expect(page).toHaveURL(url => url.pathname === '/club-cockpit')
            await page.reload({ waitUntil: 'domcontentloaded' })
            const chosen = (await pageData(page)).props
            expect(chosen.auth.user.id).toBe(auth.user.id)
            expect(chosen.workspaceContext.clubs.map(club => club.name)).toEqual(clubs)
            expect(chosen.clubs.map(club => club.name)).toEqual(clubs)
        }
    })
}

test('T37-01 Neuer Sportler vom Konto bis zum Training', async ({ context, page, baseURL }, testInfo) => {
    test.setTimeout(90_000)
    const suffix = randomBytes(8).toString('hex')
    const email = `qa-onboarding-${suffix}@airmius.test`
    const password = `AirmiusTest!${randomBytes(16).toString('base64url')}`
    const athleteName = `QA Onboarding ${suffix}`

    await test.step('Sportler registriert und bestätigt sein Konto', async () => {
        await page.goto('/register?locale=de', { waitUntil: 'domcontentloaded' })
        await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await page.locator('#first_name').fill('QA')
        await page.locator('#last_name').fill(`Onboarding ${suffix}`)
        await page.locator('#email').fill(email)
        await page.locator('#birth_date').fill('01.02.1995')
        await page.locator('#gender').selectOption('not_specified')
        await page.getByRole('combobox', { name: 'Land' }).selectOption('DE')
        await secretInput(page, '#password', password)
        await secretInput(page, '#password_confirmation', password)
        await page.locator('#terms').check()
        await page.locator('form').getByRole('button', { name: 'Registrieren', exact: true }).click()
        await expect(page).toHaveURL(/\/email\/verify(?:[/?]|$)/, { timeout: 20_000 })

        const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'verification-link', email])
        const link = stdout.match(/^BROWSER_QA_VERIFICATION_LINK=(.+)$/m)?.[1]?.trim()
        expect(Boolean(link), 'Lokaler Link aus der echten Verifizierungsnachricht').toBe(true)
        const verification = new URL(link)
        expect(verification.origin).toBe(new URL(baseURL).origin)
        await page.goto(verification.href, { waitUntil: 'domcontentloaded' })
        await expect(page).toHaveURL(url => url.pathname === '/feed')
        const { auth, workspaceContext } = (await pageData(page)).props
        expect(auth.user.email).toBe(email)
        expect(auth.user.roles).toEqual(['player'])
        expect(workspaceContext.clubs).toEqual([])
    })

    const managerContext = await context.browser().newContext({
        baseURL, locale: 'de-DE', serviceWorkers: 'block', viewport: page.viewportSize(),
        hasTouch: testInfo.project.use.hasTouch, isMobile: testInfo.project.use.isMobile,
    })
    await guardLocalBrowser(managerContext, baseURL)

    try {
        const manager = await managerContext.newPage()
        await signIn(manager, 'verein')
        const workspace = (await pageData(manager)).props.workspaceContext.clubs.find(club => club.name === 'QA Verein A')
        expect(workspace).toBeTruthy()
        const clubPath = `/clubs/${workspace.id}?locale=de`
        let teamPath

        await test.step('Sportler beantragt die Vereinsaufnahme, der Verein bestätigt', async () => {
            await page.goto(clubPath, { waitUntil: 'domcontentloaded' })
            await page.getByRole('button', { name: 'Mitgliedschaft anfragen', exact: true }).click()
            const membershipType = page.getByLabel(/^Mitgliedschaftstyp/)
            await expect(membershipType.locator('option')).toHaveText(['Allgemeine Anfrage'])
            const nextStep = page.getByRole('button', { name: 'Weiter', exact: true })
            const advanceTo = async (nextTab) => {
                await nextStep.click()
                const currentTab = page.getByRole('tab', { name: new RegExp(`^${nextTab}(?: |$)`) })
                await expect(currentTab).toHaveAttribute('aria-selected', 'true')
            }
            await advanceTo('Personendaten')
            await advanceTo('Kontaktdaten')
            await advanceTo('Wohndaten')
            await page.getByLabel(/^Straße/).fill('Testweg')
            await page.getByLabel(/^Hausnummer/).fill('1')
            await page.getByLabel(/^PLZ/).fill('10115')
            await page.getByLabel(/^Stadt/).fill('Berlin')
            for (const nextTab of ['Weitere Angaben', 'Zahlung', 'Dokumente & Abschluss']) await advanceTo(nextTab)
            await page.getByLabel('Nachricht', { exact: true }).fill('Synthetische Aufnahmeprüfung T37-01')
            await page.getByRole('button', { name: 'Anfrage senden', exact: true }).click()
            await expect(page.getByText('Anfrage gesendet', { exact: true })).toBeVisible()

            await manager.goto('/club-memberships?tab=requests&locale=de', { waitUntil: 'domcontentloaded' })
            const request = manager.locator('article').filter({ hasText: email })
            await expect(request).toContainText('Synthetische Aufnahmeprüfung T37-01')
            await request.getByRole('button', { name: 'Annehmen', exact: true }).click()
            await expect(request).toHaveCount(0)
            await page.reload({ waitUntil: 'domcontentloaded' })
            const { props } = await pageData(page)
            expect(props.viewer.is_member).toBe(true)
            expect(props.viewer.can_manage).toBe(false)
            expect(props.workspaceContext.clubs).toEqual([workspace])
            const team = props.clubProfile.teams.find(item => item.name === 'QA Team A')
            expect(team).toBeTruthy()
            teamPath = `/teams/${team.id}`
        })

        await test.step('Sportler beantragt den Teambeitritt, der Verein bestätigt', async () => {
            await page.goto(`${teamPath}?locale=de`, { waitUntil: 'domcontentloaded' })
            await page.getByRole('button', { name: 'Beitritt anfragen', exact: true }).click()
            await expect(page.getByText('Anfrage gesendet', { exact: true })).toBeVisible()

            await manager.goto('/teams?locale=de', { waitUntil: 'domcontentloaded' })
            const clubHeader = manager.getByRole('link', { name: 'QA Verein A', exact: true }).locator('xpath=../../..')
            await clubHeader.click({ position: { x: 4, y: 4 } })
            const teamTabs = manager.getByRole('tablist', { name: 'Teambeteiligung für QA Team A' })
            await expect(teamTabs.getByRole('tab', { name: /^Kader(?:\s|$)/ })).toHaveAttribute('aria-selected', 'true')
            const roster = teamTabs.locator('xpath=..').getByRole('tabpanel')
            await expect(roster.getByText('Offene Team-Anfragen', { exact: true })).toBeVisible()
            const request = roster.getByText(email, { exact: true }).locator('xpath=../..')
            await request.getByRole('button', { name: 'Annehmen', exact: true }).click()
            await expect(request).toHaveCount(0)
            await page.reload({ waitUntil: 'domcontentloaded' })
            const { props } = await pageData(page)
            expect(props.viewer.is_member).toBe(true)
            expect(props.viewer.can_manage).toBe(false)
            expect(props.teamProfile.members).toEqual(expect.arrayContaining([expect.objectContaining({ name: athleteName })]))
        })

        await test.step('Sportler öffnet Training mit eigener Rolle', async () => {
            const response = await page.goto('/training?locale=de', { waitUntil: 'domcontentloaded' })
            expect(response.status()).toBe(200)
            const item = await pageData(page)
            expect(item.component).toBe('Auth/Dashboard/Training/Index')
            expect(item.props.auth.user.email).toBe(email)
            expect(item.props.auth.user.roles).toEqual(['player'])
            await expect(page.getByRole('main').getByRole('heading', { level: 1, name: 'Trainingspläne' })).toBeVisible()
        })
    } finally {
        await managerContext.close()
    }
})
