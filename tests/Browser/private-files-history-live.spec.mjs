import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const main = page => page.locator('main')

const render = page => page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))

async function login(page, login, password, path, first = false) {
    await page.goto('/login?redirect=' + encodeURIComponent(path))
    if (first) await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(url => url.pathname === path.split('?')[0], { timeout: 20000 })
}

async function logout(page) {
    await page.locator('header button:visible').filter({ hasText: 'QA Leitung' }).first().click()
    const done = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/logout')
    await button(page, 'Abmelden').first().click()
    expect([302, 303]).toContain((await done).status())
    await expect(page).toHaveURL(url => ['/', '/login'].includes(url.pathname))
}

async function prepare(context, request, baseURL, info) {
    const isolated = baseURL === 'http://127.0.0.1:44939' && info.project.use.teamFixture === 'qa39history'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const root = new URL(isolated ? '../../tmp/qa39history/' : '../../tmp/browser-qa/', import.meta.url)
    expect(health.status()).toBe(200)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa39history/isolated33.mjs' : 'scripts/browser-qa.mjs', 'seed-search',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const seed = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    expect(seed.login).toMatch(/^qa-workspace-[a-f0-9]{10}$/)
    expect(seed.clubs.B.secondLogin).toBe(seed.login.replace('qa-workspace-', 'qa-second-'))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', root), 'utf8'))
    await localOnly(context, baseURL)
    return { ...seed, password }
}

function denyStorage() {
    for (const key of ['sessionStorage', 'localStorage']) Object.defineProperty(window, key, {
        get() { throw new DOMException('Restricted storage', 'SecurityError') },
    })
}

async function localOnly(context, baseURL) {
    await context.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await context.routeWebSocket('**/*', socket => socket.close())
}

async function checkPrivateHistory(page, values) {
    const clean = await page.evaluate(terms => {
        const raw = JSON.stringify(history.state ?? {})
        const entry = history.state?.page
        return !terms.some(value => raw.includes(value)) && !entry?.props?.auth?.user && !entry?.props?.csrf_token
    }, values)
    expect(clean).toBe(true)
}

async function findFile(page, title) {
    await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click()
    const panel = page.getByRole('dialog', { name: 'Airmius durchsuchen' })
    const response = page.waitForResponse(r => new URL(r.url()).pathname === '/search' && new URL(r.url()).searchParams.get('q') === title)
    await panel.getByRole('searchbox').fill(title)
    const result = await response
    expect(result.status()).toBe(200)
    return (await result.json()).results
}

function noStore(headers) {
    expect(headers['cache-control']).toContain('no-store')
    expect(headers['cache-control']).toContain('private')
}

test('T34-05 T34-10 | Private Dateien nach Kontowechsel, Offline-Zurück und direkte Links', async ({ page, context, request, baseURL }, info) => {
    test.setTimeout(110000)
    const { login: owner, clubs: { B }, search, password } = await prepare(context, request, baseURL, info)
    if (info.project.name === 'tablet') await context.addInitScript(denyStorage)
    const errors = []
    page.on('pageerror', () => errors.push(true))
    await login(page, owner, password, '/files', true)
    await expect(main(page)).toContainText(search.file)
    const check = () => checkPrivateHistory(page, [search.file, password])
    await check()
    const hit = (await findFile(page, search.file)).find(x => x.type === 'file' && x.title === search.file)
    expect(Number.isInteger(hit?.id)).toBe(true)
    expect(new URL(hit.url).origin).toBe(baseURL)
    expect(new URL(hit.url).pathname).toBe('/files/' + hit.id + '/preview')
    await page.keyboard.press('Escape')
    const get = action => context.request.get('/files/' + hit.id + '/' + action, {
        headers: { Accept: 'application/json' }, maxRedirects: 0,
    })
    for (const action of ['preview', 'download']) {
        const res = await get(action)
        expect(res.status()).toBe(200)
        noStore(res.headers())
        expect(res.headers()['x-frame-options']).toBe('DENY')
        expect(res.headers()['x-content-type-options']).toBe('nosniff')
        expect((await res.text()) === search.file).toBe(true)
    }
    await check()
    await logout(page)
    await context.setOffline(true)
    await page.goBack()
    await render(page)
    await expect(page.locator('body')).not.toContainText(search.file)
    await check()
    await context.setOffline(false)
    await login(page, B.secondLogin, password, '/files')
    await expect(page.locator('#app-navigation')).toBeAttached()
    await expect(main(page)).not.toContainText(search.file)
    await check()
    expect(await findFile(page, search.file)).toHaveLength(0)
    for (const action of ['preview', 'download']) {
        const res = await get(action)
        expect(res.status()).toBe(403)
        expect((await res.text()).includes(search.file)).toBe(false)
    }
    await check()
    expect(errors).toHaveLength(0)
})

