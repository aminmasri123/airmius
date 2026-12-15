import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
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
        test.setTimeout(180000)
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
            await page.locator('#email').fill(fixture[role])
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
            await use({ login, ...fixture })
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

test('T29-01 T29-02 T29-03 sponsor profile, logos, rejection and resubmission', async ({ sessions }) => {
    const { login, suffix } = sessions
    const author = await login('newcomer')
    const name = 'Studio ' + suffix
    const { id } = await createBrand(author, name)
    const review = '/sponsor-management/' + id + '/review'
    const read = async () => (await workspace(author)).own_profile
    await api(author, 'post', review, { decision: 'verified' }, 403)
    await api(author, 'put', '/sponsor-workspace/profile', { name, website: 'ftp://example.test', logo: 'kein-logo' }, 422)
    const open = author.getByRole('button', { name: /Markenprofil bearbeiten/ }).first()
    await capture(author, open, 'T29-01-Profil')
    await open.click()
    const form = author.locator('form').filter({ has: author.getByLabel('Markenname') })
    const upload = form.locator('input[type=file]')
    const uploadPath = '/sponsor-cockpit/profile/logo'
    const save = form.locator('button[type=submit]')
    await upload.nth(1).setInputFiles({ name: 'Falsch.png', mimeType: 'image/png', buffer: Buffer.from('Ungültig') })
    await expect(form.locator('.text-readable-red').first()).toBeVisible()
    expect((await read()).logo_light).toBeFalsy()
    for (const [i, field, color] of [[1, 'logo_light', '#fafafa'], [2, 'logo_dark', '#103148']]) {
        const response = responseFor(author, 'POST', uploadPath)
        await upload.nth(i).setInputFiles({ name: field + '.png', mimeType: 'image/png', buffer: await inputImage(author, color) })
        expect((await response).status()).toBe(302)
        await expect(upload.nth(i)).toBeEnabled()
        await expect.poll(async () => (await read())[field]).toBeTruthy()
    }
    const before = await read()
    expect(before.logo_light).not.toBe(before.logo_dark)
    await capture(author, save, 'T29-02-Logos')
    await save.click()
    await expect(form).toBeHidden()
    expect(await read()).toMatchObject({ logo_light: before.logo_light, logo_dark: before.logo_dark })
    const reviewer = await login('reviewer')
    const note = 'Bitte Kontakt aktualisieren'
    await api(reviewer, 'post', review, { decision: 'rejected', note })
    await author.reload()
    await expect(author.getByText(note, { exact: false }).first()).toBeVisible()
    expect(await read()).toMatchObject({ verification_status: 'rejected', verification_note: note })
    await open.click()
    await form.getByLabel('Ansprechperson').fill('QA Kontakt 2')
    await save.click()
    await expect(form).toBeHidden()
    expect((await read()).verification_status).toBe('pending_review')
    await api(reviewer, 'post', review, { decision: 'verified' })
    await author.reload()
    expect((await read()).verification_status).toBe('verified')
    await author.goto('/sponsoren')
    await expect(author.getByText(name, { exact: true }).first()).toBeVisible()
})

