import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { login } from './bridge-session.mjs'

const run = promisify(execFile)
const button = (root, name) => root.getByRole('button', { name, exact: true })
const noOverflow = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

async function setup({ page, baseURL, request }) {
    test.setTimeout(155_000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-sepa'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_SEPA='))
    const data = JSON.parse(line.slice('BROWSER_QA_SEPA='.length))
    page.setDefaultTimeout(9_000)
    await login(page, baseURL, data.owner)
    return data
}

async function memberInvoices(page) {
    return page.evaluate(async () => {
        const invoices = []
        let last = 1
        for (let current = 1; current <= last; current++) {
            const response = await window.axios.get('/api/v1/billing/invoices', {params: {per_page:50, page:current}})
            last = response.data.last_page
            invoices.push(...response.data.data)
        }
        return invoices
    })
}

async function second(browser, page, baseURL, email) {
    const session = await browser.newContext({ baseURL, viewport: page.viewportSize() })
    const tab = await session.newPage()
    tab.setDefaultTimeout(9_000)
    await login(tab, baseURL, email)
    return tab
}

const batches = page => page.locator('section[aria-busy]').filter({has:page.getByRole('heading', { name:'Lastschriftläufe', exact:true })})
const lookup = (page, ref) => batches(page).locator('article').filter({ hasText: ref })
const action = async (page, path, click) => {
    const response = page.waitForResponse(r => r.url().endsWith(path) && r.request().method() === 'POST')
    await click.click()
    const result = await response
    expect(result.status(), path).toBeLessThan(300)
    return (await result.json()).data
}
const load = async (page, data) => {
    await page.goto('/club-memberships?club_id=' + data.club + '&tab=exports')
    await button(page, 'Lastschriftläufe öffnen').click()
    const target = lookup(page, data.history.reference)
    await expect(target).toContainText(data.history.invoice)
    return target
}

async function settled(page, data) {
    const batch = await load(page, data)
    const name = 'Zahlungseingang bestätigen'
    await button(batch, name).click()
    const form = batch.locator('form').filter({has:button(page, name)})
    await form.getByLabel('Buchungsdatum laut Bank').fill(data.previous)
    await form.getByLabel('Eindeutige Bank-Buchungsreferenz').fill('GUT-' + data.history.invoice)
    await form.locator('select').selectOption('new')
    await form.getByRole('checkbox').check()
    const result = await action(page, '/settle', button(form, name))
    expect(result.status).toBe('settled')
    await expect(batch).toContainText('Zahlungseingang bestätigt')
    return batch
}

const previousReturn = (data, overrides = {}) => ({
    end_to_end_id:data.history.invoice, booking_date:data.today, amount:'-80,00', currency:'EUR',
    reference:('BANK-' + data.history.invoice).padEnd(155, 'A'), reason:'MS03', ...overrides,
})
async function preview(page, batch, values) {
    const area = batch.locator('details').filter({has:page.locator('input[type=file]')})
    if (!(await area.locator('input[type=file]').isVisible())) await area.locator('summary').click()
    const csv = [Object.keys(values).join(';'), Object.values(values).join(';'), ''].join('\n')
    await area.locator('input[type=file]').setInputFiles({name:'rueckgabe.csv', mimeType:'text/csv', buffer:Buffer.from(csv)})
    const report = await action(page, '/returns/preview', button(area, 'Vorschau prüfen'))
    await expect(area).toContainText(values.reference.toUpperCase())
    await expect(button(area,'Rückgaben importieren')).toBeDisabled()
    return {area, report}
}

