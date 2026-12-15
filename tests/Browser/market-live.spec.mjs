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
        const res = await window.axios({ method, url: path, data, validateStatus: () => true })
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
    marketFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, marketFixture }, use, testInfo) => {
        test.setTimeout(240000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + marketFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = marketFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + marketFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-market', ...(testInfo.title.startsWith('T30-16 ') ? ['bulk-pages'] : [])])
        const prefix = 'BROWSER_QA_MARKET='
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

const checkout = {
    accepted_terms: true, provider: 'bank_transfer', quantity: 1, shipping_country: 'DE',
    shipping_city: 'Berlin', shipping_street: 'Testweg', shipping_house_number: '4', shipping_postal_code: '10115',
}
const orderPath = id => '/commerce/orders/' + id
const productPath = id => '/commerce/products/' + id
const detail = (page, id) => api(page, 'get', orderPath(id))
const markPaid = (admin, id) => api(admin, 'post', '/admin' + orderPath(id) + '/mark-paid', {
    payment_method: 'bank_transfer', confirmed: true,
})

test('T30-01 T30-02 T30-06 T30-14 catalog, wishlist and last unit', async ({ sessions }) => {
    const { login, products: { Rest, Privat }, shop, suffix } = sessions
    const buyer = await login('buyer')
    const search = buyer.getByPlaceholder('Was suchst du?')
    await search.fill(suffix)
    await search.press('Enter')
    await expect(buyer).toHaveURL(new RegExp('search=' + suffix))
    await expect(buyer.getByText(Privat.title)).toHaveCount(0)
    const productUrl = '/marketplace/products/' + Rest.id
    await buyer.locator('a[href$="' + productUrl + '"]:visible').first().click()
    await expect(buyer).toHaveURL(new RegExp(productUrl + '$'))
    const title = buyer.getByText(Rest.title).filter({ visible: true }).first()
    await expect(title).toBeVisible()
    const product = (page, id) => api(page, 'get', productPath(id))
    expect(await product(buyer, Rest.id)).toMatchObject({ price_cents: 1400, stock_quantity: 1 })
    await api(buyer, 'get', '/public/commerce/products/' + Privat.id, undefined, 404)
    await capture(buyer, title, 'T30-01-Katalog')
    await buyer.getByRole('link', { name: /Anbieterprofil ansehen/ }).click()
    await expect(buyer).toHaveURL(/\/marketplace\/providers\//)
    await expect(buyer.getByText(shop).first()).toBeVisible()
    await buyer.goto(productUrl)
    await button(buyer, 'Jetzt kaufen').first().click()
    await button(buyer, 'Zur Wunschliste hinzufügen').click()
    await expect(button(buyer, 'Aus Wunschliste entfernen')).toBeVisible()
    expect((await product(buyer, Rest.id)).viewer.is_wishlisted).toBe(true)
    const other = await login('other')
    expect((await product(other, Rest.id)).viewer.is_wishlisted).toBe(false)
    await button(buyer, 'Aus Wunschliste entfernen').click()
    await expect(button(buyer, 'Zur Wunschliste hinzufügen')).toBeVisible()
    expect((await product(buyer, Rest.id)).viewer.is_wishlisted).toBe(false)
    const review = { rating: 5, title: 'Sehr gut', body: 'Passt gut zum Training.' }
    await api(other, 'post', productPath(Rest.id) + '/reviews', review, 403)
    const account = [buyer, other]
    const submit = page => page.evaluate(async ({ path, data }) => {
        const { data: body, status } = await window.axios.post(path, data, { validateStatus: () => true })
        return { order: body?.data, status }
    }, { path: productPath(Rest.id), data: checkout })
    const requests = await Promise.all(account.map(submit))
    expect(requests.map(r => r.status).sort()).toEqual([201, 422])
    const winner = requests.findIndex(r => r.status === 201)
    const pending = requests[winner].order
    expect(pending.status).toBe('awaiting_transfer')
    expect((await api(account[1 - winner], 'get', '/commerce/orders'))).toHaveLength(0)
    const cancel = (page, id) => api(page, 'post', orderPath(id) + '/cancel')
    expect((await cancel(account[winner], pending.id)).status).toBe('cancelled')
    const retry = await submit(account[1 - winner])
    expect(retry.status).toBe(201)
    expect(retry.order.status).toBe('awaiting_transfer')
    await cancel(account[1 - winner], retry.order.id)
    const paid = await submit(buyer)
    expect(paid.status).toBe(201)
    const admin = await login('reviewer')
    await markPaid(admin, paid.order.id)
    expect((await detail(buyer, paid.order.id)).status).toBe('completed')
    expect((await api(buyer, 'post', productPath(Rest.id) + '/reviews', review, 201)).verified_purchase).toBe(true)
    expect((await product(buyer, Rest.id)).review_summary.rating_count).toBe(1)
})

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

test('T30-03 T30-04 T30-05 T30-07 T30-09 T30-10 T37-15 T48-05 cart, payment, split shipments and return', async ({ sessions }) => {
    const { login, products: { Ball, Tasche, Rest }, coupon, suffix } = sessions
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
    expect(quoted.summary).toMatchObject({ coupon_code: coupon, discount_cents: 400, amount_cents: before.summary.amount_cents - 400 })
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
    const admin = await login('reviewer')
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
    for (const doc of ['invoice', 'credit-note']) {
        const url = path + '/' + doc
        const pdf = await buyer.request.get(url, { maxRedirects: 0 })
        expect(pdf.status()).toBe(200)
        expect((await pdf.body()).subarray(0, 4).toString()).toBe('%PDF')
        expect((await other.request.get(url, { maxRedirects: 0 })).status()).toBe(403)
    }
})

test('T30-08 guest checkout and protected status', async ({ sessions }) => {
    const { login, products: { Ball }, suffix } = sessions
    const guest = await login('guest')
    const product = '/marketplace/products/' + Ball.id
    await guest.goto(product)
    await button(guest, 'Jetzt kaufen').first().click()
    const form = guest.locator('form').filter({ has: guest.getByLabel('Kundentyp') })
    const input = label => form.getByLabel(label, { exact: true })
    await input('Land der Lieferadresse').selectOption('DE')
    for (const [label, value] of Object.entries({
        'Straße': 'Testweg', 'Nr.': '4', 'PLZ': '10115', 'Ort': 'Berlin',
        'Name': 'QA Gast', 'E-Mail': 'guest-' + suffix + '@airmius.test',
    })) await input(label).fill(value)
    await input('Zahlungsart').selectOption('bank_transfer')
    await button(form, 'Weiter zu Menge & Preis').click()
    await button(form, 'Prüfen').click()
    await form.getByRole('checkbox').check()
    await capture(guest, form.getByText('Bestellung prüfen'), 'T30-08-Gast')
    const response = responseFor(guest, 'POST', product + '/checkout')
    await button(form, 'Jetzt kaufen').click()
    expect((await response).ok()).toBe(true)
    await guest.waitForURL(/\/checkout\/guest-commerce\/\d+\/[^/]+\/bank-transfer/)
    const [, id, token] = guest.url().match(/guest-commerce\/(\d+)\/([^/]+)\//)
    const statusPath = '/checkout/guest-commerce/' + id + '/'
    expect((await guest.request.get(statusPath + 'wrong/success')).status()).toBe(403)
    await api(guest, 'get', '/public/commerce/orders/' + id + '/wrong', undefined, 404)
    const page = await guest.goto(statusPath + token + '/success')
    expect(page.status()).toBe(200)
    await expect(guest.getByText(Ball.title, { exact: false }).first()).toBeVisible()
    await expect(guest.getByText(/Status: (pending|awaiting_transfer)/)).toBeVisible()
})

test('T30-16 authorized team order, member line and protected supplier file', async ({ sessions }) => {
    const { login, club, team, kit, suffix } = sessions
    const manager = await login('manager')
    const list = '/commerce/team-bulk-orders'
    const title = 'Sammelauftrag ' + suffix
    const url = '/commerce?tab=bulk_orders'
    await manager.goto(url)
    await button(manager, 'Sammelauftrag anlegen').click()
    const editor = manager.locator('section').filter({ has: manager.getByRole('heading', { name: 'Teamsammelbestellungen', exact: true }) }).last()
    await editor.getByRole('combobox', { name: 'Verein', exact: true }).selectOption(String(club.id))
    await editor.getByRole('combobox', { name: 'Team', exact: true }).selectOption(String(team.id))
    await editor.getByRole('combobox', { name: 'Teamwear-Produkt', exact: true }).selectOption(String(kit.id))
    await editor.getByLabel('Titel (optional)').fill(title)
    await editor.getByLabel('Bestellfrist').fill(new Date(Date.now() + 604800000).toISOString().slice(0, 16))
    const creation = responseFor(manager, 'POST', '/api/v1' + list)
    await button(editor, 'Speichern').click()
    const created = await creation
    expect(created.status()).toBe(201)
    const order = (await created.json()).data
    expect(order).toMatchObject({
        club_id: club.id, team_id: team.id, marketplace_product_id: kit.id, title, accepting_orders: true,
    })
    const current = editor.locator('article').filter({ hasText: title })
    await expect(current).toBeVisible()
    const pages = editor.getByRole('navigation', { name: 'Sammelbestellungen' })
    await button(pages, 'Weiter').click()
    await expect(pages).toContainText('2 / 2')
    await expect(editor.locator('article')).toHaveCount(1)
    await expect(editor.locator('article')).toContainText('Bestand 1')
    await expect(current).toHaveCount(0)
    await button(pages, 'Zurück').click()
    await expect(current).toBeVisible()
    const buyer = await login('buyer')
    await buyer.goto(url)
    const row = buyer.locator('article').filter({ hasText: title })
    await button(row, 'Position erfassen').click()
    await row.getByLabel('Menge').fill('2')
    await row.getByLabel('Größe').fill('M')
    await row.getByLabel('Name (optional)').fill('Amin')
    await row.getByLabel('Nummer (optional)').fill('10')
    const items = responseFor(buyer, 'POST', '/api/v1' + list + '/' + order.id + '/items')
    await button(row, 'Position speichern').click()
    expect((await (await items).json()).data).toMatchObject({
        unit_price_cents: 4999, funded_share_cents: 1000, payable_unit_price_cents: 3999,
    })
    await expect(button(row, 'Position ändern')).toBeVisible()
    await expect(row.getByRole('button', { name: /Lieferantenexport/ })).toHaveCount(0)
    await capture(buyer, row, 'T30-16-Mitglied')
    const supplier = list + '/' + order.id + '/supplier-export'
    await api(buyer, 'get', supplier, undefined, 403)
    await manager.goto(url)
    const exportResponse = responseFor(manager, 'GET', '/api/v1' + supplier)
    await manager.locator('article').filter({ hasText: title }).getByRole('button', { name: /Lieferantenexport/ }).click()
    const result = (await (await exportResponse).json()).data
    expect(result.supplier.name).toBe('Teamshop ' + suffix)
    expect(result.lines).toHaveLength(1)
    expect(result.lines[0]).toMatchObject({
        quantity: 2, unit_price_cents: 4999, personalization: { name: 'Amin', number: '10', size: 'M' },
    })
})

const savePayout = async (seller, admin, suffix) => {
    const profile = await api(seller, 'put', '/commerce/seller/payout-profile', {
        account_holder: 'QA Shop ' + suffix, paypal_email: 'seller-' + suffix + '@airmius.test',
        country_code: 'DE', tax_status: 'private_occasional', beneficial_owner_confirmed: true, payout_terms_accepted: true,
    })
    expect(profile.status).toBe('review')
    await api(seller, 'post', '/commerce/seller/payouts', { method: 'paypal' }, 422)
    const approved = await api(admin, 'patch', '/admin/commerce/payout-profiles/' + profile.id, { status: 'approved' })
    expect(approved.status).toBe('approved')
}

test('T30-11 T30-12 T30-13 merchant application, profile, location, moderation', async ({ sessions }) => {
    const { login, suffix } = sessions
    const author = await login('applicant')
    const name = 'Laufshop ' + suffix
    const state = () => api(author, 'get', '/commerce/seller')
    await author.goto('/commerce?tab=create')
    const apply = author.locator('form').filter({ hasText: 'Shop-Antrag senden' })
    await apply.locator('select').selectOption('private')
    await apply.getByPlaceholder(/Shop-\/Firmenname/).fill(name)
    await apply.locator('textarea').fill('Ich verkaufe Trainingsmaterial für Leichtathletik.')
    for (const box of await apply.getByRole('checkbox').all()) await box.check()
    const submitted = responseFor(author, 'POST', '/commerce/seller-application')
    await button(apply, 'Shop-Antrag senden').click()
    await submitted
    const account = await state()
    expect(account.seller_can_sell).toBe(false)
    expect(account.seller_application.status).toBe('pending')
    const listing = {
        title: 'Trainingsband ' + suffix, description: 'Elastisches Band für das tägliche Training.',
        category: 'equipment', offer_type: 'physical_product', product_type: 'single',
        is_shippable: true, manages_stock: true, stock_quantity: 12, price_cents: 2490,
    }
    const products = '/commerce/seller/products'
    await api(author, 'post', products, listing, 422)
    await author.goto('/commerce?tab=provider')
    const profile = author.locator('form').filter({ hasText: 'Anbieterprofil speichern' })
    const fill = async (form, fields) => {
        for (const [label, value] of Object.entries(fields)) await form.getByPlaceholder(label, { exact: true }).fill(value)
    }
    await fill(profile, {
        'z. B. Airmius Run Shop': name, 'Firma, Verein oder Vor- und Nachname': 'QA Testshop',
        'support@example.com': 'info-' + suffix + '@airmius.test', DE: 'DE', PLZ: '10115',
        Stadt: 'Berlin', 'Straße': 'Testweg', Hausnummer: '4',
    })
    const saved = responseFor(author, 'POST', '/commerce/provider-profile')
    await button(profile, 'Anbieterprofil speichern').click()
    await saved
    expect((await state()).provider_profile.display_name).toBe(name)
    const location = author.locator('form').filter({ hasText: /Standort hinzufügen|Standort aktualisieren/ })
    await location.getByPlaceholder(/Name, z. B. Airmius Store/).fill('Abholstelle ' + suffix)
    await fill(location, { PLZ: '10115', Stadt: 'Berlin', 'Straße': 'Sportweg', 'Nr.': '5' })
    await location.getByLabel('Öffentlich anzeigen').check()
    const savedLocation = responseFor(author, 'POST', '/commerce/provider-locations')
    await button(location, 'Standort hinzufügen').click()
    await savedLocation
    const point = (await state()).provider_locations[0]
    expect(point.name).toBe('Abholstelle ' + suffix)
    await button(author, 'Bearbeiten').first().click()
    const pickup = 'Laufzentrum ' + suffix
    await location.getByPlaceholder(/Name, z. B. Airmius Store/).fill(pickup)
    const update = responseFor(author, 'PUT', '/commerce/provider-locations/' + point.id)
    await button(location, 'Standort aktualisieren').click()
    await update
    expect((await state()).provider_locations[0].name).toBe(pickup)
    const admin = await login('reviewer')
    const approve = '/admin/commerce/seller-applications/' + account.seller_application.id
    await api(admin, 'patch', approve, { status: 'approved' }, 422)
    await savePayout(author, admin, suffix)
    await api(admin, 'patch', approve, { status: 'approved' })
    expect((await state()).seller_can_sell).toBe(true)
    const created = await api(author, 'post', products, listing, 201)
    const moderation = '/admin/commerce/products/' + created.id + '/status'
    await api(admin, 'patch', moderation, { status: 'rejected' }, 422)
    const reason = 'Bitte Pflegehinweise ergänzen ' + suffix
    await api(admin, 'patch', moderation, { status: 'rejected', moderation_status: 'rejected', rejection_reason: reason })
    await author.goto('/commerce?tab=create')
    await expect(author.getByText(reason).first()).toBeVisible()
    await capture(author, author.getByText(reason).first(), 'T30-13-Ablehnung')
    const visitor = await login('other')
    await api(visitor, 'delete', '/commerce/seller/provider-locations/' + point.id, undefined, 403)
    const publicPath = '/public/commerce/products/' + created.id
    await api(visitor, 'get', publicPath, undefined, 404)
    const revised = await api(author, 'put', products + '/' + created.id, {
        title: listing.title, description: 'Elastisches Band für das tägliche Training, nur Handwäsche.',
        price_cents: 2990, manages_stock: true, stock_quantity: 8,
    })
    expect(revised.status).toBe('review')
    await api(visitor, 'get', publicPath, undefined, 404)
    await api(admin, 'patch', moderation, { status: 'published', moderation_status: 'approved' })
    await visitor.goto('/marketplace/products/' + created.id)
    await expect(visitor.getByText(listing.title).first()).toBeVisible()
    await visitor.getByRole('link', { name: /Anbieterprofil ansehen/ }).click()
    await expect(visitor.getByText(pickup).first()).toBeVisible()
    await capture(visitor, visitor.getByText(pickup).first(), 'T30-12-Standort')
})

test('T30-15 seller enters payout details, reviewer releases once', async ({ sessions }) => {
    const { login, suffix } = sessions
    const seller = await login('seller')
    const state = () => api(seller, 'get', '/commerce/seller')
    await seller.goto('/commerce?tab=payouts')
    const form = seller.locator('form').filter({ hasText: 'Auszahlungsdaten speichern' })
    await form.getByPlaceholder('Kontoinhaber').fill('QA Shop ' + suffix)
    await form.getByPlaceholder('PayPal-E-Mail').fill('shop-' + suffix + '@airmius.test')
    await form.getByLabel('Steuerstatus auswählen').selectOption('private_occasional')
    await form.getByPlaceholder('Steuerland (DE)').fill('DE')
    for (const box of await form.getByRole('checkbox').all()) {
        await expect(box).not.toBeChecked()
        await box.check()
    }
    await capture(seller, form, 'T30-15-Profil')
    const saved = responseFor(seller, 'POST', '/commerce/payout-profile')
    await button(form, 'Auszahlungsdaten speichern').click()
    await saved
    const profile = (await state()).payout_profile
    expect(profile).toMatchObject({ status: 'review', country_code: 'DE', tax_status: 'private_occasional' })
    const payout = '/commerce/seller/payouts'
    await api(seller, 'post', payout, { method: 'paypal' }, 422)
    const admin = await login('reviewer')
    await api(admin, 'patch', '/admin/commerce/payout-profiles/' + profile.id, { status: 'approved' })
    await seller.reload()
    const request = seller.locator('form').filter({ hasText: 'Auszahlung anfordern' })
    await request.locator('select').selectOption('paypal')
    const submitted = responseFor(seller, 'POST', '/commerce/payouts/request')
    await button(request, 'Auszahlung anfordern').click()
    await submitted
    const pending = (await state()).payouts
    expect(pending).toHaveLength(1)
    expect(pending[0]).toMatchObject({ amount_cents: 2880, orders_count: 1, status: 'requested', method: 'paypal' })
    const paid = '/admin/commerce/payouts/' + pending[0].id + '/paid'
    await api(seller, 'post', payout, { method: 'paypal' }, 422)
    expect((await api(admin, 'patch', paid, {})).status).toBe('paid')
    await api(admin, 'patch', paid, {}, 422)
    expect((await state()).payouts.map(item => item.status)).toEqual(['paid'])
    await seller.reload()
    await expect(seller.getByText(pending[0].reference)).toBeVisible()
})

test('T30-17 submit one website draft, no order', async ({ sessions }) => {
    const { login, suffix } = sessions
    const author = await login('applicant')
    const project_title = 'Website ' + suffix
    const draft = await api(author, 'post', '/commerce/seller/website-requests', {
        project_title, goals: 'Aktuelles vom Lauftreff', status: 'draft', accepted_privacy: true,
        contact_preference: 'app', request_type: 'website',
    }, 201)
    const path = '/commerce/website-requests/' + draft.id
    expect((await api(author, 'get', path)).status).toBe('draft')
    await author.goto('/commerce/website-projects/' + draft.id)
    await expect(author.getByRole('heading', { name: project_title })).toBeVisible()
    await button(author, 'Anfrage absenden').click()
    await expect(author.getByLabel('Deine Nachricht')).toBeVisible()
    expect((await api(author, 'get', path)).status).toBe('new')
    const seller = await api(author, 'get', '/commerce/seller')
    expect(seller.website_requests.map(item => item.id)).toEqual([draft.id])
    expect(await api(author, 'get', '/commerce/orders')).toEqual([])
    await capture(author, author.getByLabel('Deine Nachricht'), 'T30-17-Website')
})
