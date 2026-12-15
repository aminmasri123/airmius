import { expect, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { join } from 'node:path'
import { state, useApp, withFlutter } from './flutter-client.mjs'

test('Flutter retry → web edit → Flutter verifies and deletes → web reload', async ({ page, context, baseURL, request }) => {
    test.skip(!withFlutter, 'Requires an initialized Flutter SDK and the local QA fixture')
    test.setTimeout(210000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    await context.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())

    const id = randomBytes(16).toString('hex')
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    await page.goto('/login')
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill('sportler@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).not.toHaveURL(/\/login/, { timeout: 20000 })

    await useApp(baseURL, id, 'start')
    await page.goto('/nutrition?date=2026-03-29&section=drink')
    const drink = page.locator('article').filter({ hasText: 'QA Water ' + id.slice(0, 8) })
    await expect(drink).toHaveCount(1)
    await expect(drink).toContainText('250 ml')
    await page.goto('/nutrition?date=2026-03-29')
    const title = 'QA Bowl ' + id.slice(0, 8)
    const heading = page.getByRole('heading', { name: title, exact: true })
    await expect(heading).toHaveCount(1, { timeout: 10000 })
    await heading.locator('../..').getByTitle('Bearbeiten').click()
    const calories = page.locator('input[placeholder*="520"]')
    await expect(calories).toHaveValue('240')
    await calories.fill('300')
    const [saved] = await Promise.all([
        page.waitForResponse(r => r.request().method() === 'PATCH' && r.url().includes('/nutrition/')),
        calories.locator('xpath=ancestor::form').getByRole('button', { name: 'Speichern', exact: true }).click(),
    ])
    expect([302, 303]).toContain(saved.status())
    await expect(heading.locator('..')).toContainText('300 kcal')

    await useApp(baseURL, id, 'verify')
    await page.reload()
    await expect(page.locator('input[type=date]').first()).toHaveValue('2026-03-29')
    await expect(heading).toHaveCount(0)
    await page.goto('/nutrition?date=2026-03-29&section=drink')
    await expect(page.getByRole('heading', { name: 'Getränke', exact: true })).toBeVisible()
    await expect(drink).toHaveCount(0)
})
