import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { test, expect } from '@playwright/test'
import { checkBridge, login } from './bridge-session.mjs'
import { useApp } from './flutter-client.mjs'

const run = promisify(execFile)
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const row = (page, title) => page.getByRole('row').filter({ hasText: title })
const memberUrl = id => '/club-memberships?club_id=' + id + '&tab=members'
const email = login => login + '@airmius.test'

async function setup({ baseURL, request }) {
    await checkBridge({ baseURL, request })
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs','seed-members'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs: { A, B }, login: owner } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const key = randomBytes(16).toString('hex')
    return { club: A, title: 'Winterlauf ' + key.slice(0, 8), key, owner: email(owner), member: email(A.memberLogin), other: email(B.memberLogin) }
}

test('T37-02 Web invoice to Flutter notification, PDF and partial payment', async ({baseURL, request, page, browser}) => {
    const {club, title, key, owner, member, other} = await setup({ baseURL, request })
    test.setTimeout(300_000)
    await login(page, baseURL, owner)
    await page.goto(memberUrl(club.id))
    const person = page.locator('[data-member-id]').filter({has:page.getByRole('link',{name:club.member,exact:true})})
    await button(person,'Rechnung').click()
    const form = person.locator('form').filter({ has:page.getByLabel('Titel',{exact:true}) })
    await form.getByLabel('Titel',{exact:true}).fill(title)
    await form.getByLabel('Betrag',{exact:true}).fill('80.35')
    const due = new Date(Date.now() + 7 * 86400000).toISOString().slice(0,10)
    for (const label of ['Zeitraum von','Zeitraum bis','Fällig am']) await form.getByLabel(label,{exact:true}).fill(due)
    const saved = page.waitForResponse(r => r.request().method()==='POST' && r.url().endsWith('/members/'+club.memberId+'/invoices'))
    await button(form,'Erstellen').click()
    const response = await saved
    expect(response.status()).toBe(201)
    const invoices = (await response.json()).data.invoices.filter(i => i.title === title)
    expect(invoices).toHaveLength(1)
    const [invoice] = invoices
    expect(invoice.outstanding_amount).toBe('80.35')
    await expect(row(page,title)).toContainText(invoice.number)
    await useApp(baseURL,key+':'+invoice.id,'start','invoice',member)
    await button(row(page,title),'Zahlung erfassen').click()
    const payment = page.locator('form').filter({ has:page.locator('#club-invoice-payment-amount') })
    await expect(payment).toContainText(invoice.number)
    await payment.locator('#club-invoice-payment-method').selectOption('cash')
    await payment.getByRole('checkbox').check()
    await payment.locator('#club-invoice-payment-amount').fill('12.15')
    await button(payment,'Zahlung erfassen').click()
    await expect(payment).toBeHidden()
    await expect(row(page,title)).toContainText(/68,20\s*€/)
    await useApp(baseURL,key+':'+invoice.id,'verify','invoice',member)

    const recipient = await browser.newPage({ baseURL, viewport: page.viewportSize() })
    const outsider = await browser.newPage({ baseURL, viewport: page.viewportSize() })
    try {
        const url = '/settings?invoice=club_invoice-'+invoice.id+'&tab=billing#billing-club_invoice-'+invoice.id
        const details = '/api/v1/billing/invoices/'+invoice.id+'?kind=club_invoice'
        const pdfEndpoint = '/api/v1/billing/invoices/club_invoice/'+invoice.id+'/download'
        const lookup = (tab, path) => tab.evaluate(async target => {
            const result = await window.axios.get(target,{validateStatus:()=>true})
            return {status:result.status,data:result.data.data}
        }, path)
        await login(recipient,baseURL,member)
        await recipient.goto('/notifications')
        const notice = recipient.locator('[data-notification-id]').filter({hasText:title}).first()
        const link = notice.getByRole('link')
        await expect(link).toHaveAttribute('href',url)
        await link.click()
        await expect(recipient).toHaveURL(new URL(url,baseURL).href,{timeout:20000})
        const record = row(recipient,title)
        await expect(record).toHaveAttribute('aria-current','true')
        await expect(record).toBeInViewport()
        await expect(record).toContainText(invoice.number)
        await expect(record).toContainText(/68,20\s*€/)
        const pdf = await record.locator('a[download]').getAttribute('href')
        expect(new URL(pdf,baseURL).origin).toBe(baseURL)
        const ownDownload = await recipient.request.get(pdf,{maxRedirects:0})
        expect(ownDownload.status()).toBe(200)
        expect((await ownDownload.body()).subarray(0,5).toString()).toBe('%PDF-')
        expect(await lookup(recipient,details)).toMatchObject({
            status:200, data:{id:invoice.id, received_amount:'12.15', outstanding_amount:'68.20'},
        })

        await login(outsider,baseURL,other)
        await outsider.goto(url)
        await expect(outsider.getByRole('tab',{name:'Zahlungen',exact:true})).toHaveAttribute('aria-selected','true')
        await expect(outsider.locator('main')).not.toContainText(title)
        await expect(outsider.locator('main')).not.toContainText(invoice.number)
        await expect(outsider.locator('#billing-club_invoice-'+invoice.id)).toHaveCount(0)
        expect((await lookup(outsider,details)).status).toBe(404)
        expect((await lookup(outsider,pdfEndpoint)).status).toBe(404)
        const denied = await outsider.request.get(pdf,{maxRedirects:0})
        expect([403,404]).toContain(denied.status())

        await button(row(page,title),'Zahlung erfassen').click()
        await expect(payment.locator('#club-invoice-payment-amount')).toHaveValue(/^68[.,]20?$/)
        await payment.locator('#club-invoice-payment-method').selectOption('cash')
        await expect(payment.getByRole('checkbox')).not.toBeChecked()
        await button(payment,'Zahlung erfassen').click()
        await expect(payment).toBeHidden()
        await expect(row(page,title)).toContainText(/Bezahlt/i)
        await recipient.reload()
        await expect(record).toHaveAttribute('aria-current','true')
        await expect(record).toContainText(/Bezahlt/i)
        await expect(record).not.toContainText(/68,20\s*€/)
        expect(await lookup(recipient,details)).toMatchObject({
            status:200, data:{id:invoice.id, received_amount:'80.35', outstanding_amount:'0.00'},
        })
    } finally {
        await recipient.close()
        await outsider.close()
    }
})

