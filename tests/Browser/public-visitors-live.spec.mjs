import { execFile } from 'node:child_process'
import { createHash } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, password, state
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), page.url()).toBeLessThanOrEqual(1)
const safe = async (page, baseURL) => {
    await page.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
}
const visit = async (page, path) => {
    const response = await page.goto(path)
    expect(response.status(), path).toBe(200)
    await expect(page.locator('h1').first()).toBeVisible()
    await fits(page)
    return response
}
const login = async (page, email) => {
    await page.locator('#email').fill(email)
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
}

test.beforeAll(async ({ request, baseURL }, info) => {
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-public',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_PUBLIC=')).split('=')[1])
    state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
})

test.beforeEach(async ({ page, baseURL }) => {
    test.setTimeout(120000)
    await safe(page, baseURL)
})

test('T40-01 T40-08 Blog, Übersetzung, Entwurf und berechtigte Vorschau', async ({ page }) => {
    const { id, club, preview, email } = fixture
    await visit(page, '/blog')
    await button(page, 'Nur notwendige').click()
    await page.locator('main select').first().selectOption('sportwissen-' + id)
    await expect(page).toHaveURL(new RegExp('sportwissen-' + id))
    await expect(page.locator('main')).not.toContainText('Entwurf ' + id)
    await page.locator('main a[href*="/blog/de-' + id + '"]').first().click()
    await expect(page.locator('h1')).toHaveText('Training ' + id)
    await fits(page)
    await page.locator('main a[hreflang="en"]').click()
    await expect(page.locator('h1')).toHaveText('Practice ' + id)
    const cover = page.getByAltText('Practice ' + id, { exact: true })
    await expect.poll(() => cover.evaluate(img => img.naturalWidth)).toBeGreaterThan(0)
    await page.locator('.blog-content a').click()
    await expect(page).toHaveURL(new RegExp('/vereine/' + club))
    await visit(page, '/blog?locale=de')
    await page.locator('main input').first().fill('Entwurf ' + id)
    await page.locator('main input').first().press('Enter')
    await expect(page).toHaveURL(/Entwurf/)
    await expect(page.locator('main a[href*="/blog/draft-"]')).toHaveCount(0)
    const denied = await page.goto('/blog/draft-' + id)
    expect(denied.status()).toBe(404)
    expect(await denied.text()).not.toContain('Entwurf ' + id)
    await page.goto('/login?redirect=' + encodeURIComponent(new URL(preview).pathname))
    await login(page, email)
    await expect(page).toHaveURL(preview)
    await expect(page.locator('h1')).toHaveText('Entwurf ' + id)
    expect((await page.goto('/blog/draft-' + id)).status()).toBe(404)
})

test('T40-02 öffentliche Verzeichnisse, Filter, Detailziele und private Daten', async ({ page }) => {
    const { id, club, event, hidden, private: privateId, sport, email } = fixture
    await visit(page, '/vereine')
    await button(page, 'Nur notwendige').click()
    for (const [path, term, detail] of [
        ['/vereine', id, '/vereine/' + club],
        ['/veranstaltungen', id, '/veranstaltungen/' + event],
        ['/sportarten', 'Fußball', '/sportarten/' + sport],
        ['/sportstaedte', null, '/sport-in/de/stadt' + id],
    ]) {
        const response = await visit(page, path)
        const source = await response.text()
        for (const leak of [email, 'Privatweg ' + id, 'Privattermin ' + id, 'Interne Notiz ' + id, 'Intern ' + id]) {
            expect(source.includes(leak), path + ' ' + leak).toBe(false)
        }
        if (term) {
            const form = page.locator('main form').first()
            await form.locator('input').first().fill(term)
            await form.locator('button[type="submit"]').click()
            await expect(page).toHaveURL(/search=/)
        }
        await page.locator('main a[href$="' + detail + '"]').first().click()
        await expect(page).toHaveURL(new RegExp(detail + '$'))
        await fits(page)
    }
    const sponsors = await visit(page, '/sponsoren')
    const html = await sponsors.text()
    for (const leak of [email, 'Interner Kontakt ' + id, 'Intern ' + id]) expect(html.includes(leak), leak).toBe(false)
    await page.locator('main input').first().fill(id)
    await expect(page.locator('main')).toContainText('Partner QA Sport ' + id)
    await expect(page.locator('main a[href$="/vereine/' + club + '"]').first()).toBeVisible()
    for (const path of ['/vereine/' + hidden, '/veranstaltungen/' + privateId]) expect((await page.goto(path)).status()).toBe(404)
})

