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
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', 'seed-funds'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_FUNDS='))
    const data = JSON.parse(line.slice('BROWSER_QA_FUNDS='.length))
    page.setDefaultTimeout(9_000)
    await login(page, baseURL, data.owner)
    return data
}

const url = (fixture, view) => '/club-memberships?club_id=' + fixture.club + '&tab=payments&finance_view=' + view
const field = (page, label) => page.getByLabel(label, { exact: true })
const activeForm = (page, heading) => page.locator('form').filter({ has: page.getByRole('heading', { name: heading, exact: true }) })

test('T21-07 grant workflow, cents, ownership and invalid reset', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await page.goto(url(data, 'funding'))
    const endpoint = '/api/v1/clubs/' + data.club + '/funding-programs'
    const name = 'Sporthallenförderung'
    const card = page.getByRole('article').filter({hasText: name})
    const write = async (target, method, suffix = '') => {
        const response = page.waitForResponse(r => r.url().endsWith(endpoint + suffix) && r.request().method() === method)
        await target.click()
        const result = await response
        expect(result.ok(), 'grant ' + method + ' ' + result.status()).toBe(true)
        return (await result.json()).data
    }

    await button(page, 'Förderprogramm anlegen').click()
    const form = activeForm(page, 'Förderprogramm anlegen')
    await field(form, 'Förderprogramm').fill(name)
    await field(form, 'Förderstelle').fill('Landessportbund')
    await form.getByRole('combobox', {name:'Geschäftsjahr'}).selectOption(String(data.current))
    await form.getByRole('combobox', {name:'Verantwortliche Person'}).selectOption(String(data.memberId))
    await field(form, 'Antragsfrist').fill(data.year + '-12-31')
    await field(form, 'Beantragter Betrag (EUR)').fill('2500,15')
    await field(form, 'Eigenanteil (EUR)').fill('300.12')
    await field(form, 'Kontaktperson').fill('QA Sport')
    await field(form, 'Aktenzeichen').fill('TEST-123')
    await noOverflow(page)
    const saved = await write(button(form,'Speichern'), 'POST')
    expect(saved).toMatchObject({ status:'draft', requested_amount_cents:250015, responsible_user_id:data.memberId, club_year_period_id:data.current })
    await expect(card).toContainText(data.memberName)
    await expect(card).toContainText(data.currentName)
    await expect(button(card,'Genehmigen')).toHaveCount(0)

    await button(card, 'Förderprogramm bearbeiten').click()
    const edit = activeForm(page, 'Förderprogramm bearbeiten')
    await expect(field(edit,'Kontaktperson')).toHaveValue('QA Sport')
    await expect(field(edit,'Aktenzeichen')).toHaveValue('TEST-123')
    await field(edit,'Interne Notiz').fill('Prüfung')
    const entry = '/' + saved.id
    expect((await write(button(edit,'Speichern'), 'PUT', entry)).internal_note).toBe('Prüfung')

    const advance = async (action, state, label, value) => {
        await button(card, action).click()
        const modal = activeForm(page, 'Förderstatus ändern')
        if (label) await field(modal, label).fill(value)
        const result = await write(button(modal, action), 'PUT', entry + '/status')
        expect(result.status).toBe(state)
        await expect(modal).toHaveCount(0)
        return result
    }
    await advance('Als bereit markieren','ready')
    await advance('Einreichen','submitted')
    await advance('Genehmigen','approved','Bewilligter Betrag (EUR)','2200,09')
    await advance('Eigenanteil bestätigen','own_contribution_secured','Gesicherter Eigenanteil (EUR)','315,12')
    const payout = await advance('Auszahlung erfassen','paid_out','Ausgezahlter Betrag (EUR)','2200,09')
    expect(payout).toMatchObject({ approved_amount_cents:220009, own_contribution_cents:31512, paid_out_amount_cents:220009 })
    const invalid = await page.evaluate(async path => {
        try { return (await window.axios.put(path, {status:'draft'})).status } catch (e) { return e.response.status }
    }, endpoint + entry + '/status')
    expect(invalid).toBe(422)
    await page.reload()
    await expect(card.getByText('Ausgezahlt', {exact:true})).toHaveCount(2)
    await expect(card).toContainText('315,12')
    await advance('Förderprogramm abschließen', 'closed')
    await expect(card).toContainText('Abgeschlossen')
    await expect(button(card, 'Einreichen')).toHaveCount(0)
    await noOverflow(page)
})

