import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ financeFixture: ['browser-qa', { option: true }] })

async function signIn(page, baseURL, email, password, path) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(email)
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(new URL(path, baseURL).href, { timeout: 20000 })
}

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const row = (page, title) => page.getByRole('row').filter({ has: page.getByText(title, { exact: true }) })
const billing = '/settings?locale=de&tab=billing'
const workspace = (club, tab) => '/club-memberships?club_id=' + club.club_id + '&tab=' + tab
const api = club => '/api/v1/clubs/' + club.club_id
const memberHistory = async page => JSON.parse(await page.locator('#app').getAttribute('data-page')).props.billingHistory

async function prepare(request, baseURL, directory) {
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    expect(['browser-qa', 'qa14-finance']).toContain(directory)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = directory === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa14-finance/isolated.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-pdf-qa-billing'], { timeout: 20000 })
    const club = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_BILLING=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + directory + '/credentials.json', import.meta.url), 'utf8'))
    return { club, password }
}

async function submit(page, element, url, status = 200, twice = false) {
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === url)
    if (twice) await element.dblclick()
    else await element.click()
    const result = await accepted
    expect(result.status(), url).toBe(status)
    return result
}

async function issue(page, club, title, weeks = 1) {
    const member = page.getByRole('article').filter({ hasText: club.member_email })
    await button(member, 'Rechnung').click()
    const form = member.locator('form').filter({ has: page.getByLabel('Titel', { exact: true }) })
    await form.getByLabel('Titel', { exact: true }).fill(title)
    await form.getByLabel('Betrag', { exact: true }).fill('80')
    const due = new Date(Date.now() + weeks * 7 * 86400000).toISOString().slice(0, 10)
    await form.getByLabel('Zeitraum von', { exact: true }).fill(due)
    await form.getByLabel('Zeitraum bis', { exact: true }).fill(due)
    await form.getByLabel('Fällig am', { exact: true }).fill(due)
    const url = api(club) + '/members/' + club.member_id + '/invoices'
    const response = await submit(page, button(form, 'Erstellen'), url, 201)
    const invoices = (await response.json()).data.invoices.filter(invoice => invoice.title === title)
    expect(invoices).toHaveLength(1)
    expect(invoices[0].number).toBeTruthy()
    expect(invoices[0]).toMatchObject({ status: 'open', due_date: expect.stringMatching('^' + due) })
    await expect(row(page, title)).toContainText(/80,00\s*€/)
    return invoices[0]
}

async function openPayment(page, invoice, partial) {
    await button(row(page, invoice.title), 'Zahlung erfassen').click()
    const form = page.locator('form').filter({ has: page.locator('#club-invoice-payment-amount') })
    await expect(form).toContainText(invoice.number)
    await form.locator('#club-invoice-payment-method').selectOption('cash')
    if (partial) await form.getByRole('checkbox').check()
    return form
}

async function payment(page, club, invoice, amount = null) {
    const form = await openPayment(page, invoice, amount !== null)
    if (amount) await form.locator('#club-invoice-payment-amount').fill(amount)
    else await expect(form.locator('#club-invoice-payment-amount')).toBeDisabled()
    const url = api(club) + '/membership-invoices/' + invoice.id + '/payments'
    const response = await submit(page, button(form, 'Zahlung erfassen'), url, 200, amount !== null)
    await expect(form).toBeHidden()
    return response.request().postDataJSON()
}

