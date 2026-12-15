import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ routeFixture: ['browser-qa', { option: true }] })
const labels = {
    de: ['Sportart suchen', 'Keine Sportart gefunden.', 'Fußball', 'Erfahren', 'Hinzufügen'],
    en: ['Search sport', 'No sport found.', 'Football', 'Experienced', 'Add'],
    fr: ['Rechercher un sport', 'Aucun sport trouvé.', 'Football', 'Expérimenté', 'Ajouter'],
    ar: ['البحث عن رياضة', 'لم يتم العثور على رياضة.', 'كرة القدم', 'متمرس', 'إضافة'],
}

test('T09-01 | Sportartenformular in vier Sprachen und RTL, Erfahrung und privater Eintrag', async ({ page, browser, request, baseURL, routeFixture }, testInfo) => {
    test.setTimeout(120000)
    const origin = new URL(baseURL).origin
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    expect(['browser-qa', 'qa15-nutrition']).toContain(routeFixture)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = routeFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated19.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-routes'])
    const users = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('BROWSER_QA_ROUTES=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + routeFixture + '/credentials.json', import.meta.url), 'utf8'))
    const target = '/users/' + users.runnerId + '?tab=sports'
    const login = async (p, name) => {
        await p.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await p.context().routeWebSocket('**/*', socket => socket.close())
        await p.goto('/login?redirect=' + encodeURIComponent(target))
        await p.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
        await p.locator('#email').fill(name + '@airmius.test')
        await p.locator('#password').fill(password)
        await p.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        await p.waitForURL(/\/users\/\d+/)
    }
    await login(page, users.runner)
    const search = page.locator('#profile-sport')
    const form = page.locator('form').filter({ has: search })
    const submit = form.locator('button[type="submit"]')
    const fields = form.locator('select')
    const scope = fields.nth(2)
    const level = fields.nth(1)
    const choose = async sport => {
        await search.fill(sport)
        await form.getByText(sport, { exact: true }).first().click()
        await expect(submit).toBeEnabled()
    }
    const save = async expected => {
        const reply = page.waitForResponse(r => r.url().endsWith('/profile/sports') && r.request().method() === 'POST')
        await submit.click()
        expect((await reply).request().postDataJSON()).toMatchObject(expected)
        await expect(search).toHaveValue('')
    }
    const language = async locale => {
        await page.evaluate(language => window.axios.patch('/api/v1/me/language', { language }).then(() => true), locale)
        await page.goto(target + '&locale=' + locale)
    }
    for (const [locale, [placeholder, empty, football, advanced, add]] of Object.entries(labels)) {
        await language(locale)
        await expect(search).toHaveAttribute('placeholder', placeholder)
        expect(await form.evaluate(el => getComputedStyle(el).direction)).toBe(locale === 'ar' ? 'rtl' : 'ltr')
        await expect(submit).toHaveText(add)
        await search.fill('zzzz-test')
        await expect(form.getByText(empty, { exact: true })).toBeVisible()
        await expect(submit).toBeDisabled()
        await choose(football)
        await expect(scope).toHaveValue('private')
        await level.selectOption('advanced')
        await expect(level.locator('option:checked')).toHaveText(advanced)
        await expect(search).toHaveValue(football)
        await search.fill('zzzz-test')
        await expect(submit).toBeDisabled()
        await search.press('Escape')
        await expect(search).toHaveValue(football)
        await expect(submit).toBeEnabled()
        const clipped = await fields.evaluateAll(nodes => nodes.flatMap(el => {
            const style = getComputedStyle(el)
            const canvas = document.createElement('canvas').getContext('2d')
            canvas.font = style.font
            const width = el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) - 16
            return Array.from(el.options, o => o.text).filter(label => canvas.measureText(label).width > width)
        }))
        expect(clipped).toEqual([])
        expect(await form.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1)
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1)
    }
    await level.selectOption('beginner')
    await save({ visibility: 'private', experience_level: 'beginner' })
    await choose('تنس')
    await scope.selectOption('public')
    await save({ visibility: 'public', change_visibility: true })
    await language('de')
    const soccer = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Fußball', exact: true }) })
    await soccer.getByRole('button', { name: /Bearbeiten/ }).click()
    await expect(search).toBeFocused()
    await expect(level).toHaveValue('beginner')
    await expect(scope).toHaveValue('private')
    await level.selectOption('advanced')
    await save({ visibility: 'private', experience_level: 'advanced', change_visibility: false })
    await page.reload()
    await expect(soccer).toContainText('Erfahren')
    await expect(page.getByRole('heading', { name: 'Tennis', exact: true })).toBeVisible()
    const visitor = await browser.newContext({ baseURL, viewport: testInfo.project.use.viewport, serviceWorkers: 'block' })
    try {
        const other = await visitor.newPage()
        await login(other, users.outsider)
        await expect(other.getByRole('heading', { name: 'Tennis', exact: true })).toBeVisible()
        await expect(other.getByRole('heading', { name: 'Fußball', exact: true })).toHaveCount(0)
        await expect(other.locator('#profile-sport')).toHaveCount(0)
        const cv = () => other.evaluate(async id =>
            (await window.axios.get('/api/v1/users/' + id + '/sport-cv')).data.data, users.runnerId)
        expect((await cv()).primary_sports).toHaveLength(1)
        await page.goto('/settings?tab=privacy&locale=de')
        await page.locator('select[data-feedback-field="profile_visibility"]').selectOption('private')
        const persisted = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === '/settings')
        const privacy = page.getByRole('button', { name: 'Privatsphäre speichern', exact: true })
        await privacy.click()
        expect((await persisted).request().postDataJSON()).toEqual({ profile_visibility: 'private' })
        await expect(privacy).toBeEnabled()
        await other.reload()
        await expect(other.getByRole('heading', { name: 'Dieses Profil ist privat' })).toBeVisible()
        await expect(other.getByRole('heading', { name: 'Tennis', exact: true })).toHaveCount(0)
        expect(await cv()).toMatchObject({ visibility: 'private', primary_sports: [], top_skills: [], best_metrics: [] })
        await page.goto(target)
        await expect(soccer).toContainText('Erfahren')
    } finally {
        await visitor.close()
    }
})
