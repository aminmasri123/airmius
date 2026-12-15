import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const profile = '/settings?tab=profile'
const button = (root, name) => root.getByRole('button', { name, exact: true })
const editor = page => page.locator('form:has(#first_name)')
const save = page => editor(page).locator('button[type=submit]').click()
const clock = (page, seconds) => page.setExtraHTTPHeaders({
    'X-Airmius-QA-Identity': 'local', 'X-Airmius-QA-Elapsed': String(seconds),
})

async function workspace({ request, baseURL }, info) {
    test.setTimeout(110000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-workspace',
    ])
    const result = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const login = async (page, account, path, fresh = true) => {
        if (fresh) {
            await page.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
            await page.routeWebSocket('**/*', socket => socket.close())
            await clock(page, 0)
        }
        await page.goto('/login?redirect=' + encodeURIComponent(path))
        if (fresh) await button(page, 'Nur notwendige').click()
        await page.locator('#email').fill(account + '@airmius.test')
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await button(page.locator('form'), 'Anmelden').click()
        await expect(page).not.toHaveURL(/\/login/, { timeout: 15000 })
        if (page.url() !== baseURL + path) await page.goto(path)
    }
    return { club: result.clubs.A, owner: result.login, login }
}

async function fits(page, element) {
    await expect(element).toBeVisible()
    const layout = await element.evaluate(el => ({
        content: el.scrollWidth - el.clientWidth,
        document: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    }))
    expect(layout.content, new URL(page.url()).pathname + ' text').toBeLessThanOrEqual(1)
    expect(layout.document, new URL(page.url()).pathname + ' page').toBeLessThanOrEqual(1)
}

async function checkMembers(page, club, owner, name) {
    const card = login => page.locator('article[data-member-id]').filter({
        has: page.getByText(login + '@airmius.test', { exact: true }),
    })
    const check = async (user, role) => {
        const row = card(user)
        await button(row, 'Bearbeiten').click()
        await expect(row.locator('fieldset input[type=checkbox]:checked')).toHaveCount(1)
        await expect(row.locator('fieldset input[value="' + role + '"]')).toBeChecked()
        await expect(row.locator('select[id$="-membership-status"]')).toHaveValue('active')
    }
    await check(owner, 'owner')
    await check(club.memberLogin, 'member')
    const link = card(club.memberLogin).getByRole('link', { name, exact: true })
    await fits(page, link)
    const data = JSON.parse(await page.locator('#app').getAttribute('data-page')).props
    const id = Number(await card(club.memberLogin).getAttribute('data-member-id'))
    const ownerId = Number(await card(owner).getAttribute('data-member-id'))
    expect(data.clubs.find(c => c.id === club.id).owner_id).toBe(ownerId)
    return { id, ownerId }
}