test('T29-04 T29-05 T29-06 T47-01 T47-02 partners, inquiry, correction and scoped evidence', async ({ sessions }) => {
    const { login, brandProfile: a, otherProfile: b, clubInfo: club, suffix } = sessions
    const owner = await login('club')
    const brand = await login('brand')
    const other = await login('other')
    const path = '/sponsor-workspace/partnerships/' + a.partnership
    expect(await api(brand, 'get', path)).toMatchObject({
        id: a.partnership, club: { id: club.id }, budget_cents: 25400,
        individual_offer_terms: a.terms, starts_at: a.start, ends_at: a.end,
    })
    await api(other, 'get', path, undefined, 404)
    const directory = owner.locator('article').filter({ has: owner.getByRole('heading', { name: a.name, exact: true }) })
    await button(directory, 'Profil ansehen').click()
    const subject = 'Sommerfest ' + suffix
    const message = 'Wir suchen Unterstützung für unsere Vereinsveranstaltung.'
    await owner.getByLabel('Betreff').fill(subject)
    await owner.getByLabel('Projekt und gewünschte Unterstützung').fill(message)
    await button(owner, 'Anfrage senden').click()
    await expect(owner.getByLabel('Betreff')).toBeHidden()
    await button(directory, 'Profil ansehen').click()
    await expect(owner.getByText('Anfrage gesendet · Antwort ausstehend')).toBeVisible()
    const cockpit = '/sponsor-cockpit?section=partnerships'
    await brand.goto(cockpit)
    const inquiry = brand.locator('article').filter({ hasText: subject })
    await expect(inquiry).toContainText(message)
    const incoming = (await workspace(brand)).incoming_inquiries.find(i => i.subject === subject)
    expect(incoming.club.id).toBe(club.id)
    await api(other, 'post', '/sponsor-inquiries/' + incoming.id + '/respond', { decision: 'interested', note: 'Fremd' }, 403)
    await button(inquiry, 'Interesse bestätigen').click()
    const reply = 'Bitte zwei mögliche Termine mitteilen.'
    await inquiry.locator('textarea').fill(reply)
    await button(inquiry, 'Antwort senden').click()
    await expect(inquiry).toContainText(reply)
    await owner.reload()
    await button(directory, 'Profil ansehen').click()
    await expect(owner.getByText('Letzte Antwort: ' + reply)).toBeVisible()
    await other.goto(cockpit)
    const privateState = await workspace(other)
    expect(privateState.partners.map(p => p.id)).toEqual([b.partnership])
    expect(JSON.stringify(privateState)).not.toContain(a.terms)
    expect(JSON.stringify(privateState)).not.toContain(subject)
    await expect(other.getByText(subject, { exact: false })).toHaveCount(0)
    const partner = brand.locator('details').filter({ hasText: a.terms })
    const expand = async () => {
        if (!await partner.evaluate(el => el.open)) await partner.locator('summary').first().click()
    }
    await expand()
    await expect(partner).toContainText(club.name)
    await capture(brand, partner.locator('summary').first(), 'T47-01-Anfrage')
    const tasks = '/sponsor-management/' + a.id + '/deliverables'
    const title = 'Bandenwerbung ' + suffix
    const fields = { club_id: club.id, title, responsible_user_id: club.owner_id, location: 'Halle' }
    const delivery = await api(owner, 'post', tasks, { ...fields, status: 'planned' }, 201)
    const record = tasks + '/' + delivery.id
    const editable = (page, data) => api(page, 'put', record, { ...fields, ...data })
    await api(other, 'put', record, { ...fields, status: 'in_progress' }, 403)
    const original = 'data:image/jpeg;base64,' + (await inputImage(owner, '#feefaa', 'image/jpeg')).toString('base64')
    await editable(owner, { status: 'fulfilled', evidence_images: [original] })
    await brand.reload()
    await expand()
    const card = brand.locator('#deliverable-' + delivery.id)
    await expect(card).toContainText(title)
    await expect(card.locator('img')).toHaveAttribute('src', original)
    await button(card, 'Bearbeiten').click()
    const form = brand.locator('form').filter({ has: brand.getByLabel(/Bezeichnung/).first() })
    await form.locator('select').selectOption('in_progress')
    const correction = 'Bitte um korrigiertes Motiv'
    await form.locator('textarea').fill(correction)
    await form.locator('button[type=submit]').click()
    await expect(form).toBeHidden()
    const read = async page => (await workspace(page)).partners.find(p => p.id === a.partnership).deliverables.find(d => d.id === delivery.id)
    expect(await read(owner)).toMatchObject({ status: 'in_progress', fulfillment_evidence: correction, evidence_images: [original], fulfilled_at: null })
    const updated = 'data:image/jpeg;base64,' + (await inputImage(owner, '#4a9ea9', 'image/jpeg')).toString('base64')
    await editable(owner, { status: 'in_progress', fulfillment_evidence: 'Korrektur', evidence_images: [updated] })
    await brand.reload()
    await expand()
    await expect(card.locator('img')).toHaveAttribute('src', updated)
    await button(card, 'Bearbeiten').click()
    await form.locator('select').selectOption('fulfilled')
    await form.locator('textarea').fill('Motiv bestätigt')
    await form.locator('button[type=submit]').click()
    await expect(form).toBeHidden()
    expect(await read(owner)).toMatchObject({
        status: 'fulfilled', responsible: { id: club.owner_id }, fulfillment_evidence: 'Motiv bestätigt', evidence_images: [updated],
    })
    await expand()
    await capture(brand, card, 'T47-02-Nachweis')
    expect((await workspace(other)).partners).toEqual(privateState.partners)
})

