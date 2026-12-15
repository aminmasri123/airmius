import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const main = page => page.locator('main')
const isShare = url => /^\/api\/v1\/uploads\/\d+\/public-share$/.test(new URL(url).pathname)

async function login(page, login, password) {
    await page.goto('/login?redirect=%2Ffiles')
    await button(page, 'Nur notwendige').click()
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
    await context.addInitScript(() => Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: async () => { throw new DOMException('Denied', 'NotAllowedError') } },
    }))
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

test('T35-12 T36-02 | Interne Freigabe abbrechen, Empfänger filtern und bewusst teilen', async ({ context, page, request, browser, baseURL }) => {
    test.setTimeout(100000)
    const { login: owner, clubs, search, password } = await prepare(context, request, baseURL)
    const other = await browser.newContext({ baseURL, locale: 'de-DE', viewport: page.viewportSize(), serviceWorkers: 'block' })
    try {
        await local(other, baseURL)
        const member = await other.newPage()
        await login(page, owner, password)
        await login(member, clubs.A.memberLogin, password)
        const invite = await page.evaluate(async email => {
            const response = await window.axios.post('/api/v1/friends/invitations', { email })
            return response.data.data.invitation_id
        }, clubs.A.memberLogin + '@airmius.test')
        const accepted = await member.evaluate(async id =>
            (await window.axios.post('/api/v1/friends/invitations/' + id + '/accept')).status, invite)
        expect(accepted).toBe(200)
        await page.reload()
        await expect(main(page)).toContainText(search.file)
        const open = button(main(page), 'Datei freigeben')
        const select = page.locator('select:visible').filter({ has: page.locator('option', { hasText: clubs.A.member }) })
        const searchFriend = page.getByPlaceholder('Freund suchen')
        const send = page.locator('button:visible').filter({ hasText: /^(Freigeben|Teilen)$/ })
        const sent = []
        page.on('request', r => {
            if (r.method() === 'POST' && /^\/files\/\d+\/share$/.test(new URL(r.url()).pathname)) sent.push(r.method())
        })
        await open.click()
        await expect(select).toHaveValue('')
        await select.selectOption({ label: clubs.A.member })
        await searchFriend.fill('Kein Treffer')
        await expect(send).toBeDisabled()
        await searchFriend.clear()
        await expect(select).toHaveValue('')
        await select.selectOption({ label: clubs.A.member })
        await page.keyboard.press('Escape')
        await expect(searchFriend).toBeHidden()
        await open.click()
        await expect(select).toHaveValue('')
        expect(sent).toHaveLength(0)
        await member.reload()
        await expect(main(member)).not.toContainText(search.file)
        await select.selectOption({ label: clubs.A.member })
        await send.click()
        await expect(searchFriend).toBeHidden()
        expect(sent).toHaveLength(1)
        await member.reload()
        await expect(main(member)).toContainText(search.file)
    } finally { await other.close() }
})

test('T35-12 T36-02 | Öffentlicher Link bei gesperrter Zwischenablage, verlorener Antwort und Widerruf', async ({ context, request, page, baseURL }) => {
    test.setTimeout(80000)
    const { login: owner, search, password } = await prepare(context, request, baseURL)
    await login(page, owner, password)
    await expect(main(page)).toContainText(search.file)
    const issue = button(main(page), 'Öffentlichen Link kopieren')
    const revoke = button(main(page), 'Öffentliche Links widerrufen')
    const manual = page.getByRole('textbox', { name: 'Öffentlicher Link' })
    const issued = page.waitForResponse(r => r.request().method() === 'POST' && isShare(r.url()))
    await issue.click()
    const response = await issued
    expect(response.status()).toBe(201)
    expect(Number(response.request().headers()['x-airmius-file-actor'])).toBeGreaterThan(0)
    const share = (await response.json()).data
    expect(new URL(share.url).origin === baseURL).toBe(true)
    await expect(manual).toBeVisible()
    expect(await manual.inputValue() === share.url).toBe(true)
    await page.keyboard.press('Escape')
    await expect(manual).toBeHidden()
    expect((await request.get(share.url)).status()).toBe(200)
    const remove = async () => {
        const revoked = page.waitForResponse(r => r.request().method() === 'DELETE' && isShare(r.url()))
        await revoke.click()
        expect((await (await revoked).json()).data.count).toBe(1)
        await expect(revoke).toHaveCount(0)
    }
    await remove()
    const revoked = await request.get(share.url)
    expect(revoked.status()).toBe(404)
    expect(revoked.headers()['cache-control']).toContain('no-store')
    expect(await revoked.text()).toContain('ungültig oder wurde widerrufen')
    let posts = 0
    await page.route('**/api/v1/uploads/*/public-share', async route => {
        if (route.request().method() !== 'POST') return route.fallback()
        posts++
        const stored = await route.fetch()
        expect(stored.status()).toBe(201)
        await route.abort()
    })
    page.on('dialog', dialog => dialog.accept())
    await issue.click()
    await expect(revoke).toBeVisible({ timeout: 10000 })
    await expect(manual).toBeHidden()
    expect(posts).toBe(1)
    await remove()
})
