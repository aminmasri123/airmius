import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const directory = '/jobs?type=volunteer&locale=de'
const pipeline = '/recruiting-pipeline'

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fjobs', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = responseFor(page, 'POST', '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/jobs(?:[/?]|$)/, { timeout: 20000 })
}

function responseFor(page, method, path) {
    return page.waitForResponse(response =>
        response.request().method() === method && new URL(response.url()).pathname === path)
}

async function api(page, method, path, data, expected = 200) {
    const result = await page.evaluate(async ({ method, path, data }) => {
        const response = await window.axios({ method, url: '/api/v1' + path, data, validateStatus: () => true })
        return { status: response.status, data: response.data.data }
    }, { method, path, data })
    expect(result.status, method + ' ' + path).toBe(expected)
    return result.data
}

const test = base.extend({
    recruitingFixture: ['browser-qa', { option: true }],
    scenario: async ({ browser, page, request, baseURL, recruitingFixture }, use) => {
        test.setTimeout(120000)
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.status()).toBe(200)
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + recruitingFixture + '/credentials.json', import.meta.url), 'utf8'))
        const contexts = []
        const newSession = async login => {
            const viewport = page.viewportSize()
            const context = await browser.newContext({
                baseURL, viewport, isMobile: viewport.width < 500, hasTouch: viewport.width <= 768,
                serviceWorkers: 'block', locale: 'de-DE',
            })
            contexts.push(context)
            const tab = await context.newPage()
            await signIn(tab, baseURL, login, password)
            return tab
        }
        try {
            await signIn(page, baseURL, 'verein', password)
            const athlete = await newSession('sportler')
            const foreign = await newSession('verein-b')
            const { clubs } = await api(page, 'get', '/planning/workspace')
            const club = clubs.find(item => item.name === 'QA Verein A')
            const title = 'QA Trainer ' + randomUUID().slice(0, 8)
            const job = await api(page, 'post', '/clubs/' + club.id + '/jobs', {
                title, type: 'volunteer', audience: 'public', is_published: true,
                description: 'Synthetische Ausschreibung für das Jugendtraining.',
            }, 201)
            expect(job.club_id).toBe(club.id)
            expect(job.audience).toBe('public')
            await use({ owner: page, athlete, foreign, job, list: pipeline + '?job_id=' + job.id })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

async function apply({ athlete, job }, contact) {
    await athlete.goto(directory, { waitUntil: 'domcontentloaded' })
    const card = athlete.getByRole('article').filter({ hasText: job.title })
    await card.getByRole('button', { name: 'Jetzt für ' + job.title + ' bewerben' }).press('Enter')
    const dialog = athlete.getByRole('dialog', { name: 'Interesse melden' })
    await expect(dialog.locator('#jobs-interest-email')).toHaveValue('sportler@airmius.test')
    await dialog.locator('#jobs-interest-message').fill('Meine Bewerbung für ' + job.title)
    const send = dialog.getByRole('button', { name: 'Interesse senden' })
    await expect(send).toBeDisabled()
    await dialog.getByRole('checkbox', { name: /Ich stimme der Verarbeitung/ }).check()
    const chat = dialog.getByRole('checkbox', { name: /im Airmius-Chat kontaktieren/ })
    await expect(chat).not.toBeChecked()
    if (contact) await chat.check()
    const sent = responseFor(athlete, 'POST', '/jobs/' + job.id + '/interest')
    await send.click()
    expect((await sent).status()).toBe(302)
    await expect(dialog).toBeHidden()
    await expect(card.getByRole('status')).toHaveText('Neu')
    await expect(card.getByRole('button', { name: 'Bewerbung zurückziehen' })).toBeVisible()
    return card
}

async function openApplication({ owner, job, list }) {
    await owner.goto(list, { waitUntil: 'domcontentloaded' })
    const card = owner.getByRole('article').filter({ hasText: 'Meine Bewerbung für ' + job.title })
    await expect(card.getByRole('link', { name: 'sportler@airmius.test' })).toBeVisible()
    await expect(card.getByRole('combobox')).toBeVisible()
    return card
}

async function recordCard(card, name) {
    const path = test.info().outputPath(name + '.png')
    await card.screenshot({ path, animations: 'disabled' })
    await test.info().attach(name, { path, contentType: 'image/png' })
}

test('T12-06 application, notification and withdrawal stay with the responsible club', async ({ scenario }) => {
    const { owner, athlete, foreign, job, list } = scenario
    const ownCard = await apply(scenario, false)
    const card = await openApplication(scenario)
    await expect(card.getByRole('button', { name: /Bewerbungs-Chat/ })).toHaveCount(0)
    await recordCard(card, 'T12-06 Empfang beim Verein')
    const received = async page => (await api(page, 'get', '/notifications'))
        .filter(row => row.type === 'recruiting.application_received' && row.data.job_id === job.id)
    const notices = await received(owner)
    expect(notices).toHaveLength(1)
    expect(notices[0].body).toContain(job.title)
    expect(await received(foreign)).toHaveLength(0)
    expect(await received(athlete)).toHaveLength(0)
    const applicationId = notices[0].data.application_id
    const application = pipeline + '/applications/' + applicationId
    await api(owner, 'post', application + '/chat', {}, 422)
    await foreign.goto(list, { waitUntil: 'domcontentloaded' })
    await expect(foreign.getByText('Keine passenden Bewerbungen', { exact: true })).toBeVisible()
    await expect(foreign.getByText(job.title, { exact: false })).toHaveCount(0)
    await api(foreign, 'get', '/notifications/' + notices[0].id, undefined, 404)
    await api(foreign, 'delete', '/public/recruiting/jobs/applications/' + applicationId, undefined, 404)
    athlete.once('dialog', dialog => dialog.accept())
    const withdrawn = responseFor(athlete, 'DELETE', '/jobs/applications/' + applicationId)
    await ownCard.getByRole('button', { name: 'Bewerbung zurückziehen' }).press('Enter')
    expect((await withdrawn).status()).toBe(303)
    await expect(ownCard.getByRole('button', { name: /Jetzt für/ })).toBeVisible()
    await owner.reload({ waitUntil: 'domcontentloaded' })
    await expect(owner.getByText('Keine passenden Bewerbungen', { exact: true })).toBeVisible()
    expect((await api(owner, 'get', list)).stats.total).toBe(0)
})

test('T12-07 process a candidate, start chat, reject and erase separately', async ({ scenario }) => {
    const { owner, athlete, foreign, job, list } = scenario
    const ownCard = await apply(scenario, true)
    const card = await openApplication(scenario)
    const rows = (await api(owner, 'get', list)).applications.data
    expect(rows).toHaveLength(1)
    const application = pipeline + '/applications/' + rows[0].id
    expect((await api(foreign, 'get', list)).applications.data).toHaveLength(0)
    await api(foreign, 'put', application, { status: 'rejected' }, 403)
    await api(foreign, 'post', application + '/chat', {}, 403)
    await api(foreign, 'delete', application, undefined, 403)
    async function save(status, label) {
        await card.getByRole('combobox').selectOption(status)
        const saved = responseFor(owner, 'PUT', application)
        await card.getByRole('button', { name: 'Status speichern' }).click()
        expect((await saved).status()).toBe(303)
        await expect(card.locator('span').filter({ hasText: label })).toBeVisible()
        expect((await api(owner, 'get', list)).applications.data[0].status).toBe(status)
    }
    const note = 'Vereinsintern ' + job.id
    await card.getByRole('textbox').fill(note)
    await save('contacted', 'Kontaktiert')
    await athlete.reload({ waitUntil: 'domcontentloaded' })
    await expect(ownCard.getByRole('status')).toHaveText('Kontaktiert')
    await expect(athlete.getByText(note)).toHaveCount(0)
    const started = responseFor(owner, 'POST', application + '/chat')
    await card.getByRole('button', { name: 'Bewerbungs-Chat starten' }).click()
    expect((await started).status()).toBe(302)
    await expect(owner).toHaveURL(/\/conversations\?conversation=\d+/)
    await expect(owner.locator('section').getByRole('heading', { name: 'Bewerbung: ' + job.title, exact: true })).toBeVisible()
    const conversation = Number(new URL(owner.url()).searchParams.get('conversation'))
    expect(conversation).toBeGreaterThan(0)
    const notices = await api(athlete, 'get', '/notifications')
    expect(notices.some(row => row.type === 'recruiting.chat_opened' && row.data.conversation_id === conversation)).toBe(true)
    await openApplication(scenario)
    await expect(card.getByRole('button', { name: 'Bewerbungs-Chat öffnen' })).toBeVisible()
    await expect(card.getByRole('textbox')).toHaveValue(note)
    await save('rejected', 'Abgelehnt')
    await expect(card.getByRole('button', { name: /Bewerbungs-Chat/ })).toHaveCount(0)
    await api(owner, 'post', application + '/chat', {}, 422)
    athlete.once('dialog', dialog => dialog.accept())
    await ownCard.getByRole('button', { name: 'Bewerbung zurückziehen' }).press('Enter')
    await expect(ownCard.getByRole('alert')).toHaveText('Die Bewerbung wurde bereits abgeschlossen und kann nicht mehr zurückgezogen werden.')
    await expect(ownCard.getByRole('status')).toHaveText('Abgelehnt')
    await expect(ownCard.getByRole('button')).toHaveCount(0)
    await recordCard(ownCard, 'T12-07 Abschluss beim Sportler')
    const erase = card.getByRole('button', { name: 'Daten löschen' })
    await erase.click()
    const dialog = owner.getByRole('dialog', { name: 'Bewerbung löschen' })
    await dialog.getByRole('button', { name: 'Abbrechen' }).click()
    await expect(dialog).toBeHidden()
    expect((await api(owner, 'get', list)).applications.data[0].status).toBe('rejected')
    await erase.click()
    const removed = responseFor(owner, 'DELETE', application)
    await dialog.getByRole('button', { name: 'Endgültig löschen' }).click()
    expect((await removed).status()).toBe(303)
    await expect(owner.getByText('Keine passenden Bewerbungen', { exact: true })).toBeVisible()
    await athlete.reload({ waitUntil: 'domcontentloaded' })
    await expect(ownCard.getByRole('button', { name: /Jetzt für/ })).toBeVisible()
})