test('T40-03 T40-04 Vereinsantrag und Gastkurs mit isoliertem Postfach und geschütztem Status', async ({ page, baseURL }) => {
    const { id, club, course } = fixture
    await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Public': 'local' })
    for (const [kind, path, endpoint, expected] of [
        ['club', '/vereine/' + club, '/api/v1/public/clubs/' + club + '/membership-applications', 'pending'],
        ['course', '/e-learning/courses/' + course, '/api/v1/public/learning/courses/' + course + '/bookings', 'active'],
    ]) {
        await visit(page, path)
        if (kind === 'club') await button(page, 'Nur notwendige').click()
        const form = page.locator('[data-guest-form]')
        const email = 'qa-public-' + kind + '-' + id + '@airmius.test'
        await form.locator('summary').click()
        await form.locator('[autocomplete="given-name"]').fill('Mara')
        await form.locator('[autocomplete="family-name"]').fill('Gast')
        await form.locator('[autocomplete="email"]').fill(email)
        await fits(page)
        const submit = async status => {
            const reply = page.waitForResponse(r => r.url() === baseURL + endpoint && r.request().method() === 'POST')
            await form.locator('button[type="submit"]').click()
            expect((await reply).status(), endpoint).toBe(status)
        }
        await submit(202)
        const code = form.locator('[autocomplete="one-time-code"]')
        await code.fill('00000000')
        await submit(422)
        await expect(form.locator('p[role="alert"]')).toContainText('Der Code ist ungültig oder abgelaufen.')
        await expect(form).not.toContainText('validation.')
        const file = new URL(createHash('sha256').update(email).digest('hex') + '.guest-code', state)
        await code.fill(await readFile(file, 'utf8'))
        await submit(201)
        const status = form.locator('[role="status"]')
        await expect(status).toContainText(kind === 'club' ? 'wartet auf Prüfung' : 'Einschreibung ist bestätigt')
        await fits(page)
        const link = status.locator('a[target="_blank"]')
        const [result] = await Promise.all([page.waitForEvent('popup'), link.click()])
        await result.waitForLoadState('domcontentloaded')
        await expect(result.locator('main p')).toHaveText(kind === 'club' ? 'In Prüfung' : 'Eingeschrieben')
        await fits(result)
        await expect(result.locator('body')).not.toContainText(email)
        const url = new URL(result.url())
        const api = await page.request.get(url.pathname, { headers: { Accept: 'application/json' } })
        expect(api.headers()['cache-control']).toContain('no-store')
        const data = (await api.json()).data
        expect(data.status).toBe(expected)
        if (kind === 'club') expect(data.club_id).toBe(club)
        expect(Object.keys(data).sort()).toEqual(kind === 'club' ? ['club_id', 'id', 'status'] : ['id', 'status'])
        url.pathname += 'x'
        expect((await result.goto(url.href)).status()).toBe(404)
        await expect(result.locator('main p')).toHaveText('Status nicht verfügbar')
        await result.close()
        await status.locator('a[href$="/forgot-password"]').click()
        await expect(page).toHaveURL(/\/forgot-password/)
        await expect(page.locator('form input[type="email"]')).toBeVisible()
    }
})

