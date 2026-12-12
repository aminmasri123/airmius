import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

test.beforeEach(async ({ baseURL, context, request }) => {
    const origin = new URL(baseURL).origin
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa'], 'Nur die isolierte Airmius-Instanz verwenden').toBe('isolated-sqlite')

    await context.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
})

async function acceptNecessaryCookies(page) {
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
}

async function signIn(page, username) {
    const credentials = new URL('../../tmp/browser-qa/credentials.json', import.meta.url)
    const { password } = JSON.parse(await readFile(credentials, 'utf8'))
    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await acceptNecessaryCookies(page)
    await page.locator('#email').fill(username + '@airmius.test')
    // Keep the password out of Playwright's action titles in the HTML report.
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const [response] = await Promise.all([
        page.waitForResponse(item => item.request().method() === 'POST' && new URL(item.url()).pathname === '/login'),
        page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click(),
    ])
    expect(response.status()).toBe(302)
    await expect(page).not.toHaveURL(/\/login(?:[/?]|$)/, { timeout: 20_000 })
}

async function capture(page, testInfo, name) {
    const path = testInfo.outputPath(name + '.png')
    await page.screenshot({ path, animations: 'disabled' })
    await testInfo.attach(name, { path, contentType: 'image/png' })
}

test('Gast wird zur Anmeldung weitergeleitet', async ({ page }, testInfo) => {
    await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    await expect(page).toHaveURL(/\/login(?:[/?]|$)/)
    await acceptNecessaryCookies(page)
    await expect(page.locator('#email')).toBeVisible()
    await expect(page.locator('form').getByRole('button', { name: 'Anmelden', exact: true })).toBeVisible()
    const cookiePreferences = page.getByRole('button', { name: 'Cookie-Einstellungen öffnen' })
    const passwordReset = page.getByRole('link', { name: 'Passwort vergessen?' })
    await expect(cookiePreferences).toBeVisible()
    await expect(passwordReset).toBeVisible()
    const [cookie, reset] = await Promise.all([cookiePreferences.boundingBox(), passwordReset.boundingBox()])
    expect(cookie && reset).toBeTruthy()
    const overlaps = cookie.x < reset.x + reset.width && reset.x < cookie.x + cookie.width
        && cookie.y < reset.y + reset.height && reset.y < cookie.y + cookie.height
    expect(overlaps, 'Cookie-Schaltfläche und Passwort-Link bleiben getrennt bedienbar').toBe(false)
    await capture(page, testInfo, 'anmeldung')
    await passwordReset.click()
    await expect(page).toHaveURL(/\/forgot-password$/)
    await expect(page.locator('#email')).toBeVisible()
    await cookiePreferences.click()
    await expect(page.getByRole('dialog', { name: 'Cookie-Einstellungen' })).toBeVisible()
})

test('Sprachwechsel aktualisiert die URL und bleibt auf der Folgeseite aktiv', async ({ page }) => {
    await page.goto('/?locale=de&ref=qa', { waitUntil: 'domcontentloaded' })
    await acceptNecessaryCookies(page)
    await page.locator('#nav').getByRole('button', { name: 'DE', exact: true }).click()
    await page.getByRole('button', { name: 'العربية', exact: true }).click()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
    const params = new URL(page.url()).searchParams
    expect(params.get('locale')).toBe('ar')
    expect(params.get('ref')).toBe('qa')

    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
    await expect(page.locator('form').getByRole('button', { name: 'تسجيل الدخول', exact: true })).toBeVisible()
})

test('Sportler kann sich anmelden und erhält keinen Zugriff auf die Mitgliederverwaltung', async ({ page }) => {
    await signIn(page, 'sportler')
    const response = await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    expect(response.status()).toBe(403)
    await expect(page).toHaveURL(/\/club-memberships$/)
})

test('Vereinsverantwortlicher sieht nur den eigenen Verein', async ({ page }, testInfo) => {
    await signIn(page, 'verein')
    const response = await page.goto('/club-memberships', { waitUntil: 'domcontentloaded' })
    expect(response.status()).toBe(200)
    const inertia = JSON.parse(await page.locator('#app').getAttribute('data-page'))
    expect(inertia.props.clubs.map(club => club.name)).toEqual(['QA Verein A'])
    const clubSelector = page.getByRole('combobox', { name: 'Aktiver Verein', exact: true })
    await expect(clubSelector).toBeVisible()
    await expect(clubSelector.locator('option:checked')).toHaveText('QA Verein A')
    await capture(page, testInfo, 'mitgliederverwaltung')
})
