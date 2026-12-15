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
    usabilityFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, usabilityFixture }, use, testInfo) => {
        test.setTimeout(240000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + usabilityFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = usabilityFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + usabilityFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-usability'])
        const prefix = 'BROWSER_QA_USABILITY='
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
            page.setDefaultNavigationTimeout(30000)
            await context.route('**/rides/locations**', route => route.fulfill({ json: { data: [] } }))
            await page.goto('/login?redirect=%2Fchallenges', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(fixture[role])
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(page).toHaveURL(/\/challenges(?:[/?]|$)/, { timeout: 20000 })
            await expect(page.locator('html')).toHaveAttribute('lang', role)
            await page.waitForFunction(() => typeof window.axios === 'function')
            return page
        }
        try {
            await use({ login, ...fixture })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

const endpoint = '/api/v1/challenges'
const filters = page => page.locator('div[tabindex="-1"] > button[aria-pressed]')
const articles = page => page.locator('article').filter({ has: page.locator('h2') })
const editor = page => page.locator('form').filter({ has: page.locator('[aria-current=step]') })
const submit = page => editor(page).locator('button[type=submit]')
const title = page => editor(page).locator('input[name="title"]')
const editMine = async page => {
    await selectMine(page)
    await articles(page).first().locator('button').first().click()
    await expect(title(page)).toBeVisible()
}
const selectMine = async page => {
    await expect(filters(page)).toHaveCount(4)
    const list = responseFor(page, 'GET', endpoint)
    await filters(page).nth(1).click()
    expect((await list).status()).toBe(200)
}
const finish = async page => {
    for (let i=0; i<3; i++) await submit(page).click()
    await editor(page).locator('select').filter({ has: page.locator('option[value=draft]') }).selectOption('draft')
}

test('T35-13 T35-08 zero, one and 49 private drafts on three pages', async ({ sessions }) => {
    const { login, suffix } = sessions
    for (const [locale, count] of [['de', 0], ['en', 1], ['fr', 49], ['ar', 1]]) {
        const page = await login(locale)
        await selectMine(page)
        await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr')
        await expect(page.locator('html')).toHaveClass(['en', 'ar'].includes(locale) ? /theme-dark/ : /theme-air/)
        await expect(articles(page)).toHaveCount(Math.min(count,24))
        if (count === 0) await expect(page.locator('div.border-dashed').filter({ has: page.locator('.la-flag-checkered') })).toBeVisible()
        else await expect(articles(page).first().locator('h2')).toHaveText('QA ' + suffix + ' #' + count)
        const label = count ? articles(page).first().locator('h2') : page.getByText('Noch keine Challenges in diesem Bereich.', { exact: true })
        const ratio = await label.evaluate(el => {
            const luminance = color => {
                const [r, g, b] = color.match(/[\d.]+/g).slice(0, 3).map(value => value / 255)
                    .map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)
                return 0.2126*r + 0.7152*g + 0.0722*b
            }
            const text = luminance(getComputedStyle(el).color)
            const background = luminance(getComputedStyle(el.closest('.bg-card')).backgroundColor)
            return (Math.max(text, background) + 0.05) / (Math.min(text, background) + 0.05)
        })
        expect(ratio).toBeGreaterThanOrEqual(4.5)
        if (count === 49) {
            const next = button(page, 'Page suivante')
            await next.click()
            await expect(articles(page).first().locator('h2')).toHaveText('QA ' + suffix + ' #25')
            await expect(articles(page)).toHaveCount(24)
            await next.click()
            await expect(articles(page)).toHaveCount(1)
            await expect(articles(page).first().locator('h2')).toHaveText('QA ' + suffix + ' #1')
            await expect(next).toBeDisabled()
            await button(page, 'Page précédente').click()
            await expect(articles(page).first().locator('h2')).toHaveText('QA ' + suffix + ' #25')
        }
        await expect(page.getByText(/^challenges\./)).toHaveCount(0)
        await capture(page, filters(page).nth(1), 'T35-13-' + locale)
        await page.close()
    }
})

test('T35-14 T35-11 two sessions editing the same draft', async ({ sessions }) => {
    const a = await sessions.login('en')
    const b = await sessions.login('en')
    await editMine(a)
    await editMine(b)
    const [{ id }] = await api(a, 'get', '/challenges?section=mine')
    const url = endpoint + '/' + id
    const save = async (page, value, status) => {
        await title(page).fill(value)
        await finish(page)
        const update = responseFor(page, 'PUT', url)
        await submit(page).click()
        expect((await update).status()).toBe(status)
    }
    await save(a, 'Endurance', 200)
    await save(b, 'Interval', 409)
    await expect(b.getByRole('alert').filter({ hasText: /changed|updated/ })).toBeVisible()
    expect((await api(b, 'get', '/challenges/' + id)).title).toBe('Endurance')
    await editor(b).locator('button').first().click()
    await expect(title(b)).toHaveValue('Interval')
    await capture(b, title(b), 'T35-14-Conflict')
    await button(b, 'Discard draft and load latest version').click()
    await expect(title(b)).toHaveValue('Endurance')
    await save(b, 'Endurance plus', 200)
    expect((await api(a, 'get', '/challenges/' + id)).title).toBe('Endurance plus')
})

const rideButton = page => page.locator('button').filter({ has: page.locator('i.la-plus') }).filter({ visible: true }).last()
const dialog = page => page.getByRole('dialog').filter({ has: page.locator('#ride-visibility') })
const locale = async (page, language) => {
    await api(page, 'patch', '/me/language', { language })
    await page.reload()
    await expect(page.locator('html')).toHaveAttribute('lang', language)
}
async function unobscured(element) {
    await element.evaluate(el => el.scrollIntoView({ block: 'center', behavior: 'instant' }))
    await expect.poll(() => element.evaluate(el => {
        const { left, width, top, height } = el.getBoundingClientRect()
        return el.contains(document.elementFromPoint(left + width / 2, top + height / 2))
    })).toBe(true)
}
test('T35-03 T35-04 T35-06 T46-05 ride costs, keyboard and translated dates', async ({ sessions }) => {
    const page = await sessions.login('de')
    await page.goto('/rides')
    const open = rideButton(page)
    await open.focus()
    await page.keyboard.press('Enter')
    const modal = dialog(page)
    await expect(modal).toBeVisible()
    await page.keyboard.press('Tab')
    await expect.poll(() => modal.evaluate(el => el.contains(document.activeElement))).toBe(true)
    await page.keyboard.press('Shift+Tab')
    await page.keyboard.press('Escape')
    await expect(modal).toBeHidden()
    await expect(open).toBeFocused()
    const size = page.viewportSize()
    const amounts = [['de','12,35',1235],['fr','18,09',1809],['en','3.20',320],['ar','١٤٫٠٦',1406]]
    const labels = {
        de: ['Neue Fahrt anbieten', 'Zieladresse', 'Kontakt / Treffpunkt nach Beitritt', 'Fahrt anbieten', 'Abfahrt', 'Stadt', 'PLZ'],
        en: ['Offer a new ride', 'Destination address', 'Contact or meeting point after joining', 'Offer a ride', 'Departure', 'City', 'Postal code'],
        fr: ['Proposer un nouveau trajet', 'Adresse de destination', 'Contact ou point de rendez-vous après acceptation', 'Proposer un trajet', 'Date et heure de départ', 'Ville', 'Code postal'],
        ar: ['عرض رحلة جديدة', 'عنوان الوجهة', 'التواصل أو نقطة اللقاء بعد الانضمام', 'عرض رحلة', 'وقت المغادرة', 'المدينة', 'الرمز البريدي'],
    }
    for (const [index, [language, amount, minor]] of amounts.entries()) {
        if (index) await locale(page, language)
        await expect(page.locator('html')).toHaveAttribute('dir', language === 'ar' ? 'rtl' : 'ltr')
        if (size.width < 400) await page.setViewportSize(index === 1 ? { width: 844, height: 390 } : index === 2 ? { width: 320, height: 568 } : size)
        const [heading, destination, contact, offer, depart, city, postal] = labels[language]
        await button(page, offer).click()
        const form = modal.locator('form')
        await expect(modal).toHaveAccessibleName(heading)
        await expect(form.locator('legend').filter({ hasText: destination })).toBeVisible()
        await expect(form.locator('textarea')).toHaveAccessibleName(contact)
        await expect(form.locator('#ride-departure')).toHaveAccessibleName(depart)
        if (language !== 'de') await expect(form).not.toContainText(/Fahrt anbieten|Zieladresse|Treffpunkt|Hausnummer|Straße|Abfahrt|Sichtbarkeit/)
        await form.locator('fieldset select').first().selectOption('contribution')
        const amountField = form.locator('[inputmode=decimal]')
        await amountField.fill(amount)
        await form.locator('fieldset select').nth(1).selectOption('EUR')
        const from = language + '-München'
        const to = language + '-Köln'
        const departure = new Date(Date.now() + (index + 2) * 86400000).toISOString().slice(0, 10) + 'T13:25'
        await form.locator('input[autocomplete=off][maxlength="200"]').first().fill(from)
        await form.locator('input[autocomplete=off][maxlength="200"]').last().fill(to)
        await form.locator('#ride-departure').fill('2020-01-03T08:30')
        expect(await form.locator('#ride-departure').evaluate(el => el.validity.rangeUnderflow)).toBe(true)
        await form.locator('#ride-departure').fill(departure)
        await form.getByLabel(city, {exact: true}).fill('München')
        await form.getByLabel(postal, {exact: true}).fill('80809')
        await form.locator('input[required][maxlength="30"]:not([inputmode])').fill('50667')
        await form.locator('input[required][maxlength="255"]').fill('Köln')
        const save = button(form, offer)
        await unobscured(save)
        await capture(page, save, 'T46-05-' + language)
        const created = responseFor(page, 'POST', '/rides')
        await save.click()
        expect((await created).status()).toBe(302)
        await expect(modal).toBeHidden()
        const { rides } = await api(page, 'get', '/rides')
        const ride = rides.find(r => r.from === from)
        expect(ride.pricing).toMatchObject({ amount_minor: minor, currency: 'EUR' })
        expect(Date.parse(ride.departure_time)).toBe(Date.parse(departure + ':00Z'))
        expect(rides.filter(r => r.to === to)).toHaveLength(1)
    }
    await page.goto('/challenges')
    await page.goBack()
    await expect(page.locator('html')).toHaveAttribute('dir','rtl')
    await expect(open).toBeVisible()
    expect((await api(page,'get','/rides')).rides.map(ride => ride.pricing.amount_minor)).toEqual(amounts.map(a => a[2]))
})

test('T35-10 T35-11 recover from offline list and controlled HTTP errors', async ({ sessions }) => {
    const page = await sessions.login('de')
    await selectMine(page)
    const retry = button(page, 'Erneut versuchen')
    await page.context().setOffline(true)
    await filters(page).nth(2).click()
    await expect(page.getByRole('alert').filter({ has: retry })).toContainText('Keine Verbindung')
    await page.context().setOffline(false)
    const errors = [[403,'Berechtigung'],[404,'nicht mehr verfügbar'],[422,'prüfe'],[429,'warte'],[503,'Dienst']]
    let calls = 0
    await page.route('**/api/v1/challenges?*', async route => {
        if (calls >= errors.length) return route.continue()
        const [status] = errors[calls++]
        await route.fulfill({ status, json: { message: 'SQLSTATE QA trace', errors: { title: ['private-diagnostic'] } } })
    })
    for (const [, expected] of errors) {
        await retry.click()
        await expect(page.getByRole('alert').filter({ has: retry })).toContainText(expected)
        await expect(page.locator('body')).not.toContainText(/SQLSTATE|private-diagnostic/)
    }
    await capture(page, retry, 'T35-11-Service')
    expect(calls).toBe(errors.length)
    const restored = responseFor(page, 'GET', endpoint)
    await retry.click()
    expect((await restored).status()).toBe(200)
    await expect(retry).toHaveCount(0)
    await expect(page.getByText('Noch keine Challenges in diesem Bereich.', { exact: true })).toBeVisible()
    await page.context().clearCookies()
    const expired = responseFor(page, 'GET', endpoint)
    await filters(page).nth(1).click()
    expect((await expired).status()).toBe(401)
    await expect(page).toHaveURL(/\/login/)
    await expect(page.locator('#email')).toBeVisible()
    const again = await sessions.login('de')
    await selectMine(again)
})

test('T35-12 challenge back, cancel, discard and replacement preserve the persisted state', async ({ sessions }) => {
    const page = await sessions.login('en')
    await selectMine(page)
    const [existing] = await api(page, 'get', '/challenges?section=mine')
    const writes = []
    page.on('request', request => {
        if (request.method() !== 'GET' && request.url().includes(endpoint)) writes.push(request.method())
    })
    const decision = async (control, discard) => {
        let question
        page.once('dialog', async d => {
            question = d.message()
            if (discard) await d.accept()
            else await d.dismiss()
        })
        await control.click()
        expect(question).toBe('Discard unsaved changes?')
    }
    const open = button(page, 'Create challenge')
    const close = button(editor(page), 'Close')
    const edit = articles(page).first().locator('button').first()
    await open.click()
    const draft = 'Été München 🏃 ' + sessions.suffix
    await title(page).fill(draft)
    await submit(page).click()
    await button(editor(page), 'Back').click()
    await expect(title(page)).toHaveValue(draft)
    await decision(page.locator('section a').filter({ has: page.locator('.la-medal') }), false)
    await expect(title(page)).toHaveValue(draft)
    const warning = page.waitForEvent('dialog', { timeout: 5000 })
    const reload = page.evaluate(() => window.location.reload())
    const dialog = await warning
    await dialog.dismiss()
    await reload
    expect(dialog.type()).toBe('beforeunload')
    await expect(title(page)).toHaveValue(draft)
    await decision(close, false)
    await expect(title(page)).toHaveValue(draft)
    await decision(edit, false)
    await expect(title(page)).toHaveValue(draft)
    await decision(edit, true)
    await expect(title(page)).toHaveValue(existing.title)
    await title(page).fill(draft)
    await decision(close, true)
    await expect(editor(page)).not.toBeVisible()
    await edit.click()
    await expect(title(page)).toHaveValue(existing.title)
    await close.click()
    await open.click()
    await expect(title(page)).toHaveValue('')
    await close.click()
    await expect(editor(page)).not.toBeVisible()
    expect(writes).toEqual([])
    const rows = await api(page, 'get', '/challenges?section=mine')
    expect(rows).toHaveLength(1)
    expect(rows[0].title).toBe(existing.title)
})

test('T35-01 T35-02 club profile keeps the complete corrected name', async ({ sessions }) => {
    const page = await sessions.login('de')
    const clubs = await api(page, 'get', '/clubs?mine=1')
    const club = clubs.find(row => row.name === sessions.club)
    expect(club).toBeDefined()
    const path = '/clubs/' + club.id
    await page.goto(path)
    const name = page.getByLabel('Vereinsname', { exact: true })
    await expect(name).toHaveValue(sessions.club)
    const save = button(page, 'Vereinsdaten speichern')
    const text = 'É'.repeat(254) + '🏃'
    for (const invalid of [' \u00a0\u200b', text + 'X']) {
        await name.fill(invalid)
        await save.click()
        await expect(name).toHaveValue(invalid)
        expect(await name.evaluate(el => el.validity.valid)).toBe(false)
        expect((await api(page, 'get', path)).name).toBe(sessions.club)
    }
    await name.fill(text)
    const saved = responseFor(page, 'PUT', path)
    await save.click()
    expect((await saved).status()).toBe(303)
    await expect.poll(async () => (await api(page, 'get', path)).name).toBe(text)
    await page.reload()
    await expect(name).toHaveValue(text)
    await capture(page, name, 'T35-02-Verein')
})

test('T35-01 T35-02 T35-09 T35-10 protected retry after a lost response and long text', async ({ sessions }) => {
    const page = await sessions.login('de')
    await selectMine(page)
    await button(page, 'Challenge erstellen').click()
    const field = title(page)
    for (const value of ['', '   ', '\u00a0\u200b\u200d']) {
        await field.fill(value)
        await submit(page).click()
        await expect(field).toBeVisible()
        expect(await field.evaluate(e => e.validity.valid)).toBe(false)
    }
    await field.fill('Ö')
    await submit(page).click()
    await button(editor(page), 'Zurück').click()
    const value = 'MünchenÉté🏃' + 'x'.repeat(129)
    expect(Array.from(value)).toHaveLength(140)
    const checkBoundary = async (control, text, limit) => {
        await control.fill(text + 'Y')
        await submit(page).click()
        await expect(control).toHaveValue(text + 'Y')
        expect(await control.evaluate(e => e.validationMessage)).toContain(String(limit))
        await control.fill(text)
        await expect.poll(() => control.evaluate(e => e.validity.valid)).toBe(true)
    }
    await checkBoundary(field, value, 140)
    const description = 'Défi Zürich 🏃 ' + sessions.suffix
    await checkBoundary(editor(page).locator('textarea'), description + 'a'.repeat(3000 - Array.from(description).length), 3000)
    await editor(page).locator('textarea').fill(description)
    await submit(page).click()
    await checkBoundary(editor(page).locator('input[name="unit"]'), 'km🏃' + 'ä'.repeat(21), 24)
    await submit(page).click()
    await submit(page).click()
    await editor(page).locator('select').filter({ has: page.locator('option[value=draft]') }).selectOption('draft')
    const post = '**/api/v1/challenges'
    let requests = 0
    let unblock
    const gate = new Promise(resolve => { unblock = resolve })
    let original
    await page.route(post, async route => {
        if (route.request().method() !== 'POST' || ++requests !== 1) return route.continue()
        await gate
        const response = await route.fetch({maxRedirects: 0})
        expect(response.status()).toBe(201)
        original = (await response.json()).data.id
        await route.abort('connectionreset')
    })
    const action = submit(page)
    await action.click()
    await expect.poll(() => requests).toBe(1)
    await expect(action).toBeDisabled()
    await expect(action).toContainText('Entwurf wird gespeichert')
    const bounds = await action.boundingBox()
    await page.mouse.dblclick(bounds.x + bounds.width/2, bounds.y + bounds.height/2)
    expect(requests).toBe(1)
    unblock()
    await expect(editor(page).getByRole('alert')).toContainText('Bestätigung fehlt')
    await expect(action).toBeEnabled()
    await capture(page, action, 'T35-10-Bestaetigung')
    const repeated = responseFor(page, 'POST', endpoint)
    await action.click()
    const response = await repeated
    expect(response.headers()['x-idempotent-replay']).toBe('true')
    expect((await response.json()).data.id).toBe(original)
    await expect(articles(page)).toHaveCount(1)
    await expect(articles(page).locator('h2')).toHaveText(value)
    await expect(articles(page)).toContainText('Défi Zürich 🏃')
    await capture(page, articles(page), 'T35-02-Titel')
    expect(requests).toBe(2)
    const [row] = await api(page, 'get', '/challenges?section=mine')
    expect(row.title).toBe(value)
    expect(row.unit).toBe('km🏃' + 'ä'.repeat(21))
})

async function enlarge(page) {
    const style = await page.addStyleTag({ content: 'html { font-size: 200% !important; }' })
    expect(await page.locator('html').evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(32)
    await expect(page.locator('button[aria-controls="app-navigation"]')).toBeVisible()
    return style
}
async function wraps(locator) {
    const overflow = await locator.evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2)
        .map(el => [el.tagName, el.textContent.trim().slice(0,40), el.scrollWidth, el.clientWidth]))
    expect(overflow).toEqual([])
}
test('T35-05 enlarged club management list retains disclosure and name', async ({ sessions }) => {
    const page = await sessions.login('de')
    await page.goto('/teams')
    const name = page.getByRole('link', {name:sessions.club, exact:true})
    await expect(name).toBeVisible()
    const regular = page.viewportSize().width >= 768
    const nav = page.locator('#app-navigation')
    const toggle = page.locator('button[aria-controls="app-navigation"]')
    await expect(nav).toBeVisible({ visible: regular })
    await expect(toggle).toBeVisible({ visible: !regular })
    await capture(page, name, 'T35-05-Standard')
    const style = await enlarge(page)
    await expect(nav).toBeHidden()
    await unobscured(toggle)
    await toggle.click()
    await expect(nav).toBeVisible()
    const close = nav.locator('button').first()
    await expect(close).toBeFocused()
    await unobscured(close)
    await page.keyboard.press('Escape')
    await expect(toggle).toBeFocused()
    await expect(nav).toBeHidden()
    const teams = button(page, sessions.club + ' · Teams')
    await unobscured(teams)
    expect(await name.evaluate(el => el.parentElement.clientWidth)).toBeGreaterThan(85)
    const state = await teams.getAttribute('aria-expanded')
    await teams.click()
    await expect(teams).toHaveAttribute('aria-expanded', String(state !== 'true'))
    await capture(page, name, 'T35-05-Teams')
    await toggle.click()
    await style.evaluate(el => el.remove())
    if (!regular) await page.keyboard.press('Escape')
    await expect(nav).toBeVisible({ visible: regular })
    await expect(page.locator('#main-content').locator('..')).not.toHaveAttribute('inert')
    await expect(toggle).toBeVisible({ visible: !regular })
})
test('T35-05 enlarged challenge wizard with long labels', async ({ sessions }) => {
    const page = await sessions.login('de')
    await enlarge(page)
    const heading = page.getByRole('heading', { name: 'Challenges', exact: true })
    await expect(heading).toBeVisible()
    const open = button(page, 'Challenge erstellen')
    await unobscured(open)
    await open.click()
    await title(page).fill('Été')
    await capture(page, title(page), 'T35-05-Titel')
    await wraps(heading)
    await wraps(editor(page).locator('nav button'))
    await submit(page).click()
    await submit(page).click()
    await wraps(editor(page).locator('fieldset label').filter({ has: page.locator('input[type=checkbox]') }))
    await unobscured(submit(page))
    await capture(page, submit(page), 'T35-05-Zeitraum')
})

test('T35-08 Arabic sign-in loads both editor and list messages', async ({ sessions }) => {
    const page = await sessions.login('ar')
    await expect(page.locator('html')).toHaveAttribute('dir','rtl')
    await expect(page.locator('section h1')).toHaveText('التحديات')
    await button(page, 'تحدياتي').click()
    await expect(articles(page)).toHaveCount(1)
    await expect(articles(page)).toContainText('خاص / دعوات')
    await expect(articles(page)).not.toContainText(/Einladungen|Kommentare|Einmaliges Ziel/i)
    await button(page, 'إنشاء تحدٍ').click()
    await expect(editor(page)).toContainText('الأساسيات')
    await title(page).fill('هدف الموسم')
    await button(editor(page), 'التالي').click()
    await button(editor(page), 'السابق').click()
    await expect(title(page)).toHaveValue('هدف الموسم')
    await capture(page, title(page), 'T35-08-RTL')
})
