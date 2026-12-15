import { execFile } from 'node:child_process'
import { readFile, realpath, writeFile } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

let fixture, db, password
const email = role => 'qa-admin-' + role + '-' + fixture.id + '@airmius.test'
const club = key => 'QA Verein ' + fixture.id + ' ' + key
const btn = (parent, name) => parent.getByRole('button', { name, exact: true })
const record = (key) => db.prepare('select verification_status,verification_notes,is_official,verified_by,official_club_number from clubs where id=?').get(fixture.clubs[key])
const user = key => db.prepare('select id,name,birth_date,email,account_status,suspension_reason from users where email=?').get(email(key))
const hasRole = (id, name) => db.prepare('select count(*) as n from model_has_roles mr join roles r on r.id=mr.role_id where mr.model_id=? and r.name=?').get(id, name).n
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth), new URL(page.url()).pathname).toBeLessThanOrEqual(1)
const secret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)
const login = async (page, role, target = '/feed') => {
    const origin = new URL(test.info().project.use.baseURL).origin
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
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-admin',
    ])
    fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ADMIN=')).split('=')[1])
    password = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8')).password
    db = new DatabaseSync(file, { readOnly: true })
})
test.afterAll(() => db?.close())
test.beforeEach(() => test.setTimeout(155000))

test('T33-02 T33-04 T33-21 Vereinsstatus, Namensprüfung ohne Löschung und zweite Seite', async ({ page }) => {
    await login(page, 'admin', '/admin/clubs')
    const search = page.getByPlaceholder('Name, Ort, Vereinsnummer oder Eigentümer')
    await search.fill('QA Verein ' + fixture.id)
    await btn(page, 'Anwenden').click()
    await expect(page).toHaveURL(/query=/)
    const select = page.locator('#club-status-' + fixture.clubs.status + ':visible, #club-mobile-status-' + fixture.clubs.status + ':visible')
    await expect(select).toHaveCount(0)
    await page.getByRole('link', { name: '2', exact: true }).last().click()
    await expect(select).toHaveValue('pending_verification')
    await fits(page)
    await select.selectOption('verified')
    const message = page.getByText('Möchtest du den Status von „' + club('status') + '“ wirklich von „In Prüfung“ zu „Verifiziert“ ändern?')
    await expect(message).toBeVisible()
    await btn(page, 'Abbrechen').last().click()
    await expect(select).toHaveValue('pending_verification')
    expect(record('status').verification_status).toBe('pending_verification')
    await select.selectOption('verified')
    await btn(page, 'Status ändern').click()
    await expect.poll(() => record('status').verification_status).toBe('verified')
    await page.reload()
    await expect(select).toHaveValue('verified')
    expect(record('verify').verification_status).toBe('pending_verification')
    const row = select.locator('xpath=ancestor::tr | ancestor::article').last()
    await row.locator('button').last().click()
    await page.getByPlaceholder(club('status')).fill(club('verify'))
    await btn(page, 'Endgültig löschen').click()
    await expect(page.getByText(/eingegebene Vereinsname stimmt nicht/).first()).toBeVisible()
    expect(record('status').verification_status).toBe('verified')
    await fits(page)
})

test('T33-08 Traineranträge mit Notiz und Zugriff nach Entscheidung', async ({ page }) => {
    await login(page, 'review', '/admin/trainer-applications')
    for (const key of ['reject', 'approve']) {
        const card = page.locator('article').filter({ hasText: email(key) })
        await expect(card).toBeVisible()
        const note = 'QA Entscheidung ' + key + ' ' + fixture.id
        await card.locator('textarea').fill(note)
        await btn(card, key === 'approve' ? 'Freigeben' : 'Ablehnen').click()
        const state = () => db.prepare('select status,review_notes,reviewed_by from user_role_applications where id=?').get(fixture.applications[key])
        await expect.poll(state).toMatchObject({
            status: key === 'approve' ? 'approved' : 'rejected', review_notes: note, reviewed_by: fixture.accounts.review,
        })
        await expect.poll(() => hasRole(fixture.accounts[key], 'coach')).toBe(key === 'approve' ? 1 : 0)
    }
    await page.getByRole('button', { name: /^Bearbeitet/ }).click()
    await expect(page.getByText('QA Entscheidung reject ' + fixture.id, { exact: true })).toBeVisible()
    await expect(page.getByText('QA Entscheidung approve ' + fixture.id, { exact: true })).toBeVisible()
    await fits(page)
})

