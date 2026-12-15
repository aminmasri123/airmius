import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test('T33-21 Versand, Zusatzpakete und Anfragen auf der letzten Seite ändern', async ({page,request,baseURL}) => {
    test.setTimeout(110000)
    const dir = 'browser-qa-commerce-catalog'
    expect(baseURL).toBe('http://127.0.0.1:45247')
    const { origin } = new URL(baseURL)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/' + dir + '/credentials.json', 'utf8'))
    const run = async () => (await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs','--commerce-catalog','seed-market-reports'])).stdout
    const sample = JSON.parse((await run()).split(/\r?\n/).find(s => s.startsWith('QA_MARKET_REPORTS=')).split('=')[1])
    const shop = '/admin/commerce?tab=settings'
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(shop))
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill('qa-reports-' + sample.key + '@airmius.test')
    await page.locator('#password').evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/commerce/, { timeout: 18000 })
    const list = name => page.locator('[data-admin-list="' + name + '"]')
    const open = async (tab, names) => {
        const query = new URLSearchParams({tab})
        for (const name of names) {
            query.set(name + '_search', sample.key)
            query.set(name + '_status', '1')
            query.set(name + '_page', '6')
        }
        await page.goto('/admin/commerce?' + query)
        for (const name of names) await expect(list(name)).toContainText('6 / 6')
    }
    const fits = async el => {
        await el.scrollIntoViewIfNeeded()
        expect(await el.evaluate(node => node.scrollWidth <= node.clientWidth + 1 &&
            node.getBoundingClientRect().right <= innerWidth + 1 && node.getBoundingClientRect().left >= -1)).toBe(true)
    }
    const save = async (form, method, suffix) => {
        const [response] = await Promise.all([
            page.waitForResponse(r => r.request().method() === method && r.url().endsWith(suffix)),
            form.locator('button[type="submit"],button:not([type])').last().click(),
        ])
        expect(response.status()).toBe(method === 'PATCH' ? 200 : 303)
    }

    await open('settings', ['shipping_rates', 'tax_rates'])
    const rate = page.locator('[data-admin-list="shipping_rates"] ~ form[data-rate-id="' + sample.shipping + '"]')
    const fields = rate.locator('input')
    await expect(fields.first()).toHaveValue('Post ' + sample.key + '-1')
    await fits(rate)
    await expect(fields.nth(5)).toHaveValue('')
    await fields.first().fill('Paket ' + sample.key)
    await save(rate, 'PUT', '/shipping-rates/' + sample.shipping)
    await open('settings', ['shipping_rates', 'tax_rates'])
    await expect(fields.first()).toHaveValue('Paket ' + sample.key)
    await expect(fields.nth(4)).toHaveValue('4,90')
    for (const index of [1, 2, 5]) await expect(fields.nth(index)).toHaveValue('')

    await open('marketing', ['addons', 'coupons'])
    const extra = page.getByText('Extra ' + sample.key + '-1 · Aktiv', {exact: true})
    await expect(extra).toBeVisible()
    await extra.locator('../..').getByRole('button').click()
    const editor = list('addons').locator('..').locator(':scope > form')
    await expect(editor.locator('input').first()).toHaveValue('Extra ' + sample.key + '-1')
    await editor.locator('input').first().fill('Upgrade ' + sample.key)
    await save(editor, 'PUT', '/addons/' + sample.addon)
    await open('marketing', ['addons', 'coupons'])
    await expect(page.getByText('Upgrade ' + sample.key + ' · Aktiv', {exact: true})).toBeVisible()

    await open('contacts', [])
    const leads = list('public_contact_requests')
    const search = leads.locator('input[type="search"]')
    await search.fill(sample.key)
    await leads.locator('select').first().selectOption('new')
    await search.press('Enter')
    await expect(leads.locator('[aria-live="polite"]')).toContainText('101')
    for (let i = 1; i < 6; i++) {
        const pageNumber = leads.locator('span[dir=ltr]')
        await expect(pageNumber).toHaveText(i + ' / 6')
        await pageNumber.locator('..').getByRole('button').last().click()
    }
    await expect(leads.locator('h3')).toHaveText(['Kontakt ' + sample.key + '-1'])
    const lead = leads.locator('article')
    await lead.getByRole('button').click()
    await lead.locator('select').selectOption('in_progress')
    await lead.locator('textarea').fill('Rückruf')
    await fits(lead)
    await save(lead.locator('form'), 'PATCH', '/public-contact-requests/' + sample.lead)
    await expect(leads.locator('span[dir=ltr]')).toHaveText('5 / 5')
    await search.fill(sample.key + '-1@example.test')
    await leads.locator('select').first().selectOption('in_progress')
    await search.press('Enter')
    await expect(leads.locator('article')).toContainText('Rückruf')
})
