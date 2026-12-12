import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const execFileAsync = promisify(execFile)
const credentialsPath = new URL('../../tmp/browser-qa/credentials.json', import.meta.url)

test('T48-01 Verein erfasst Teilzahlung und Mitglied prüft den Beitragsnachweis auf zwei Geräten', async ({ browser, baseURL, request }, testInfo) => {
    test.setTimeout(120_000)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')

    const { stdout } = await test.step('Synthetische Vereins- und Anmeldekonten vorbereiten', () =>
        execFileAsync(process.execPath, ['scripts/browser-qa.mjs', 'seed-pdf-qa-billing'], { timeout: 20_000 }))
    const fixtureLine = stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_BILLING='))
    expect(fixtureLine).toBeTruthy()
    const fixture = JSON.parse(fixtureLine.slice('BROWSER_QA_BILLING='.length))
    const { password } = JSON.parse(await readFile(credentialsPath, 'utf8'))
    const origin = new URL(baseURL).origin
    const contexts = []
    const title = 'T48-01 Synthetischer Mitgliedsbeitrag'
    const financePath = `/club-memberships?club_id=${fixture.club_id}&tab=invoices&locale=de`
    const billingPath = '/settings?tab=billing&locale=de'
    const project = testInfo.project.use

    async function login(email, secondDevice = false) {
        const mobile = secondDevice ? !project.isMobile : Boolean(project.isMobile)
        const viewport = secondDevice ? (mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 }) : project.viewport
        const context = await browser.newContext({
            baseURL, viewport, isMobile: mobile, hasTouch: secondDevice ? mobile : Boolean(project.hasTouch),
            locale: 'de-DE', serviceWorkers: 'block',
        })
        contexts.push(context)
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const page = await context.newPage()
        page.setDefaultTimeout(13_000)
        page.setDefaultNavigationTimeout(25_000)
        await page.goto('/login?locale=de', { waitUntil: 'domcontentloaded' })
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

    async function postWebForm(page, path, data) {
        const context = page.context()
        const csrf = (await context.cookies(origin)).find(cookie => cookie.name === 'XSRF-TOKEN')
        expect(csrf).toBeTruthy()
        return context.request.post(path, {
            data,
            maxRedirects: 0,
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value), Referer: page.url() },
        })
    }

    const pageProps = async page => JSON.parse(await page.locator('#app').getAttribute('data-page')).props
    const invoiceRow = page => page.getByRole('row').filter({ has: page.getByText(title, { exact: true }) })

    try {
        const owner = await login(fixture.owner_email)
        await owner.goto(financePath, { waitUntil: 'domcontentloaded' })
        const create = await postWebForm(owner, `/clubs/${fixture.club_id}/membership/${fixture.member_id}/invoices`, {
            title, amount: '80.00', due_date: new Date(Date.now() + 7 * 86400_000).toISOString().slice(0, 10),
        })
        expect(create.status(), 'Der Vereinsinhaber legt genau eine synthetische 80-Euro-Rechnung an.').toBe(302)

        const member = await login(fixture.member_email)
        await member.goto(billingPath, { waitUntil: 'domcontentloaded' })
        await expect(invoiceRow(member)).toContainText(/80,00\s*€/)
        const before = (await pageProps(member)).billingHistory
        expect(before.invoices).toHaveLength(1)
        const invoice = before.invoices[0]
        expect(invoice).toMatchObject({ title, outstanding_amount: '80.00' })

        const finance = await login(fixture.finance_email)
        await finance.goto(financePath, { waitUntil: 'domcontentloaded' })
        const payment = await postWebForm(finance, `/membership-invoices/${invoice.id}/payments`, {
            amount: '10.00', method: 'cash', partial_payment: true,
        })
        expect(payment.status(), 'Die eigene Finanzrolle erfasst die Teilzahlung.').toBe(302)
        await finance.reload({ waitUntil: 'domcontentloaded' })
        await expect(invoiceRow(finance)).toContainText(/Restbetrag:\s*70,00\s*€/)
        const club = (await pageProps(finance)).clubs.find(item => item.id === fixture.club_id)
        expect(club.invoices).toHaveLength(1)
        expect(club.invoice_summary.open_amount).toBe(70)

        const secondDevice = await login(fixture.member_email, true)
        await member.reload({ waitUntil: 'domcontentloaded' })
        await secondDevice.goto(billingPath, { waitUntil: 'domcontentloaded' })
        expect(member.viewportSize().width).not.toBe(secondDevice.viewportSize().width)
        for (const [label, key, device] of [['Erstes Gerät', 'first', member], ['Zweites Gerät', 'second', secondDevice]]) {
            await expect(invoiceRow(device)).toBeVisible()
            await expect(invoiceRow(device)).toContainText(fixture.club_name)
            await expect(invoiceRow(device)).toContainText(/80,00\s*€/)
            await expect(device.getByText(/^70,00\s*€$/)).toBeVisible()
            const payments = device.getByRole('heading', { name: 'Zahlungshistorie', exact: true }).locator('..')
            const paymentRow = payments.getByRole('row').filter({ hasText: invoice.number })
            await expect(paymentRow).toContainText(/10,00\s*€/)
            const history = (await pageProps(device)).billingHistory
            expect(history.invoices).toHaveLength(1)
            expect(history.invoices[0]).toMatchObject({ id: invoice.id, outstanding_amount: '70.00' })
            expect(history.summary.open_amount).toBe(70)

            await device.getByText(/^70,00\s*€$/).scrollIntoViewIfNeeded()
            const screenshot = testInfo.outputPath(`${key}-device-balance.png`)
            await device.screenshot({ path: screenshot, animations: 'disabled' })
            await testInfo.attach(`${label}, 70 Euro offen`, { path: screenshot, contentType: 'image/png' })

            await invoiceRow(device).getByRole('button', { name: 'Bankdaten', exact: true }).click()
            const transfer = device.getByRole('heading', { name: 'Per Überweisung zahlen', exact: true }).locator('xpath=../../..')
            const transferAmount = transfer.getByText('Betrag', { exact: true }).locator('..').locator('dd')
            await expect(transferAmount).toHaveText(/^70,00\s*€$/)
            await expect(transfer.getByText('QA Synthetisches Testkonto', { exact: true })).toBeVisible()
            const transferScreenshot = testInfo.outputPath(`${key}-device-transfer.png`)
            await device.screenshot({ path: transferScreenshot, animations: 'disabled' })
            await testInfo.attach(`${label}, Überweisung über den offenen Betrag`, { path: transferScreenshot, contentType: 'image/png' })
            await transfer.getByRole('button', { name: 'Schließen', exact: true }).click()
        }
    } finally {
        await Promise.allSettled(contexts.map(context => context.close()))
    }
})