test('T17-05 T33-03 Nachweis, Ablehnung, erneuter Antrag und Freigabe mit Besitzeransicht', async ({ page, browser }) => {
    await login(page, 'admin', '/admin/club-verifications')
    const owner = await signed(browser, 'owner', '/clubs/' + fixture.clubs.verify)
    try {
        const profile = owner.locator('form').filter({ hasText: 'Vereinsdaten speichern' })
        const register = profile.locator('label').filter({ hasText: /Registernummer/ }).locator('+ input')
        const reference = 'REG-' + fixture.id
        const update = async number => {
            await register.fill(reference)
            await profile.getByPlaceholder(/Verbandsnummer/).fill(number)
            await btn(profile, 'Vereinsdaten speichern').click()
            await expect.poll(() => db.prepare('select requested_official_club_number from clubs where id=?').get(fixture.clubs.verify).requested_official_club_number).toBe(number)
            await owner.reload()
            await expect(profile).toContainText('Wartet auf Prüfung')
            await expect(register).toHaveValue(reference)
            expect(record('verify').is_official).toBe(0)
        }
        await update('A-' + fixture.id)
        const find = page.locator('form input[type="search"]')
        await find.fill(reference)
        await btn(page, 'Suchen').click()
        await expect(page).toHaveURL(/query=REG-/)
        const card = page.locator('article').filter({ hasText: club('verify') })
        await expect(card).toContainText(reference)
        await expect(card).toContainText('Deine Notiz ist für den Verein sichtbar')
        await btn(card, 'Ablehnen').click()
        await expect(page.getByRole('alert').first()).toBeVisible()
        expect(record('verify').verification_status).toBe('pending_verification')
        await card.locator('textarea').fill('Register ergänzen')
        await btn(card, 'Ablehnen').click()
        await expect.poll(() => record('verify').verification_status).toBe('rejected')
        await owner.reload()
        await expect(profile).toContainText('Register ergänzen')
        await expect(profile).toContainText('Abgelehnt')
        await update('B-' + fixture.id)
        await page.reload()
        await expect(card.locator('input[type="checkbox"]')).toBeChecked()
        await card.locator('textarea').fill('Unterlagen vollständig')
        await btn(card, 'Freigeben').click()
        await expect.poll(() => record('verify')).toMatchObject({
            verification_status: 'verified', is_official: 1, official_club_number: 'B-' + fixture.id, verified_by: fixture.accounts.admin,
        })
        await owner.reload()
        await expect(profile).toContainText('Freigegeben')
        await expect(profile).toContainText('Unterlagen vollständig')
        await fits(page)
        await fits(owner)
    } finally { await owner.close() }
})

