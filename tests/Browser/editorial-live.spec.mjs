import { execFile } from 'node:child_process'
import { readFile, realpath, writeFile } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, db, password
const email = role => 'qa-editorial-' + role + '-' + fixture.id + '@airmius.test'
const btn = (parent, name) => parent.getByRole('button', { name, exact: true })
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), new URL(page.url()).pathname).toBeLessThanOrEqual(1)
const secret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)
const login = async (page, role, target = '/feed') => {
    const origin = new URL(test.info().project.use.baseURL).origin
    await page.context().setExtraHTTPHeaders({ 'X-Airmius-QA-Editorial': 'local' })
    await page.context().route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await btn(page, 'Nur notwendige').click()
    await page.locator('#email').fill(email(role))
    await secret(page.locator('#password'), password)
    await btn(page.locator('form'), 'Anmelden').click()
    if (fixture.codes[role]) {
        await expect(page).toHaveURL(/two-factor-challenge/)
        await btn(page, 'Wiederherstellungscode').click()
        const code = fixture.codes[role].shift()
        expect(Boolean(code)).toBe(true)
        await secret(page.locator('#recovery_code'), code)
        await page.locator('form button[type="submit"]').click()
        await expect(page).not.toHaveURL(/two-factor-challenge/)
        await page.goto('/user/confirm-password?locale=de')
        await secret(page.locator('#password'), password)
        await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
        await expect(page).not.toHaveURL(/confirm-password/)
    } else await expect(page).toHaveURL(/\/feed/)
    if (target !== '/feed') await page.goto(target)
    return page
}
const signed = async (browser, role, target) => {
    const { viewport, isMobile, hasTouch, baseURL } = test.info().project.use
    const page = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try { return await login(page, role, target) }
    catch (error) { await page.close(); throw error }
}
test.beforeAll(async ({ request, baseURL }, info) => {
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-editorial',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_EDITORIAL=')).split('=')[1])
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
    db = new DatabaseSync(file, { readOnly: true })
})
test.afterAll(() => db?.close())
test.beforeEach(() => test.setTimeout(155000))


const source = key => db.prepare('select value from settings where key=?').get(key)?.value
const photo = async (page, name, color = '#4b98ee') => {
    const encoded = await page.evaluate(color => {
        const canvas = document.createElement('canvas')
        canvas.width = 64
        canvas.height = 36
        const context = canvas.getContext('2d')
        context.fillStyle = color
        context.fillRect(0, 0, canvas.width, canvas.height)
        return canvas.toDataURL('image/png').split(',')[1]
    }, color)
    return { name, mimeType: 'image/png', buffer: Buffer.from(encoded, 'base64') }
}
const imageShown = async image => {
    await expect(image).toBeVisible()
    await image.scrollIntoViewIfNeeded()
    await expect.poll(() => image.evaluate(node => node.complete && node.naturalWidth)).toBe(64)
}
const invalidImage = { name: 'text.png', mimeType: 'image/png', buffer: Buffer.from('not an image') }