test('T29-07 T29-08 T29-09 T29-10 T29-12 T37-11 T47-03 T47-04 campaign review, delivery and consent', async ({ sessions }) => {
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
    await api(reviewer, 'post', '/sponsor-management/' + id + '/review', { decision: 'verified' })
    await author.goto('/commerce?tab=ads&sponsor_id=' + id)
    await expect(author.getByLabel('Gesamtbudget in EUR', { exact: true })).toBeVisible()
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
    await api(author, 'post', campaigns, { ...fields, target_url: 'ftp://example.test/invalid' }, 422)
    await api(author, 'post', campaigns, { ...fields, budget_cents: 0 }, 422)
    const form = author.locator('form').filter({ has: author.locator('#campaign-objective') })
    await form.getByPlaceholder(/Herbstaktion/).fill(name)
    await form.getByPlaceholder('Kurze Botschaft der Anzeige').fill(name)
    await form.getByPlaceholder('https://example.de/aktion').fill(target)
    await form.getByPlaceholder(/Was sollen Sportler/).fill(fields.primary_text)
    await form.locator('#campaign-objective').selectOption(fields.objective)
    await form.locator('select:has(option[value=sponsor_section])').selectOption(fields.placement)
    await form.locator('select:has(option[value=banner_wide])').selectOption(fields.creative_format)
    await form.getByPlaceholder('https://example.de/motiv.webp').fill(logo)
    await form.getByLabel('Gesamtbudget in EUR', { exact: true }).fill('50')
    await form.locator('#campaign-starts-at').fill(fields.starts_at.slice(0, 16))
    await form.locator('#campaign-ends-at').fill(fields.ends_at.slice(0, 16))
    await form.getByRole('radio', { name: 'Als Entwurf speichern' }).check()
    const saved = responseFor(author, 'POST', '/commerce/campaigns')
    await button(form, 'Als Entwurf speichern').click()
    expect((await saved).status()).toBe(302)
    await expect(form.getByPlaceholder(/Herbstaktion/)).toHaveValue('')
    const ad = (await workspace(author)).campaigns.find(c => c.name === name)
    expect(ad).toBeTruthy()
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
    const other = await login('other')
    await status(other, 'active', 403)
    expect((await workspace(other)).campaigns.map(c => c.id)).not.toContain(ad.id)
    const viewer = await login('viewer')
    const decision = '/admin/commerce/campaigns/' + ad.id + '/status'
    await api(reviewer, 'patch', decision, { status: 'active' })
    try {
        expect((await metrics()).status).toBe('active')
        const conversion = '/ads/' + ad.id + '/conversion'
        const lead = { event_type: 'lead', value_cents: 1200, metadata: { order_id: suffix } }
        const withdraw = () => api(viewer, 'post', '/privacy/withdraw-consents', { consents: ['ads_measurement'] })
        await withdraw()
        await send(viewer, 'post', conversion, lead, 403)
        const display = async () => {
            const impression = responseFor(viewer, 'POST', '/ads/impression')
            await viewer.goto('/sponsoren')
            const banner = viewer.locator('[data-ad-placement=sponsor_section]')
            await banner.scrollIntoViewIfNeeded()
            await expect(banner).toContainText(name)
            await expect(banner).toContainText('Anzeige')
            await expect(banner.locator('img')).toHaveAttribute('src', logo)
            expect((await impression).status()).toBe(204)
            await expect.poll(() => banner.locator('img').evaluate(image => image.naturalWidth)).toBeGreaterThan(0)
            await capture(viewer, banner, 'T47-03-Ausspielung')
            return banner
        }
        await display()
        expect(await metrics()).toMatchObject({ impressions: 1, clicks: 0, leads_28d: 0 })
        await api(viewer, 'patch', '/settings', { ads_measurement_consent: true })
        const banner = await display()
        await banner.locator('a').click()
        await expect(viewer).toHaveURL(target)
        await expect(viewer.locator('[data-ad-placement=sponsor_section]')).toBeAttached()
        await send(viewer, 'post', conversion, lead)
        await send(viewer, 'post', conversion, lead)
        await withdraw()
        await send(viewer, 'post', conversion, { ...lead, metadata: { order_id: 'neu' } }, 403)
        const report = await metrics()
        expect(report).toMatchObject({ impressions: 2, clicks: 1, ctr: 50, leads_28d: 1, value_cents_28d: 1200 })
        expect(report.spent_cents).toBeLessThanOrEqual(5000)
        await author.goto('/sponsor-cockpit')
        await author.getByRole('tab').filter({ hasText: 'Kampagnen' }).click()
        const card = author.locator('article').filter({ hasText: name }).filter({ hasText: 'CTR' })
        await expect(card).toContainText(/50([.,]0+)? %/)
        await capture(author, card, 'T29-09-Kennzahlen')
        await status(author, 'paused')
        expect((await placement(viewer))?.id).not.toBe(ad.id)
        await status(author, 'active')
        expect((await placement(viewer))?.id).toBe(ad.id)
    } finally {
        await status(author, 'completed')
    }
    expect((await placement(viewer))?.id).not.toBe(ad.id)
    await status(author, 'active', 422)
})