test('T33-05 T33-07 Suche, Rolle, Sperre und Freigabe mit laufender Sitzung', async ({ page, browser }) => {
    await login(page, 'review', '/admin/members')
    const target = await signed(browser, 'target')
    try {
        const search = page.locator('input[placeholder*="E-Mail"]:visible').first()
        await search.fill(email('target'))
        await expect(page).toHaveURL(url => url.searchParams.get('search') === email('target'))
        const row = page.locator('tr').filter({ hasText: email('target') })
        await btn(row, 'Bearbeiten').click()
        await expect(page).toHaveURL(/\/edit$/)
        await page.locator('#first_name').fill('Nora')
        await page.locator('input[value="coach"]').check()
        await page.locator('#suspension_action').selectOption('7')
        await page.locator('#suspension_reason').fill('Probe 7')
        await page.locator('form').filter({ has: page.locator('#first_name') }).locator('button[type="submit"]').click()
        await expect.poll(() => user('target')).toMatchObject({ name: 'Nora target ' + fixture.id, account_status: 'suspended', suspension_reason: 'Probe 7' })
        expect(hasRole(fixture.accounts.target, 'coach')).toBe(1)
        await target.goto('/settings?tab=security')
        await expect(target.locator('#current_password')).toHaveCount(0)
        await expect(target.locator('body')).toContainText(/gesperrt|Anmelden/i)
        await page.goto('/admin/members/' + fixture.accounts.target + '/edit')
        await expect(page.locator('#first_name')).toHaveValue('Nora')
        await page.locator('#suspension_action').selectOption('lift')
        await page.locator('input[value="coach"]').uncheck()
        await page.locator('form').filter({ has: page.locator('#first_name') }).locator('button[type="submit"]').click()
        await expect.poll(() => user('target').account_status).toBe('active')
        expect(hasRole(fixture.accounts.target, 'coach')).toBe(0)
        const unlocked = await signed(browser, 'target', '/settings?tab=security')
        try { await expect(unlocked.locator('#current_password')).toBeVisible() }
        finally { await unlocked.close() }
        await page.goto('/admin/members/' + fixture.accounts.review + '/edit')
        await expect(page.locator('#first_name')).toBeVisible()
        await expect(page.locator('#suspension_action')).toHaveCount(0)
        await expect(page.locator('input[value="super_admin"]')).toHaveCount(0)
        await fits(page)
    } finally { await target.close() }
})

if (process.env.AIRMIUS_QA_ADMIN_BRIDGE === '1') {
    test('T37-14 Native Entscheidung im Web und eingeschränkte Rolle', async ({ page, browser, baseURL }, info) => {
        test.setTimeout(300000)
        await login(page, 'admin', '/admin/clubs?query=' + encodeURIComponent(club('app')))
        const select = page.locator('#club-status-' + fixture.clubs.app + ':visible, #club-mobile-status-' + fixture.clubs.app + ':visible')
        await expect(select).toHaveValue('pending_verification')
        const limited = await signed(browser, 'limited')
        try {
            expect((await limited.goto('/admin/clubs')).status()).toBe(403)
            const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
            await writeFile(new URL((isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/') + 'admin-bridge.json', import.meta.url), JSON.stringify({
                id: fixture.id, club: fixture.clubs.app, code: fixture.codes.review.shift(),
            }), { mode: 0o600 })
            await expect.poll(() => record('app').verification_status, { timeout: 240000, intervals: [1000] }).toBe('verified')
            await page.reload()
            await expect(select).toHaveValue('verified')
            expect(record('app').verified_by).toBe(fixture.accounts.review)
            expect(record('status').verification_status).toBe('pending_verification')
            expect((await limited.goto('/admin/clubs/' + fixture.clubs.app)).status()).toBe(403)
        } finally { await limited.close() }
    })
}

