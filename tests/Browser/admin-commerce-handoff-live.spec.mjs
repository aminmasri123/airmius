import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const responseFor = (page, method, path) => page.waitForResponse(r =>
    r.request().method() === method && new URL(r.url()).pathname === path)
async function capture(page, locator, title) {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function send(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: path, data, formFeedback: false, validateStatus: () => true })
        return { status: res.status, data: res.data, errors: res.data?.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}
const api = async (page, method, path, data, status) => (await send(page, method, '/api/v1' + path, data, status))?.data
async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    sessions: async ({ browser, request, baseURL }, use, testInfo) => {
        test.setTimeout(240000)
        const origin = new URL(baseURL).origin
        const local = origin === 'http://127.0.0.1:44917' && testInfo.project.use.familyFixture === 'qa15-family'
        if (!local) expect(origin).toBe('http://127.0.0.1:43211')
        const plansFixture = local ? 'qa15-family' : 'browser-qa'
        const seed = testInfo.title.startsWith('T33-13') ? 'plans' : 'market'
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + plansFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = plansFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + plansFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-' + seed])
        const prefix = 'BROWSER_QA_' + seed.toUpperCase() + '='
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        const contexts = []
        const login = async role => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            await page.goto('/login?redirect=%2Fmarketplace', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            if (role === 'guest') {
                await page.goto('/marketplace')
                return page
            }
            await page.locator('#email').fill(fixture[role])
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            if (role === 'reviewer') {
                await expect(page).toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
                await fillSecret(page, '#recovery_code', fixture.recovery_code)
                await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
                await expect(page).not.toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.goto('/user/confirm-password?locale=de')
                await fillSecret(page, '#password', password)
                await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
                await expect(page).not.toHaveURL(/\/user\/confirm-password/, { timeout: 20000 })
            } else {
                await expect(page).toHaveURL(/\/marketplace(?:[/?]|$)/, { timeout: 20000 })
            }
            await page.waitForFunction(() => typeof window.axios === 'function')
            return page
        }
        try {
            await use({ login, ...fixture })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

async function tab(page, value, label) {
    const menu = page.locator('#commerce-admin-area')
    await menu.waitFor({ state: 'attached' })
    if (await menu.isVisible()) await menu.selectOption(value)
    else await page.locator('nav').filter({ has: menu }).getByText(label, { exact: true }).click()
    await expect(menu).toHaveValue(value)
}

test('T33-13 find an open subscription invoice and confirm the correct account once', async ({ sessions }) => {
    const { login, grace, late, buyer } = sessions
    const customer = await login('grace')
    const admin = await login('reviewer')
    const records = () => api(customer, 'get', '/subscriptions')
    const original = (await records()).user_subscriptions.find(i => i.status === 'past_due')
    expect(original).toBeTruthy()
    await admin.goto('/admin/subscription-invoices')
    const filter = admin.locator('form[role=search]').filter({ has: admin.locator('[name=status]') })
    const search = filter.locator('input[name=search]')
    const choose = async (term, status) => {
        await search.fill(term)
        await filter.locator('select').selectOption(status)
        await button(filter, 'Suchen').click()
        await expect.poll(() => new URL(admin.url()).searchParams.get('search')).toBe(term)
    }
    await choose(buyer, 'open')
    await expect(admin.getByText('Keine passenden Rechnungen.')).toBeVisible()
    await choose(grace, 'open')
    const row = admin.locator('tbody tr')
    await expect(row).toHaveCount(1)
    await expect(row).toContainText(late.number)
    await expect(row).toContainText(grace)
    await capture(admin, filter, 'T33-13-Suche')
    const paid = responseFor(admin, 'POST', '/admin/subscription-invoices/' + late.id + '/mark-paid')
    await button(row, 'Als bezahlt markieren').click()
    expect((await paid).status()).toBe(302)
    await expect(admin.getByText('Keine passenden Rechnungen.')).toBeVisible()
    await choose(late.number, 'paid')
    await expect(row).toHaveCount(1)
    await expect(row).toContainText(grace)
    await expect(button(row, 'Als bezahlt markieren')).toHaveCount(0)
    await filter.getByRole('link', {name:'Zurücksetzen'}).click()
    await expect(search).toHaveValue('')
    await expect(filter.locator('select')).toHaveValue('')
    await customer.goto('/settings?tab=billing')
    await expect(customer.getByText(late.number).first()).toBeVisible()
    const result = await records()
    const invoice = result.invoices.find(i => i.id === late.id)
    expect(invoice.status).toBe('paid')
    const subscription = result.user_subscriptions.find(i => i.id === original.id)
    expect(subscription.status).toBe('active')
    expect(subscription.current_period_ends_at.slice(0, 10)).toBe(invoice.billing_period_end)
    await api(admin, 'post', '/admin/backoffice/subscription-invoices/' + late.id + '/mark-paid', {}, 422)
    expect((await records()).user_subscriptions).toEqual(result.user_subscriptions)
    const other = await login('buyer')
    expect((await api(other, 'get', '/subscriptions')).invoices.some(i => i.id === late.id)).toBe(false)
})

test('T33-15 approve a payout, retry from a stale view and verify the single audit transaction', async ({ sessions }) => {
    const { login, suffix } = sessions
    const seller = await login('seller')
    const records = () => api(seller, 'get', '/commerce/seller')
    await seller.goto('/commerce?tab=payouts')
    const form = seller.locator('form').filter({ hasText: 'Auszahlungsdaten speichern' })
    const destination = 'payout-' + suffix + '@airmius.test'
    await form.getByPlaceholder('Kontoinhaber').fill('QA Shop ' + suffix)
    await form.getByPlaceholder('PayPal-E-Mail').fill(destination)
    await form.getByLabel('Steuerstatus auswählen').selectOption('private_occasional')
    await form.getByPlaceholder('Steuerland (DE)').fill('DE')
    for (const box of await form.getByRole('checkbox').all()) await box.check()
    const saved = responseFor(seller, 'POST', '/commerce/payout-profile')
    await button(form, 'Auszahlungsdaten speichern').click()
    await saved
    const profile = (await records()).payout_profile
    expect(profile.status).toBe('review')
    const admin = await login('reviewer')
    const open = async page => {
        await page.goto('/admin/commerce')
        await tab(page, 'payouts', 'Auszahlungen')
    }
    await open(admin)
    const release = responseFor(admin, 'PUT', '/admin/commerce/payout-profiles/' + profile.id)
    await button(admin.locator('tr').filter({ hasText: destination }), 'Freigeben').click()
    await release
    expect((await records()).payout_profile.status).toBe('approved')
    await seller.reload()
    const request = seller.locator('form').filter({ hasText: 'Auszahlung anfordern' })
    await request.locator('select').selectOption('paypal')
    const submitted = responseFor(seller, 'POST', '/commerce/payouts/request')
    await button(request, 'Auszahlung anfordern').click()
    await submitted
    const [item] = (await records()).payouts
    expect(item).toMatchObject({ amount_cents: 2880, orders_count: 1, status: 'requested', method: 'paypal' })
    await open(admin)
    const stale = await admin.context().newPage()
    await open(stale)
    const row = page => page.locator('tr').filter({ hasText: item.reference })
    const path = '/admin/commerce/payouts/' + item.id + '/paid'
    for (const page of [admin, stale]) {
        await expect(row(page)).toContainText(sessions.seller)
        await expect(row(page)).toContainText('28,80')
        const paid = responseFor(page, 'PUT', path)
        await button(row(page), 'Ausgezahlt').click()
        expect([302, 303]).toContain((await paid).status())
        await expect(button(row(page), 'Ausgezahlt')).toHaveCount(0)
        await expect(row(page)).toContainText('paid')
    }
    const result = (await records()).payouts
    expect(result).toHaveLength(1)
    expect(result[0]).toMatchObject({id: item.id, amount_cents:2880, status:'paid', orders_count:1})
    await api(admin, 'patch', path, {}, 422)
    expect((await records()).payouts).toEqual(result)
    await seller.reload()
    await expect(seller.getByText(item.reference)).toBeVisible()
    await admin.goto('/admin/commerce')
    await tab(admin, 'reports', 'Reports')
    const audit = admin.getByText('payout.paid', {exact:true}).locator('..').filter({hasText:item.reference})
    await expect(audit).toHaveCount(1)
    await expect(audit).toContainText(sessions.reviewer)
    await expect(audit).toContainText('28,80')
    await capture(admin, audit, 'T33-15-Audit')
})

test('T33-14 tax, shipping, coupon and product changes persist on the app API', async ({ sessions }) => {
    const { login, suffix, products: { Rest } } = sessions
    const admin = await login('reviewer')
    await admin.goto('/admin/commerce')
    await tab(admin, 'settings', 'Steuern & Versand')
    const submit = async (label, resource, name, fill) => {
        const form = admin.locator('form').filter({ has: button(admin, label) })
        await form.locator('input').first().fill(name)
        for (const box of await form.getByRole('checkbox').all()) await box.uncheck()
        await fill(form)
        const save = responseFor(admin, 'POST', '/admin/commerce/' + resource)
        await button(form, label).click()
        expect((await save).status()).toBe(302)
    }
    const tax = 'Teststeuer ' + suffix
    const shipping = 'Testversand ' + suffix
    await submit('Steuersatz speichern', 'tax-rates', tax, form => form.getByPlaceholder('19').fill('17.5'))
    await admin.goto('/admin/commerce')
    await tab(admin, 'settings', 'Steuern & Versand')
    await submit('Versandregel speichern', 'shipping-rates', shipping, form => form.getByPlaceholder('Versand in EUR').fill('3,75'))
    await admin.goto('/admin/commerce')
    const catalog = await api(admin, 'get', '/admin/commerce/catalog?shipping_rates_search=' + suffix + '&tax_rates_search=' + suffix)
    expect(catalog.tax_rates).toHaveLength(1)
    expect(catalog.tax_rates[0]).toMatchObject({name:tax, is_active:false, is_default:false})
    expect(Number(catalog.tax_rates[0].rate_percent)).toBe(17.5)
    expect(catalog.shipping_rates).toHaveLength(1)
    expect(catalog.shipping_rates[0]).toMatchObject({name:shipping, amount_cents:375, is_active:false})
    await tab(admin, 'marketing', 'Rabatte & Add-ons')
    const coupon = admin.locator('form').filter({ has: admin.getByPlaceholder('Prozent', { exact: true }) }).first()
    const code = 'ADMIN' + suffix.toUpperCase()
    await coupon.getByPlaceholder('Code', {exact:true}).fill(code)
    await coupon.getByPlaceholder('Name', {exact:true}).fill('Test ' + suffix)
    await coupon.locator('select').first().selectOption('marketplace')
    await coupon.getByPlaceholder('Prozent', {exact:true}).fill('10')
    await coupon.getByPlaceholder('Max. Nutzungen').fill('1')
    await coupon.getByRole('checkbox').check()
    const save = responseFor(admin, 'POST', '/admin/commerce/coupons')
    await button(coupon, 'Speichern').click()
    expect((await save).status()).toBe(302)
    await admin.goto('/admin/commerce')
    const coupons = await api(admin, 'get', '/admin/commerce/catalog?coupons_search=' + code)
    expect(coupons.coupons).toHaveLength(1)
    expect(coupons.coupons[0]).toMatchObject({code, scope:'marketplace', percent_off:10})
    await tab(admin, 'marketplace', 'Marketplace')
    const card = admin.getByText(Rest.title, {exact:true}).locator('xpath=../../..')
    await capture(admin, card, 'T33-14-Produkt')
    const changed = responseFor(admin, 'PUT', '/admin/commerce/products/' + Rest.id)
    await card.locator('select').filter({has:admin.locator('option[value=archived]')}).selectOption('archived')
    expect([302,303]).toContain((await changed).status())
    const seller = await login('seller')
    const state = await api(seller, 'get', '/commerce/seller')
    expect(state.products.find(item => item.id === Rest.id).status).toBe('archived')
    const buyer = await login('buyer')
    await api(buyer,'get','/public/commerce/products/' + Rest.id, undefined, 404)
})

test('T33-14 T33-15 manual order payment, partial refund and safe retry', async ({ sessions }) => {
    const { login, suffix, products: { Ball } } = sessions
    const buyer = await login('buyer')
    const { data: order } = await send(buyer, 'post', '/commerce/products/' + Ball.id, {
        accepted_terms:true, provider:'bank_transfer', quantity:1, shipping_country:'DE', shipping_city:'Berlin',
        shipping_street:'Testweg', shipping_house_number:'4', shipping_postal_code:'10115',
    }, 201)
    expect(order.status).toBe('awaiting_transfer')
    const admin = await login('reviewer')
    await admin.goto('/admin/commerce')
    await tab(admin, 'orders', 'Bestellungen')
    const row = admin.locator('tr').filter({hasText:sessions.buyer}).filter({hasText:Ball.title})
    const path = '/commerce/orders/' + order.id
    const paid = responseFor(admin, 'POST', '/admin' + path + '/mark-paid')
    await button(row, 'Bezahlt').click()
    expect((await paid).status()).toBe(302)
    await expect(button(row, 'Bezahlt')).toHaveCount(0)
    expect((await api(buyer, 'get', path)).status).toBe('completed')
    await button(row, 'Teilerstattung').click()
    await admin.getByPlaceholder('Betrag in EUR', {exact:true}).fill('4,25')
    const reason = 'Rückgabe ' + suffix
    await admin.getByPlaceholder('Grund', {exact:true}).fill(reason)
    const refundPath = '/admin' + path + '/refund'
    const refund = responseFor(admin, 'POST', refundPath)
    await button(admin, 'Erstatten').click()
    const response = await refund
    expect(response.status()).toBe(302)
    const payload = response.request().postDataJSON()
    expect(payload.amount_cents).toBe(425)
    expect(payload.idempotency_key).toBeTruthy()
    await expect(button(admin, 'Erstatten')).toHaveCount(0)
    const result = await api(buyer, 'get', path)
    expect(result.refunded_cents).toBe(425)
    expect(result.credit_note_number).toBeTruthy()
    await send(admin,'post',refundPath,payload)
    expect((await api(buyer, 'get',path)).refunded_cents).toBe(425)
    await admin.goto('/admin/commerce')
    await tab(admin, 'reports', 'Reports')
    const audit = admin.getByText('order.refunded',{exact:true}).locator('..').filter({hasText:reason})
    await expect(audit).toHaveCount(1)
    await capture(admin, audit, 'T33-15-Erstattung')
})