test('T33-11 Hochladen und erneut speichern ohne vorherige Bildquelle zu verlieren', async ({ page, browser }) => {
    await login(page, 'publisher', '/admin/media-guidelines')
    const card = page.locator('main article').filter({ has: page.locator('input[type="file"]') }).nth(1)
    const input = card.locator('input[type="file"]')
    const save = page.locator('main section').filter({ has: page.locator('input[multiple]') }).locator('button.bg-buttonPrimary').first()
    const before = source('marketplace_visual_hero_banner')
    const post = async () => {
        const sent = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/media-guidelines/visuals') && r.request().method() === 'POST')
        await save.click()
        expect((await sent).status()).toBe(302)
        await expect(save).toBeEnabled()
    }
    await input.setInputFiles(invalidImage)
    await post()
    await expect(card.locator('p.text-readable-red')).toBeVisible()
    expect(source('marketplace_visual_hero_banner')).toBe(before)
    await input.setInputFiles(await photo(page, 'hero.png'))
    await page.locator('main input[multiple]').setInputFiles(await photo(page, 'login.png', '#eeb84b'))
    await post()
    await expect.poll(() => source('marketplace_visual_hero_banner')).not.toBe(before)
    const saved = source('marketplace_visual_hero_banner')
    const slides = JSON.parse(source('login_visual_slider'))
    expect(saved).toMatch(/^marketplace\/visuals\//)
    expect(slides.at(-1)).toMatch(/^login\/visuals\//)
    await imageShown(card.locator('img'))
    await expect(card.locator('input').first()).toHaveValue(saved)
    await expect(input).toHaveValue('')
    await post()
    await page.reload()
    await expect(card.locator('input').first()).toHaveValue(saved)
    expect(source('marketplace_visual_hero_banner')).toBe(saved)
    expect(JSON.parse(source('login_visual_slider'))).toEqual(slides)
    await imageShown(card.locator('img'))
    await imageShown(page.locator('img[src*="' + slides.at(-1) + '"]').first())
    await fits(page)
    if (process.env.AIRMIUS_QA_EDITORIAL_SNAPSHOT === '1' && test.info().project.name === 'desktop') {
        const response = await page.request.get('/admin/media-guidelines', { headers: { Accept: 'application/json' } })
        expect(response.status()).toBe(200)
        const data = (await response.json()).data
        const visual = data.visuals.find(item => item.source === saved)
        const slide = data.loginSlider.find(item => item.source === slides.at(-1))
        const images = {}
        for (const item of [visual, slide]) {
            const url = new URL(item.url)
            expect(url.origin).toBe(test.info().project.use.baseURL)
            expect(url.pathname).toBe('/storage/' + item.source)
            const image = await page.request.get(item.url, { maxRedirects: 0 })
            expect(image.status()).toBe(200)
            expect(image.headers()['content-type']).toMatch(/^image\/(webp|png)$/)
            images[item.url] = (await image.body()).toString('base64')
        }
        const directory = test.info().project.use.familyFixture === 'qa15-family' ? 'qa15-family' : 'browser-qa'
        await writeFile(new URL('../../tmp/' + directory + '/editorial-media.json', import.meta.url), JSON.stringify({
            data: { visuals: [visual], loginSlider: [slide], canManage: data.canManage }, images,
        }))
    }
    const reader = await signed(browser, 'editor', '/admin/media-guidelines')
    try {
        await expect(reader.locator('main h1')).toBeVisible()
        await expect(reader.locator('main input[type="file"]')).toHaveCount(0)
    } finally { await reader.close() }
})

test('T33-12 Regel korrigieren, deaktivieren und neu laden', async ({ page }) => {
    await login(page, 'publisher', '/admin/gamification')
    const rule = page.locator('main article').filter({ hasText: 'qa_editorial_' + fixture.id })
    const enabled = rule.locator('input[type="checkbox"]')
    await expect(enabled).toBeChecked()
    await rule.locator('input[type="number"]').first().fill('7')
    await enabled.uncheck()
    await page.locator('main button.bg-buttonPrimary').first().click()
    await expect.poll(() => db.prepare('select xp_amount,is_active from gamification_rules where id=?').get(fixture.rule))
        .toMatchObject({ xp_amount: 7, is_active: 0 })
    await page.reload()
    await expect(enabled).not.toBeChecked()
    await expect(rule.locator('input[type="number"]').first()).toHaveValue('7')
    await fits(page)
})

test('T33-10 T47-05 Kategorie, Entwurf, Vorschau, Übersetzung, Freigabe und Rücknahme', async ({ page, browser }) => {
    await login(page, 'publisher', '/admin/blog-categories')
    const category = 'QA Redaktion ' + fixture.id
    const categoryForm = page.locator('main aside form')
    await categoryForm.locator('input[required]').fill(category)
    await categoryForm.locator('button').last().click()
    const categoryId = () => db.prepare('select id from blog_categories where name=?').get(category)?.id
    await expect.poll(categoryId).toBeTruthy()
    const editor = await signed(browser, 'editor', '/admin/blogs')
    const { viewport, isMobile, hasTouch, baseURL } = test.info().project.use
    const guest = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    await guest.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await guest.context().routeWebSocket('**/*', socket => socket.close())
    await guest.context().setExtraHTTPHeaders({ 'X-Airmius-QA-Editorial': 'local' })
    const titles = {
        de: 'Vereinssport und gemeinsame Trainingswege ' + fixture.id,
        en: 'Club sports and new ways to train together ' + fixture.id,
    }
    const form = tab => tab.locator('main aside form')
    const card = (tab, lang) => tab.locator('main article').filter({ hasText: titles[lang] })
    const article = lang => db.prepare('select id,slug,translation_group,cover_image,content,status,published_by from blog_posts where title=?').get(titles[lang])
    const submit = tab => form(tab).locator('button:not([type="button"])').last()
    const state = tab => form(tab).locator('select').nth(2)
    const fill = async lang => {
        await expect(form(editor).locator('select').first()).toHaveValue(lang)
        await form(editor).locator('input[required]').fill(titles[lang])
        await form(editor).locator('input[placeholder*="automatisch"]').fill('qa-editorial-' + fixture.id + '-' + lang)
        await form(editor).locator('select').nth(1).selectOption(String(categoryId()))
        await form(editor).locator('textarea').first().fill(lang === 'de'
            ? 'Wie sich das Training im örtlichen Verein für alle offen gestalten lässt und wie die einzelnen Mannschaften voneinander lernen können.'
            : 'A practical guide to making training sessions in the local sports club more inclusive so different teams can share their ideas.')
        const content = form(editor).locator('[contenteditable="true"]')
        await content.fill(lang === 'de' ? 'Praxistipp' : 'Training guide')
        await content.press('Control+a')
        await form(editor).locator('button[title="Fett"]').click()
        await content.press('End')
        await editor.keyboard.insertText(lang === 'de' ? ' Training macht im Verein viel Freude.'.repeat(82) : ' We can all enjoy team sports together.'.repeat(82))
        if (lang === 'de') {
            await form(editor).locator('input[type="file"]').last().setInputFiles(await photo(editor, 'cover.png'))
            await form(editor).locator('input[type="file"]').first().setInputFiles(invalidImage)
            await btn(editor, 'Bild hochladen').click()
            await expect(form(editor).getByRole('alert')).toBeVisible()
            await expect(content.locator('img')).toHaveCount(0)
            await form(editor).locator('input[type="file"]').first().setInputFiles(await photo(editor, 'Training.png', '#cd6149'))
            await btn(editor, 'Bild hochladen').click()
            await imageShown(content.locator('img'))
            await expect(form(editor).getByRole('alert')).toHaveCount(0)
        }
        await expect(state(editor).locator('option[value="published"]')).toHaveCount(0)
        await submit(editor).click()
        await expect(submit(editor)).toBeEnabled()
        await expect.poll(() => article(lang)?.status).toBe('draft')
        await expect(card(editor, lang)).toBeVisible()
    }
    const change = async (lang, status) => {
        await page.goto('/admin/blogs')
        await btn(card(page, lang), 'Bearbeiten').click()
        await expect(form(page).locator('input[required]')).toHaveValue(titles[lang])
        await state(page).selectOption(status)
        await expect(submit(page)).toBeEnabled()
        const reply = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/blogs' && r.request().method() === 'GET' && !!r.request().headers()['x-inertia'])
        await submit(page).click()
        expect((await (await reply).json()).props.errors).toEqual({})
        await expect.poll(() => article(lang)?.status).toBe(status)
        await expect(form(page).locator('input[required]')).toHaveValue('')
    }
    try {
        await fill('de')
        expect(article('de').content).toMatch(/<(strong|b)>Praxistipp/)
        expect(article('de').cover_image).toContain('/storage/blog/covers/')
        const url = lang => '/blog/' + article(lang).slug + '?locale=' + lang
        expect((await guest.request.get(url('de'))).status()).toBe(404)
        await card(editor, 'de').getByRole('link', { name: 'Vorschau' }).click()
        await expect(editor).toHaveURL(/\/preview$/)
        await expect(editor.locator('main h1')).toContainText(titles.de)
        await expect(editor.locator('meta[name="robots"]').first()).toHaveAttribute('content', /noindex/)
        await imageShown(editor.locator('.blog-content img'))
        await imageShown(editor.getByAltText(titles.de))
        await fits(editor)
        await editor.goto('/admin/blogs')
        await card(editor, 'de').getByRole('button', { name: /^\+\s*en$/i }).click()
        await fill('en')
        expect(article('en').translation_group).toBe(article('de').translation_group)
        expect(article('en').cover_image).toBe(article('de').cover_image)
        await change('de', 'published')
        expect(article('de').published_by).toBe(fixture.accounts.publisher)
        await guest.goto(url('de'))
        await btn(guest, 'Nur notwendige').click()
        await expect(guest.locator('main h1')).toHaveText(titles.de)
        await imageShown(guest.locator('.blog-content img'))
        await imageShown(guest.getByAltText(titles.de))
        await expect(guest.locator('article[lang="de"] .blog-content')).toContainText('Praxistipp')
        await expect(guest.locator('main a[hreflang="en"]')).toHaveCount(0)
        await guest.goto('/blog?locale=en&search=' + fixture.id)
        await expect(guest.locator('main article[lang="de"]')).toContainText(titles.de)
        await expect(guest.locator('main article[lang="de"] [role="status"]')).toBeVisible()
        expect(await guest.content()).not.toContain(titles.en)
        expect((await guest.request.get(url('en'))).status()).toBe(404)
        expect((await guest.request.get('/api/v1/public/blog/' + article('en').slug)).status()).toBe(404)
        await editor.goto('/admin/blogs')
        await expect(btn(card(editor, 'de'), 'Bearbeiten')).toHaveCount(0)
        await card(editor, 'de').getByRole('link', { name: 'Vorschau' }).click()
        await editor.locator('main a[hreflang="en"]').click()
        await expect(editor).toHaveURL(new RegExp('/admin/blogs/' + article('en').id + '/preview$'))
        await expect(editor.locator('main h1')).toHaveText(titles.en)
        await change('en', 'published')
        await guest.goto(url('de'))
        await guest.locator('main a[hreflang="en"]').click()
        await expect(guest.locator('main h1')).toHaveText(titles.en)
        await expect(guest.locator('article[lang="en"] .blog-content')).toContainText('Training guide')
        await fits(guest)
        const feeds = new Map()
        for (const path of ['/blog/rss.xml?locale=en', '/sitemap.xml']) {
            const published = await guest.request.get(path)
            expect(published.status()).toBe(200)
            expect(await published.text()).toContain(article('en').slug)
            expect(published.headers()['cache-control']).toContain('no-cache')
            expect(published.headers().etag).toBeTruthy()
            feeds.set(path, published.headers().etag)
        }
        await change('en', 'archived')
        for (const [path, etag] of feeds) {
            const result = await guest.request.get(path, { headers: { 'If-None-Match': etag } })
            expect(result.status()).toBe(200)
            expect(await result.text()).not.toContain(article('en').slug)
            expect(await result.text()).toContain(article('de').slug)
            expect(result.headers().etag).not.toBe(etag)
        }
        expect((await guest.request.get(url('en'))).status()).toBe(404)
        await guest.goto('/blog?locale=en&search=' + fixture.id)
        await expect(guest.locator('main article[lang="de"]')).toContainText(titles.de)
        expect(await guest.content()).not.toContain(titles.en)
        await change('de', 'draft')
        expect((await guest.request.get(url('de'))).status()).toBe(404)
        expect((await guest.request.get('/api/v1/public/blog/' + article('de').slug)).status()).toBe(404)
        await guest.reload()
        await expect(guest.locator('main article')).toHaveCount(0)
        for (const lang of ['de', 'en']) {
            const revisions = db.prepare('select status from blog_post_revisions where blog_post_id=? order by id').all(article(lang).id)
            expect(revisions.map(row => row.status)).toEqual(['draft', 'published', lang === 'de' ? 'draft' : 'archived'])
        }
        await fits(page)
    } finally { await editor.close(); await guest.close() }
})