test('T20-01/05/06/08, T42-01 – Rechnung über 80 €, 10 € und 70 € mit Mitglied und Journal', async ({ browser, page, request, baseURL, financeFixture }, testInfo) => {
    test.setTimeout(120000)
    const { club, password } = await prepare(request, baseURL, financeFixture)
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const member = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await signIn(page, baseURL, club.owner_email, password, workspace(club, 'members'))
        const invoice = await issue(page, club, 'QA Jahresbeitrag')
        await signIn(member, baseURL, club.member_email, password, billing)
        await expect(row(member, invoice.title)).toContainText(/80,00\s*€/)
        await expect(row(member, invoice.title)).toHaveCount(1)

        const data = await payment(page, club, invoice, '10')
        await expect(row(page, invoice.title)).toContainText(/Restbetrag:\s*70,00\s*€/)
        const url = api(club) + '/membership-invoices/' + invoice.id + '/payments'
        expect(data.idempotency_key).toBeTruthy()
        expect(await page.evaluate(async ({ url, data }) => (await window.axios.post(url, data)).status, { url, data })).toBe(200)
        await member.reload()
        await expect(row(member, invoice.title)).toBeVisible()
        const partial = await memberHistory(member)
        expect(partial.summary.open_amount).toBe(70)
        expect(partial.payments).toHaveLength(1)
        await expect(member.getByText(/^70,00\s*€$/)).toBeVisible()
        await expect(row(member, invoice.title)).toContainText(/Restbetrag:\s*70,00\s*€/)

        await payment(page, club, invoice)
        await expect(button(row(page, invoice.title), 'Zahlung erfassen')).toHaveCount(0)
        await member.reload()
        await expect(row(member, invoice.title)).toContainText(/Bezahlt/i)
        const paid = await memberHistory(member)
        expect(paid.summary.open_amount).toBe(0)
        expect(paid.payments).toHaveLength(2)
        await page.goto(workspace(club, 'payments'))
        const entries = page.getByRole('row').filter({ hasText: invoice.number })
        await expect(entries).toHaveCount(2)
        await expect(entries.filter({ hasText: /10,00\s*€/ })).toHaveCount(1)
        await expect(entries.filter({ hasText: /70,00\s*€/ })).toHaveCount(1)
    } finally {
        await member.close()
    }
})

async function verifyInvalidPayment(page, form, url, amount, paid_at, field) {
    await form.locator('#club-invoice-payment-amount').fill(amount)
    await form.locator('#club-invoice-payment-date').fill(paid_at)
    const input = form.locator(field === 'amount' ? '#club-invoice-payment-amount' : '#club-invoice-payment-date')
    await button(form, 'Zahlung erfassen').click()
    expect(await input.evaluate(control => !control.validity.valid)).toBe(true)
    await expect(form).toBeVisible()
    const result = await page.evaluate(async ({ url, amount, paid_at }) => {
        const response = await window.axios.post(url, {
            amount, paid_at, method: 'cash', partial_payment: true,
        }, { validateStatus: () => true })
        return { status: response.status, fields: Object.keys(response.data.errors || {}) }
    }, { url, amount, paid_at })
    expect(result).toEqual({ status: 422, fields: [field] })
}

