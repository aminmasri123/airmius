import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const main = page => page.locator('main')


async function login(page, login, password, first = false) {
    await page.goto('/login?redirect=%2Ffiles')
    if (first) await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(url => url.pathname === '/files', { timeout: 20000 })
    await expect(button(page, 'Datei freigeben').first().or(page.locator('#app-navigation')).first()).toBeAttached()
}

async function local(context, origin) {
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())

}

async function prepare(context, request, baseURL) {
    expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.status()).toBe(200)
    const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', 'seed-search'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const seed = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    expect(seed.login).toMatch(/^qa-workspace-[a-f0-9]{10}$/)
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    await local(context, baseURL)
    return { ...seed, password }
}

test('T34-05 T34-10 | Replaced session hides the open document while the old tab cannot reconnect', async ({ context, page, request, baseURL }) => {
    test.setTimeout(80000)
    const { login: owner, clubs, search, password } = await prepare(context, request, baseURL)
    await login(page, owner, password, true)
    const privateText = main(page).getByText(search.file, { exact: true }).first()
    await expect(privateText).toBeVisible()
    // Ordinary offline/online transitions must leave the legitimate workspace usable.
    await context.setOffline(true)
    await expect(privateText).toBeVisible()
    await context.setOffline(false)
    await expect(privateText).toBeVisible()
    await page.route('**/session-status', route => route.abort('internetdisconnected'))
    // A delayed signal from another workspace must be reversible without losing the open page.
    await page.evaluate(() => {
        const signal = new BroadcastChannel('airmius.history')
        signal.postMessage('different-context')
        signal.close()
    })
    await expect(privateText).toBeHidden()
    await page.keyboard.press('Escape')
    await expect(privateText).toBeHidden()
    await page.unroute('**/session-status')
    await button(page, 'Erneut prüfen').click()
    await expect(privateText).toBeVisible()
    await page.route('**/session-status', route => route.abort('internetdisconnected'))
    await page.route('**/files*', route => route.abort('internetdisconnected'))
    await page.evaluate(() => {
        const channel = new BroadcastChannel('airmius.history')
        channel.onmessage = () => { window.contextChanged = true }
        window.contextProbe = channel
    })
    const token = (await context.cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
    const logout = await context.request.post('/logout', {headers:{ 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects:0})
    expect([302,303]).toContain(logout.status())
    const second = await context.newPage()
    await login(second, clubs.B.secondLogin, password)
    await expect(main(second)).not.toContainText(search.file)
    await page.bringToFront()
    await page.waitForFunction(() => window.contextChanged)
    await context.setOffline(true)
    await expect(privateText).toBeHidden({timeout:2000})
    await expect(page.getByRole('status').filter({ hasText: /Sitzung/ })).toBeVisible()
    await expect(page.getByRole('button',{name: /^(Globale Suche öffnen|Suche öffnen)$/})).toBeHidden()
    await page.unroute('**/files*')
    await page.unroute('**/session-status')
    const refreshed=page.waitForResponse(r=>r.request().isNavigationRequest() && new URL(r.url()).pathname === '/files')
    await context.setOffline(false)
    await page.evaluate(()=>window.dispatchEvent(new Event('focus')))
    expect((await refreshed).status()).toBe(200)
    await expect(main(page)).toBeVisible()
    await expect(main(page)).not.toContainText(search.file)
    await page.getByRole('button',{name:/^(Globale Suche öffnen|Suche öffnen)$/}).click()
    const field = page.getByRole('searchbox')
    await expect(field).toHaveValue('')
    const complete=page.waitForResponse(r=>new URL(r.url()).pathname==='/search')
    await field.fill(search.file)
    expect((await (await complete).json()).results).toEqual([])
})