test('T37-03 Flutter creates an invoice and the recipient opens its Web notification and PDF', async ({baseURL,request,page}) => {
    const {club, title, key, owner, member} = await setup({ baseURL, request })
    await useApp(baseURL,key+':'+club.id,'start','invoice',owner)
    await login(page,baseURL,member)
    await page.goto('/notifications')
    const notification = page.locator('[data-notification-id]').filter({hasText:title})
    await expect(notification).toHaveCount(1)
    const link = notification.getByRole('link')
    const destination = await link.getAttribute('href')
    expect(destination).toMatch(/^\/settings\?invoice=club_invoice-(\d+)&tab=billing#billing-club_invoice-\1$/)
    await link.click()
    await expect(page).toHaveURL(new URL(destination, baseURL).href)
    const record = row(page,title)
    await expect(record).toHaveAttribute('aria-current', 'true')
    await expect(record).toBeInViewport()
    await expect(record).toContainText(club.name)
    await expect(record).toContainText(/80,35\s*€/)
    const pdf = record.locator('a[download]')
    const url = await pdf.getAttribute('href')
    const file = await page.request.get(url,{ maxRedirects:0 })
    expect(file.status()).toBe(200)
    expect((await file.body()).subarray(0,5).toString()).toBe('%PDF-')
    await useApp(baseURL,key+':'+club.id,'verify','invoice',owner)
    await page.reload()
    await expect(row(page,title)).toContainText(/Bezahlt/i)
    await expect(row(page,title).locator('a[download]')).toHaveAttribute('href',url)
})

test('T36-13 Flutter queue and Web agree on notification state after a new session', async ({baseURL, request, page}) => {
    test.setTimeout(240_000)
    const { club, title, key, owner, member } = await setup({ baseURL, request })
    await useApp(baseURL, key + ':' + club.id, 'start', 'invoice', owner)
    await login(page, baseURL, member)
    await page.goto('/notifications')
    const entry = page.locator('[data-notification-id]').filter({ hasText: title })
    await expect(entry).toHaveCount(1)
    const id = await entry.getAttribute('data-notification-id')
    expect(id).toMatch(/^\d+$/)
    await expect(entry).not.toHaveClass(/opacity-75/)
    await useApp(baseURL, key + ':' + id, 'start', 'resync', member)
    await page.reload()
    await expect(entry).toHaveClass(/opacity-75/)
    await entry.getByRole('button', { name: /ungelesen/i }).click()
    await expect(entry).not.toHaveClass(/opacity-75/)
    await useApp(baseURL, key + ':' + id, 'verify', 'resync', member)
    await page.reload()
    await expect(page.locator('[data-notification-id="' + id + '"]')).toHaveCount(0)
    await expect(page).toHaveURL(/\/notifications/)
})
