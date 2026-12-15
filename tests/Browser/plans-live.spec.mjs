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
    plansFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, plansFixture }, use, testInfo) => {
        test.setTimeout(240000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + plansFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = plansFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + plansFixture + '/isolated.mjs'
        const seedPlans = async () => {
            const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-plans'])
            const prefix = 'BROWSER_QA_PLANS='
            return JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        }
        const fixture = await seedPlans()
        const contexts = []
        const login = async (role, accounts = fixture) => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            await page.goto('/login?redirect=%2Fmarketplace', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            if (role === 'guest') {
                await page.goto('/marketplace')
                return page
            }
            await page.locator('#email').fill(accounts[role])
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            if (role === 'reviewer') {
                await expect(page).toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
                await fillSecret(page, '#recovery_code', accounts.recovery_code)
                await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
                await expect(page).not.toHaveURL(/\/two-factor-challenge/, { timeout: 20000 })
                await page.goto('/user/confirm-password?locale=de')
                await fillSecret(page, '#password', password)
                await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
                await expect(page).not.toHaveURL(/\/user\/confirm-password/, { timeout: 20000 })
            } else {
                await expect(page).toHaveURL(/\/marketplace(?:[/?]|$)/, { timeout: 20000 })
            }
            await page.waitForFunction(() => typeof window.axios === 'function')
            return page
        }
        try {
            await use({ login, seedPlans, ...fixture })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

const subscriptions = page => api(page, 'get', '/subscriptions')
const accountBilling = '/settings?tab=billing'
const invoicePayment = id => '/admin/backoffice/subscription-invoices/' + id + '/mark-paid'

async function payInvoice(admin, invoice) {
    await admin.goto('/admin/subscription-invoices')
    const row = admin.locator('tr').filter({ hasText: invoice.number })
    await expect(row).toBeVisible()
    const paid = responseFor(admin, 'POST', '/admin/subscription-invoices/' + invoice.id + '/mark-paid')
    await button(row, 'Als bezahlt markieren').click()
    expect((await paid).status()).toBe(302)
    await expect(button(row, 'Als bezahlt markieren')).toHaveCount(0)
    await capture(admin, row, 'T33-13-Verbuchung')
}

test('T31-05 T33-13 past due subscription paid once by billing admin', async ({ sessions }) => {
    const { login, late } = sessions
    const user = await login('grace')
    await user.goto(accountBilling)
    await expect(user.getByText(late.number).first()).toBeVisible()
    const before = await subscriptions(user)
    const overdue = before.user_subscriptions.find(i => i.status === 'past_due')
    expect(Date.parse(overdue.grace_period_ends_at)).toBeGreaterThan(Date.now())
    await capture(user, user.getByText(late.number).first(), 'T31-05-Offene-Rechnung')
    const admin = await login('reviewer')
    await payInvoice(admin, late)
    const state = await subscriptions(user)
    const invoice = state.invoices.find(i => i.id === late.id)
    const active = state.user_subscriptions.find(i => i.id === overdue.id)
    expect(invoice.status).toBe('paid')
    expect(active.status).toBe('active')
    expect(active.grace_period_ends_at).toBeNull()
    expect(active.current_period_ends_at.slice(0, 10)).toBe(invoice.billing_period_end)
    await api(admin, 'post', invoicePayment(late.id), {}, 422)
    const repeated = await subscriptions(user)
    expect(repeated.user_subscriptions).toEqual(state.user_subscriptions)
    expect(repeated.invoices).toEqual(state.invoices)
})

test('T31-01 T31-02 T31-04 T31-06 personal checkout, separate invoices and cancellation', async ({ sessions }) => {
    const { login, plans: { personal }, fee, coupon, buyerId } = sessions
    const buyer = await login('buyer')
    await buyer.goto('/abos?audience=sportler')
    const card = buyer.locator('article.plan-card').filter({ hasText: personal.name })
    await expect(card).toContainText('9,50')
    await expect(card).toContainText('95,00')
    await card.getByRole('button').first().click()
    const dialog = buyer.getByRole('dialog')
    await dialog.locator('input[value=bank_transfer]').check()
    await dialog.getByLabel('Rabattcode').fill(coupon.toLowerCase())
    const submit = button(dialog, 'Zahlungspflichtig bestellen')
    await dialog.getByRole('checkbox').check()
    await dialog.getByLabel('Preis', { exact: true }).selectOption('yearly')
    await expect(submit).toBeDisabled()
    await dialog.getByRole('checkbox').check()
    await capture(buyer, dialog, 'T31-01-Tarif')
    const started = responseFor(buyer, 'POST', '/checkout/subscriptions/' + personal.id)
    await submit.click()
    expect((await started).status()).toBe(200)
    await buyer.waitForURL(/\/checkout\/subscriptions\/\d+\/bank-transfer/)
    const current = () => subscriptions(buyer)
    const pending = await current()
    expect(pending.checkouts).toHaveLength(1)
    const [order] = pending.checkouts
    expect(order).toMatchObject({ amount_cents: 9350, discount_cents: 150, status: 'awaiting_transfer', billing_interval: 'yearly', user_id: buyerId, club_id: null })
    await expect(buyer.getByText(order.payment_reference, { exact: true }).first()).toBeVisible()
    expect(pending.user_subscriptions.some(s => s.subscription_plan_id === personal.id)).toBe(false)
    const [invoice] = pending.invoices
    const admin = await login('reviewer')
    await payInvoice(admin, invoice)
    const active = (await current()).user_subscriptions.find(s => s.subscription_plan_id === personal.id)
    expect(active.status).toBe('active')
    await buyer.goto(accountBilling)
    await expect(buyer.getByText(invoice.number).first()).toBeVisible()
    await expect(buyer.getByText(fee.number).first()).toBeVisible()
    const stranger = await login('other')
    for (const [kind, row] of [['subscription_invoice', invoice], ['club_invoice', fee]]) {
        const path = '/api/v1/billing/invoices/' + kind + '/' + row.id + '/download'
        const pdf = await buyer.request.get(path, { maxRedirects: 0, headers: { Referer: buyer.url() } })
        expect(pdf.status()).toBe(200)
        expect((await pdf.body()).subarray(0, 4).toString()).toBe('%PDF')
        expect((await stranger.request.get(path, { maxRedirects: 0, headers: { Referer: stranger.url() } })).status()).toBe(404)
    }
    await api(stranger, 'post', '/subscriptions/user/' + active.id + '/cancel', { mode: 'period_end' }, 404)
    await buyer.getByRole('button', { name: /kündigen/i }).first().click()
    const confirm = buyer.getByRole('dialog')
    await confirm.locator('#delete-confirmation').fill('kündigen')
    await capture(buyer, confirm, 'T31-04-Kuendigung')
    await confirm.getByRole('button', { name: /kündigen/i }).click()
    await expect.poll(async () => (await current()).user_subscriptions.find(s => s.id === active.id).status).toBe('cancels_at_period_end')
})

test('T31-07 T31-08 outfit checkout, shipping, issue and cancellation', async ({ sessions }) => {
    const { login, outfit, suffix } = sessions
    const buyer = await login('buyer')
    const root = '/outfit-subscriptions'
    const state = async () => (await api(buyer, 'get', root)).subscriptions[0]
    await buyer.goto(root)
    const profile = await api(buyer, 'put', root + '/style-profile', {
        sport_focus: 'Laufen', sizes: ['M'], fit_preference: 'regular', colors: ['Schwarz'], brand_style: 'minimal',
    })
    expect(profile.sizes).toEqual(['M'])
    await buyer.reload()
    await buyer.locator('#outfit-plans article').filter({ hasText: outfit.name }).getByRole('button').click()
    const dialog = buyer.getByRole('dialog')
    await dialog.locator('select').first().selectOption('M')
    await dialog.locator('select').last().selectOption('bank_transfer')
    for (const [label, value] of Object.entries({
        'Vor- und Nachname': 'QA Sportlerin', 'Straße': 'Testweg', '12a': '8', DE: 'DE', '12345': '10115', Berlin: 'Berlin',
    })) await dialog.getByPlaceholder(label, { exact: true }).fill(value)
    const submit = button(dialog, 'Kostenpflichtig anfragen')
    await dialog.getByRole('checkbox').first().check()
    await expect(submit).toBeDisabled()
    await dialog.getByRole('checkbox').last().check()
    await capture(buyer, submit, 'T31-07-Laufbox')
    const checkout = responseFor(buyer, 'POST', root + '/plans/' + outfit.id)
    await submit.click()
    expect((await checkout).ok()).toBe(true)
    await expect(dialog).toBeHidden()
    const pending = await state()
    expect(pending).toMatchObject({
        selected_size: 'M', status: 'pending_payment', monthly_price_cents: 2490,
        shipping_address: { name: 'QA Sportlerin', country: 'DE', city: 'Berlin', postal_code: '10115' },
    })
    const admin = await login('reviewer')
    const checkoutUrl = '/admin/outfits/subscriptions/' + pending.id + '/mark-paid'
    expect((await api(admin, 'post', checkoutUrl, { payment_note: 'Lokaler Test' })).status).toBe('active')
    const active = await state()
    expect(active.payment_status).toBe('paid')
    expect(active.deliveries).toHaveLength(1)
    const id = active.deliveries[0].id
    const shipment = '/admin/outfits/deliveries/' + id
    await api(admin, 'post', shipment + '/shipped', { carrier: 'DHL', tracking_number: 'QA' + suffix })
    await buyer.reload()
    await expect(buyer.getByText('QA' + suffix, { exact: false }).first()).toBeVisible()
    await api(admin, 'post', shipment + '/delivered', {})
    await buyer.reload()
    await button(buyer, 'Problem melden').click()
    await dialog.locator('select').selectOption('wrong_item')
    const issue = 'Das Shirt hat die falsche Größe ' + suffix
    await dialog.locator('textarea').fill(issue)
    await button(dialog, 'Meldung senden').click()
    await expect(dialog).toBeHidden()
    expect((await state()).deliveries[0]).toMatchObject({ status: 'delivered', issue_type: 'wrong_item', issue_description: issue })
    const other = await login('other')
    await api(other, 'post', root + '/' + active.id + '/pause', {}, 403)
    await button(buyer, 'Pausieren').click()
    await expect(button(buyer, 'Fortsetzen')).toBeVisible()
    expect((await state()).status).toBe('paused')
    await button(buyer, 'Fortsetzen').click()
    await expect(button(buyer, 'Pausieren')).toBeVisible()
    await button(buyer, 'Kündigen').click()
    await button(dialog, 'Kündigen').click()
    await expect(dialog).toBeHidden()
    const end = await state()
    expect(['cancelled', 'cancels_at_period_end']).toContain(end.status)
    expect(end.deliveries[0].status).toBe('delivered')
    await capture(buyer, buyer.getByText('QA' + suffix, { exact: false }).first(), 'T31-08-Lieferung')
})

test('T31-03 T31-01 multi-club upgrade preserves teams and updates the limit after payment', async ({ sessions }) => {
    const { login, plans: { start, upgrade }, club, second, teamToken, suffix } = sessions
    const manager = await login('manager')
    const create = async (side, expected) => {
        const response = await manager.request.post('/api/v1/teams', {
            headers: { Authorization: 'Bearer ' + teamToken, Accept: 'application/json' },
            data: { club_id: club.id, name: 'QA ' + side + ' ' + suffix },
            maxRedirects: 0,
        })
        expect(response.status()).toBe(expected)
        return (await response.json()).data
    }
    const first = await create('A', 201)
    await create('B', 422)
    await manager.goto('/abos?audience=verein')
    const choose = async plan => manager.locator('article.plan-card').filter({ hasText: plan.name }).getByRole('button').first().click()
    await choose(start)
    const dialog = manager.getByRole('dialog')
    const target = dialog.getByLabel('Verein', { exact: true })
    await expect(target).toHaveValue(String(second.id))
    await expect(target.locator('option[value="' + club.id + '"]')).toHaveCount(0)
    await button(dialog, 'Abbrechen').click()
    await choose(upgrade)
    await expect(target).toHaveValue('')
    await target.selectOption(String(club.id))
    await dialog.locator('input[value=bank_transfer]').check()
    await dialog.getByRole('checkbox').check()
    await capture(manager, dialog, 'T31-03-Vereinswechsel')
    await button(dialog, 'Zahlungspflichtig bestellen').click()
    await manager.waitForURL(/\/checkout\/subscriptions\/\d+\/bank-transfer/)
    const [order] = (await subscriptions(manager)).checkouts
    expect(order.club_id).toBe(club.id)
    await create('B', 422)
    const admin = await login('reviewer')
    const paid = '/admin/backoffice/transfers/' + order.id + '/mark-paid'
    expect((await api(admin, 'post', paid, {})).status).toBe('completed')
    await api(admin, 'post', paid, {}, 422)
    const active = (await subscriptions(manager)).club_subscriptions
    expect(active.find(s => s.club_id === club.id).subscription_plan_id).toBe(upgrade.id)
    expect(active.find(s => s.club_id === second.id)?.subscription_plan_id).not.toBe(upgrade.id)
    const another = await create('B', 201)
    await create('C', 422)
    const teams = await api(manager, 'get', '/teams')
    expect(teams.map(t => t.id)).toEqual(expect.arrayContaining([first.id, another.id]))
})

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

test('T45-06 private draft files, submission and administrator reply across club boundaries', async ({ sessions }) => {
    const { login, seedPlans, club, suffix } = sessions
    // Both clubs in one seed share an owner. A second seed supplies an unrelated club administrator.
    const unrelated = await seedPlans()
    expect(unrelated.club.id).not.toBe(club.id)
    const author = await login('manager')
    const foreign = await login('manager', unrelated)
    const admin = await login('reviewer')
    const project_title = 'Vereinswebsite ' + suffix
    await author.goto('/commerce?tab=websites&club_id=' + club.id)
    await button(author, 'Website anfragen').click()
    const form = author.locator('form').filter({ has: author.getByLabel('Projekttitel') })
    await form.getByLabel('Projekttitel').fill(project_title)
    await form.getByRole('combobox', { name: 'Verein', exact: true }).selectOption(String(club.id))
    await form.getByLabel('Ziele und Funktionen').fill('Unsere Laufgruppen vorstellen')
    await form.getByLabel('Als Entwurf speichern').check()
    await expect(button(form, 'Als Entwurf speichern')).toBeDisabled()
    await form.getByRole('checkbox', { name: /zweckgebundene Verarbeitung/ }).check()
    const creation = responseFor(author, 'POST', '/commerce/website-requests')
    await button(form, 'Als Entwurf speichern').click()
    expect((await creation).status()).toBe(302)
    await expect(author.getByText(project_title, { exact: true })).toBeVisible()
    const projects = (await api(author, 'get', '/commerce/seller')).website_requests
    const draft = projects.find(item => item.project_title === project_title)
    expect(draft).toMatchObject({ status: 'draft', club_id: club.id })
    const endpoint = '/commerce/website-requests/' + draft.id
    const path = '/commerce/website-projects/' + draft.id
    const project = page => send(page, 'get', '/api/v1' + endpoint)
    const inbox = async () => (await api(admin, 'get', '/admin/commerce/catalog?website_requests_search=' + suffix)).website_requests
    const notifications = async page => (await api(page, 'get', '/notifications'))
        .filter(row => Number(row.data?.website_request_id) === draft.id)
    const openNotice = async (page, event) => {
        const notices = await notifications(page)
        expect(notices.map(row => row.type)).toEqual(['club.website_project.' + event])
        expect(notices[0].data.mobile_url).toBe('airmius://website-projects/' + draft.id)
        await page.goto('/notifications')
        const row = page.locator('[data-notification-id="' + notices[0].id + '"]')
        const link = row.getByRole('link', { name: 'Öffnen' })
        await expect(link).toBeVisible()
        expect(new URL(await link.getAttribute('href'), page.url()).pathname).toBe(path)
        await link.click()
        await expect(page).toHaveURL(new URL(path, page.url()).href)
        await expect(page.getByRole('heading', { name: project_title })).toBeVisible()
        expect((await notifications(page))[0].read).toBe(true)
    }
    const files = [
        { name: 'Laufgruppe.png', mimeType: 'image/png', buffer: await inputImage(author, '#0369a1') },
        { name: 'Startseite.png', mimeType: 'image/png', buffer: await inputImage(author, '#036a30') },
    ]
    const discarded = { name: 'Entfernen.png', mimeType: 'image/png', buffer: await inputImage(author, '#ca5691') }
    const draftLinks = page => page.locator('[data-message-kind="draft_files"] a')
    const download = async (page, url, status, expected) => {
        const target = new URL(url, page.url())
        expect(target.origin).toBe(new URL(page.url()).origin)
        const response = await page.request.get(target.href, { maxRedirects: 0 })
        expect(response.status()).toBe(status)
        if (expected) {
            expect(response.headers()['cache-control']).toContain('no-store')
            expect(await response.body()).toEqual(expected)
        }
    }
    const checkFiles = async (page, expected) => {
        await expect(draftLinks(page)).toHaveCount(expected.length)
        const state = await project(page)
        const saved = state.messages.data.filter(row => row.kind === 'draft_files').flatMap(row => row.attachments)
        expect(saved.map(file => file.name).sort()).toEqual(expected.map(file => file.name).sort())
        for (const file of expected) {
            const link = draftLinks(page).filter({ hasText: file.name })
            await expect(link).toBeVisible()
            await download(page, await link.getAttribute('href'), 200, file.buffer)
        }
        return saved
    }

    await author.goto(path)
    await expect(author.getByRole('heading', { name: project_title })).toBeVisible()
    await expect(author.getByText('Private Entwurfsdateien', { exact: true })).toBeVisible()
    await expect(author.getByLabel('Deine Nachricht')).toHaveCount(0)
    await expect(button(author, 'Nachricht senden')).toHaveCount(0)
    expect((await project(author)).data).toMatchObject({ status: 'draft', can_manage_draft_files: true, can_comment: false })
    await api(author, 'post', endpoint + '/messages', { body: 'Entwurf', request_key: suffix }, 409)
    const submit = button(author, 'Anfrage absenden')
    const picker = author.locator('input[type=file][name=draft_files]')
    await picker.setInputFiles(Array.from({ length: 6 }, (_, index) => ({ ...discarded, name: 'Test-' + index + '.png' })))
    await expect(button(author, 'Dateien privat speichern')).toBeDisabled()
    await expect(submit).toBeDisabled()
    await button(author, 'Auswahl verwerfen').click()
    await expect(submit).toBeEnabled()
    await expect(picker).toHaveValue('')
    await picker.setInputFiles(files)
    await expect(submit).toBeDisabled()
    const upload = responseFor(author, 'POST', endpoint + '/messages')
    await button(author, 'Dateien privat speichern').click()
    expect((await upload).ok()).toBe(true)
    await checkFiles(author, files)

    // Let Laravel save the extra file, then lose just the response. Clearing the
    // local selection must reconcile the draft before it can be submitted.
    let thirdStatus
    await author.route(new URL(endpoint + '/messages', author.url()).href, async route => {
        const accepted = await route.fetch({ maxRedirects: 0 })
        thirdStatus = accepted.status()
        await route.abort('connectionreset')
    }, { times: 1 })
    await picker.setInputFiles(discarded)
    await button(author, 'Dateien privat speichern').click()
    await expect(author.getByRole('alert').filter({ hasText: 'Speichern nicht bestätigt' })).toBeVisible()
    expect(thirdStatus).toBe(200)
    await expect(submit).toBeDisabled()
    await button(author, 'Auswahl verwerfen').click()
    const saved = await checkFiles(author, [...files, discarded])
    const removed = saved.find(file => file.name === discarded.name)
    const kept = saved.find(file => file.name === files[0].name)
    await api(foreign, 'get', endpoint, undefined, 403)
    await api(foreign, 'delete', endpoint + '/draft-attachments/' + kept.id, undefined, 403)
    await download(foreign, kept.download_url, 403)
    await download(admin, kept.download_url, 403)
    const erase = button(author, 'Datei entfernen ' + discarded.name)
    author.once('dialog', dialog => dialog.dismiss())
    await erase.click()
    await expect(draftLinks(author)).toHaveCount(3)
    const removal = responseFor(author, 'DELETE', endpoint + '/draft-attachments/' + removed.id)
    author.once('dialog', dialog => dialog.accept())
    await erase.click()
    expect((await removal).ok()).toBe(true)
    await expect(draftLinks(author)).toHaveCount(2)
    await download(author, removed.download_url, 404)
    await author.reload()
    await checkFiles(author, files)
    await expect(submit).toBeEnabled()
    await capture(author, draftLinks(author).first(), 'T45-06-Privater-Entwurf')

    expect((await inbox()).map(item => item.id)).not.toContain(draft.id)
    await api(admin, 'get', endpoint, undefined, 403)
    expect((await admin.request.get(path, { maxRedirects: 0 })).status()).toBe(403)
    expect(await notifications(admin)).toEqual([])
    expect(await notifications(foreign)).toEqual([])
    await admin.goto('/notifications')
    await expect(admin.getByRole('heading', { name: 'Benachrichtigungen', exact: true }).last()).toBeVisible()
    await expect(admin.locator('a[href$="' + path + '"]')).toHaveCount(0)

    // Both contexts are signed into the same club account. The first page must
    // not silently share a file it never reviewed when the second page saves.
    const revision = (await project(author)).data.draft_files_revision
    expect(revision).toMatch(/^[a-f0-9]{64}$/)
    const editor = await login('manager')
    await editor.goto(path)
    await expect(draftLinks(editor)).toHaveCount(2)
    const added = { name: 'Neue-Version.png', mimeType: 'image/png', buffer: await inputImage(editor, '#8437ca') }
    await editor.locator('input[type=file][name=draft_files]').setInputFiles(added)
    await button(editor, 'Dateien privat speichern').click()
    await expect(draftLinks(editor)).toHaveCount(3)
    const changed = (await project(editor)).data.draft_files_revision
    expect(changed).not.toBe(revision)
    await expect(draftLinks(author)).toHaveCount(2)
    const stale = responseFor(author, 'PATCH', endpoint)
    await submit.click()
    const conflict = await stale
    expect(conflict.request().postDataJSON().draft_files_revision).toBe(revision)
    expect(conflict.status()).toBe(409)
    expect((await conflict.json()).code).toBe('draft_files_changed')
    const warning = author.getByRole('alert').filter({ hasText: 'Die gespeicherten Dateien haben sich geändert' })
    await expect(warning).toBeVisible()
    const reloaded = await checkFiles(author, [...files, added])
    const extra = reloaded.find(file => file.name === added.name)
    expect((await project(author)).data).toMatchObject({ status: 'draft', draft_files_revision: changed })
    await capture(author, warning, 'T45-06-Geaenderte-Dateien')
    await api(admin, 'get', endpoint, undefined, 403)
    await download(admin, extra.download_url, 403)
    expect(await notifications(admin)).toEqual([])
    expect((await inbox()).map(item => item.id)).not.toContain(draft.id)
    const removeExtra = responseFor(author, 'DELETE', endpoint + '/draft-attachments/' + extra.id)
    author.once('dialog', dialog => dialog.accept())
    await button(author, 'Datei entfernen ' + added.name).click()
    expect((await removeExtra).ok()).toBe(true)
    await expect(warning).toHaveCount(0)
    await download(author, extra.download_url, 404)
    await checkFiles(author, files)
    const reviewed = (await project(author)).data.draft_files_revision
    expect(reviewed).not.toBe(changed)
    const submission = responseFor(author, 'PATCH', endpoint)
    await submit.click()
    const accepted = await submission
    expect(accepted.request().postDataJSON().draft_files_revision).toBe(reviewed)
    expect(accepted.status()).toBe(200)
    await expect(author.getByLabel('Deine Nachricht')).toBeVisible()
    await expect(picker).toHaveCount(0)
    await expect(author.getByRole('button', { name: /^Datei entfernen / })).toHaveCount(0)
    expect((await project(author)).data).toMatchObject({ status: 'new', can_manage_draft_files: false, can_comment: true })
    await api(author, 'delete', endpoint + '/draft-attachments/' + kept.id, undefined, 409)
    expect((await inbox()).map(item => item.id)).toEqual([draft.id])
    await openNotice(admin, 'updated')
    await expect(admin.getByRole('button', { name: /^Datei entfernen / })).toHaveCount(0)
    const submittedFiles = await checkFiles(admin, files)
    expect(submittedFiles.map(file => file.id).sort()).toEqual(saved.filter(file => file.id !== removed.id).map(file => file.id).sort())
    await expect(admin.getByText(discarded.name, { exact: false })).toHaveCount(0)
    await capture(admin, draftLinks(admin).first(), 'T45-06-Eingereicht')
    await download(foreign, submittedFiles[0].download_url, 403)
    await api(foreign, 'get', endpoint, undefined, 403)
    expect((await foreign.request.get(path, { maxRedirects: 0 })).status()).toBe(403)
    const reply = 'Beide Anhänge sind lesbar. ' + suffix
    await admin.getByLabel('Deine Nachricht').fill(reply)
    await button(admin, 'Nachricht senden').click()
    await expect(admin.getByText(reply, { exact: true })).toBeVisible()
    await openNotice(author, 'comment')
    await expect(author.getByText(reply, { exact: true })).toBeVisible()
    await checkFiles(author, files)
    expect(await notifications(foreign)).toEqual([])
    await capture(author, author.getByText(reply, { exact: true }), 'T45-06-Antwort')
})

test('T33-14 admin catalog, orders, tax, shipping and a subscription coupon redeemed on the app API', async ({ sessions }) => {
    const { login, plans: { personal }, suffix } = sessions
    const admin = await login('reviewer')
    await admin.goto('/admin/commerce')
    const menu = admin.locator('#commerce-admin-area')
    await menu.waitFor({ state: 'attached' })
    const tab = async (value, label) => {
        if (await menu.isVisible()) await menu.selectOption(value)
        else await admin.locator('nav').filter({ has: menu }).getByText(label, { exact: true }).click()
        await expect(menu).toHaveValue(value)
    }
    await tab('marketplace', 'Marketplace')
    await tab('orders', 'Bestellungen')
    await tab('settings', 'Steuern & Versand')
    await expect(admin.getByRole('heading', { name: 'Steuern verwalten', exact: true })).toBeVisible()
    await expect(admin.getByRole('heading', { name: 'Versandkosten verwalten', exact: true })).toBeVisible()
    await tab('marketing', 'Rabatte & Add-ons')
    const form = admin.locator('form').filter({ has: admin.getByPlaceholder('Prozent', { exact: true }) }).first()
    const code = 'ADMIN' + suffix.toUpperCase()
    await form.getByPlaceholder('Code', { exact: true }).fill(code)
    await form.getByPlaceholder('Name', { exact: true }).fill('QA Rabatt ' + suffix)
    await form.locator('select').first().selectOption('subscription')
    await form.getByPlaceholder('Prozent', { exact: true }).fill('10')
    await form.getByPlaceholder('Max. Nutzungen').fill('1')
    await form.getByRole('checkbox').check()
    await capture(admin, form, 'T33-14-Gutschein')
    const added = responseFor(admin, 'POST', '/admin/commerce/coupons')
    await button(form, 'Speichern').click()
    await added
    const coupons = async () => (await api(admin, 'get', '/admin/commerce/catalog?coupons_search=' + code)).coupons
    expect((await coupons()).map(item => item.code)).toEqual([code])
    const buyer = await login('buyer')
    const checkout = await api(buyer, 'post', '/subscription-plans/' + personal.id + '/checkout', {
        provider: 'bank_transfer', billing_interval: 'monthly', accepted_terms: true, coupon_code: code,
    }, 201)
    expect(checkout).toMatchObject({ amount_cents: 855, discount_cents: 95 })
    await api(admin, 'post', '/admin/backoffice/transfers/' + checkout.id + '/mark-paid', {})
    expect((await coupons())[0].redeemed_count).toBe(1)
})
