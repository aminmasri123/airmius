import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const responseFor = (page, method, path) => page.waitForResponse(r =>
    r.request().method() === method && new URL(r.url()).pathname === path)
async function capture(page, locator, title) {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function send(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: path, data, validateStatus: () => true })
        return { status: res.status, data: res.data, errors: res.data?.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}
const api = async (page, method, path, data, status) => (await send(page, method, '/api/v1' + path, data, status))?.data
async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    sponsorFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, sponsorFixture }, use, testInfo) => {
        test.setTimeout(320000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + sponsorFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = sponsorFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + sponsorFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-sponsor'])
        const prefix = 'BROWSER_QA_SPONSOR='
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        const contexts = []
        const login = async role => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            await page.goto('/login?redirect=%2Fsponsoren', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(fixture[role] ?? role + '@airmius.test')
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            if (role === 'reviewer') {
                await expect(page).toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
                await fillSecret(page, '#recovery_code', fixture.recovery_code)
                await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
                await expect(page).not.toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.goto('/user/confirm-password?locale=de')
                await fillSecret(page, '#password', password)
                await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
                await expect(page).not.toHaveURL(/\/user\/confirm-password/, { timeout: 20000 })
            } else {
                await expect(page).toHaveURL(/\/sponsoren(?:[/?]|$)/, { timeout: 20000 })
            }
            return page
        }
        try {
            await use({ login, ...fixture, script, state: resolve("tmp", sponsorFixture) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

const workspace = async page => api(page, 'get', '/sponsor-workspace')
const inputImage = async (page, color = '#1876ae', type = 'image/png') =>
    Buffer.from(await page.evaluate(({ color, type }) => {
        const canvas = document.createElement('canvas')
        canvas.width = 180
        canvas.height = 90
        const ctx = canvas.getContext('2d')
        ctx.fillStyle = color
        ctx.fillRect(0, 0, canvas.width, canvas.height)
        ctx.fillStyle = '#ce8433'
        ctx.fillRect(30, 20, 120, 50)
        return canvas.toDataURL(type).split(',')[1]
    }, { color, type }), 'base64')

async function createBrand(page, name) {
    await page.goto('/sponsor-cockpit')
    await page.getByRole('button', { name: /Markenprofil anlegen/ }).first().click()
    const form = page.locator('form').filter({ has: page.getByLabel('Markenname') })
    await form.getByLabel('Markenname').fill(name)
    await form.getByLabel(/Rechtlicher Unternehmens/).fill(name + ' GmbH')
    await form.getByLabel('Region', { exact: true }).fill('Berlin')
    await form.getByLabel('Ort', { exact: true }).fill('Berlin')
    await form.getByLabel(/Register-/).fill('HRB 123')
    await form.getByLabel(/USt-IdNr/).fill('DE123456789')
    await form.getByLabel('Ansprechperson').fill('QA Kontakt')
    await form.locator('input[type=email]').fill('qa-marke@airmius.test')
    await form.getByLabel(/Website/).fill('https://example.test/marke')
    await form.locator('input[type=checkbox]').first().check()
    await form.locator('input[type=checkbox]').last().check()
    await form.locator('button[type=submit]').click()
    await expect(form).toBeHidden()
    const profile = (await workspace(page)).own_profile
    expect(profile).toMatchObject({
        name, legal_name: name + ' GmbH', region: 'Berlin', city: 'Berlin', country_code: 'DE',
        registration_number: 'HRB 123', vat_id: 'DE123456789', email: 'qa-marke@airmius.test',
        contact_name: 'QA Kontakt', website: 'https://example.test/marke', verification_status: 'pending_review',
        legal_accuracy_accepted: true, data_privacy_accepted: true,
    })
    await page.reload()
    await expect(page.getByText(name, { exact: true }).first()).toBeVisible()
    return profile
}

async function flutter(baseURL, sessions, email, id, key, phase, sponsor, scenario = 'sponsor_reply') {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const args = [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--concurrency=1', '--reporter', 'expanded',
        'test_qa/' + scenario + '_bridge_test.dart']
    const result = await promisify(execFile)(dart, args, {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 110000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: sessions.state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: sessions.state, QA_BRIDGE_ID: key + ':' + id,
            QA_BRIDGE_SPONSOR: sponsor, QA_BRIDGE_ACCOUNT: email + '@airmius.test', QA_BRIDGE_PHASE: phase,
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}



test('T29-02 transparent sponsor logos in directory, profile and campaign', async ({ sessions, page: guest, baseURL }, testInfo) => {
    const { login, suffix } = sessions
    const author = await login('newcomer')
    const brand = 'Nord ' + suffix
    const { id } = await createBrand(author, brand)
    const origin = new URL(baseURL).origin
    await guest.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await guest.context().routeWebSocket('**/*', socket => socket.close())
    await author.getByRole('button', { name: /Markenprofil bearbeiten/ }).first().click()
    const form = author.locator('form').filter({ has: author.getByLabel('Markenname') })
    await form.locator('summary').click()
    const input = form.getByLabel('Logo hell', { exact: true })
    for (const bad of ['ftp://invalid.test/image', origin + '/up', origin + '/missing-r28-' + suffix + '.png']) {
        await input.fill(bad)
        await input.blur()
        await expect(form.getByRole('alert').first()).toContainText('Bild konnte nicht geladen werden')
    }
    await input.fill('')
    await input.blur()
    await expect(form.getByRole('alert')).toHaveCount(0)
    const fieldsBySlot = ['logo', 'logo_light', 'logo_dark']
    const read = async () => (await workspace(author)).own_profile
    const upload = form.locator('input[type=file]')
    for (const [i, field] of fieldsBySlot.entries()) {
        const buffer = Buffer.from(await author.evaluate(i => {
            const canvas = document.createElement('canvas')
            canvas.width = 360
            canvas.height = 120
            const ctx = canvas.getContext('2d')
            ctx.fillStyle = ['#138671', '#19497e', '#f7d96c'][i]
            ctx.font = 'bold 42px Arial'
            ctx.fillText(['NORD', 'NORD HELL', 'NORD DUNKEL'][i], 15, 75)
            return canvas.toDataURL('image/png').split(',')[1]
        }, i), 'base64')
        const response = responseFor(author, 'POST', '/sponsor-cockpit/profile/logo')
        await upload.nth(i).setInputFiles({ name: field + '.png', mimeType: 'image/png', buffer })
        expect((await response).status()).toBe(302)
        await expect(upload.nth(i)).toBeEnabled()
        await expect.poll(async () => (await read())[field]).toBeTruthy()
    }
    const before = await read()
    expect(new Set(fieldsBySlot.map(key => before[key])).size).toBe(3)
    for (const [label, url] of [['Logo hell', before.logo_light], ['Logo dunkel', before.logo_dark]]) {
        const field = form.getByLabel(label, { exact: true })
        await field.clear()
        await field.blur()
        await field.fill(url)
        await field.blur()
    }
    await expect(form.getByRole('alert')).toHaveCount(0)
    await capture(author, upload.last().locator('..'), 'editor')
    await form.locator('button[type=submit]').click()
    await expect(form).toBeHidden()
    const logo = before.logo
    expect(await read()).toMatchObject({ logo, logo_light: before.logo_light, logo_dark: before.logo_dark })
    const reviewer = await login('reviewer')
    await api(reviewer, 'post', '/sponsor-management/' + id + '/review', { decision: 'verified' })
    const name = 'Sommertraining ' + suffix
    const campaigns = '/commerce/seller/campaigns'
    const target = new URL('/sponsoren?aktion=' + suffix, author.url()).href
    const fields = {
        sponsor_id: id, name, headline: name, primary_text: 'Jetzt das Probetraining besuchen',
        target_url: target, objective: 'leads', placement: 'sponsor_section', creative_format: 'banner_wide',
        creative_image_url: logo, budget_cents: 5000, daily_budget_cents: 0,
        starts_at: new Date(Date.now() - 600000).toISOString(),
        ends_at: new Date(Date.now() + 3600000).toISOString(),
    }
    const ad = await api(author, 'post', campaigns, fields, 201)
    const path = campaigns + '/' + ad.id
    const metrics = async () => (await workspace(author)).campaigns.find(c => c.id === ad.id)
    expect(await metrics()).toMatchObject({ name, sponsor_id: id, status: 'draft', impressions: 0, budget_cents: 5000 })
    const placement = async page => send(page, 'get', '/ads/active?placement=sponsor_section&defer_impression=1')
    expect((await placement(author))?.id).not.toBe(ad.id)
    const status = (page, status, code = 200) => api(page, 'patch', path + '/status', { status }, code)
    await status(author, 'active', 422)
    const order = await api(author, 'post', path + '/payment', { provider: 'bank_transfer', accepted_terms: true }, 201)
    expect(order.amount_cents).toBe(5000)
    await api(reviewer, 'post', '/admin/commerce/orders/' + order.id + '/mark-paid', { payment_method: 'bank_transfer', confirmed: true })
    expect((await metrics()).status).toBe('pending_review')
    await api(reviewer, 'patch', '/admin/commerce/campaigns/' + ad.id + '/status', { status: 'active' })
    try {
        expect(await placement(author)).toMatchObject({ id: ad.id, image_url: logo,
            image_light_url: before.logo_light, image_dark_url: before.logo_dark })
        await guest.goto('/sponsoren')
        await button(guest, 'Nur notwendige').click()
        for (const theme of ['air', 'dark']) {
            const expected = theme === 'dark' ? before.logo_dark : before.logo_light
            await guest.evaluate(theme => localStorage.setItem('theme', theme), theme)
            await guest.reload()
            await expect(guest.locator('html')).toHaveClass(new RegExp('theme-' + theme))
            const check = async image => {
                await image.scrollIntoViewIfNeeded()
                await expect(image).toHaveAttribute('src', expected)
                await expect(image).toHaveCSS('object-fit', 'contain')
                await expect.poll(() => image.evaluate(node => [node.naturalWidth, node.naturalHeight])).toEqual([360, 120])
            }
            const adBox = guest.locator('[data-ad-placement=sponsor_section]')
            await adBox.scrollIntoViewIfNeeded()
            await expect(adBox).toContainText(name)
            const badge = adBox.getByText('Anzeige', { exact: true })
            await expect(badge).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
            await check(adBox.locator('img'))
            await capture(guest, adBox, theme + '-ad')
            const card = guest.locator('article').filter({ hasText: brand })
            await check(card.locator('img'))
            await button(card, 'Profil ansehen').click()
            const dialog = guest.getByRole('dialog', { name: 'Sponsorprofil' })
            await check(dialog.locator('img'))
            await capture(guest, dialog, theme + '-profile')
        }
        await guest.route(before.logo_dark, route => route.fulfill({ status: 404, body: '' }))
        await guest.reload()
        const fallbackAd = guest.locator('[data-ad-placement=sponsor_section] img')
        await guest.locator('[data-ad-placement=sponsor_section]').scrollIntoViewIfNeeded()
        await expect(fallbackAd).toHaveAttribute('src', logo)
        const fallbackProfile = guest.locator('article').filter({ hasText: brand }).locator('img')
        await fallbackProfile.scrollIntoViewIfNeeded()
        await expect(fallbackProfile).toHaveAttribute('src', logo)
        for (const image of [fallbackAd, fallbackProfile]) {
            await expect.poll(() => image.evaluate(node => node.naturalWidth)).toBe(360)
        }
        if (testInfo.project.name === 'desktop' && process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1') {
            await flutter(baseURL, sessions, 'sportler', id, suffix.padEnd(32, '0'), 'start', brand, 'sponsor_logo')
        }
    } finally {
        if ((await metrics()).status === 'active') await status(author, 'paused')
    }
})

test('T29-04 T29-05 approve and decline via club notifications with private replies', async ({ sessions, baseURL }, testInfo) => {
    const { login, script, suffix, brandProfile } = sessions
    const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-workspace'])
    const workspaceLine = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { login: manager, clubs } = JSON.parse(workspaceLine.slice('BROWSER_QA_WORKSPACE='.length))
    const [sponsor, club, foreign] = [await login('brand'), await login(manager), await login('club')]
    const withApp = testInfo.project.name === 'desktop' && process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1'
    const run = async (target, approve, mobile = false) => {
        const label = approve ? 'Angenommen' : 'Abgelehnt'
        const reply = (mobile ? 'Mobil ' : 'Web ') + label + ' ' + suffix
        const title = 'Paket ' + reply
        const message = 'Trainingswoche ' + reply
        await sponsor.goto('/sponsor-cockpit?section=partnerships')
        await sponsor.getByRole('button', { name: /Partnerschaft anfragen/ }).first().click()
        const form = sponsor.locator('form').filter({ has: sponsor.locator('#sponsor-partnership-club') })
        await form.locator('#sponsor-partnership-club').fill(target.name)
        await form.getByText(target.name, { exact: true }).click()
        await form.getByLabel('Paket oder Bezeichnung').fill(title)
        await form.getByLabel('Vereinbarung und Nachricht').fill(message)
        await button(form, 'Anfrage senden').click()
        await expect(form).toBeHidden()
        const partners = async () => (await workspace(sponsor)).partners
        const row = (await partners()).find(p => p.package_code === title)
        expect(row).toMatchObject({ status: 'pending_club_review', club: { id: target.id } })
        const path = '/clubs/' + target.id + '/sponsor-partnerships/' + row.id
        const endpoint = '/sponsor-management/partnerships/' + row.id + '/decision'
        const decision = { decision: approve ? 'approve' : 'reject', note: reply }
        expect((await foreign.request.get(path)).status()).toBe(403)
        await api(foreign, 'post', endpoint, decision, 403)
        const wrongClub = target.id === clubs.C.id ? clubs.B : clubs.C
        expect((await club.request.get('/clubs/' + wrongClub.id + '/sponsor-partnerships/' + row.id)).status()).toBe(404)
        if (mobile) {
            await flutter(baseURL, sessions, manager, row.id, suffix.padEnd(32, '0'), approve ? 'start' : 'verify', brandProfile.name)
        } else {
            await club.goto('/notifications')
            const notice = club.locator('main a[href$="' + path + '"]')
            await expect(notice).toHaveCount(1)
            await notice.click()
            await expect(club).toHaveURL(url => url.pathname === path)
            const main = club.locator('main')
            await expect(main).toContainText(brandProfile.name)
            await expect(main).toContainText(message)
            const submit = button(club, 'Entscheidung bestätigen')
            await expect(submit).toBeDisabled()
            await club.getByRole('radio', { name: approve ? 'Annehmen' : 'Ablehnen' }).check()
            await club.locator('#partnership-note').fill(reply)
            await submit.click()
            await expect(main).toContainText('Status: ' + label)
            await expect(submit).toHaveCount(0)
            await club.reload()
            await expect(main.getByText(reply, { exact: true })).toBeVisible()
            await capture(club, main.getByText(reply, { exact: true }), 'club-' + label)
        }
        await api(club, 'post', endpoint, decision, 409)
        expect((await partners()).find(p => p.id === row.id)).toMatchObject({
            status: approve ? 'active' : 'rejected', response_note: reply, can_withdraw: false,
        })
        await sponsor.goto('/notifications')
        const note = sponsor.locator('main .divide-y > div').filter({ hasText: 'Partnerschaftsanfrage ' + label.toLowerCase() }).filter({ hasText: target.name })
        await expect(note).toHaveCount(1)
        await note.locator('a[href*="sponsor-cockpit"]').click()
        await expect(sponsor).toHaveURL(url => url.searchParams.get('section') === 'partnerships')
        const card = sponsor.locator('#partnership-' + row.id)
        await expect(card).toHaveAttribute('open', '')
        await expect(card.locator('p').filter({ hasText: 'Rückmeldung des Vereins' })).toContainText(reply)
        await capture(sponsor, card, 'sponsor-' + reply)
        return row.id
    }
    const first = await run(clubs.A, false)
    await run(clubs.B, true)
    if (withApp) {
        await run(clubs.A, true, true)
        await run(clubs.C, false, true)
    }
    // Keep the first rejection outside the five newest requests.
    const { stdout: extra } = await promisify(execFile)(process.execPath, [script, 'seed-workspace'])
    const additional = JSON.parse(extra.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    for (const target of Object.values(additional.clubs)) {
        await api(sponsor, 'post', '/sponsor-workspace/partnerships', {
            sponsor_id: brandProfile.id, club_id: target.id, package_code: 'Jugendcamp ' + target.name,
        }, 201)
    }
    if (!withApp) {
        await api(sponsor, 'post', '/sponsor-workspace/partnerships', {
            sponsor_id: brandProfile.id, club_id: clubs.C.id, package_code: 'Jugendcamp ' + clubs.C.name,
        }, 201)
    }
    expect((await workspace(sponsor)).partners.findIndex(p => p.id === first)).toBeGreaterThanOrEqual(5)
    await sponsor.goto('/notifications')
    await sponsor.locator('main a[href*="partnership_id=' + first + '"]').first().click()
    const selected = sponsor.locator('#partnership-' + first)
    await expect(selected).toHaveAttribute('open', '')
    await expect(selected.locator('p').filter({ hasText: 'Rückmeldung des Vereins' })).toContainText('Web Abgelehnt ' + suffix)
    if (withApp) await flutter(baseURL, sessions, manager, first, suffix.padEnd(32, '0'), 'verify', 'check-reply')
})

test('T33-16 review sponsor profile and campaign through the admin screens and public placement', async ({ sessions, page: guest, baseURL }) => {
    const { login, suffix } = sessions
    const author = await login('newcomer')
    const { id } = await createBrand(author, 'Werbung ' + suffix)
    const logo = await author.evaluate(async bytes => {
        const form = new FormData()
        form.append('variant', 'primary')
        form.append('logo', new Blob([new Uint8Array(bytes)], { type: 'image/png' }), 'Anzeige.png')
        const { data } = await window.axios.post('/api/v1/sponsor-workspace/profile/logo', form)
        return data.data.url
    }, Array.from(await inputImage(author, '#10456b')))
    const reviewer = await login('reviewer')
    const brand = 'Werbung ' + suffix
    const origin = new URL(baseURL).origin
    await guest.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await guest.context().routeWebSocket('**/*', socket => socket.close())
    await guest.goto('/sponsoren')
    await button(guest, 'Nur notwendige').click()
    await expect(guest.getByText(brand, { exact: true })).toHaveCount(0)
    await reviewer.goto('/admin/sponsors?sponsor_id=' + id)
    const review = reviewer.getByRole('dialog', { name: 'Sponsorprofil prüfen' })
    await expect(review).toContainText(brand)
    await button(review, 'Ablehnen').click()
    await expect(review).toContainText('Bitte begründe die Ablehnung.')
    await capture(reviewer, button(review, 'Freigeben'), 'profile')
    await button(review, 'Freigeben').click()
    await expect(review).toBeHidden()
    expect((await workspace(author)).own_profile.verification_status).toBe('verified')
    await guest.reload()
    await expect(guest.getByText(brand, { exact: true }).first()).toBeVisible()
    const name = 'Sommertraining ' + suffix
    const campaigns = '/commerce/seller/campaigns'
    const target = new URL('/sponsoren?aktion=' + suffix, author.url()).href
    const fields = {
        sponsor_id: id, name, headline: name, primary_text: 'Jetzt das Probetraining besuchen',
        target_url: target, objective: 'leads', placement: 'sponsor_section', creative_format: 'banner_wide',
        creative_image_url: logo, budget_cents: 5000, daily_budget_cents: 0,
        starts_at: new Date(Date.now() - 600000).toISOString(),
        ends_at: new Date(Date.now() + 3600000).toISOString(),
    }
    const ad = await api(author, 'post', campaigns, fields, 201)
    const path = campaigns + '/' + ad.id
    const metrics = async () => (await workspace(author)).campaigns.find(c => c.id === ad.id)
    expect(await metrics()).toMatchObject({ name, sponsor_id: id, status: 'draft', impressions: 0, budget_cents: 5000 })
    const placement = async page => send(page, 'get', '/ads/active?placement=sponsor_section&defer_impression=1')
    expect((await placement(author))?.id).not.toBe(ad.id)
    const status = (page, status, code = 200) => api(page, 'patch', path + '/status', { status }, code)
    await status(author, 'active', 422)
    const order = await api(author, 'post', path + '/payment', { provider: 'bank_transfer', accepted_terms: true }, 201)
    expect(order.amount_cents).toBe(5000)
    await api(reviewer, 'post', '/admin/commerce/orders/' + order.id + '/mark-paid', { payment_method: 'bank_transfer', confirmed: true })
    expect((await metrics()).status).toBe('pending_review')
    await reviewer.goto('/admin/commerce?tab=ads')
    const row = reviewer.getByRole('row').filter({ hasText: name }).first()
    await expect(row).toBeVisible()
    await capture(reviewer, button(row, 'Freigeben'), 'campaign')
    const decide = async (label, expected) => {
        const saved = responseFor(reviewer, 'PUT', '/admin/commerce/campaigns/' + ad.id + '/status')
        await button(row, label).click()
        expect((await saved).status()).toBe(303)
        await expect.poll(async () => (await metrics()).status).toBe(expected)
        await author.goto('/sponsor-cockpit')
        await author.getByRole('tab').filter({ hasText: 'Kampagnen' }).click()
        const card = author.locator('article').filter({ hasText: name }).filter({ hasText: 'CTR' })
        await expect(card).toContainText(expected === 'active' ? 'Aktiv' : 'Pausiert')
        await capture(author, card, 'sponsor-' + expected)
    }
    try {
        await decide('Freigeben', 'active')
        const view = guest.locator('[data-ad-placement=sponsor_section]')
        await guest.reload()
        await view.scrollIntoViewIfNeeded()
        await expect(view).toContainText(name)
        await expect.poll(() => view.locator('img').evaluate(image => image.naturalWidth)).toBeGreaterThan(0)
        await capture(guest, view, 'guest')
        const report = await metrics()
        expect(report.spent_cents).toBeLessThanOrEqual(5000)
        await decide('Pausieren', 'paused')
        await guest.reload()
        expect((await placement(guest))?.id).not.toBe(ad.id)
        await expect(guest.getByText(name, { exact: true })).toHaveCount(0)
    } finally {
        if ((await metrics()).status === 'active') await status(author, 'paused')
    }
})
