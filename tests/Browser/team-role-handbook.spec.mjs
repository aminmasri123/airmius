import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)

for (const [decision, label, expectedRole] of [['annehmen', 'Annehmen', 'Captain'], ['ablehnen', 'Ablehnen', 'Player']]) {
test(`Teamrollenangebot ${decision}`, async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    expect((await request.get('/up')).headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-team-role'])
    const line = stdout.split(/\r?\n/).find(item => item.startsWith('BROWSER_QA_TEAM_ROLE='))
    expect(line).toBeTruthy()
    const member = JSON.parse(line.slice('BROWSER_QA_TEAM_ROLE='.length))
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
    const origin = new URL(baseURL).origin
    async function login(email) {
        const context = await browser.newContext({ baseURL, locale: 'de-DE', viewport: testInfo.project.use.viewport,
            isMobile: testInfo.project.use.isMobile ?? false, hasTouch: testInfo.project.use.hasTouch ?? false, serviceWorkers: 'block' })
        contexts.push(context)
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const page = await context.newPage()
        page.setDefaultTimeout(15_000)
        await page.goto('/login?locale=de')
        await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await page.locator('#email').fill(email)
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
        return page
    }
    async function openTeam(page) {
        await page.goto('/teams?locale=de')
        const clubHeader = page.getByRole('link', { name: 'QA Verein A', exact: true }).locator('xpath=../../..')
        await clubHeader.click({ position: { x: 4, y: 4 } })
        await expect(page.getByRole('link', { name: 'QA Team A', exact: true })).toBeVisible()
    }
    try {
        const owner = await login('verein@airmius.test')
        const recipient = await login(member.email)
        await openTeam(owner)
        const role = owner.getByRole('combobox', { name: `${member.name}: Teamrolle`, exact: true })
        await role.selectOption('Captain')
        await expect(owner.getByText('Rollenangebot gesendet.', { exact: true })).toBeVisible()
        await expect(role).toHaveValue('Player')
        await openTeam(recipient)
        const offer = recipient.locator('article').filter({ hasText: member.name })
        await expect(offer.getByText('Angebot offen – bisherige Rolle bleibt aktiv.')).toBeVisible()
        await offer.getByRole('button', { name: label, exact: true }).evaluate(button => button.scrollIntoView({ block: 'center' }))
        await recipient.screenshot({ path: testInfo.outputPath('teamrollenangebot.png'), animations: 'disabled' })
        await offer.getByRole('button', { name: label, exact: true }).click()
        await expect(offer).toHaveCount(0)
        await owner.reload()
        await openTeam(owner)
        await expect(owner.getByRole('combobox', { name: `${member.name}: Teamrolle`, exact: true })).toHaveValue(expectedRole)
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})
}
