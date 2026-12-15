import { execFile } from 'node:child_process'
import { readFile, writeFile } from 'node:fs/promises'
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
        const fixtureDirectory = local ? 'qa15-family' : 'browser-qa'
        const seed = 'market'
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + fixtureDirectory + '/credentials.json', import.meta.url), 'utf8'))
        const script = fixtureDirectory === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + fixtureDirectory + '/isolated.mjs'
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
            page.setDefaultTimeout(20000)
            page.setDefaultNavigationTimeout(45000)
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

async function ship(page, product, carrier, number) {
    await page.goto('/commerce/my-products/' + product.id + '/logistics')
    const row = page.locator('article').filter({ hasText: '1 ×' })
    await button(row, 'Versand bearbeiten').click()
    await row.getByLabel('Status').selectOption('delivered')
    await row.getByLabel('Paketdienst').fill(carrier)
    await row.getByLabel('Trackingnummer').fill(number)
    await button(row, 'Versand speichern').click()
    await expect(row).toContainText(number)
    await expect(row.locator('form')).toHaveCount(0)
}

const orderPath = id => '/commerce/orders/' + id
const productPath = id => '/commerce/products/' + id
const detail = (page, id) => api(page, 'get', orderPath(id))
const markPaid = (admin, id) => api(admin, 'post', '/admin' + orderPath(id) + '/mark-paid', {
    payment_method: 'bank_transfer', confirmed: true,
})


async function applyRules(admin, suffix, code) {
    await tab(admin, 'settings', 'Steuern & Versand')
    const submit = async (label, resource, name, fill) => {
        const form = admin.locator('form').filter({ has: button(admin, label) })
        await form.locator('input').first().fill(name)
        await form.getByPlaceholder('Priorität').fill('1')
        await form.getByRole('checkbox').last().check()
        if(resource === 'tax-rates') await form.getByRole('checkbox').first().uncheck()
        await fill(form)
        const save = responseFor(admin, 'POST', '/admin/commerce/' + resource)
        await button(form, label).click()
        expect((await save).status()).toBe(302)
    }
    const tax = 'Teststeuer ' + suffix
    const shipping = 'Testversand ' + suffix
    await submit('Steuersatz speichern', 'tax-rates', tax, form => form.getByPlaceholder('19').fill('20'))
    await admin.goto('/admin/commerce')
    await tab(admin, 'settings', 'Steuern & Versand')
    await submit('Versandregel speichern', 'shipping-rates', shipping, form => form.getByPlaceholder('Versand in EUR').fill('3,60'))
    await admin.goto('/admin/commerce')
    const catalog = await api(admin, 'get', '/admin/commerce/catalog?shipping_rates_search=' + suffix + '&tax_rates_search=' + suffix)
    expect(catalog.tax_rates).toHaveLength(1)
    expect(catalog.tax_rates[0]).toMatchObject({name:tax, is_active:true, is_default:false})
    expect(Number(catalog.tax_rates[0].rate_percent)).toBe(20)
    expect(catalog.shipping_rates).toHaveLength(1)
    expect(catalog.shipping_rates[0]).toMatchObject({name:shipping, amount_cents:360, is_active:true})
    await tab(admin, 'marketing', 'Rabatte & Add-ons')
    const coupon = admin.locator('form').filter({ has: admin.getByPlaceholder('Prozent', { exact: true }) }).first()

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

}

async function disableTestRates(admin, suffix) {
    const catalog = await api(admin, 'get', '/admin/commerce/catalog?shipping_rates_search=' + suffix + '&tax_rates_search=' + suffix)
    for (const kind of ['shipping_rates', 'tax_rates']) {
        for (const row of catalog[kind].filter(item => item.name.endsWith(' ' + suffix) && item.is_active)) {
            await api(admin, 'patch', '/admin/commerce/' + kind.replace('_', '-') + '/' + row.id, {...row, is_active:false})
        }
    }
}

test('T30-09 T33-14 active pricing, coupon, invoice and item-specific credit note', async ({ sessions }) => {
    const { login, suffix } = sessions
    const coupon = 'ADMIN' + suffix.toUpperCase()
    const admin = await login('reviewer')
    await admin.goto('/admin/commerce')
    try {
        await applyRules(admin, suffix, coupon)
        await completePurchase(sessions, admin, coupon)
    } finally {
        await disableTestRates(admin, suffix)
    }
})

