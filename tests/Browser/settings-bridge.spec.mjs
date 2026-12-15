import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { checkBridge, login } from './bridge-session.mjs'
import { useApp } from './flutter-client.mjs'

test.beforeEach(checkBridge)

async function prepareMember(page, baseURL) {
    const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', 'seed-team-role'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_TEAM_ROLE='))
    const member = JSON.parse(line.slice('BROWSER_QA_TEAM_ROLE='.length))
    page.setDefaultTimeout(15000)
    await login(page, baseURL, member.email)
    return member.email
}

async function save(page, trigger) {
    const result = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === '/settings')
    await trigger.click()
    const response = await result
    expect(response.status()).toBeLessThan(400)
    return response.request().postDataJSON()
}

test('T03-10 Web and Flutter share a personal view across edits', async ({ page, baseURL }) => {
    test.setTimeout(180000)
    const email = await prepareMember(page, baseURL)
    const key = randomBytes(16).toString('hex')
    const open = page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ })
    const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    const button = name => search.getByRole('button', { name, exact: true })
    const input = search.getByRole('textbox', { name: 'Name der Ansicht' })
    await page.goto('/feed?locale=de')
    await open.click()
    await search.getByRole('searchbox').fill(key)
    await button('Ansicht speichern').click()
    await input.fill('Meine Suche')
    await button('Speichern').click()
    await expect(button('Meine Suche')).toBeVisible()

    await useApp(baseURL, key, 'start', 'saved_views', email)
    await page.reload()
    await open.click()
    await button('Mobil').click()
    await expect(search.getByRole('searchbox')).toHaveValue(key)
    await button('Gespeicherte Ansicht Mobil umbenennen').click()
    await input.fill('Web')
    await input.press('Enter')
    await expect(button('Web')).toBeVisible()

    await useApp(baseURL, key, 'verify', 'saved_views', email)
    await page.reload()
    const loaded = page.waitForResponse(r => r.url().includes('/saved-views?'))
    await open.click()
    const response = await loaded
    expect(response.ok()).toBe(true)
    expect((await response.json()).data).toEqual([])
    await expect(button('Web')).toHaveCount(0)
})

test('T02-04 T02-06 T02-11 Web theme and app menu preserve a mobile withdrawal and address', async ({ page, baseURL }) => {
    const email = await prepareMember(page, baseURL)
    const profile = page.getByRole('combobox', { name: /Profil-Sichtbarkeit/ })
    const advertising = page.getByRole('checkbox', { name: /Personalisierte Anzeigen/ })
    const key = randomBytes(16).toString('hex')
    await page.goto('/settings?tab=privacy&locale=de')
    const options = [
        ['ads_personalization_consent', advertising],
        ['ads_measurement_consent', page.getByRole('checkbox', { name: /Werbemessung|Conversion-Messung/ })],
        ['product_analytics_consent', page.getByRole('checkbox', { name: /Produktverbesserung/ })],
    ]
    for (const [index, [field, checkbox]] of options.entries()) {
        await expect(checkbox).not.toBeChecked()
        await checkbox.check()
        const patch = await save(page, page.getByRole('button', { name: 'Privatsphäre speichern', exact: true }))
        expect(patch).toEqual({ [field]: true })
        await expect(page.getByText('Privatsphäre-Einstellungen gespeichert')).toBeVisible()
        await page.reload()
        for (const [i, [, control]] of options.entries()) await expect(control).toBeChecked({ checked: i <= index })
    }
    await page.goto('/settings?tab=design&locale=de')
    const theme = page.getByRole('button', { name: /^Arena\b/ })
    await expect(theme).toBeVisible()
    await useApp(baseURL, key, 'start', 'settings', email)
    const body = await save(page, theme)
    await expect(theme).toBeEnabled()
    await page.goto('/settings?tab=privacy&locale=de')
    for (const [, control] of options) await expect(control).not.toBeChecked()
    await expect(profile).toHaveValue('private')
    expect(body).toEqual({ theme: 'arena' })
    await page.goto('/settings?tab=areas&locale=de')
    const footer = page.getByRole('region', { name: /Footer-Menü/ })
    await expect(footer).toBeVisible()
    await expect(footer.getByRole('button', { name: /Vereins-Cockpit/ })).toHaveCount(0)
    await footer.getByRole('button', { name: /Profil.*nach oben/i }).click()
    await footer.getByRole('button', { name: 'Training', exact: true }).click()
    const expected = ['profile', 'events', 'feed', 'training']
    expect(await save(page, footer.getByRole('button', { name: /Footer-Menü speichern/ }))).toEqual({ app_footer_navigation: expected })
    await expect(footer.getByRole('status')).toBeVisible()
    await page.reload()
    await expect(footer.locator('[data-footer-key]')).toHaveCount(4)
    expect(await footer.locator('[data-footer-key]').evaluateAll(nodes => nodes.map(n => n.dataset.footerKey))).toEqual(expected)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await useApp(baseURL, key, 'verify', 'settings', email)
    const second = await page.context().browser().newPage({ baseURL, viewport: page.viewportSize() })
    try {
        await prepareMember(second, baseURL)
        await second.goto('/settings?tab=areas&locale=de')
        await expect(second.locator('[data-footer-key]')).toHaveCount(5)
        await expect(second.locator('[data-footer-key]').first()).toHaveAttribute('data-footer-key', 'training')
    } finally { await second.close() }
})