test('T34-10 | Öffentliche Dateifreigabe als Gast ansehen, herunterladen und nach Widerruf prüfen', async ({ page, browser, context, request, baseURL }, info) => {
    test.setTimeout(90000)
    const { login: owner, search, password } = await prepare(context, request, baseURL, info)
    // Keep the synthetic link out of the system clipboard.
    await page.addInitScript(() => Object.defineProperty(navigator, 'clipboard', { value: { writeText: async () => {} } }))
    await login(page, owner, password, '/files', true)
    await expect(main(page)).toContainText(search.file)
    const sharing = method => page.waitForResponse(r => r.request().method() === method
        && /^\/api\/v1\/uploads\/\d+\/public-share$/.test(new URL(r.url()).pathname))
    const issued = sharing('POST')
    await button(main(page), 'Öffentlichen Link kopieren').click()
    const response = await issued
    expect(response.status()).toBe(201)
    const share = (await response.json()).data
    expect(new URL(share.url).origin === baseURL && /^\/shared-files\/[a-zA-Z0-9]{64}$/.test(new URL(share.url).pathname)).toBe(true)
    expect(share.download_url === share.url + '/download').toBe(true)
    await checkPrivateHistory(page, [share.token, password])
    const guest = await browser.newContext({ viewport: page.viewportSize(), locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await localOnly(guest, baseURL)
        expect(await guest.cookies()).toHaveLength(0)
        const viewer = await guest.newPage()
        let downloads = 0
        viewer.on('download', () => { downloads++ })
        const content = viewer.waitForResponse(r => r.url() === share.url + '/content')
        const preview = await viewer.goto(share.url)
        expect(preview.status()).toBe(200)
        noStore(preview.headers())
        expect(preview.headers()['x-frame-options']).toBe('DENY')
        expect(preview.headers()['referrer-policy']).toBe('no-referrer')
        await expect(viewer.getByRole('heading', { level: 1 })).toHaveText(search.file)
        await expect(viewer.locator('body')).toContainText('verfügbar bis')
        const html = await viewer.content()
        expect([owner + '@airmius.test', 'QA Leitung', 'private-files/', password].some(term => html.includes(term))).toBe(false)
        const inline = await content
        expect(inline.status()).toBe(200)
        noStore(inline.headers())
        expect(inline.headers()['x-frame-options']).toBe('SAMEORIGIN')
        expect(inline.headers()['content-security-policy']).toBe("default-src 'none'; sandbox; frame-ancestors 'self'")
        expect(inline.headers()['content-disposition']).toMatch(/^inline;/)
        expect(inline.request().headers().referer).toBeUndefined()
        await expect(viewer.frameLocator('iframe').locator('body')).toContainText(search.file)
        expect(downloads).toBe(0)
        const attachment = viewer.waitForEvent('download')
        await viewer.getByRole('link', { name: /Datei herunterladen/ }).click()
        const download = await attachment
        expect(download.suggestedFilename()).toBe(search.file)
        const chunks = []
        for await (const chunk of await download.createReadStream()) chunks.push(chunk)
        expect(Buffer.concat(chunks).toString('utf8')).toBe(search.file)
        expect(downloads).toBe(1)
        const revoked = sharing('DELETE')
        await button(main(page), 'Öffentliche Links widerrufen').click()
        const removed = await revoked
        expect(removed.status()).toBe(200)
        expect((await removed.json()).data.count).toBe(1)
        await expect(button(main(page), 'Öffentliche Links widerrufen')).toHaveCount(0)
        for (const path of ['', '/content', '/download']) {
            const denied = await guest.request.get(share.url + path, { maxRedirects: 0 })
            expect(denied.status()).toBe(404)
            expect((await denied.text()).includes(search.file)).toBe(false)
        }
        expect((await viewer.reload()).status()).toBe(404)
        await expect(viewer.locator('body')).not.toContainText(search.file)
    } finally {
        await guest.close()
    }
})