test('T29-11 agency draft, private file and reply', async ({ sessions }) => {
    const { login, suffix } = sessions
    const author = await login('brand')
    const project_title = 'Vereinsplakat ' + suffix
    const draft = await api(author, 'post', '/commerce/seller/website-requests', {
        project_title, goals: 'Plakat für den Verein', status: 'draft', accepted_privacy: true,
        contact_preference: 'app', deliverables: ['design'],
    }, 201)
    const endpoint = '/commerce/website-requests/' + draft.id
    expect((await api(author, 'get', endpoint)).status).toBe('draft')
    await author.goto('/commerce/website-projects/' + draft.id)
    await expect(author.getByRole('heading', { name: project_title })).toBeVisible()
    await button(author, 'Anfrage absenden').click()
    await expect(author.getByLabel('Deine Nachricht')).toBeVisible()
    expect((await api(author, 'get', endpoint)).status).toBe('new')
    const note = 'Hier ist unsere Illustration.'
    const image = await inputImage(author, '#cdf0f9')
    await author.getByLabel('Deine Nachricht').fill(note)
    await author.locator('input[type=file]').setInputFiles({ name: 'Plakat.png', mimeType: 'image/png', buffer: image })
    await button(author, 'Nachricht senden').click()
    const file = author.getByRole('link', { name: /Plakat.png/ })
    await expect(file).toBeVisible()
    const url = await file.getAttribute('href')
    expect(new URL(url, author.url()).origin).toBe(new URL(author.url()).origin)
    const download = await author.request.get(url, { maxRedirects: 0 })
    expect(download.status()).toBe(200)
    expect(await download.body()).toEqual(image)
    const other = await login('other')
    await api(other, 'get', endpoint, undefined, 403)
    await api(other, 'post', endpoint + '/messages', { body: 'Fremd', request_key: suffix }, 403)
    expect((await other.request.get(url, { maxRedirects: 0 })).status()).toBe(403)
    const reviewer = await login('reviewer')
    await api(reviewer, 'patch', '/admin' + endpoint, { status: 'contacted' })
    const reply = 'Rückmeldung zum Vereinsplakat'
    await api(reviewer, 'post', endpoint + '/messages', { body: reply, request_key: suffix })
    await author.reload()
    await expect(author.getByText(reply, { exact: true })).toBeVisible()
    await expect(author.getByText(note, { exact: true })).toBeVisible()
    expect((await api(author, 'get', endpoint)).status).toBe('contacted')
    await capture(author, file, 'T29-11-Briefing')
})