test('T33-01 Adminmenü, direkte Verwaltungsseiten, normaler Nutzer und 2FA', async ({ page, browser }) => {
    await login(page, 'admin', '/feed?locale=de')
    const side = page.locator('#app-navigation')
    await expect(side).toBeAttached()
    if (page.viewportSize().width < 768) await page.locator('button[aria-controls="app-navigation"]').click()
    for (const section of await side.locator('nav button[aria-expanded]').all()) {
        if (await section.getAttribute('aria-expanded') === 'false') await section.click()
    }
    const paths = await side.locator('nav a[href*="/admin/"]').evaluateAll(anchors =>
        [...new Set(anchors.map(a => new URL(a.href).pathname).filter(path => path.startsWith('/admin/')))])
    expect(paths).toEqual(expect.arrayContaining(['/admin/clubs', '/admin/moderation', '/admin/members']))
    await side.locator('nav a[href$="/admin/clubs"]').first().click()
    await expect(page).toHaveURL(url => url.pathname === '/admin/clubs')
    await expect(page.getByPlaceholder('Name, Ort, Vereinsnummer oder Eigentümer')).toBeVisible()
    const member = await signed(browser, 'player')
    try {
        const unexpected = []
        for (const path of paths) {
            const allowed = await page.request.get(path, { maxRedirects: 0 })
            const denied = await member.request.get(path, { maxRedirects: 0 })
            if (allowed.status() !== 200 || denied.status() !== 403) unexpected.push([path, allowed.status(), denied.status()])
            await allowed.dispose()
            await denied.dispose()
        }
        expect(unexpected, paths.join(', ')).toEqual([])
        test.info().annotations.push({ type: 'GET', description: paths.join(', ') })
        console.info('T33-01 checked admin paths:', paths.length)
        expect((await member.goto('/admin/clubs')).status()).toBe(403)
        await expect(member.getByPlaceholder('Name, Ort, Vereinsnummer oder Eigentümer')).toHaveCount(0)
    } finally { await member.close() }
    const unsecured = await signed(browser, 'nootp', '/admin/clubs')
    try {
        await expect(unsecured).toHaveURL(/\/settings.*security/)
        await expect(unsecured.getByPlaceholder('Name, Ort, Vereinsnummer oder Eigentümer')).toHaveCount(0)
    } finally { await unsecured.close() }
})

test('T33-05 T33-06 Neue Person und Inaktivitätshinweis nur an den richtigen Empfänger', async ({ page }) => {
    await login(page, 'review', '/admin/members/create')
    const create = page.locator('form').filter({ has: page.locator('input[type="email"]') })
    await create.locator('input[type="text"]').fill('Neue Person ' + fixture.id)
    await create.locator('input[type="email"]').fill(email('new'))
    await create.locator('input[type="checkbox"]').last().uncheck()
    await create.locator('select').selectOption('private')
    await create.locator('button[type="submit"]').click()
    await expect.poll(() => user('new')?.name).toBe('Neue Person ' + fixture.id)
    await page.goto('/admin/members?tab=inactivity&inactive_search=' + encodeURIComponent(email('notice')))
    const row = page.locator('tr').filter({ hasText: email('notice') })
    const sent = key => db.prepare('select inactivity_first_warning_sent_at as sent from users where email=?').get(email(key)).sent
    expect(sent('notice')).toBeNull()
    await btn(row, '12M-Mail').click()
    await expect.poll(() => sent('notice')).not.toBeNull()
    expect(sent('new')).toBeNull()
    expect(sent('player')).toBeNull()
    const mail = db.prepare("select recipient_id,recipient_email,status from mail_deliveries where recipient_id=? and mail_type='inactive_account.first'").all(fixture.accounts.notice)
    expect(mail).toEqual([{ recipient_id: fixture.accounts.notice, recipient_email: email('notice'), status: 'sent' }])
    await page.reload()
    await expect(row).not.toContainText('12M: nicht gesendet')
    await fits(page)
})

test('T33-07 Rolle anlegen, bearbeiten und einer Person zuweisen', async ({ page }) => {
    await login(page, 'admin', '/admin/roles-permissions')
    const name = 'qa_role_' + fixture.id
    const input = page.getByPlaceholder('z.B. sport_director')
    await input.fill(name)
    await input.locator('xpath=ancestor::form').locator('button[type="submit"]').click()
    const role = page.getByRole('button').filter({ hasText: name }).first()
    await role.click()
    const save = btn(page, 'Speichern')
    await page.locator('main input[type="text"]:not(form input)').last().fill('Testrolle ' + fixture.id)
    await save.click()
    await expect.poll(() => db.prepare('select description from roles where name=?').get(name)?.description).toBe('Testrolle ' + fixture.id)
    await page.goto('/admin/members/' + fixture.accounts.player + '/edit')
    await page.locator('input[value="' + name + '"]').check()
    await page.locator('form').filter({ has: page.locator('#first_name') }).locator('button[type="submit"]').click()
    await expect.poll(() => hasRole(fixture.accounts.player, name)).toBe(1)
    expect(hasRole(fixture.accounts.target, name)).toBe(0)
    await page.reload()
    await fits(page)
})