test('T02-03 T02-10 Address draft survives a failed settings tab and a retry', async ({ page, baseURL }) => {
    await prepareMember(page, baseURL)
    await page.goto('/settings?tab=address&locale=de')
    const address = page.getByRole('tab', { name: 'Adresse', exact: true })
    const privacy = page.getByRole('tab', { name: 'Privatsphäre', exact: true })
    await expect(address).toHaveAttribute('aria-selected', 'true')
    const city = page.getByLabel('Stadt', { exact: true })
    const zip = page.getByLabel('PLZ', { exact: true })
    const street = page.getByLabel('Straße', { exact: true })
    const number = page.getByLabel('Hausnummer', { exact: true })
    const country = page.getByRole('button', { name: 'Land', exact: true })
    const choose = async name => {
        await country.click()
        const search = page.getByRole('combobox', { name: 'Land suchen' })
        await search.fill(name)
        await search.press('Enter')
        await expect(country).toContainText(name)
    }
    await choose('Kanada')
    await city.fill('Montréal')
    await zip.fill('H2X 1Y4')
    await street.fill('Rue du Test')
    await number.fill('12 B')
    await expect(country).toContainText('Kanada')
    await page.route(/\/settings\?.*tab=privacy/, async route => {
        const response = await route.fetch()
        const payload = await response.json()
        payload.props.errors = { privacyProviders: 'QA simulated tab failure' }
        await route.fulfill({ response, json: payload })
    }, { times: 1 })
    await privacy.click()
    const retry = page.getByRole('alert').getByRole('button', { name: /Erneut versuchen|Wiederholen/i })
    await expect(retry).toBeVisible()
    await expect(city).toHaveValue('Montréal')
    await retry.click()
    await expect(privacy).toHaveAttribute('aria-selected', 'true')
    await address.click()
    await expect(city).toHaveValue('Montréal')
    await expect(country).toContainText('Kanada')
    const store = page.getByRole('button', { name: /Adresse.*speichern/ })
    const body = await save(page, store)
    expect(body).toEqual({ country: 'CA', city: 'Montréal', street: 'Rue du Test', house_number: '12 B', postal_code: 'H2X 1Y4' })
    await expect(store).toBeEnabled()
    await page.goto('/settings?tab=address&locale=de')
    await expect(city).toHaveValue('Montréal')
    await expect(zip).toHaveValue('H2X 1Y4')
    await expect(street).toHaveValue('Rue du Test')
    await expect(number).toHaveValue('12 B')
    await expect(country).toContainText('Kanada')
    await choose('Deutschland')
    await city.fill('Dresden')
    await zip.fill('01067')
    await number.fill('8a')
    await save(page, store)
    await expect(store).toBeEnabled()
    await page.reload()
    await expect(zip).toHaveValue('01067')
    await expect(country).toContainText('Deutschland')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
})
