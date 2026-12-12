import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)

test('Zwei Kontakte tauschen Nachrichten aus', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    const health = await request.get('/up')
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat'])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
    const origin = new URL(baseURL).origin
    async function login(username) {
        const context = await browser.newContext({
            baseURL, locale: 'de-DE', viewport: testInfo.project.use.viewport,
            isMobile: testInfo.project.use.isMobile ?? false,
            hasTouch: testInfo.project.use.hasTouch ?? false,
            serviceWorkers: 'block',
        })
        contexts.push(context)
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const page = await context.newPage()
        page.setDefaultTimeout(15_000)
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
        const athlete = await login('sportler')
        const trainer = await login('trainer')
        const message = `QA Nachricht ${Date.now()}`
        const reply = `QA Antwort ${Date.now()}`
        const openNavigation = athlete.getByRole('button', { name: 'Navigation öffnen', exact: true })
        if (await openNavigation.isVisible()) await openNavigation.click()
        const community = athlete.getByRole('button', { name: /Gemeinschaft/ })
        if (await community.getAttribute('aria-expanded') !== 'true') await community.click()
        await athlete.getByRole('link', { name: /Nachrichten/ }).first().click()
        await expect(athlete).toHaveURL(/\/conversations/)
        await athlete.getByRole('button', { name: 'Neue Konversation', exact: true }).click()
        await expect(athlete.getByRole('heading', { name: 'Neue Konversation' })).toBeVisible()
        await expect(athlete.getByText('trainer@airmius.test')).toHaveCount(0)
        await athlete.getByRole('button', { name: /QA trainer/ }).click()
        await athlete.getByPlaceholder('Nachricht schreiben...').fill(message)
        await athlete.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
        await expect(athlete.getByText(message, { exact: true })).toBeVisible()
        await trainer.goto('/conversations?locale=de')
        await trainer.getByText('QA sportler', { exact: true }).first().click()
        await expect(trainer.getByText(message, { exact: true })).toBeVisible()
        await trainer.getByPlaceholder('Nachricht schreiben...').fill(reply)
        await trainer.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
        await expect(trainer.getByText(reply, { exact: true })).toBeVisible()
        await athlete.reload()
        await expect(athlete.getByText(reply, { exact: true })).toBeVisible()
        await expect.poll(async () => athlete.locator('main img').evaluateAll(images =>
            images.filter(image => image.complete && image.naturalWidth === 0).length)).toBe(0)
        await expect(athlete.locator('main').getByText('QT', { exact: true }).filter({ visible: true }).first()).toBeVisible()
        await athlete.screenshot({ path: testInfo.outputPath('chat-sportler.png'), animations: 'disabled' })
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})
