import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)

test('Nachrichtenanfrage annehmen und beantworten', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    expect((await request.get('/up')).headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat-request'])
    const line = stdout.split(/\r?\n/).find(item => item.startsWith('BROWSER_QA_CHAT_REQUEST='))
    expect(line).toBeTruthy()
    const fixture = JSON.parse(line.slice('BROWSER_QA_CHAT_REQUEST='.length))
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    const contexts = []
    const origin = new URL(baseURL).origin
    async function login(email) {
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
        await page.locator('#email').fill(email)
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
        return page
    }
    try {
        const sender = await login(fixture.sender_email)
        const recipient = await login(fixture.recipient_email)
        await sender.goto(`/users/${fixture.recipient_id}?locale=de`)
        await sender.getByRole('button', { name: /Nachricht/ }).click()
        await sender.getByPlaceholder('Nachricht schreiben...').fill('Synthetische Anfrage für das Handbuch')
        await sender.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
        await expect(sender.getByText('Anfrage gesendet.', { exact: false })).toBeVisible()
        await recipient.goto('/conversations?locale=de')
        await recipient.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
        await recipient.getByText(fixture.sender_name, { exact: true }).first().click()
        await expect(recipient.getByText('Synthetische Anfrage für das Handbuch', { exact: true })).toBeVisible()
        if (testInfo.project.use.viewport.width < 1024) await recipient.getByRole('button', { name: 'Zurück', exact: true }).click()
        await expect(recipient.getByRole('button', { name: /Nachrichtenanfragen/ })).toHaveAttribute('aria-pressed', 'true')
        await expect(recipient.locator('a').filter({ hasText: fixture.sender_name })).toBeVisible()
        if (testInfo.project.use.viewport.width < 1024) await recipient.locator('a').filter({ hasText: fixture.sender_name }).click()
        await expect(recipient.getByRole('button', { name: 'Annehmen', exact: true })).toBeVisible()
        await recipient.screenshot({ path: testInfo.outputPath('nachrichtenanfrage.png'), animations: 'disabled' })
        await recipient.getByRole('button', { name: 'Annehmen', exact: true }).click()
        if (testInfo.project.use.viewport.width < 1024) await recipient.getByRole('button', { name: 'Zurück', exact: true }).click()
        await expect(recipient.locator('a').filter({ hasText: fixture.sender_name })).toBeVisible()
        if (testInfo.project.use.viewport.width < 1024) await recipient.locator('a').filter({ hasText: fixture.sender_name }).click()
        await recipient.getByPlaceholder('Nachricht schreiben...').fill('Synthetische Antwort')
        await recipient.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
        await expect(recipient.getByText('Synthetische Antwort', { exact: true })).toBeVisible()
        await sender.reload()
        await expect(sender.getByText('Synthetische Antwort', { exact: true })).toBeVisible()
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})

test('Nachrichtenanfrage ablehnen', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    expect((await request.get('/up')).headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat-request'])
    const line = stdout.split(/\r?\n/).find(item => item.startsWith('BROWSER_QA_CHAT_REQUEST='))
    expect(line).toBeTruthy()
    const fixture = JSON.parse(line.slice('BROWSER_QA_CHAT_REQUEST='.length))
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
    try {
        const sender = await login(fixture.sender_email)
        const recipient = await login(fixture.recipient_email)
        await sender.goto(`/users/${fixture.recipient_id}?locale=de`)
        await sender.getByRole('button', { name: /Nachricht/ }).click()
        await sender.getByPlaceholder('Nachricht schreiben...').fill('Synthetische Anfrage zur Ablehnung')
        await sender.getByRole('button', { name: 'Nachricht senden', exact: true }).click()
        await expect(sender.getByText('Anfrage gesendet.', { exact: false })).toBeVisible()
        await recipient.goto('/conversations?locale=de')
        await recipient.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
        await recipient.getByText(fixture.sender_name, { exact: true }).first().click()
        await expect(recipient.getByText('Synthetische Anfrage zur Ablehnung', { exact: true })).toBeVisible()
        await recipient.getByRole('button', { name: 'Ablehnen', exact: true }).click()
        await expect(recipient).toHaveURL(/\/conversations(?:\?|$)/)
        await recipient.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
        await expect(recipient.locator('a').filter({ hasText: fixture.sender_name })).toHaveCount(0)
        await recipient.reload()
        await recipient.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
        await expect(recipient.locator('a').filter({ hasText: fixture.sender_name })).toHaveCount(0)
    } finally {
        await Promise.all(contexts.map(context => context.close()))
    }
})