test('T21-17 year-end report compares ledger entries and preserves the closed period', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await page.goto(url(data, 'closing'))
    const row = name => page.locator('section').filter({ has: button(page, 'Jahresabschluss') }).last().getByText(name, {exact:true}).locator('../..')
    const report = async name => {
        await button(row(name), 'Jahresbericht').click()
        return page.locator('section').filter({ has: page.getByRole('heading', { name:'Jahresbericht · ' + name }) }).last()
    }
    const compare = async closed => {
        const panel = await report(data.currentName)
        await expect(panel).toContainText(data.oldName)
        await expect(panel).toContainText('25,30')
        await expect(panel).toContainText('11,10')
        await expect(panel).toContainText('14,20')
        await expect(panel).toContainText('50,03')
        await expect(panel).toContainText('Veränderung zur Vorperiode · 35,83')
        if (closed) await expect(panel).toContainText('Abgeschlossen')
        await noOverflow(page)
        await button(panel, 'Schließen').click()
    }

    await compare(false)
    await button(row(data.oldName), 'Abschließen').click()
    const form = page.locator('form').filter({hasText:'Abschluss bestätigen'})
    await form.getByRole('combobox', {name:'Folgejahr'}).selectOption(String(data.current))
    await form.getByRole('checkbox').check()
    const saving = page.waitForResponse(r => r.url().endsWith('/year-periods/' + data.old + '/finance-close'))
    await button(form, 'Speichern').click()
    expect((await saving).status()).toBe(200)
    await expect(row(data.oldName)).toContainText('Abgeschlossen')
    await page.reload()
    await compare(true)
    const panel = await report(data.oldName)
    await expect(panel).toContainText('Abgeschlossen')
    await expect(panel).toContainText('14,20')
    await expect(panel).not.toContainText('50,03')
    await button(panel, 'Schließen').click()
    await expect(button(row(data.oldName), 'Abschließen')).toHaveCount(0)
})

test('T21-05 only one receipt per donation, prepayment and invoice payment for the same member', async ({page, baseURL, request}) => {
    const data = await setup({page, baseURL, request})
    await page.goto('/club-memberships?club_id=' + data.club + '&tab=invoices')
    const row = page.getByRole('row').filter({has:page.getByText('Beitrag Test', {exact:true})})
    await button(row, 'Zahlung erfassen').click()
    const payment = page.locator('form').filter({has:page.locator('#club-invoice-payment-amount')})
    await payment.locator('#club-invoice-payment-method').selectOption('cash')
    await payment.locator('#club-invoice-payment-account').selectOption(String(data.cash))
    const paid = page.waitForResponse(r => r.url().endsWith('/membership-invoices/' + data.invoice + '/payments') && r.request().method() === 'POST')
    await button(payment,'Zahlung erfassen').click()
    expect((await paid).ok()).toBe(true)
    await expect(payment).toBeHidden()
    await page.goto(url(data, 'accounts'))
    const summary = page.getByRole('heading', {name:/Zahlungseingänge nach Art/}).locator('..')
    const part = name => summary.getByText(name, {exact:true}).locator('..')
    await expect(part('Rechnungszahlung')).toContainText('28,39')
    for (const [label, amount, path] of [['Spende','12,13','donations'], ['Vorauszahlung','14,09','prepayments']]) {
        const heading = label + ' erfassen'
        await button(page, heading).click()
        const form = activeForm(page, heading)
        await form.locator('#donation-donor').fill(data.memberName)
        await form.getByText(data.memberName, {exact:false}).first().click()
        await field(form, 'Betrag in EUR').fill(amount)
        await form.getByRole('combobox', {name:'Kasse / Konto'}).selectOption(String(data.cash))
        const saving = page.waitForResponse(r => r.url().endsWith('/' + path) && r.request().method() === 'POST')
        await button(form, 'Speichern').click()
        const response = await saving
        expect(response.ok()).toBe(true)
        expect(response.request().postDataJSON()).toMatchObject({user_id:data.memberId, club_money_account_id:data.cash})
        await expect(part(label)).toContainText(amount)
        await expect(form).toBeHidden()
    }
    await page.reload()
    for (const [label, amount] of [['Spende','12,13'], ['Vorauszahlung','14,09'], ['Rechnungszahlung','28,39']]) {
        await expect(part(label)).toContainText(amount)
        const receipt = page.getByRole('row').filter({has:page.getByText(label,{exact:true})}).filter({hasText:amount})
        await expect(receipt).toContainText('Vereinskasse Test')
        await expect(receipt).toContainText(data.memberName)
    }
    await noOverflow(page)
})

test('T34-03 club role and subscription are enforced independently for bank reconciliation', async ({page, browser, request, baseURL}) => {
    const data = await setup({page, baseURL, request})
    const preview = (tab, id) => tab.evaluate(async club => {
        try {
            return { status:(await window.axios.post('/api/v1/clubs/' + club + '/bank-transactions/preview', {})).status }
        } catch (e) {
            return { status:e.response.status, fields:Object.keys(e.response.data.errors || {}) }
        }
    }, id)
    await page.goto(url(data, 'accounts'))
    await expect(button(page, 'Bank-CSV importieren')).toBeEnabled()
    expect(await preview(page, data.club)).toEqual({status:422, fields:['file']})
    await page.goto(url({club:data.basic}, 'accounts'))
    await expect(button(page, 'Bank-CSV importieren')).toBeDisabled()
    expect(await preview(page, data.basic)).toEqual({status:422, fields:['general']})
    const other = await browser.newContext({baseURL, viewport:page.viewportSize()})
    try {
        const tab = await other.newPage()
        await login(tab, baseURL, data.delegated)
        await tab.goto(url(data, 'accounts'))
        await expect(tab.getByRole('heading', {name:'Mitglieder & Beitragsdaten', exact:true})).toBeVisible({timeout:8000})
        await expect(button(tab,'Bank-CSV importieren')).toHaveCount(0)
        await expect(tab.getByText('Beitrag Test', {exact:true})).toHaveCount(0)
        expect((await preview(tab, data.club)).status).toBe(403)
    } finally { await other.close() }
})
