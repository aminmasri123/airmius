import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ adminAssignmentsFixture: ['browser-qa', { option: true }] })

test('T33-21 T36-11 Vertrag und ausstehende Zahlung über späte Personen und Rechnungen zuordnen', async ({
    page, request, baseURL, adminAssignmentsFixture: dir,
}) => {
    test.setTimeout(110000)
    const { hostname, origin } = new URL(baseURL)
    expect(hostname).toBe('127.0.0.1')
    expect(dir).toMatch(/^[a-z0-9-]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/' + dir + '/credentials.json', 'utf8'))
    const runner = dir === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + dir + '/isolated33.mjs'
    const run = async (...args) => (await promisify(execFile)(process.execPath, [runner, 'seed-admin-assignments', ...args])).stdout
    const sample = JSON.parse((await run()).split(/\r?\n/).find(s => s.startsWith('QA_ASSIGNMENTS=')).split('=')[1])
    const payments = '/admin/payments'
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(payments))
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill('qa-assign-' + sample.key + '@airmius.test')
    await page.locator('#password').evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/payments/, { timeout: 18000 })
    const assignment = field => page.locator('[data-assignment="' + field + '"]')
    const match = async (field, query, name, lastPage = false) => {
        const panel = assignment(field)
        await panel.locator('input').fill(query)
        await panel.getByRole('button', { name: 'Suchen', exact: true }).click()
        if (lastPage) {
            for (let i = 1; i < 11; i++) {
                await expect(panel.getByText(i + ' / 11', { exact: true })).toBeVisible()
                await panel.getByRole('button', { name: 'Weiter' }).click()
            }
            await expect(panel.getByText('11 / 11', { exact: true })).toBeVisible()
        }
        await panel.getByRole('button').filter({ hasText: name }).click()
        await expect(panel.locator('bdi, p').filter({ hasText: name })).toBeVisible()
    }
    const key = sample.key
    const payer = 'Zürich ' + key
    const invoice = 'QA-' + key + '-001'
    const form = page.locator('form').filter({ has: assignment('club_id') })
    await match('club_id', 'Zielverein ' + key, 'Zielverein ' + key)
    await match('user_id', payer, payer)
    await match('invoice_id', key, invoice, true)
    await assignment('user_id').getByRole('button', { name: 'Auswahl entfernen' }).click()
    await expect(assignment('invoice_id')).not.toContainText(invoice)
    await match('user_id', payer, payer)
    await match('invoice_id', invoice, invoice)
    await form.locator('input[type=number]').fill('12')
    await form.locator('select').first().selectOption('pending')
    await expect(form.locator('input[type=date]')).toHaveValue('')
    await form.locator('select').last().selectOption('manual')
    await form.locator('textarea').fill('Prüfung 🧾 ' + key)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    await form.locator('[type=submit]').click()
    await expect(assignment('club_id').locator('input')).toBeVisible()
    await page.reload()
    await expect(page.getByText(invoice, { exact: true })).toBeAttached()
    const contracts = '/admin/operating-contracts?q=' + key
    await page.goto(contracts)
    const edit = page.getByRole('button', { name: 'Bearbeiten', exact: true })
    await edit.click()
    const dialog = page.locator('form').filter({ has: assignment('owner_user_id') })
    const method = dialog.locator('label').filter({ hasText: 'Zahlungsart' }).locator('select')
    await expect(method).toHaveValue('')
    await match('owner_user_id', key, payer, true)
    await dialog.getByRole('button', { name: 'Speichern' }).click()
    await expect(dialog).toHaveCount(0)
    await page.reload()
    await edit.click()
    await expect(assignment('owner_user_id')).toContainText(payer)
    await expect(method).toHaveValue('')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    expect(await run(key)).toContain('QA_ASSIGNMENTS_VERIFIED')
    await page.goto(contracts)
    await expect(page.getByText('QA Vertrag ' + key, { exact: true }).first()).toBeAttached()
    await expect(edit).toHaveCount(0)
    const lookup = await page.request.get('/admin/operating-contracts?lookup=users', { headers: { Accept: 'application/json' } })
    expect(lookup.status()).toBe(403)
    expect((await page.goto(payments)).status()).toBe(403)
})
