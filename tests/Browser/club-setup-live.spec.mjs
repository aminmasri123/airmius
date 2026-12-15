import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ clubFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const activeClub = page => page.getByRole('combobox', { name: /^(Aktiver )?Verein$/ })
const clubData = page => page.locator('form').filter({ hasText: 'Vereinsdaten speichern' })
const field = (form, label) => form.locator('label').filter({ hasText: label }).locator('+ input')
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path)
const suffix = () => randomBytes(5).toString('hex')

async function accounts({ page, browser, baseURL, clubFixture, request }, scenario, seed = 'seed-workspace') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(clubFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = clubFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated17.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + clubFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const signIn = async login => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await tab.goto('/login?redirect=%2Fteams', { waitUntil: 'domcontentloaded' })
        await button(tab, 'Nur notwendige').click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        await expect(tab).toHaveURL(/\/teams(?:[/?]|$)/, { timeout: 20000 })
        return tab
    }
    try {
        await scenario({ ...fixture, signIn })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

async function register(page, name, number) {
    await page.getByRole('button', { name: /Verein registrieren/ }).click()
    const modal = page.locator('body > div.fixed').filter({ hasText: 'Verein registrieren' })
    await modal.getByPlaceholder('Vereinsname', { exact: true }).fill(name)
    await modal.getByText('Offizielle Prüfung beantragen', { exact: true }).click()
    await modal.getByPlaceholder(/Verbandsnummer/).fill(number)
    await button(modal, 'Weiter').click()
    await modal.getByPlaceholder('Stadt', { exact: true }).fill('Testort')
    await modal.getByPlaceholder('PLZ', { exact: true }).fill('12345')
    await button(modal, 'Weiter').click()
    await expect(modal).toContainText(number)
    await fits(page)
    const posted = submitted(page, 'POST', '/clubs')
    await button(modal, 'Speichern').click()
    expect((await posted).status()).toBe(302)
    await expect(modal).toHaveCount(0)
    const clubs = await api(page, 'get', '/api/v1/clubs?mine=1')
    const club = clubs.find(c => c.name === name)
    expect(club).toMatchObject({ verification_status: 'pending_verification', city: 'Testort', is_official: false, can_delete: true })
    return club
}

async function saveProfile(page, id) {
    const saved = submitted(page, 'PUT', '/clubs/' + id)
    await button(clubData(page), 'Vereinsdaten speichern').click()
    expect((await saved).status()).toBe(303)
    await expect(button(clubData(page), 'Vereinsdaten speichern')).toBeEnabled()
}

test('T17-01 T17-02 T17-05 | Erst- und Zweitverein, Vereinswechsel und Verifikationsantrag', async ({ page, browser, baseURL, request, clubFixture }) => {
    await accounts({ page, browser, baseURL, request, clubFixture }, async ({ signIn, clubs }) => {
        await signIn(clubs.A.memberLogin)
        const before = await api(page, 'get', '/api/v1/clubs?mine=1')
        expect(before.filter(club => club.can_delete)).toHaveLength(0)
        const A = await register(page, 'Nord ' + suffix(), 'VR 123A')
        const B = await register(page, 'Süd ' + suffix(), 'VR 234B')
        expect(B.owner_id).toBe(A.owner_id)
        expect(A.id).not.toBe(B.id)
        await page.goto('/club-cockpit?club_id=' + B.id)
        await expect(activeClub(page)).toHaveValue(String(B.id))
        for (const club of [A, B, A]) {
            await activeClub(page).selectOption(String(club.id))
            await expect(activeClub(page)).toHaveValue(String(club.id))
            await expect(activeClub(page).locator('option:checked')).toContainText(club.name)
        }
        await page.goto('/clubs/' + A.id)
        const form = clubData(page)
        await expect(form).toContainText('Wartet auf Prüfung')
        await expect(form.getByPlaceholder(/Verbandsnummer/)).toHaveValue('VR 123A')
        await form.getByPlaceholder(/Verbandsnummer/).fill('VR 345A')
        await field(form, /Registernummer/).fill('VR TEST 120')
        await saveProfile(page, A.id)
        await page.reload()
        await expect(form).toContainText('Wartet auf Prüfung')
        await expect(form.getByPlaceholder(/Verbandsnummer/)).toHaveValue('VR 345A')
        await expect(field(form, /Registernummer/)).toHaveValue('VR TEST 120')
        await fits(page)
        await page.goto('/clubs/' + B.id)
        await expect(form.getByPlaceholder(/Verbandsnummer/)).toHaveValue('VR 234B')
        await expect(field(form, /Registernummer/)).toHaveValue('')
        const outsider = await signIn(clubs.B.memberLogin)
        await api(outsider, 'get', '/api/v1/clubs/' + A.id, undefined, 404)
        await api(outsider, 'get', '/api/v1/clubs/' + B.id, undefined, 404)
    })
})

async function upload(page, id, label, color, size, selector) {
    const data = await page.evaluate(({ color, size }) => {
        const canvas = document.createElement('canvas')
        canvas.width = size
        canvas.height = 64
        const context = canvas.getContext('2d')
        context.fillStyle = color
        context.fillRect(0, 0, size, 64)
        return canvas.toDataURL('image/png').split(',')[1]
    }, { color, size })
    const chooser = page.waitForEvent('filechooser')
    await page.getByRole('button', { name: label }).click()
    const saved = submitted(page, 'POST', '/clubs/' + id + '/images')
    await (await chooser).setFiles({ name: 'club.png', mimeType: 'image/png', buffer: Buffer.from(data, 'base64') })
    expect((await saved).status()).toBe(302)
    const image = page.locator(selector)
    await expect(image).toHaveJSProperty('naturalWidth', size, { timeout: 12500 })
    return image.getAttribute('src')
}

test('T17-03 T17-04 | Profil, Kontakte, Sichtbarkeit und Vereinsbilder im hellen und dunklen Design', async ({ page, browser, baseURL, request, clubFixture }) => {
    await accounts({ page, browser, baseURL, request, clubFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        const visitor = await signIn(B.memberLogin)
        const path = '/clubs/' + A.id
        const name = 'Testverein ' + suffix()
        const contact = suffix() + '@example.test'
        await page.goto(path)
        const form = clubData(page)
        await field(form, /^Vereinsname$/).fill(name)
        await field(form, /^Sportart$/).fill('tennis')
        await field(form, /^Stadt$/).fill('Düsseldorf')
        await form.locator('input[type=email]').first().fill(contact)
        await saveProfile(page, A.id)
        await page.reload()
        await expect(field(form, /^Sportart$/)).toHaveValue('tennis')
        await expect(field(form, /^Stadt$/)).toHaveValue('Düsseldorf')
        await expect(form.locator('input[type=email]').first()).toHaveValue(contact)
        await visitor.goto(path)
        await expect(visitor.getByRole('main')).toContainText(name)
        await expect(clubData(visitor)).toHaveCount(0)
        await expect(visitor.getByRole('main')).not.toContainText(contact)
        expect(await api(visitor, 'get', '/api/v1' + path)).not.toHaveProperty('contact_email')
        await api(visitor, 'put', '/api/v1' + path, { city: 'Fremder Ort' }, 403)
        await form.getByRole('checkbox', { name: /Kontaktdaten öffentlich/ }).check()
        await saveProfile(page, A.id)
        await visitor.reload()
        await expect(visitor.getByRole('main')).toContainText(contact)
        expect(await api(visitor, 'get', '/api/v1' + path)).toMatchObject({ contact_email: contact, city: 'Düsseldorf' })
        const logo = 'main img[width="96"]'
        const banner = 'main img[width="1200"]'
        const first = await upload(page, A.id, /Vereinslogo ändern/, '#1260b1', 64, logo)
        const second = await upload(page, A.id, /Vereinslogo ändern/, '#21aa88', 80, logo)
        expect(second).not.toBe(first)
        const cover = await upload(page, A.id, /Titelbild/, '#290842', 256, banner)
        await page.reload()
        const saved = await api(page, 'get', '/api/v1' + path)
        expect(new URL(saved.logo_url).pathname).toBe(new URL(second, baseURL).pathname)
        expect(new URL(saved.cover_image_url).pathname).toBe(new URL(cover, baseURL).pathname)
        await visitor.reload()
        for (const [tab, theme] of [[page, 'theme-air'], [visitor, 'theme-dark']]) {
            await tab.evaluate(theme => {
                document.documentElement.classList.remove('theme-air', 'theme-dark')
                document.documentElement.classList.add(theme)
            }, theme)
            await expect(tab.locator(logo)).toHaveJSProperty('naturalWidth', 80)
            await expect(tab.locator(banner)).toHaveJSProperty('naturalWidth', 256)
            await expect(tab.locator(logo)).toBeVisible()
            await expect(tab.locator(banner)).toBeVisible()
            await fits(tab)
        }
        await form.getByRole('checkbox', { name: /Verein auflisten/ }).uncheck()
        await saveProfile(page, A.id)
        await api(visitor, 'get', '/api/v1' + path, undefined, 404)
        expect((await visitor.request.get(path)).status()).toBe(403)
        expect(await api(page, 'get', '/api/v1/clubs/' + B.id)).toMatchObject({ name: B.name, logo_url: null })
    })
})

test('T17-06 T17-07 T17-08 T17-09 | Kennzahlen und fünf Schnellaktionen im richtigen Vereins- und Tarifkontext', async ({ page, browser, baseURL, request, clubFixture }) => {
    await accounts({ page, browser, baseURL, request, clubFixture }, async ({ signIn, login, clubs: { A, B, C } }) => {
        await signIn(login)
        const marker = 'Termin ' + suffix()
        await api(page, 'post', '/api/v1/events', {
            club_id: B.id, title: marker, type: 'meeting', visibility: 'organization',
            start_time: new Date(Date.now() + 3600000).toISOString(),
        })
        const main = page.getByRole('main')
        const shortcuts = page.locator('section[aria-labelledby="club-shortcuts"]')
        const link = name => shortcuts.getByRole('link', { name, exact: true })
        const option = name => shortcuts.getByRole('checkbox', { name, exact: true })
        const stat = title => main.locator('article').filter({ has: page.getByText(title, { exact: true }) }).first()
        const open = async club => {
            await page.goto('/club-cockpit?club_id=' + club.id + '&locale=de')
            await expect(activeClub(page)).toHaveValue(String(club.id))
            await expect(shortcuts).toBeVisible()
        }
        await open(B)
        await expect(stat('Mitglieder')).toContainText('3 /')
        await expect(stat('Offene Beträge')).toContainText('0 offene Rechnungen')
        await expect(stat('Nächste Termine')).toContainText('1')
        await expect(main).toContainText(marker)
        await button(shortcuts, 'Anpassen').click()
        await option('Mitglieder').check()
        await option('Rechnungen').check()
        await expect(option('Teams')).toBeDisabled()
        await button(shortcuts, 'Speichern').click()
        await page.reload()
        await expect(shortcuts.getByRole('link')).toHaveCount(5)
        await fits(page)
        for (const name of ['Mitglied hinzufügen', 'Mitglieder', 'Rechnungen', 'Kalender', 'To-dos']) {
            await link(name).click()
            if (name === 'Mitglied hinzufügen') {
                const dialog = page.locator('dialog[open]')
                await expect(dialog).toContainText('Mitglieder per E-Mail hinzufügen')
                await page.keyboard.press('Escape')
                await expect(dialog).toHaveCount(0)
            } else if (name === 'Mitglieder') {
                await expect(main).toContainText('von 3 verknüpften Personen')
                await expect(main).toContainText(B.member)
                await expect(main).not.toContainText(A.member)
                await expect(button(main, 'Importieren')).toBeEnabled()
            } else if (name === 'Rechnungen') {
                await expect(main).toContainText('0 offene Rechnung(en)')
                await expect(main).toContainText('Keine passenden Rechnungen.')
            } else {
                await expect(page).toHaveURL(url => url.searchParams.get('panel') === (name === 'Kalender' ? 'calendar' : 'tasks'), { timeout: 15000 })
                await expect(main.locator('button[aria-current="page"]').first()).toContainText(name)
            }
            await expect(activeClub(page)).toHaveValue(String(B.id))
            expect(new URL(page.url()).searchParams.get('club_id')).toBe(String(B.id))
            await page.goBack()
            await expect(link(name)).toBeVisible()
        }
        await button(shortcuts, 'Anpassen').click()
        await option('Rechnungen').uncheck()
        await option('Teams').check()
        await button(shortcuts, 'Speichern').click()
        await page.reload()
        await expect(link('Teams')).toBeVisible()
        await expect(link('Rechnungen')).toHaveCount(0)
        await open(A)
        await expect(shortcuts.getByRole('link')).toHaveCount(3)
        await expect(stat('Mitglieder')).toContainText('2 /')
        await expect(stat('Nächste Termine')).toContainText('0')
        await expect(main).not.toContainText(marker)
        await open(C)
        await expect(main).toContainText('Premium-Funktion')
        await link('Mitglied hinzufügen').click()
        await expect(page.locator('dialog[open]')).toContainText('Mitglieder per E-Mail hinzufügen')
        await page.keyboard.press('Escape')
        await expect(activeClub(page)).toHaveValue(String(C.id))
        await expect(page.locator('dialog[open]')).toHaveCount(0)
        await expect(button(main, 'Importieren')).toBeDisabled()
        const denied = await page.evaluate(async id => {
            const result = await window.axios.post('/api/v1/clubs/' + id + '/members/import', {}, { validateStatus: () => true })
            return { status: result.status, message: JSON.stringify(result.data) }
        }, C.id)
        expect(denied.status).toBe(422)
        expect(denied.message).toMatch(/Starter/)
    }, 'seed-members')
})

test('T17-09 | Vereinsbeiträge abschalten und wieder zulassen, normale Mitgliedsrechte und Direktzugriff', async ({ page, browser, baseURL, request, clubFixture }) => {
    await accounts({ page, browser, baseURL, request, clubFixture }, async ({ signIn, login, clubs: { A, B } }) => {
        await signIn(login)
        const member = await signIn(A.memberLogin)
        await page.goto('/clubs/' + A.id)
        const setting = clubData(page).getByRole('checkbox', { name: /Vereinsbeiträge erlauben/ })
        const post = club => ({ visibility: 'organization', club_id: club.id, post_type: 'normal', content: 'Vereinshinweis ' + suffix() })
        await setting.uncheck()
        await saveProfile(page, A.id)
        await page.reload()
        await expect(setting).not.toBeChecked()
        expect(await api(member, 'get', '/api/v1/clubs/' + A.id)).toMatchObject({ members_can_post_to_club: false })
        await api(member, 'post', '/api/v1/feed', post(A), 422)
        await api(member, 'put', '/api/v1/clubs/' + A.id, { members_can_post_to_club: true }, 403)
        await setting.check()
        await saveProfile(page, A.id)
        await page.reload()
        await expect(setting).toBeChecked()
        expect(await api(member, 'get', '/api/v1/clubs/' + A.id)).toMatchObject({ members_can_post_to_club: true })
        const message = post(A)
        expect(await api(member, 'post', '/api/v1/feed', message, 201)).toMatchObject({ content: message.content })
        await api(member, 'post', '/api/v1/feed', post(B), 403)
    })
})