async function compareInvoiceReceipts(page, invoice, other) {
    for (const [selected, expected] of [[other, /80,00\s*€/], [invoice, /0,01\s*€/]]) {
        await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
        const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
        const query = search.getByRole('searchbox')
        await query.fill('QA Mitgliedsbeitrag')
        for (const item of [invoice, other]) {
            const number = search.getByText(item.number, { exact: true })
            await expect(number).toBeVisible()
            expect(await number.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
        }
        await query.clear()
        await expect(search.getByRole('option')).toHaveCount(0)
        await query.fill(selected.number)
        const result = search.getByText(selected.number, { exact: true })
        await expect(result).toBeVisible()
        await expect(search.getByRole('option')).toHaveCount(1)
        await result.click()
        await expect(page).toHaveURL(url => url.searchParams.get('invoice_id') === String(selected.id))
        const receipt = page.getByRole('dialog').filter({ has: page.getByText('Rechnungsnummer', { exact: true }) })
        await expect(receipt).toContainText(selected.number)
        const recipient = selected.member?.name || selected.user.name
        await expect(receipt.getByText(recipient, { exact: true })).toBeVisible()
        await expect(receipt.getByText('Rechnungsbetrag', { exact: true }).locator('..')).toContainText(/80,00\s*€/)
        await expect(receipt.getByText('Restbetrag', { exact: true }).locator('..')).toContainText(expected)
        await button(receipt, 'Schließen').click()
        await expect(receipt).toBeHidden()

        const payment = await openPayment(page, selected, false)
        await expect(payment.locator('..')).toContainText(recipient)
        await expect(payment.locator('..')).toContainText(/80,00\s*€/)
        await expect(payment.getByText('Aktuell offen', { exact: true }).locator('..')).toContainText(expected)
        await button(payment, 'Abbrechen').click()
        await expect(payment).toBeHidden()
    }
}

test('T20-04/07, T42-02 – ungültige Beträge, Datum und ein Cent Rest bei zwei Rechnungen', async ({ browser, page, request, baseURL, financeFixture }, testInfo) => {
    test.setTimeout(120000)
    const { club, password } = await prepare(request, baseURL, financeFixture)
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const member = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await signIn(page, baseURL, club.owner_email, password, workspace(club, 'members'))
        const invoice = await issue(page, club, 'QA Mitgliedsbeitrag A')
        await page.goto(workspace(club, 'members'))
        const other = await issue(page, club, 'QA Mitgliedsbeitrag B', 2)
        expect(other.number).not.toBe(invoice.number)
        for (const candidate of [invoice, other]) {
            expect(candidate.member?.id ?? candidate.user_id).toBe(club.member_id)
            await expect(row(page, candidate.title)).toContainText(candidate.number)
            await expect(row(page, candidate.title)).toContainText(/QA mitglied/)
            await expect(row(page, candidate.title)).toContainText(/80,00\s*€/)
        }
        await signIn(member, baseURL, club.member_email, password, billing)
        const form = await openPayment(page, invoice, true)
        const url = api(club) + '/membership-invoices/' + invoice.id + '/payments'
        const date = form.locator('#club-invoice-payment-date')
        const today = await date.inputValue()
        const future = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10)
        for (const amount of ['80.01', '10.123', '0', '-1']) {
            await verifyInvalidPayment(page, form, url, amount, today, 'amount')
        }
        await verifyInvalidPayment(page, form, url, '10', future, 'paid_at')
        await member.reload()
        const before = await memberHistory(member)
        expect(before.summary.open_amount).toBe(160)
        expect(before.payments).toHaveLength(0)
        await date.fill(today)
        await form.locator('#club-invoice-payment-amount').fill('79.99')
        await expect(form).toContainText(/0,01\s*€/)
        await submit(page, button(form, 'Zahlung erfassen'), url)
        await expect(row(page, invoice.title)).toContainText(/Restbetrag:\s*0,01\s*€/)
        await member.reload()
        await expect(row(member, invoice.title)).toContainText(/Restbetrag:\s*0,01\s*€/)
        await expect(row(member, other.title)).not.toContainText('Restbetrag')
        const after = await memberHistory(member)
        expect(after.summary.open_amount).toBe(80.01)
        expect(after.payments).toHaveLength(1)
        expect(after.invoices.find(item => item.id === other.id).outstanding_amount).toBe('80.00')
        await compareInvoiceReceipts(page, invoice, other)
        await button(row(member, invoice.title), 'Bankdaten').click()
        const transfer = member.getByRole('heading', { name: 'Per Überweisung zahlen' }).locator('xpath=../../..')
        await expect(transfer.getByText('Betrag', { exact: true }).locator('..').locator('dd')).toHaveText(/^0,01\s*€$/)
    } finally {
        await member.close()
    }
})

async function account(page, club, name) {
    return page.evaluate(async ({ url, name }) => {
        const response = await window.axios.post(url, {
            name, type: 'bank', opening_cents: 0, opened_on: new Date().toISOString().slice(0, 10),
        })
        return response.data.data.id
    }, { url: api(club) + '/money-accounts', name })
}