test('T21-11 T42-03 T42-04 Rückgabe eines Teileinzugs prüfen, zuordnen und einmal buchen', async ({page, baseURL, request, browser}) => {
    const data = await setup({page, baseURL, request})
    const batch = await settled(page, data)
    for (const change of [{amount:'-81,00'}, {booking_date:data.next}, {end_to_end_id:data.invoice}]) {
        const { area, report } = await preview(page, batch, previousReturn(data, change))
        expect(report.can_import).toBe(false)
        expect(report.rows[0].errors.length).toBeGreaterThan(0)
        await expect(area).toContainText('Bitte korrigieren')
    }
    const { area, report } = await preview(page, batch, previousReturn(data))
    expect(report.rows[0]).toMatchObject({
        status:'ready', amount_cents:-8000, has_linked_receipt:true, invoice_status:'paid',
        received_cents:10000, outstanding_cents:0, outstanding_after_return_cents:8000,
    })
    await expect(area).toContainText(/Restbetrag nach Rückgabe: 80,00/)
    await noOverflow(page)
    await area.getByRole('checkbox').check()
    const result = await action(page,'/returns/import',button(area,'Rückgaben importieren'))
    expect(result.imported).toBe(1)
    await expect(batch).toContainText('Rückgabe erfasst')
    const repeat = await preview(page,batch,previousReturn(data))
    expect(repeat.report.rows[0].status).toBe('already_returned')
    await expect(repeat.area).toContainText('Bereits erfasst')
    await expect(button(batch,'Erneuten Einzug freigeben')).toBeDisabled()
    const member = await second(browser,page,baseURL,data.member)
    try {
        const invoices = await memberInvoices(member)
        expect(invoices.find(entry => entry.id === data.history.invoiceId).outstanding_amount).toBe('80.00')
    } finally { await member.context().close() }
})

async function download(page, row, name) {
    const requested = page.waitForEvent('download')
    await button(row, name).click()
    const file = await requested
    expect(file.suggestedFilename()).toMatch(/\.xml$/)
    const parts = []
    for await (const chunk of await file.createReadStream()) parts.push(chunk)
    return Buffer.concat(parts).toString('utf8')
}

test('T21-09 T21-10 T21-12 Zwei Konten prüfen, bestätigen, exportieren und stornieren', async ({page, baseURL, request, browser}) => {
    const data = await setup({page, baseURL, request})
    await load(page, data)
    const panel = batches(page)
    const select = panel.getByRole('checkbox', {name:new RegExp(data.invoice)})
    await panel.getByLabel('Einzugsdatum', {exact:true}).fill(data.today)
    await expect(select).toHaveCount(0)
    await panel.getByLabel('Einzugsdatum', {exact:true}).fill(data.next)
    const more = button(panel,'Weitere Rechnungen laden')
    await expect(select).toHaveCount(0)
    await more.click()
    await select.check()
    const start = () => action(page,'/sepa-batches',button(panel,'Lauf vorbereiten'))
    const draft = await start()
    const pending = lookup(page,draft.reference)
    await expect(pending).toContainText('Entwurf')
    await expect(button(pending,'Freigeben')).toHaveCount(0)
    await expect(select).toHaveCount(0)
    await pending.getByLabel('Grund für Stornierung').fill('Termin geändert')
    await expect(button(pending,'Lauf stornieren')).toBeDisabled()
    await pending.getByLabel('Ich bestätige die Stornierung').check()
    await action(page,'/cancel',button(pending,'Lauf stornieren'))
    await expect(pending).toContainText('Storniert')
    await expect(button(pending,'Bankdatei herunterladen')).toHaveCount(0)
    await more.click()
    await select.check()
    const created = await start()
    expect(created.id).not.toBe(draft.id)
    expect(created.total_cents).toBe(10000)
    const finance = await second(browser,page,baseURL,data.reviewer)
    try {
        await load(finance, data)
        const row = lookup(finance,created.reference)
        await expect(button(row,'Freigeben')).toBeDisabled()
        await row.locator('input[type=checkbox]').first().check()
        await action(finance,'/approve',button(row,'Freigeben'))
        await expect(row).toContainText('Freigegeben')
        await action(finance,'/notices',button(row,'Vorabinformationen vorbereiten'))
        await row.locator('summary').filter({hasText:'Nachrichten prüfen'}).click()
        await expect(row).toContainText(data.member)
        await expect(row).toContainText('Vorbereitet')
        await expect(button(row,'Vorabinformationen senden')).toBeDisabled()
        await expect(button(row,'Bankdatei herunterladen')).toHaveCount(0)
        await noOverflow(finance)
        await row.getByLabel('Versendet am').fill(data.today)
        await row.getByLabel('Versandweg').selectOption('letter')
        await row.getByLabel('Versandnachweis / Ablagereferenz').fill('QA Ablage')
        const notice = row.locator('form').filter({has:button(finance,'Versand dokumentieren')})
        await notice.getByRole('checkbox').check()
        await action(finance,'/notice',button(notice,'Versand dokumentieren'))
        const xml = await download(finance,row,'Bankdatei herunterladen')
        expect(xml).toContain('<NbOfTxs>1</NbOfTxs>')
        expect(xml).toContain('<CtrlSum>100.00</CtrlSum>')
        expect(xml).toContain('<EndToEndId>' + data.invoice + '</EndToEndId>')
        expect(xml).not.toContain(data.history.invoice)
        await expect(row).toContainText('Exportiert')
        expect(await download(finance,row,'Dieselbe Bankdatei erneut herunterladen')).toBe(xml)
        await expect(button(row,'Lauf stornieren')).toHaveCount(0)
        await expect(batches(finance).getByRole('checkbox',{name:new RegExp(data.invoice)})).toHaveCount(0)
    } finally { await finance.context().close() }
})

