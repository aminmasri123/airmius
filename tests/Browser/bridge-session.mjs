import { readFile } from 'node:fs/promises'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import { state, withFlutter } from './flutter-client.mjs'

export async function checkBridge({ baseURL, request }) {
    test.skip(!withFlutter, 'Requires the local Flutter SDK and isolated QA fixture')
    test.setTimeout(210000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
}

export async function login(page, baseURL, email) {
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    await page.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de')
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(email)
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await expect(page).not.toHaveURL(/\/login/, { timeout: 20000 })
}
