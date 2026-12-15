import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test('T33-21 OSS trennt Bestellungen nach Währung in den Handelseinstellungen', async ({page,request,baseURL}) => {
    const dir = 'browser-qa-commerce-reports'
    expect(baseURL).toBe('http://127.0.0.1:45246')
    const { origin } = new URL(baseURL)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/' + dir + '/credentials.json', 'utf8'))
    const run = async () => (await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs','--commerce-reports','seed-market-reports'])).stdout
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
    const totals = page.getByTestId('oss-totals')
    await expect(totals).toBeVisible()
    await expect(page.getByRole('heading', { name: 'OSS · Länder und Währungen' })).toBeVisible()
    await expect(totals.locator('strong')).toHaveText(['DE · EUR', 'DE · USD'])
    const euro = totals.locator(':scope > div').first()
    await expect(euro).toContainText('Bestellungen · 2')
    for(const text of ['Brutto','23,92','Netto','20,10','Steuer','3,82']) await expect(euro).toContainText(text)
    const usd = totals.locator(':scope > div').last()
    await expect(usd).toContainText('Bestellungen · 1')
    await expect(usd).toContainText('11,96')
    await expect(totals).not.toContainText('commerce.oss')
    await totals.scrollIntoViewIfNeeded()
    expect(await totals.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
        el.getBoundingClientRect().right <= innerWidth + 1 && el.getBoundingClientRect().left >= -1)).toBe(true)
})