const formWith = (root, page, name) => root.locator('form').filter({has:button(page,name)})
async function sendForm(tab, form, endpoint) {
    for (const input of await form.getByRole('checkbox').all()) await input.check()
    return action(tab,endpoint,form.locator('button[type=submit]'))
}

test('T21-13 T21-14 T21-15 T42-05 Bankgebühr korrigieren, getrennt freigeben und stornieren', async ({page, baseURL, request, browser}) => {
    const data = await setup({page, baseURL, request})
    const row = await settled(page, data)
    await button(row, 'Rückgabe erfassen').click()
    const bank = formWith(row,page,'Rückgabe erfassen')
    await bank.getByLabel('Buchungsdatum laut Bank').fill(data.today)
    await bank.getByLabel('Eindeutige Bank-Buchungsreferenz').fill('RET-' + data.history.invoice)
    await bank.getByLabel('Rückgabegrund laut Bank').fill('MS03')
    await bank.getByLabel('Bankgebühr (EUR)').fill('3.50')
    await sendForm(page,bank,'/return')

    await row.locator('summary').filter({hasText:'Bankgebühr buchen'}).click()
    const fee = formWith(row,page,'Ausgabe buchen')
    await fee.locator('select').selectOption('new')
    await fee.getByLabel('Gebühr in EUR').fill('3,50')
    await fee.getByLabel('Buchungsdatum').fill(data.today)
    await fee.getByLabel('Bankreferenz').fill(('GEB-' + data.history.invoice).padEnd(120, '1'))
    await noOverflow(page)
    await sendForm(page,fee,'/fee')
    await row.locator('summary').filter({hasText:'Gebühr korrigieren oder stornieren'}).click()
    const correction = formWith(row,page,'Korrektur buchen')
    await correction.getByLabel('Neuer Gesamtbetrag in EUR').fill('2,00')
    await correction.getByLabel('Korrekturdatum').fill(data.today)
    await correction.getByLabel('Eigene Buchungsreferenz').fill('KOR-' + data.history.invoice)
    await correction.getByLabel('Begründung',{exact:true}).fill('Bank hat korrigiert')
    const entry = await sendForm(page,correction,'/fee-corrections')
    expect(entry).toMatchObject({previous_amount_cents:350, amount_cents:200})
    await row.locator('summary').filter({hasText:'Korrekturhistorie'}).click()
    await expect(row).toContainText('Bank hat korrigiert')
    await button(row, 'Vorschlag erstellen').click()
    const proposal = formWith(row,page,'Vorschlag erstellen')
    await proposal.getByLabel('Vorgeschlagener Betrag in EUR').fill('2,00')
    await proposal.getByLabel('Fälligkeit').fill(data.next)
    await proposal.getByLabel('Grundlage für die Prüfung').fill('Testvereinbarung')
    await proposal.getByLabel('Begründung',{exact:true}).fill('Geprüfte Testgebühr')
    const draft = await sendForm(page,proposal,'/fee-recharges')
    expect(draft.status).toBe('draft')
    await expect(row).toContainText('Geprüfte Testgebühr')
    await expect(button(row,'Weiterbelastung freigeben')).toHaveCount(0)
    const member = await second(browser,page,baseURL,data.member)
    const invoices = () => memberInvoices(member)
    const finance = await second(browser,page,baseURL,data.reviewer)
    try {
        const before = await invoices()
        expect(before).toHaveLength(62)
        expect(before.map(i => i.id)).toEqual(expect.arrayContaining([data.invoiceId, data.history.invoiceId]))
        const other = await load(finance,data)
        await button(other,'Weiterbelastung freigeben').click()
        const approval = formWith(other,finance,'Weiterbelastung freigeben')
        await approval.getByLabel('Buchhaltungskonto der Weiterbelastung').fill('4990')
        const approved = await sendForm(finance,approval,'/fee-recharges/' + draft.id + '/approve')
        expect(approved.status).toBe('approved')
        const bills = await invoices()
        expect(bills.filter(i => !before.some(old => old.id === i.id)).map(i => i.id)).toEqual([approved.invoice_id])
        expect(bills).toHaveLength(before.length + 1)
        expect(bills.find(i=>i.id===approved.invoice_id).outstanding_amount).toBe('2.00')
        expect(bills.find(i=>i.id===data.history.invoiceId).outstanding_amount).toBe('80.00')
        await button(other,'Storno beantragen').click()
        const cancel = formWith(other,finance,'Storno beantragen')
        await cancel.getByLabel('Begründung',{exact:true}).fill('Testgebühr zurücknehmen')
        const pending = await sendForm(finance,cancel,'/void-requests')
        expect(pending.status).toBe('pending')
        await expect(button(other,'Storno freigeben')).toHaveCount(0)
        await button(batches(page),'Aktualisieren').click()
        await button(row,'Storno freigeben').click()
        const result = await sendForm(page,formWith(row,page,'Storno freigeben'),'/void-requests/'+pending.id+'/approve')
        expect(result.status).toBe('applied')
        await expect(row).toContainText('Storno ausgeführt')
        expect((await invoices()).find(i=>i.id===data.history.invoiceId).outstanding_amount).toBe('80.00')
        await noOverflow(page)
    } finally {
        await finance.context().close()
        await member.context().close()
    }
})