async function preview(page, club, bankId, csv, mapping = false) {
    await button(page, 'Bank-CSV importieren').click()
    const file = page.locator('#bank-import-file')
    const form = page.locator('form').filter({ has: file })
    await form.getByLabel('Bankkonto').selectOption(String(bankId))
    await file.setInputFiles({ name: 'synthetisch.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) })
    const check = () => submit(page, button(form, 'Vorschau prüfen'), api(club) + '/bank-transactions/preview')
    if (mapping) {
        expect((await (await check()).json()).data.needs_mapping).toBe(true)
        await form.getByLabel('Buchungsdatum').selectOption('0')
        await form.getByLabel('Eingegangener Betrag').selectOption('1')
        await form.getByLabel('Verwendungszweck').selectOption('2')
    }
    const response = await check()
    return { form, data: (await response.json()).data }
}

test('T21-03/04 – Bankspalten zuordnen, Vorschau abbrechen, Buchung bestätigen und Wiederholung blockieren', async ({ page, request, baseURL, financeFixture }) => {
    test.setTimeout(120000)
    const { club, password } = await prepare(request, baseURL, financeFixture)
    await signIn(page, baseURL, club.owner_email, password, workspace(club, 'members'))
    const invoice = await issue(page, club, 'QA Bankbeitrag')
    const first = await account(page, club, 'QA Bank 1')
    const second = await account(page, club, 'QA Bank 2')
    await page.goto(workspace(club, 'payments'))
    const today = new Date().toISOString().slice(0, 10)
    const reference = today + ';80,00;' + invoice.number
    const uncertain = today + ';12,34;Ohne Referenz'
    const review = await preview(page, club, second, ['Tag;Summe;Grund', reference, uncertain].join('\n'), true)
    expect(review.data.stats).toMatchObject({ total: 2, matched: 1, conflict: 1 })
    expect(review.data.rows[1].invoice).toBeNull()
    await expect(review.form).toContainText(invoice.number)
    await expect(review.form).toContainText(review.data.rows[1].reason)
    await button(review.form, 'Abbrechen').click()
    await page.reload()
    const snapshot = async () => JSON.parse(await page.locator('#app').getAttribute('data-page')).props.clubs.find(item => item.id === club.club_id)
    const before = await snapshot()
    expect(before.bank_transactions).toHaveLength(0)
    expect(before.payments).toHaveLength(0)
    expect(before.invoice_summary.open_amount).toBe(80)

    const csv = ['Datum;Betrag;Verwendungszweck', reference, reference].join('\n')
    const checked = await preview(page, club, second, csv)
    expect(checked.data.stats).toMatchObject({ total: 2, matched: 1, duplicates: 1, importable: 1 })
    expect(checked.data.rows[0].invoice.id).toBe(invoice.id)
    await expect(checked.form).toContainText(checked.data.rows[1].reason)
    const imported = await submit(page, button(checked.form, 'Import starten'), api(club) + '/bank-transactions/import', 201)
    const proposal = (await imported.json()).data
    expect(proposal.bank_transactions).toHaveLength(1)
    expect(proposal.payments).toHaveLength(0)
    expect(proposal.invoice_summary.open_amount).toBe(80)
    const transaction = proposal.bank_transactions[0]
    expect(transaction).toMatchObject({ status: 'suggested', invoice: { id: invoice.id } })
    const entry = page.getByRole('row').filter({ hasText: invoice.number }).filter({ hasText: 'Vorschlag' })
    await submit(page, button(entry, 'Bestätigen'), api(club) + '/bank-transactions/' + transaction.id + '/confirm')
    await page.reload()
    const repeated = await preview(page, club, second, csv)
    expect(repeated.data.stats).toMatchObject({ duplicates: 2, importable: 0 })
    await expect(button(repeated.form, 'Import starten')).toBeDisabled()
    await button(repeated.form, 'Abbrechen').click()
    const paid = await snapshot()
    expect(paid.payments).toHaveLength(1)
    expect(paid.invoice_summary.open_amount).toBe(0)
    expect(paid.bank_transactions).toHaveLength(1)
    expect(paid.bank_transactions[0].status).toBe('matched')
    const accounts = await page.evaluate(async url => (await window.axios.get(url)).data.data.accounts, api(club) + '/finance-workspace')
    expect(accounts.find(item => item.id === first).balance_cents).toBe(0)
    expect(accounts.find(item => item.id === second).balance_cents).toBe(8000)
})

test('T20-05 – Bankkonto bei direktem Einstieg in die Rechnungen wählen', async ({ page, request, baseURL, financeFixture }) => {
    test.setTimeout(90000)
    const { club, password } = await prepare(request, baseURL, financeFixture)
    await signIn(page, baseURL, club.owner_email, password, workspace(club, 'members'))
    const invoice = await issue(page, club, 'QA Kontozuordnung')
    const first = await account(page, club, 'QA Giro 1')
    const second = await account(page, club, 'QA Giro 2')
    await page.goto(workspace(club, 'invoices'))
    await page.route('**' + api(club) + '/finance-workspace', route => route.abort(), { times: 1 })
    await button(row(page, invoice.title), 'Zahlung erfassen').click()
    const form = page.locator('form').filter({ has: page.locator('#club-invoice-payment-amount') })
    await expect(form.getByRole('alert')).toContainText('Konten konnten nicht geladen werden.')
    await expect(button(form, 'Zahlung erfassen')).toBeDisabled()
    await button(form, 'Erneut versuchen').click()
    const bank = form.getByLabel('Kasse / Konto')
    await expect(bank).toContainText('QA Giro 2')
    await form.locator('#club-invoice-payment-method').selectOption('cash')
    await expect(bank).not.toContainText('QA Giro 2')
    await form.locator('#club-invoice-payment-method').selectOption('bank_transfer')
    await bank.selectOption(String(second))
    await submit(page, button(form, 'Zahlung erfassen'), api(club) + '/membership-invoices/' + invoice.id + '/payments')
    await expect(form).toBeHidden()
    await page.reload()
    await expect(row(page, invoice.title)).toContainText(/Bezahlt/i)
    const accounts = await page.evaluate(async url => (await window.axios.get(url)).data.data.accounts, api(club) + '/finance-workspace')
    expect(accounts.find(item => item.id === first).balance_cents).toBe(0)
    expect(accounts.find(item => item.id === second).balance_cents).toBe(8000)
})

test('T20-11/13 – eigener Rechnungsbeleg, zweites Mitglied und verweigerte Zahlungsaktionen', async ({ browser, page, request, baseURL, financeFixture }, testInfo) => {
    test.setTimeout(120000)
    const { club, password } = await prepare(request, baseURL, financeFixture)
    const { club: other } = await prepare(request, baseURL, financeFixture)
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    const device = () => browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    const member = await device()
    const foreign = await device()
    try {
        await signIn(page, baseURL, club.owner_email, password, workspace(club, 'members'))
        const invoice = await issue(page, club, 'QA Beitragsbeleg')
        await payment(page, club, invoice, '10')
        await signIn(member, baseURL, club.member_email, password, billing)
        const own = row(member, invoice.title)
        await expect(own).toContainText(invoice.number)
        const link = own.getByRole('link', { name: 'PDF' })
        const path = new URL(await link.getAttribute('href'), baseURL)
        expect(path.origin).toBe(new URL(baseURL).origin)
        const [download] = await Promise.all([member.waitForEvent('download'), link.click()])
        const pdf = await readFile(await download.path(), 'latin1')
        expect(pdf.startsWith('%PDF-')).toBe(true)
        const date = invoice.due_date.slice(0, 10).split('-').reverse().join('.')
        for (const text of [club.member_email, invoice.number, invoice.title, date + ' - ' + date, '80,00 EUR', '10,00 EUR', '70,00 EUR']) {
            expect(pdf.includes(text), text).toBe(true)
        }
        await signIn(foreign, baseURL, other.member_email, password, billing)
        await expect(foreign.getByRole('heading', { name: 'Zahlungshistorie', exact: true })).toBeVisible()
        await expect(row(foreign, invoice.title)).toHaveCount(0)
        const denied = await foreign.request.get(path.href, { maxRedirects: 0 })
        expect(denied.status()).toBe(404)
        for (const user of [member, foreign]) {
            await expect(button(user, 'Zahlung erfassen')).toHaveCount(0)
            const status = await user.evaluate(async url => {
                const response = await window.axios.post(url, {
                    amount: '10.00', method: 'cash', partial_payment: true,
                }, { validateStatus: () => true })
                return response.status
            }, api(club) + '/membership-invoices/' + invoice.id + '/payments')
            expect([403, 404]).toContain(status)
        }
        await member.reload()
        await expect(row(member, invoice.title)).toContainText(/Restbetrag:\s*70,00\s*€/)
        expect((await memberHistory(member)).payments).toHaveLength(1)
    } finally {
        await Promise.all([member.close(), foreign.close()])
    }
})