test('T40-05 rechtliche Seiten und Sprachwechsel samt Leserichtung', async ({ page }) => {
    await visit(page, '/impressum')
    await button(page, 'Nur notwendige').click()
    for (const path of ['impressum', 'datenschutz', 'agb', 'widerruf', 'community-richtlinien', 'jugendschutz', 'cookies', 'kontakt-und-melden']) {
        await visit(page, '/' + path + '?locale=de')
        const german = await page.locator('h1').first().textContent()
        await visit(page, '/' + path + '?locale=en')
        await expect(page.locator('h1').first()).not.toHaveText(german)
        await expect(page.locator('html')).toHaveAttribute('lang', /^en/)
        await expect(page.locator('article section h2').first()).toBeVisible()
    }
    await visit(page, '/datenschutz?locale=ar')
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
    await page.locator('main header button[aria-expanded]').click()
    await button(page, 'Français').click()
    await expect(page.locator('main')).toHaveAttribute('lang', 'fr')
    await expect(page.locator('html')).toHaveAttribute('dir', 'ltr')
    await page.locator('aside a[href*="/impressum"]').click()
    await expect(page).toHaveURL(/\/impressum\?locale=fr/)
    await expect(page.locator('article section h2').first()).toBeVisible()
    await fits(page)
})

test('T40-06 T40-07 Cookie-Widerruf, geteilter Kurslink und Rückkehr nach Anmeldung', async ({ page, browser, baseURL }, info) => {
    const path = '/e-learning/courses/' + fixture.course
    await visit(page, path)
    await button(page, 'Nur notwendige').click()
    const { viewport, isMobile, hasTouch } = info.project.use
    const other = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        await safe(other, baseURL)
        await visit(other, page.url())
        await button(other, 'Alle akzeptieren').click()
        await other.reload()
        const consent = async () => {
            const cookie = (await other.context().cookies()).find(item => item.name === 'airmius_cookie_consent_v1')
            const local = await other.evaluate(() => JSON.parse(localStorage.getItem('airmius_cookie_consent_v1')))
            expect(JSON.parse(decodeURIComponent(cookie.value))).toEqual(local)
            return local
        }
        expect(await consent()).toMatchObject({ necessary: true, analytics: true, marketing: true })
        await button(other, 'Cookie-Einstellungen öffnen').first().click()
        await expect(other.locator('[role="dialog"] input:checked')).toHaveCount(2)
        await button(other, 'Nur notwendige').click()
        await other.reload()
        expect(await consent()).toMatchObject({ necessary: true, analytics: false, marketing: false })
        await button(other, 'Cookie-Einstellungen öffnen').first().click()
        await expect(other.locator('[role="dialog"] input:checked')).toHaveCount(0)
        await button(other, 'Nur notwendige').click()
        await other.locator('main article button[aria-busy]').first().click()
        await expect(other).toHaveURL(/\/login/)
        await login(other, 'sportler@airmius.test')
        await expect(other).toHaveURL(baseURL + path)
        await expect(other.locator('main')).toContainText('Gastkurs ' + fixture.id)
    } finally {
        await other.close()
    }
})

test('T40-09 XML, Robots und Webmanifest ohne private Inhalte', async ({ page, baseURL }) => {
    const { id, hidden, private: privateId } = fixture
    for (const [path, root] of [['/blog/rss.xml?locale=en', 'rss'], ['/sitemap.xml', 'urlset']]) {
        const response = await page.goto(path)
        expect(response.status()).toBe(200)
        const xml = await response.text()
        const metadata = await page.evaluate(source => {
            const doc = new DOMParser().parseFromString(source, 'application/xml')
            return [doc.documentElement.localName, doc.querySelector('parsererror')?.textContent ?? null]
        }, xml)
        expect(metadata).toEqual([root, null])
        expect(xml.includes('/blog/en-' + id + '?locale=en')).toBe(true)
        for (const leak of ['draft-' + id, '/vereine/' + hidden + '<', '/veranstaltungen/' + privateId + '<']) {
            expect(xml.includes(leak), leak).toBe(false)
        }
        if (root === 'rss') expect(xml).toContain('<language>en-US</language>')
    }
    expect(await (await page.goto('/robots.txt')).text()).toContain('Sitemap: ' + baseURL + '/sitemap.xml')
    const manifest = await (await page.goto('/site.webmanifest?locale=ar')).json()
    expect(manifest).toMatchObject({ lang: 'ar', dir: 'rtl', short_name: 'Airmius', scope: '/' })
    expect(manifest.start_url).toContain('locale=ar')
})