async function completePurchase(sessions, admin, coupon) {
    const { login, products: { Ball, Tasche, Rest }, suffix } = sessions
    const buyer = await login('buyer')
    const getCart = async () => (await api(buyer, 'get', '/commerce/cart')).cart
    await buyer.goto('/marketplace/products/' + Ball.id)
    const added = responseFor(buyer, 'POST', '/commerce/cart/items/' + Ball.id)
    await button(buyer, 'In den Einkaufswagen').first().click()
    expect((await added).status()).toBe(302)
    await expect.poll(async () => (await getCart()).items.length).toBe(1)
    for (const product of [Tasche, Rest]) {
        await api(buyer, 'post', '/commerce/cart/items/' + product.id, { quantity: 1 }, 201)
    }
    await buyer.goto('/card')
    const cartRow = product => buyer.locator('article').filter({ hasText: product.title })
    await button(cartRow(Rest), 'Entfernen').click()
    await expect(cartRow(Rest)).toHaveCount(0)
    for (const quantity of [2, 1]) {
        const input = cartRow(Ball).locator('input[type=number]')
        await input.fill(String(quantity))
        await input.blur()
        await expect.poll(async () => (await getCart()).items.find(i => i.product.id === Ball.id).quantity).toBe(quantity)
        await expect(input).toBeEnabled()
    }
    await buyer.reload()
    const before = await getCart()
    expect(before.items).toHaveLength(2)
    expect(before.summary.item_gross_cents).toBe(5000)
    const form = buyer.locator('form').filter({ hasText: 'Jetzt kaufen' })
    const code = buyer.getByLabel('Gutscheincode')
    const apply = async (value, status) => {
        await code.fill(value)
        const result = responseFor(buyer, 'GET', '/card')
        await button(form, 'Prüfen').click()
        const res = await result
        expect(res.status()).toBe(status)
        await expect(code).toBeEnabled()
        return (await res.json()).data?.cart
    }
    await apply('ungültig', 422)
    await expect(button(form, 'Jetzt kaufen')).toBeDisabled()
    const quoted = await apply(coupon.toLowerCase(), 200)
    expect(quoted.summary).toMatchObject({ coupon_code: coupon, discount_cents: 500, amount_cents: 5220, shipping_cents: 720, tax_cents: 870, net_cents: 4350 })
    await expect(form).toContainText(coupon)
    for (const [field, value] of [['Straße', 'Testweg'], ['Nr.', '4'], ['PLZ', '10115'], ['Ort', 'Berlin']]) {
        await form.getByPlaceholder(field, { exact: true }).fill(value)
    }
    await capture(buyer, code, 'T30-04-Gutschein')
    await form.getByRole('checkbox', { name: /Ich akzeptiere/ }).check()
    const placed = responseFor(buyer, 'POST', '/commerce/cart/checkout')
    await button(form, 'Jetzt kaufen').click()
    expect((await placed).status()).toBe(201)
    await buyer.waitForURL(url => !url.pathname.endsWith('/card'))
    await expect(buyer.getByText('IBAN', { exact: true })).toBeVisible()
    const orders = await api(buyer, 'get', '/commerce/orders')
    expect(orders).toHaveLength(1)
    const [order] = orders
    expect(order).toMatchObject({
        status: 'awaiting_transfer', amount_cents: quoted.summary.amount_cents, tax_cents: quoted.summary.tax_cents,
        shipping_cents: quoted.summary.shipping_cents, shipping_address: { city: 'Berlin' },
    })
    await expect(buyer.getByText(order.payment_reference, { exact: true })).toBeVisible()
    await expect(buyer.getByText('QA Test', { exact: true })).toBeVisible()
    await capture(buyer, buyer.getByText('IBAN', { exact: true }), 'T30-07-Überweisung')


    await markPaid(admin, order.id)
    const other = await login('other')
    const path = orderPath(order.id)
    await api(other, 'get', path, undefined, 404)
    expect(await api(other, 'get', '/commerce/orders')).toEqual([])
    const buyerOrder = () => detail(buyer, order.id)
    const paid = await buyerOrder()
    expect(paid.status).toBe('completed')
    expect(paid.invoice_number).toBeTruthy()
    const seller = await login('seller')
    await ship(seller, Ball, 'DHL', 'QA111')
    await ship(seller, Tasche, 'Lokaler Kurier', 'QA222')
    const shipped = await buyerOrder()
    expect(shipped.support.can_request_return).toBe(true)
    const selected = shipped.items.find(item => item.orderable_id === Tasche.id)
    const preserved = shipped.items.find(item => item.orderable_id === Ball.id)
    expect(preserved.tracking_number).toBe('QA111')
    expect(selected.tracking_number).toBe('QA222')
    await buyer.goto('/commerce?tab=invoices&order=' + order.id)
    const purchase = buyer.locator('#commerce-order-' + order.id)
    await expect(purchase).toContainText('QA111')
    await expect(purchase).toContainText('QA222')
    await button(purchase, 'Rücksendung').click()
    const dialog = buyer.getByRole('dialog').filter({ hasText: 'Rücksendung anfragen' })
    await dialog.locator('select').selectOption(String(selected.id))
    const reason = 'Reißverschluss beschädigt ' + suffix
    await dialog.locator('textarea').fill(reason)
    await capture(buyer, dialog, 'T48-05-Zweite-Position')
    await button(dialog, 'Senden').click()
    await expect(dialog).toBeHidden()
    const [claim] = (await buyerOrder()).return_requests
    expect(claim).toMatchObject({ status: 'requested', commerce_order_item_id: selected.id, requested_amount_cents: selected.total_cents, reason, quantity: 1 })
    await api(buyer, 'post', path + '/returns', { reason, commerce_order_item_id: selected.id }, 422)
    const response = 'Wir erstatten die Tasche ' + suffix
    const review = '/admin/commerce/returns/' + claim.id
    const approve = async status => api(admin, 'patch', review, { status, resolution_note: response, approved_amount_cents: selected.total_cents })
    expect((await approve('approved')).item.id).toBe(selected.id)
    await approve('refunded')
    await approve('refunded')
    const refunded = await buyerOrder()
    expect(refunded.refunded_cents).toBe(selected.total_cents)
    expect(refunded.credit_note_number).toBeTruthy()
    expect(refunded.items.find(i => i.id === preserved.id)).toEqual(preserved)
    await api(buyer, 'post', path + '/cancel', {}, 422)
    await buyer.reload()
    const result = buyer.locator('tr').filter({ hasText: reason })
    await expect(result).toContainText(Tasche.title)
    await expect(result).toContainText('Erstattet')
    await expect(result).toContainText(response)
    await capture(buyer, result, 'T37-15-Erstattung')

    const redeemed = await api(admin, 'get', '/admin/commerce/catalog?coupons_search=' + coupon)
    expect(redeemed.coupons[0].redeemed_count).toBe(1)
    await api(other, 'post', '/commerce/cart/items/' + Ball.id, {quantity:1}, 201)
    await api(other, 'get', '/commerce/cart?coupon_code=' + coupon, undefined, 422)
    const { data: second } = await send(other, 'post', productPath(Ball.id), {
        accepted_terms:true, provider:'bank_transfer', quantity:1, shipping_country:'DE', shipping_city:'Berlin',
        shipping_street:'Testweg', shipping_house_number:'7', shipping_postal_code:'10115',
    }, 201)
    await markPaid(admin, second.id)
    await other.goto('/commerce?tab=invoices')
    await expect(other.locator('#commerce-order-' + second.id)).toBeVisible()
    await expect(other.locator('#commerce-order-' + order.id)).toHaveCount(0)
    expect((await api(other, 'get', '/commerce/orders')).map(o => o.id)).toEqual([second.id])
    expect((await api(buyer, 'get', '/commerce/orders')).map(o => o.id)).toEqual([order.id])
    expect((await buyer.request.get(orderPath(second.id) + '/invoice', {maxRedirects:0})).status()).toBe(403)
    for (const [kind,label] of [['invoice','Rechnung'], ['credit-note','Gutschrift']]) {
        const link = purchase.getByRole('link',{name:label, exact:true})
        const route = path + '/' + kind
        await expect(link).toBeVisible()
        const href = await link.getAttribute('href')
        expect(new URL(href).pathname).toBe(route)
        const web = await buyer.request.get(href, {maxRedirects:0})
        expect(web.status()).toBe(200)
        expect(web.headers()['content-type']).toContain('application/pdf')
        const bytes = await web.body()
        await writeFile(test.info().outputPath(kind + '.pdf'), bytes)
        const mobile = await buyer.request.get('/api/v1' + route, {headers:{Accept:'application/pdf', Referer:buyer.url()},maxRedirects:0})
        expect(mobile.status()).toBe(200)
        expect((await mobile.body()).equals(bytes)).toBe(true)
        for (const target of [route, '/api/v1' + route]) {
            expect((await other.request.get(target,{headers:{Referer:other.url()},maxRedirects:0})).status()).toBe(403)
        }
        expect.soft(web.headers()['cache-control']).toContain('no-store')
        const text = bytes.toString('latin1')
        for (const token of ['#' + order.id, sessions.buyer, refunded.invoice_number, Tasche.title, '20,00 %', 'Steuerland: DE', 'Seite 1 / 1']) expect.soft(text.includes(token), token).toBe(true)
        expect.soft(text.includes(sessions.other)).toBe(false)
        if (kind === 'invoice') {
            for (const token of [Ball.title, coupon, '32,40 EUR', '19,80 EUR', '43,50 EUR', '8,70 EUR', '7,20 EUR', '52,20 EUR', '5,00 EUR']) expect.soft(text.includes(token), token).toBe(true)
        } else {
            for (const token of [refunded.credit_note_number,'19,80 EUR','16,50 EUR','3,30 EUR','3,60 EUR']) expect.soft(text.includes(token), token).toBe(true)
            expect.soft(text.includes(Ball.title)).toBe(false)
        }
    }
}
