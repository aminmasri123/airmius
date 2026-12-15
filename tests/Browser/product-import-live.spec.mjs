import { execFile } from 'node:child_process'
import { readFile, writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ marketFixture: ['browser-qa', { option: true }] })
const uploadPath = '/commerce/products/import'
const shop = '/commerce?tab=create'
const dashboard = page => page.evaluate(async () =>
    (await window.axios.get('/api/v1/commerce/seller')).data.data.products)
const openFile = (input, content) => input.setInputFiles({
    name: 'Änderung für Größe 5 – Frühling.csv', mimeType: 'text/csv', buffer: Buffer.from(content),
})

test('R30-09 T35-01/02/04/12 T33-21 T36-11 Vorlage, Abbruch, Zeilenkorrektur und gespeicherte Angebote', async ({
    page, request, baseURL, marketFixture,
}) => {
    test.setTimeout(90000)
    const { hostname, origin } = new URL(baseURL)
    expect(hostname).toBe('127.0.0.1')
    expect(marketFixture).toMatch(/^[a-z0-9-]+$/i)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/' + marketFixture + '/credentials.json', 'utf8'))
    const args = marketFixture === 'browser-qa-market'
        ? ['scripts/browser-qa.mjs', '--market', 'seed-market']
        : ['scripts/browser-qa.mjs', 'seed-market']
    expect(['browser-qa-market', 'browser-qa']).toContain(marketFixture)
    const { stdout } = await promisify(execFile)(process.execPath, args)
    const prefix = 'BROWSER_QA_MARKET='
    const account = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(shop))
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(account.seller)
    await page.locator('#password').evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).toHaveURL(/\/commerce\?tab=create/, { timeout: 20000 })
    const form = page.locator('form:has(input[name="import_file"])')
    const input = form.getByLabel('Excel-Import')
    const submit = form.getByRole('button', { name: 'Importieren' })
    const alert = page.locator('#product-import-error')
    const template = page.locator('a[href$="/commerce/products/import-template"]')
    await expect(submit).toBeDisabled()
    const downloadEvent = page.waitForEvent('download')
    await template.click()
    const download = await downloadEvent
    expect(download.suggestedFilename()).toBe('airmius-marketplace-produkte-import.xlsx')
    expect((await readFile(await download.path())).subarray(0, 4).toString('hex')).toBe('504b0304')

    const before = await dashboard(page)
    const title = 'Bälle 🥎 ' + account.suffix
    const digital = 'Übung 练习 ' + account.suffix
    const csv = '\uFEFFTitel;Preis_EUR;Lagerbestand;Produkttyp;Beschreibung\n' +
        title + ';1.234,56 €;7;single;"Größe 5; Weiß"\n' + digital + ';4.95;;digital;München'
    let posts = 0
    page.on('request', r => {
        if (r.method() === 'POST' && new URL(r.url()).pathname === uploadPath) posts++
    })
    await openFile(input, csv)
    await expect(submit).toBeEnabled()
    await form.getByRole('button', { name: 'Abbrechen' }).click()
    await expect(input).toHaveValue('')
    await expect(submit).toBeDisabled()
    expect(posts).toBe(0)

    await openFile(input, csv)
    await page.getByRole('button', { name: /Anbieterprofil/ }).first().click()
    await expect(input).toHaveCount(0)
    await page.getByRole('button', { name: /Verkaufen/ }).first().click()
    await expect(input).toHaveValue('')
    await expect(submit).toBeDisabled()
    expect(posts).toBe(0)

    await openFile(input, csv.replace('4.95', '4x95'))
    await submit.click()
    await expect(alert).toContainText('Zeile 3: Preis')
    await expect(input).toHaveAttribute('aria-invalid', 'true')
    expect(await dashboard(page)).toHaveLength(before.length)
    await openFile(input, csv)
    await expect(alert).toHaveCount(0)
    await expect(input).toHaveAttribute('aria-invalid', 'false')
    for (const control of [input, submit, form.getByRole('button', { name: 'Abbrechen' })]) {
        await control.scrollIntoViewIfNeeded()
        expect(await control.evaluate(el => {
            const rect = el.getBoundingClientRect()
            return rect.left >= 0 && rect.right <= innerWidth + 1
        })).toBe(true)
    }
    await submit.click()
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible()
    await expect(input).toHaveValue('')
    await expect(submit).toBeDisabled()
    await page.reload()
    await expect(page.getByRole('heading', { name: digital, exact: true })).toBeVisible()
    const after = await dashboard(page)
    expect(after).toHaveLength(before.length + 2)
    expect(after).toEqual(expect.arrayContaining([
        expect.objectContaining({ title, description: 'Größe 5; Weiß', price_cents: 123456, stock_quantity: 7 }),
        expect.objectContaining({ title: digital, product_type: 'digital', price_cents: 495, manages_stock: false }),
    ]))
    expect(posts).toBe(2)
    const oldest = before.at(-1).title
    const batch = 'Titel;Preis_EUR;Lagerbestand\n' +
        Array.from({ length: 100 }, (_, i) => 'Satz ' + (i + 1) + ' ' + account.suffix + ';12,50;2').join('\n')
    await openFile(input, batch)
    await submit.click()
    const total = after.length + 100
    const last = Math.ceil(total / 20)
    const nav = page.getByRole('navigation', { name: 'Eigene Angebote' })
    const next = nav.getByRole('button', { name: 'Weiter' })
    const previous = nav.getByRole('button', { name: 'Zurück' })
    await expect(page.getByRole('heading', { name: 'Eigene Angebote (' + total + ')' })).toBeVisible()
    await expect(previous).toBeDisabled()
    await expect(page.getByRole('heading', { name: oldest, exact: true })).toHaveCount(0)
    const measurements = []
    const navigate = async (control, number) => {
        const request = page.waitForResponse(r => r.request().method() === 'GET'
            && r.request().headers()['x-inertia-partial-data']?.includes('myProducts')
            && new URL(r.url()).pathname === '/commerce'
            && new URL(r.url()).searchParams.get('products_page') === String(number))
        const start = Date.now()
        await control.click()
        await expect(nav).toContainText(number + ' / ' + last)
        await expect(page).toHaveURL(url => url.searchParams.get('products_page') === String(number))
        const ms = Date.now() - start
        const response = await request
        expect(response.status()).toBe(200)
        const body = await response.body()
        const props = JSON.parse(body.toString()).props
        expect(props.myProductsMeta.current_page).toBe(number)
        expect(props.myProducts.every(item => item.user_id === account.sellerId)).toBe(true)
        expect(props.myProducts.length).toBe(number === last ? total - (last - 1) * 20 : 20)
        measurements.push({ number, ms, bytes: body.length })
    }
    for (let n = 2; n < last; n++) {
        await navigate(next, n)
    }
    // Let a real notification refresh start on the penultimate page while
    // the last page is loading, then deliver that earlier response last.
    const refresh = Promise.withResolvers()
    const release = Promise.withResolvers()
    let active = false
    const intercept = async route => {
        const req = route.request()
        const keys = req.headers()['x-inertia-partial-data'] || ''
        if (new URL(req.url()).origin !== origin) return route.abort()
        if (keys.includes('myProducts') && !active) {
            active = true
            await page.evaluate(() => window.dispatchEvent(new Event('focus')))
            await refresh.promise
        } else if (active && keys.includes('notificationCenter')) {
            const response = await route.fetch({ maxRedirects: 0 })
            refresh.resolve()
            await release.promise
            return route.fulfill({ response })
        }
        return route.fallback()
    }
    const pattern = '**/commerce?**'
    await page.route(pattern, intercept)
    try {
        await navigate(next, last)
        expect(active).toBe(true)
        await page.evaluate(() => {
            const finish = event => {
                if (!event.detail.visit.only?.includes('notificationCenter')) return
                document.removeEventListener('inertia:finish', finish)
                window.qaRefreshDone = true
            }
            document.addEventListener('inertia:finish', finish)
        })
        release.resolve()
        await page.waitForFunction(() => window.qaRefreshDone, undefined, {timeout: 5000})
    } finally {
        refresh.resolve()
        release.resolve()
        await page.unroute(pattern, intercept)
    }
    await expect(page).toHaveURL(url => url.searchParams.get('products_page') === String(last))
    await expect(next).toBeDisabled()
    await expect(page.getByRole('heading', { name: oldest, exact: true })).toBeVisible()
    await page.reload()
    await expect(page.getByRole('heading', { name: oldest, exact: true })).toBeVisible()
    await navigate(previous, last - 1)
    console.log('Seller pages ' + JSON.stringify({ width: page.viewportSize().width, total, measurements }))
    await page.goBack()
    await expect(nav).toContainText(last + ' / ' + last)
    await expect(page.getByRole('heading', { name: oldest, exact: true })).toBeVisible()
    const mobile = await page.evaluate(async products_page =>
        (await window.axios.get('/api/v1/commerce/seller', {
            params: { products_page, products_per_page: 20 },
        })).data.data, last)
    expect(mobile.products_meta.total).toBe(total)
    expect(mobile.products.at(-1).title).toBe(oldest)
    expect(mobile.products.every(p => p.user_id === account.sellerId)).toBe(true)
    expect(posts).toBe(3)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    const bridge = process.env.AIRMIUS_QA_PRODUCT_HANDOFF
    if (bridge === '1' || bridge === 'flutter') {
        await writeFile('tmp/' + marketFixture + '/products-handoff.json', JSON.stringify({
            suffix: account.suffix, oldest, title, digital, total,
        }))
        if (bridge === 'flutter' && marketFixture === 'browser-qa-market') {
            test.setTimeout(180000)
            const sdk = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
            const dart = join(sdk, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
            const dir = resolve('tmp', marketFixture)
            const { stdout } = await promisify(execFile)(dart, [
                join(sdk, 'flutter_tools.snapshot'), 'test', '--no-pub', '--reporter', 'expanded',
                'test_qa/product_import_bridge_test.dart',
            ], {
                cwd: 'mobile/airmius_mobile', timeout: 90000, windowsHide: true,
                env: { ...process.env, APPDATA: dir, QA_BRIDGE_DIR: dir, QA_BRIDGE_URL: origin },
            }).catch(error => { throw new Error(error.stdout || error.stderr || error.message) })
            console.log(stdout)
        }
    }
})
