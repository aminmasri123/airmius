import { execFile } from 'node:child_process'
import { join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

// Opt in only on the dedicated database prepared by browser_qa_admin_invoice_window.php.
test.skip(process.env.AIRMIUS_QA_INVOICE_WINDOW !== '1', 'Requires isolated admin list seed and one recovery code per project')

async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

test('T36-11 Rechnungseingang mit vier Quellen und 80 Seiten', async ({ baseURL, page, request }, info) => {
    test.setTimeout(150000)
    expect(baseURL).toBe('http://127.0.0.1:44938')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('invoices')
    const context = page.context()
    await context.route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
    const state = new URL('../../tmp/browser-qa-invoices/', import.meta.url)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const { suffix, admin, codes } = JSON.parse(await readFile(new URL('admin-lists.json', state), 'utf8'))
    expect(admin).toMatch(/^qa-admin-admin-[a-f0-9]{10}@airmius\.test$/)
    const project = ['desktop', 'tablet', 'smartphone'].indexOf(info.project.name)
    expect(project).toBeGreaterThanOrEqual(0)
    const index = project + Number(process.env.QA_LISTS_WEB_CODE_OFFSET || 0)
    expect(codes[index]).toBeTruthy()
    page.setDefaultTimeout(15000)
    await page.goto('/login?redirect=%2Fmarketplace')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill(admin)
    await fillSecret(page, '#password', password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
    await fillSecret(page, '#recovery_code', codes[index])
    await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
    await expect(page).not.toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
    await page.goto('/user/confirm-password?locale=de')
    await fillSecret(page, '#password', password)
    await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
    await expect(page).not.toHaveURL(/\/user\/confirm-password/, { timeout: 20000 })
    const measure = async (label, action, reference) => {
        const start = Date.now()
        await action()
        const text = page.getByText(reference, { exact: true }).filter({ visible: true })
        await expect(text).toBeVisible()
        const elapsed = Date.now() - start
        await text.scrollIntoViewIfNeeded()
        await expect(text).toBeInViewport()
        const excess = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
        expect(excess).toBeLessThanOrEqual(1)
        console.log(info.project.name, label, reference, elapsed + 'ms')
    }

    await measure('initial', () => page.goto('/admin/invoices'), 'INV-499')
    const pageLink = number => page.getByRole('link', { name: String(number), exact: true })
    await measure('second', () => pageLink(2).click(), 'SUB-374')
    await expect(page.getByText('COM-499', { exact: true }).filter({ visible: true })).toBeVisible()
    await measure('last', () => pageLink(80).click(), 'OUT-25')
    await expect(page.getByText('INV-499', { exact: true })).toHaveCount(0)
    await measure('return', () => pageLink(1).click(), 'INV-499')
    await expect(page.getByText('OUT-25', { exact: true })).toHaveCount(0)
    if (info.project.name === 'desktop') {
        const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
        const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
        const result = await promisify(execFile)(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
            '--concurrency=1', '--reporter=expanded', 'test_qa/admin_subscription_lists_bridge_test.dart'], {
            cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 100000,
            env: {
                ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: fileURLToPath(state),
                QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: fileURLToPath(state), QA_INVOICE_WINDOW: '1',
                QA_LISTS_CODE_INDEX: String(index + 3),
            },
        })
        expect(result.stdout).toContain('All tests passed!')
    }
})
