import { execFileSync } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ shopFixture: ['', { option: true }] })

async function signIn(page, baseURL, login, password, path) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(url => url.pathname === path.split('?')[0], { timeout: 20000 })
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

const button = (root, name) => root.getByRole('button', { name, exact: true })
const operation = (page, method, path) => page.waitForResponse(r =>
    r.request().method() === method && new URL(r.url()).pathname === path)

async function configure(page, product) {
    const form = page.locator('form').filter({ hasText: 'Lager und Filialen' })
    for (const [variant, location, stock] of [[0, 'Nord', 5], [1, 'Nord', 5], [2, 'Nord', 2], [2, 'West', 2]]) {
        await button(form, '+ Standort / Variante hinzufügen').click()
        const row = form.locator('fieldset').last()
        await row.getByLabel('Name', { exact: true }).fill(location + ' ' + product.suffix)
        await row.getByLabel(/Lieferländer/).fill('DE, FR')
        await row.getByLabel('Artikel / Variante').selectOption(product.variants[variant])
        await row.getByLabel(/Physischer Bestand/).fill(String(stock))
    }
    for (const [name, countries, cents] of [['Europa', 'DE, FR', 1200], ['Frankreich', 'FR', 690]]) {
        await button(form, '+ Versandregel').click()
        const rule = form.getByLabel('Preis in Cent').last().locator('../..')
        await rule.getByLabel('Name', { exact: true }).fill(name)
        await rule.getByLabel('Länder', { exact: true }).fill(countries)
        await rule.getByLabel('Preis in Cent').fill(String(cents))
    }
    await button(form, 'Bestand und Versand speichern').click()
    await expect(form.getByText('Gespeichert.', { exact: true })).toBeVisible({ timeout: 10000 })
}

async function shipping(page, quantity, status, carrier, number) {
    const row = page.locator('article').filter({ hasText: quantity + ' ×' })
    await button(row, 'Versand bearbeiten').click()
    await row.getByLabel('Status').selectOption(status)
    await row.getByLabel('Paketdienst').fill(carrier)
    await row.getByLabel('Trackingnummer').fill(number)
    await button(row, 'Versand speichern').click()
    await expect(row).toContainText(number)
    await expect(row.locator('form')).toHaveCount(0)
}

async function country(page, value, cents) {
    const result = operation(page, 'GET', '/card')
    await page.locator('select:has(option[value="FR"])').selectOption(value)
    const quote = (await (await result).json()).data.cart
    expect(quote.summary.shipping_cents).toBe(cents)
    await expect(page.locator('select:has(option[value="FR"])')).toBeEnabled()
    return quote
}