test('T21-08 T21-16 Vereinskonto validieren und Zahlungen für den gewählten Tag exportieren', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await settled(page, data)
    const field = name => page.locator('#club-export-' + name)
    const iban = field('sepa-iban')
    const save = async (group, element, expected) => {
        const response = page.waitForResponse(r => r.url().endsWith('/' + group + '-settings') && r.request().method() === 'PUT')
        await page.locator('form').filter({ has: element }).locator('button').last().click()
        const result = await response
        expect(result.status()).toBe(expected)
        return result.json()
    }
    await iban.fill('DE03120300000000202051')
    expect((await save('sepa', iban, 422)).errors).toHaveProperty('sepa_iban')
    await page.reload()
    await expect(iban).toHaveValue('DE02120300000000202051')
    await field('sepa-account-holder').fill('QA Handball e.V.')
    await save('sepa', iban, 200)
    await page.reload()
    await expect(field('sepa-account-holder')).toHaveValue('QA Handball e.V.')
    const bank = field('datev-bank-account')
    await field('datev-revenue-account').fill('2125')
    await bank.fill('1320')
    await save('datev', bank, 200)
    await page.reload()
    await expect(bank).toHaveValue('1320')
    await field('from').fill(data.today)
    await field('to').fill(data.previous)
    const link = page.locator('a').filter({hasText: /DATEV-CSV/})
    await expect(link).toHaveAttribute('aria-disabled', 'true')
    await field('from').fill(data.previous)
    await expect(link).toHaveAttribute('aria-disabled', 'false')
    const requested = page.waitForEvent('download')
    await link.click()
    const file = await requested
    expect(file.suggestedFilename()).toMatch(/\.csv$/)
    const parts = []
    for await (const chunk of await file.createReadStream()) parts.push(chunk)
    const csv = Buffer.concat(parts).toString('utf8')
    expect(csv.startsWith('\uFEFF')).toBe(true)
    const rows = csv.trim().split(/\r?\n/)
    expect(rows).toHaveLength(2)
    expect(rows[1]).toContain('80,00;S;EUR;1320;2125;')
    await noOverflow(page)
})

