import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

// Opt in only on the dedicated database prepared by browser_qa_admin_subscription_lists.php.
test.skip(process.env.AIRMIUS_QA_ADMIN_LISTS !== '1', 'Requires isolated admin list seed and one recovery code per project')

async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

test('T33-21 offene Überweisung und zugehöriges Nutzerabo getrennt filtern', async ({ baseURL, page, request }, info) => {
    test.setTimeout(150000)
    expect(baseURL).toBe('http://127.0.0.1:44916')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const context = page.context()
    await context.route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
    const state = new URL('../../tmp/qa36admin/', import.meta.url)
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
    await page.goto('/admin/subscriptions')

    const transfers = page.locator('[data-admin-list="pending_transfers"]')
    const users = page.locator('[data-admin-list="user_subscriptions"]')
    const total = (list, number) => expect(list.locator('span[aria-live]').first()).toHaveText('Gesamt · ' + number)
    const find = async (list, query) => {
        await list.locator('input[type=search]').fill(query)
        await list.locator('button[type=submit]').click()
    }
    const oldest = 'BANK-' + suffix + '-00'
    const customer = 'abo-' + suffix + '-00@airmius.test'
    const userRows = page.locator('#user-subscriptions tbody')
    await total(transfers, 51)
    await total(users, 51)
    await expect(users.locator('option[value="past_due"]')).toHaveText('Zahlung offen')
    await expect(page.getByText(oldest, { exact: true })).toHaveCount(0)
    for (const list of [transfers, users, transfers]) {
        const before = await list.locator('[dir=ltr]').innerText()
        await list.locator('button').last().click()
        await expect(list.locator('[dir=ltr]')).not.toHaveText(before)
    }
    await expect(transfers.locator('[dir=ltr]')).toHaveText('3 / 3')
    await expect(page.getByText(oldest, { exact: true })).toBeVisible()
    await find(transfers, oldest)
    await total(transfers, 1)
    await expect(users.locator('[dir=ltr]')).toHaveText('2 / 3')
    await users.locator('select').selectOption('past_due')
    await find(users, customer)
    await total(users, 1)
    await expect(userRows.getByText(customer, { exact: true })).toBeVisible()
    await page.reload()
    await expect(users.locator('select')).toHaveValue('past_due')
    await expect(transfers.locator('input')).toHaveValue(oldest)
    await expect(page.getByText(oldest, { exact: true })).toBeVisible()
    await expect(userRows.getByText(customer, { exact: true })).toBeVisible()
    await transfers.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: info.outputPath('admin-transfer.png'), animations: 'disabled' })

    await find(transfers, 'unbekannt-' + suffix)
    await total(transfers, 0)
    await users.locator('select').selectOption('active')
    await users.locator('button[type=submit]').click()
    await total(users, 0)
    await expect(page.getByText('Keine passenden Ergebnisse.', { exact: true })).toHaveCount(2)
    await transfers.getByRole('button', { name: 'Alle', exact: true }).click()
    await total(transfers, 51)
    await total(users, 0)
    await users.getByRole('button', { name: 'Alle', exact: true }).click()
    await total(users, 51)
    await expect(users.locator('select')).toHaveValue('')
})