test('T43-03–06 shared inventory, line tariffs, warehouse limits and separate shipments', async ({
    page: seller, browser, baseURL, request, shopFixture,
}) => {
    test.setTimeout(150000)
    test.skip(!shopFixture, 'Requires the separate shop fixture with synthetic transfer settings.')
    expect(baseURL).toBe('http://127.0.0.1:44907')
    expect(shopFixture).toBe('browser-qa-shop')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const fixture = (...args) => {
        const output = execFileSync(process.execPath, ['scripts/browser-qa.mjs', '--shop', ...args], { encoding: 'utf8' })
        const result = output.split('\n').find(line => line.startsWith('QA_SHOP='))
        expect(result, 'Missing result for ' + args[0]).toBeDefined()
        return JSON.parse(result.slice(8))
    }
    const product = fixture('seed-shop')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + shopFixture + '/credentials.json', import.meta.url), 'utf8'))
    const logistics = '/commerce/my-products/' + product.id + '/logistics'
    const sellerApi = '/api/v1/commerce/seller/products/' + product.id
    const cartApi = '/api/v1/commerce/cart'
    const sessions = []
    async function buyerSession(path) {
        const viewport = seller.viewportSize()
        const session = await browser.newContext({ baseURL, viewport, serviceWorkers: 'block', locale: 'de-DE',
            hasTouch: viewport.width <= 768, isMobile: viewport.width < 500 })
        sessions.push(session)
        const page = await session.newPage()
        await signIn(page, baseURL, product.login, password, path)
        return page
    }
    try {
        await signIn(seller, baseURL, 'verein', password, logistics)
        await configure(seller, product)
        const buyer = await buyerSession('/card')
        await api(buyer, 'get', sellerApi + '/logistics', undefined, 403)
        const reserve = (variant, quantity, status = 201) => api(buyer, 'post', cartApi + '/items/' + product.id,
            { quantity, variant_key: product.variants[variant] }, status)
        await reserve(2, 3, 422)
        expect((await api(buyer, 'get', cartApi)).cart.items).toHaveLength(0)
        await reserve(0, 2)
        await reserve(1, 1)
        await buyer.goto('/card')
        const small = buyer.locator('article').filter({ hasText: 'QA-S' })
        await expect(small.locator('input[type="number"]')).toHaveAttribute('max', '5')
        await country(buyer, 'FR', 1380)
        await country(buyer, 'DE', 2400)
        await country(buyer, 'FR', 1380)
        const checkout = buyer.locator('form').filter({ hasText: 'Jetzt kaufen' })
        for (const [field, value] of [['Straße', 'Rue QA'], ['Nr.', '3'], ['PLZ', '57000'], ['Ort', 'Metz']]) {
            await checkout.getByPlaceholder(field, { exact: true }).fill(value)
        }
        await expect(checkout.locator('select:has(option[value="bank_transfer"])')).toHaveValue('bank_transfer')
        await checkout.getByRole('checkbox', { name: /Ich akzeptiere/ }).check()
        const placed = operation(buyer, 'POST', '/commerce/cart/checkout')
        await button(checkout, 'Jetzt kaufen').click()
        const checkoutResponse = await placed
        expect(checkoutResponse.status()).toBeLessThan(300)
        await buyer.waitForURL(url => !url.pathname.endsWith('/card'))
        const [order] = await api(buyer, 'get', '/api/v1/commerce/orders')
        expect(order).toMatchObject({ status: 'awaiting_transfer', shipping_cents: 1380, amount_cents: 7880 })
        expect(order.items.map(item => item.shipping_cents)).toEqual([690, 690])
        const pending = await api(seller, 'get', sellerApi + '/logistics')
        expect(pending.shipments).toHaveLength(0)
        const reserved = pending.product.inventories.filter(row => row.variant_key === product.variants[2])
        expect(reserved.map(row => row.reserved_quantity)).toEqual([0, 0])
        await reserve(0, 1)
        await buyer.goto('/card')
        await expect(small.locator('input[type="number"]')).toHaveAttribute('max', '3')
        expect((await country(buyer, 'FR', 690)).items[0].product.stock_quantity).toBe(3)
        expect((await country(buyer, 'DE', 1200)).items[0].product.stock_quantity).toBe(3)
        expect(fixture('confirm-shop', String(order.id)).status).toBe('completed')
        await seller.goto(logistics)
        await expect(seller.locator('article')).toHaveCount(2)
        await shipping(seller, 2, 'delivered', 'Lokaler Kurier', 'QA111')
        const delivered = seller.locator('article').filter({ hasText: 'QA111' })
        await button(delivered, 'Versand bearbeiten').click()
        await expect(delivered.getByLabel('Status')).toHaveValue('delivered')
        await expect(delivered.locator('option[value="shipped"]')).toBeDisabled()
        await buyer.goto('/commerce?tab=invoices&order=' + order.id)
        const partial = buyer.locator('#commerce-order-' + order.id)
        await expect(partial).toContainText('QA111')
        await expect(button(partial, 'Stornieren')).toHaveCount(0)
        expect((await api(buyer, 'get', '/api/v1/commerce/orders/' + order.id)).support.can_cancel).toBe(false)
        await shipping(seller, 1, 'shipped', 'DHL', 'QA222')
        await buyer.context().close()
        const fresh = await buyerSession('/commerce?tab=invoices&order=' + order.id)
        const detail = await api(fresh, 'get', '/api/v1/commerce/orders/' + order.id)
        expect(detail.items.find(x => x.sku === 'QA-S')).toMatchObject({ shipping_status: 'delivered', tracking_number: 'QA111', tracking_url: null })
        expect(detail.items.find(x => x.sku === 'QA-M')).toMatchObject({ shipping_status: 'shipped', tracking_number: 'QA222' })
        const purchase = fresh.locator('#commerce-order-' + order.id)
        for (const list of [purchase, fresh.locator('tr').filter({ hasText: 'QA111' }).filter({ hasNot: fresh.locator('button', { hasText: 'Problem melden' }) })]) {
            const first = list.getByRole('listitem').filter({ hasText: 'QA111' })
            const second = list.getByRole('listitem').filter({ hasText: 'QA222' })
            await expect(first).toContainText('Lokaler Kurier')
            await expect(first).toContainText('Zugestellt')
            await expect(first).toContainText(product.title + ' – S')
            await expect(first.getByRole('link')).toHaveCount(0)
            await expect(second).toContainText('Versendet')
            await expect(second).toContainText(product.title + ' – M')
            await expect(second.getByRole('link')).toContainText('DHL')
            await expect(second.getByRole('link')).toHaveAttribute('href', /^https:\/\/www\.dhl\.de\/.*QA222/)
        }
    } finally {
        for (const session of sessions) await session.close()
    }
})