test('T20-09 T20-12 T48-04 Teilzahlung stornieren, Guthaben und Mitgliedsportal abgleichen', async ({browser, page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    const member = await second(browser, page, baseURL, data.member)
    try {
        const invoice = (await memberInvoices(member)).find(i => i.number.startsWith('QA-SPAETER-60-'))
        const path = '/api/v1/clubs/' + data.club + '/membership-invoices/' + invoice.id
        const current = async () => (await memberInvoices(member)).find(i => i.id === invoice.id)
        await page.goto('/club-memberships?club_id=' + data.club + '&tab=invoices')
        const line = page.getByRole('row').filter({ has: button(page, invoice.number) })
        await button(line, 'Zahlung erfassen').click()
        const amount = page.locator('#club-invoice-payment-amount')
        const form = page.locator('form').filter({ has: amount })
        await form.locator('#club-invoice-payment-method').selectOption('cash')
        await form.getByRole('checkbox').check()
        await amount.fill('20')
        await action(page, path + '/payments', button(form, 'Zahlung erfassen'))
        await expect(line).toContainText(/Restbetrag:\s*80,00\s*€/)
        const status = line.locator('select')
        const modal = page.getByRole('dialog').filter({ has: page.locator('input[value="credit"]') })
        await status.selectOption('cancelled')
        await button(modal, 'Abbrechen').click()
        await expect(modal).toBeHidden()
        await expect(status).toHaveValue('open')
        expect((await current()).outstanding_amount).toBe('80.00')
        await status.selectOption('cancelled')
        await expect(modal.locator('input[value="credit"]')).toBeChecked()
        const save = page.waitForResponse(r => r.url().endsWith(path + '/status') && r.request().method() === 'PUT')
        await button(modal, 'Rechnung stornieren').click()
        const response = await save
        expect(response.status()).toBe(200)
        const cancelled = (await response.json()).data.invoices.find(i => i.id === invoice.id)
        expect(cancelled.payments).toMatchObject([{status:'credited', amount:'20.00', counts_toward_balance:false}])
        await page.reload()
        await expect(status).toHaveValue('cancelled')
        await expect(button(line, 'Zahlung erfassen')).toHaveCount(0)
        expect(await current()).toMatchObject({status:'cancelled', outstanding_amount:'0.00'})
        await member.goto('/settings?locale=de&tab=billing')
        const bill = member.getByRole('row').filter({ has: member.getByText(invoice.title, {exact:true}) })
        await expect(bill).toContainText('Storniert')
        await button(line, invoice.number).click()
        const receipt = page.getByRole('dialog').filter({hasText: invoice.number})
        await expect(receipt).toContainText(/Guthaben|Gutgeschrieben/i)
        await expect(receipt).toContainText(/20,00\s*€/)
        const rejected = await page.evaluate(async url => {
            try { return (await window.axios.post(url, {method:'cash', amount:20})).status }
            catch (e) { return e.response.status }
        }, path + '/payments')
        expect(rejected).toBe(422)
        expect((await current()).outstanding_amount).toBe('0.00')
    } finally { await member.context().close() }
})

test('T20-14 Eigene offene Rechnung nach hinterlegtem Austritt im persönlichen Bereich', async ({browser, page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    const former = await second(browser, page, baseURL, data.former)
    try {
        await former.goto('/settings?locale=de&tab=billing')
        const line = former.getByRole('row').filter({ hasText: data.formerBill })
        await expect(line).toContainText(/36,00\s*€/)
        await expect(line).toContainText('Offen')
        await expect(former.getByText(data.history.invoice)).toHaveCount(0)
        expect(await memberInvoices(former)).toMatchObject([{number:data.formerBill, outstanding_amount:'36.00'}])
        const [file] = await Promise.all([
            former.waitForEvent('download'),
            line.getByRole('link', {name:'PDF'}).click(),
        ])
        const parts = []
        for await (const chunk of await file.createReadStream()) parts.push(chunk)
        const pdf = Buffer.concat(parts).toString('latin1')
        expect(pdf.startsWith('%PDF-')).toBe(true)
        expect(pdf).toContain(data.formerBill)
        expect(pdf).toContain('36,00 EUR')
        expect(pdf).not.toContain(data.history.invoice)
        await noOverflow(former)
    } finally { await former.context().close() }
})

test('T21-01 T21-06 Ausgaben und Einnahmen einem Vereinsbudget zuordnen und den Saldo prüfen', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await page.goto('/club-memberships?club_id=' + data.club + '&tab=payments')
    const modal = page.getByRole('dialog')
    const createBudget = async (name, amount, parent) => {
        await button(page, 'Budget anlegen').click()
        await modal.getByLabel('Name',{exact:true}).fill(name)
        await modal.getByLabel('Ausgabenbudget (EUR)').fill(amount)
        await modal.getByLabel('Geplante Einnahmen (EUR)').fill('115,25')
        await modal.getByLabel('Status').selectOption('approved')
        if (parent) {
            await modal.getByLabel('Bereich').selectOption('project')
            await modal.getByLabel('Projektname').fill('Jugendsport')
            await modal.getByLabel('Übergeordnetes Budget').selectOption(String(parent.id))
        }
        const budget = await action(page, '/budgets', button(modal, 'Speichern'))
        expect(budget.approval_status).toBe('approved')
        await expect(modal).toBeHidden()
        return budget
    }
    const parent = await createBudget('Jahresbudget','500,00')
    const project = await createBudget('Sommerfest','120,50',parent)
    expect(project.parent_id).toBe(parent.id)
    const row = page.getByRole('row').filter({ hasText: 'Sommerfest' })
    await expect(row).toContainText(/120,50/)
    const book = async (type, title, amount, category) => {
        await button(page, type + ' buchen').first().click()
        await modal.locator('#club-entry-account').selectOption('cash')
        await modal.getByLabel(/^Budget/).selectOption(String(project.id))
        await modal.locator('#club-entry-title').fill(title)
        await modal.getByLabel('Kategorie',{exact:true}).fill(category)
        await button(modal, category).click()
        await modal.locator('#club-entry-amount').fill(amount)
        await modal.locator('#club-entry-booked-on').fill(data.today)
        await modal.locator('#club-entry-reference').fill('QA-' + type)
        const result = await action(page, '/finance-entries', button(modal, 'Speichern'))
        const entry = result.finance_entries.find(item => item.title === title)
        expect(entry).toMatchObject({account:'cash', reference:'QA-' + type, category, club_budget_id:project.id})
        await expect(modal).toBeHidden()
    }
    await book('Ausgabe', 'Jugendbälle', '25.40', 'Material & Ausrüstung')
    await expect(row).toContainText('95,10')
    await book('Einnahme', 'Förderung', '50.20', 'Zuschüsse & Fördermittel')
    await page.reload()
    await expect(row).toContainText('25,40')
    await expect(row).toContainText('50,20')
    await expect(row).toContainText('95,10')
    await noOverflow(page)
})

test('T21-02 Beleg prüfen, Zuordnung beim Ändern erhalten und Doppelbuchung vermeiden', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await page.goto('/club-memberships?club_id=' + data.club + '&tab=payments')
    const name = data.today + '_Miete_42,50.png'
    const file = {name, mimeType:'image/png', buffer:await page.locator('h2').first().screenshot({type:'png'})}
    const upload = async () => {
        const response = page.waitForResponse(r => r.url().endsWith('/receipt-uploads') && r.request().method() === 'POST')
        await page.getByLabel('Beleg hochladen').setInputFiles(file)
        const result = await response
        expect(result.ok()).toBe(true)
        return (await result.json()).data.receipt_upload
    }
    const modal = page.getByRole('dialog')
    const draft = await upload()
    expect(draft.status).toBe('pending_confirmation')
    await expect(modal).toContainText('Beleg prüfen')
    await expect(modal.locator('#club-entry-amount')).toHaveValue('42.50')
    await button(modal,'Abbrechen').click()
    await expect(page.getByRole('row').filter({hasText:name})).toHaveCount(0)
    expect((await upload()).id).toBe(draft.id)
    await modal.locator('#club-entry-amount').fill('40.25')
    await modal.locator('#club-entry-title').fill('Saalmiete')
    await modal.getByLabel('Kategorie',{exact:true}).fill('Miete')
    await button(modal, 'Miete & Hallenkosten').click()
    const saved = await action(page, '/receipt-uploads/' + draft.id + '/confirm', button(modal,'Beleg buchen'))
    expect(saved.receipt_upload.status).toBe('confirmed')
    const row = page.getByRole('row').filter({hasText:name})
    await expect(row).toContainText('40,25')
    await expect(row).toContainText('Saalmiete')
    await row.getByRole('button',{name:/Bearbeiten/}).click()
    await modal.locator('#club-entry-title').fill('Saalmiete Dezember')
    await button(modal,'Speichern').click()
    await expect(row).toContainText('Saalmiete Dezember')
    await page.reload()
    await expect(row).toContainText('Saalmiete Dezember')
    expect((await upload()).finance_entry_id).toBe(saved.receipt_upload.finance_entry_id)
    await expect(page.getByText(/Dieser Beleg wurde bereits gebucht/)).toBeVisible()
    await expect(row).toHaveCount(1)
    await expect(modal).toHaveCount(0)
    await noOverflow(page)
})