test('T33-12 Neuer Badge mit korrigiertem Schwellwert', async ({ page }) => {
    await login(page, 'admin', '/admin/badges')
    const key = 'qa_' + fixture.id
    const badge = () => db.prepare('select name,threshold from badges where key=?').get(key)
    const form = page.locator('form').filter({ has: page.locator('input[type="number"]') })
    await form.locator('input').nth(0).fill(key)
    await form.locator('input').nth(1).fill('Erste Schwelle')
    await form.locator('input[type="number"]').fill('999990')
    await form.locator('button').first().click()
    await expect.poll(badge).toMatchObject({ name: 'Erste Schwelle', threshold: 999990 })
    await page.reload()
    const position = () => page.locator('main article').evaluateAll((items, key) => items.findIndex(item => item.querySelector('input')?.value === key), key)
    await expect.poll(position).toBeGreaterThanOrEqual(0)
    const edit = page.locator('main article').nth(await position())
    await edit.locator('input').nth(1).fill('Zweite Schwelle')
    await edit.locator('input[type="number"]').fill('999995')
    await btn(edit, 'Speichern').click()
    await expect.poll(badge).toMatchObject({ name: 'Zweite Schwelle', threshold: 999995 })
    await fits(page)
})

test('T33-18 Kosten und automatische Kündigungsfrist im Betriebsvertrag', async ({ page }) => {
    await login(page, 'review', '/admin/operating-contracts')
    await page.getByRole('button', { name: /Vertrag anlegen/ }).click()
    const input = page.getByPlaceholder(/WLAN Büro/)
    await input.fill('Testvertrag ' + fixture.id)
    const form = input.locator('xpath=ancestor::form')
    await form.locator('input[type="number"]').first().fill('17.75')
    await form.locator('input[type="date"]').nth(1).fill('2031-07-31')
    await form.locator('input[type="number"]').last().fill('30')
    await form.locator('button[type="submit"]').click()
    await expect.poll(() => db.prepare('select amount,currency,billing_interval,substr(notice_until_on,1,10) as deadline from operating_contracts where name=?')
        .get('Testvertrag ' + fixture.id)).toMatchObject({ amount: 17.75, currency: 'EUR', billing_interval: 'monthly', deadline: '2031-07-01' })
    await page.reload()
    const filter = page.getByPlaceholder(/Anbieter, Vertrag/)
    await filter.fill('Testvertrag ' + fixture.id)
    await filter.locator('xpath=ancestor::form').locator('button[type="submit"]').click()
    await expect(page).toHaveURL(url => url.searchParams.get('q') === 'Testvertrag ' + fixture.id)
    const row = page.locator('tr').filter({ hasText: 'Testvertrag ' + fixture.id })
    await expect(row).toContainText('17,75')
    await expect(row).toContainText('01.07.2031')
    await fits(page)
})

test('T33-19 Zeiträume und verborgene Kleingruppen ohne E-Mail-Adressen', async ({ page }) => {
    await login(page, 'review', '/admin/product-analytics')
    const select = page.locator('select').filter({ has: page.locator('option[value="90"]') })
    for (const days of [7, 90]) {
        const response = page.waitForResponse(r => r.url().includes('/admin/product-analytics?days=' + days))
        await select.selectOption(String(days))
        const data = (await (await response).json()).props.dashboard
        expect(data.period.days).toBe(days)
        expect(data.privacy.minimum_group_size).toBeGreaterThanOrEqual(5)
        expect(data.metrics.some(metric => metric.value === null)).toBe(true)
        expect(JSON.stringify(data)).not.toContain('@')
        await expect(page).toHaveURL(url => url.searchParams.get('days') === String(days))
        await expect(page.locator('main article p.text-2xl')).toHaveCount(8)
        await fits(page)
    }
})