test('T34-08 T34-09 T35-02 member profile, club roles, text, export and expired session', async ({ page, browser, request, baseURL }, info) => {
    const { club, owner, login } = await workspace({ request, baseURL }, info)
    const { viewport, isMobile, hasTouch } = info.project.use
    const manager = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    try {
        const path = '/club-memberships?club_id=' + club.id + '&tab=members'
        await login(manager, owner, path)
        await manager.reload()
        const before = await checkMembers(manager, club, owner, club.member)
        await login(page, club.memberLogin, profile)
        const form = editor(page)
        const first = 'Zoë'
        const last = 'Müller' + 'é'.repeat(114)
        const name = first + ' ' + last
        const bio = 'A & B <U18> · Élève 🏅 ' + 'Ü'.repeat(160)
        await form.locator('#first_name').fill(first)
        await form.locator('#last_name').fill(last)
        await form.locator('#bio').fill(bio)
        await save(page)
        await expect(form.getByText('Profilinformationen wurden gespeichert.')).toBeVisible()
        await page.reload()
        await expect(form.locator('#first_name')).toHaveValue(first)
        await expect(form.locator('#last_name')).toHaveValue(last)
        await expect(form.locator('#bio')).toHaveValue(bio)
        await manager.reload()
        expect(await checkMembers(manager, club, owner, name)).toEqual(before)
        await page.goto('/users/' + before.id)
        await fits(page, page.locator('section h1').filter({ hasText: name }))
        await fits(page, page.getByText(bio, { exact: true }).first())
        await expect(page.locator('u18')).toHaveCount(0)
        await page.goto('/settings?tab=privacy')
        const [file] = await Promise.all([
            page.waitForEvent('download'), page.locator('a[href*="privacy/export"]').first().click(),
        ])
        const exported = JSON.parse(await readFile(await file.path(), 'utf8'))
        expect(exported.profile).toMatchObject({ name, first_name: first, last_name: last, bio })
        await page.goto(profile)
        const draft = 'Zweiter Entwurf · U18'
        await form.locator('#bio').fill(draft)
        await clock(page, 14400)
        await save(page)
        await expect(page.getByRole('alert').filter({ hasText: /Sitzung ist abgelaufen/ }).first()).toBeVisible()
        await expect(form.locator('#bio')).toHaveValue(draft)
        await login(page, club.memberLogin, profile, false)
        await expect(form.locator('#bio')).toHaveValue(bio)
        await manager.reload()
        expect(await checkMembers(manager, club, owner, name)).toEqual(before)
    } finally { await manager.close() }
})

test('T35-01 T35-02 profile required names and Unicode length boundaries', async ({ page, request, baseURL }, info) => {
    const { club, login } = await workspace({ request, baseURL }, info)
    await login(page, club.memberLogin, profile)
    const form = editor(page)
    const first = form.locator('#first_name')
    const last = form.locator('#last_name')
    const bio = form.locator('#bio')
    await first.fill('')
    await save(page)
    await expect(form.locator('#first_name:invalid')).toBeVisible()
    await first.fill('   ')
    await last.fill('   ')
    await save(page)
    await expect(form.getByRole('alert').filter({ hasText: /Pflichtfeld/ })).toHaveCount(2)
    await expect(first).toHaveAttribute('aria-invalid', 'true')
    await expect(first).toBeFocused()
    await first.fill('É')
    await last.fill('Ö')
    await bio.fill('🏅')
    await save(page)
    await expect(form.getByText('Profilinformationen wurden gespeichert.')).toBeVisible()
    await page.reload()
    await expect(first).toHaveValue('É')
    await expect(last).toHaveValue('Ö')
    await expect(bio).toHaveValue('🏅')
    const longName = 'ä'.repeat(119) + 'é'
    const longBio = 'ö'.repeat(999) + '🏅'
    const posts = []
    page.on('request', r => {
        if (r.method() === 'POST' && new URL(r.url()).pathname === '/user/profile-information') posts.push(r.method())
    })
    await first.fill(longName + 'X')
    await last.fill(longName + 'Y')
    await bio.fill(longBio + 'Z')
    await save(page)
    await expect(form.getByRole('alert').filter({ hasText: '120' })).toHaveCount(2)
    await expect(form.getByRole('alert').filter({ hasText: '1000' })).toHaveCount(1)
    await expect(first).toBeFocused()
    expect(posts).toHaveLength(0)
    await first.fill(longName)
    await save(page)
    await expect(form.getByRole('alert').filter({ hasText: '120' })).toHaveCount(1)
    await expect(form.getByRole('alert').filter({ hasText: '1000' })).toHaveCount(1)
    await expect(last).toBeFocused()
    expect(posts).toHaveLength(0)
    await last.fill(longName)
    await bio.fill(longBio)
    await expect(form.getByRole('alert').filter({ hasText: /120|1000/ })).toHaveCount(0)
    await save(page)
    await expect(form.getByText('Profilinformationen wurden gespeichert.')).toBeVisible()
    expect(posts).toHaveLength(1)
    await page.reload()
    await expect(first).toHaveValue(longName)
    await expect(last).toHaveValue(longName)
    await expect(bio).toHaveValue(longBio)
    await fits(page, form)
})
