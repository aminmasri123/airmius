import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const panel = (id, name) => '/learning/studio?locale=de&course=' + id + '&panel=' + name
const selected = async (page, id) => (await api(page, 'get', '/learning-studio?course=' + id)).selectedCourse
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
    learningFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, learningFixture }, use, testInfo) => {
        test.setTimeout(300000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + learningFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = learningFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + learningFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-learning-quality'])
        const prefix = 'BROWSER_QA_LEARNING_QUALITY='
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
            await page.goto('/login?redirect=%2Fe-learning', { waitUntil: 'domcontentloaded' })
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
                await expect(page).toHaveURL(/\/e-learning(?:[/?]|$)/, { timeout: 20000 })
            }
            return page
        }
        try {
            await use({ login, ...fixture, state: resolve("tmp", learningFixture) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

async function flutter(baseURL, sessions, role) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const args = [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--concurrency=1', '--reporter', 'expanded',
        'test_qa/learning_quality_bridge_test.dart']
    const result = await promisify(execFile)(dart, args, {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 110000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: sessions.state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: sessions.state, QA_BRIDGE_ID: String(sessions.id),
            QA_LEARNING_SUFFIX: sessions.suffix, QA_LEARNING_ROLE: role,
            QA_LEARNING_RECOVERY: role === 'reviewer' ? sessions.app_code : '',
        },
    }).catch(error => {
        throw new Error('Flutter ' + role + ' failed: ' + (error.stdout || error.stderr || 'start failed').replaceAll(sessions.app_code, '[code]').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T16-08 T14-04 Kurs prüfen, freigeben, veröffentlichen und Lernfortschritt übernehmen', async ({ sessions, baseURL }) => {
    const { id, login, suffix, title } = sessions
    const author = await login('tutor')
    const learner = await login('participant')
    const quality = '/admin/learning/courses/' + id + '/quality'
    const path = '/learning/courses/' + id
    const cards = '/learning/my-courses?locale=de'
    for (const user of [author, learner]) {
        await user.goto(cards)
        await expect(user.getByRole('heading', { name: 'Mein Lernen', exact: true })).toBeVisible()
        await expect(user.locator('#learning-quality')).toHaveCount(0)
        await api(user, 'get', '/admin/learning/courses', undefined, 403)
        await api(user, 'put', quality, { quality_status: 'approved' }, 403)
        await send(user, 'put', quality, { quality_status: 'approved' }, 403)
    }

    await author.goto(panel(id, 'details'))
    const details = author.locator('#learning-studio-panel-details form')
    const save = button(details, 'Kursdaten speichern')
    await button(details, 'Speichern und prüfen').click()
    await details.locator('#studio-status').selectOption('review')
    await save.click()
    await expect.poll(async () => (await selected(author, id)).status).toBe('review')
    await api(learner, 'get', path, undefined, 404)

    const reviewer = await login('reviewer')
    const list = reviewer.locator('#learning-quality')
    const card = list.locator('article').filter({ hasText: title })
    const form = reviewer.locator('#quality-form')
    const search = async term => {
        await list.locator('input').fill(term)
        await button(list, 'Suchen').click()
    }
    const open = async () => {
        await reviewer.goto(cards)
        await list.locator('summary').click()
        await search('missing-' + suffix)
        await expect(list).toContainText('Keine Kurse gefunden')
        await search(suffix)
        await expect(card).toContainText('Veröffentlichung · Zur Prüfung')
        await expect(card).toContainText('QA tutor')
    }
    const edit = async (value, note, feature = false) => {
        await card.locator('button').click()
        await expect(form).toContainText('Schrittweise zum ersten Trainingsplan.')
        await form.locator('select').selectOption(value)
        await form.locator('textarea').fill(note)
        await form.locator('input[type="checkbox"]').setChecked(feature)
        await button(form, 'Speichern').click()
        await expect(form).toBeHidden()
        await expect(list).toContainText('Qualitätsstatus gespeichert.')
        await expect.poll(async () => (await selected(author, id)).quality_status).toBe(value)
    }

    await open()
    await card.locator('button').click()
    await form.locator('textarea').fill('QA Abbruch')
    await button(form, 'Abbrechen').click()
    await expect(form).toBeHidden()
    expect((await selected(author, id)).quality_note).toBeNull()
    await edit('rejected', 'QA Ablehnung')
    await expect(card).toContainText('Abgelehnt')
    await edit('pending', '')
    await expect(card).toContainText('Ausstehend')
    await edit('changes_requested', 'QA Überarbeitung ' + suffix, true)
    await expect(card).toContainText('Überarbeitung nötig')
    await expect(card).toContainText('Hervorheben')
    await capture(reviewer, card, 'web-review')
    await author.goto(panel(id, 'sales'))
    const status = author.locator('#learning-studio-panel-sales')
    await expect(status).toContainText('QA Überarbeitung ' + suffix)
    await expect(status).toContainText('Überarbeitung nötig')
    const withApp = process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1'
    if (withApp) {
        await flutter(baseURL, sessions, 'reviewer')
        await open()
    } else {
        test.info().annotations.push({ type: 'coverage', description: 'Web and API only. Flutter bridge disabled.' })
        await edit('approved', 'QA Freigabe ' + suffix)
    }
    await expect(card).toContainText('Freigegeben')
    await card.locator('button').click()
    await expect(form.locator('textarea')).toHaveValue('QA Freigabe ' + suffix)
    await expect(form.locator('input[type="checkbox"]')).not.toBeChecked()
    await capture(reviewer, form, 'approved-not-published')
    await button(form, 'Abbrechen').click()
    await author.reload()
    await expect(status).toContainText('QA Freigabe ' + suffix)
    await expect(status).toContainText('Freigegeben')
    expect(await selected(author, id)).toMatchObject({ status: 'review', quality_status: 'approved', is_public: false })
    await api(learner, 'get', path, undefined, 404)

    await author.goto(panel(id, 'details'))
    await details.locator('#studio-status').selectOption('published')
    await details.locator('#studio-public').check()
    await save.click()
    await expect.poll(async () => (await selected(author, id)).status).toBe('published')
    await learner.goto('/e-learning/courses/' + id + '?locale=de')
    await button(learner, 'Kostenlos einschreiben').click()
    await expect(button(learner, 'Zum Lernraum')).toBeVisible()
    const toggle = learner.locator('[aria-controls="course-plan"]')
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await learner.locator('#course-plan').getByRole('button', { name: /QA Grundlagen/ }).click()
    const room = learner.locator('#learning-room')
    await expect(room).toContainText('Inhalt Grundlagen ' + suffix)
    await button(room, 'Lektion abschließen').click()
    await expect(button(room, 'Lektion abgeschlossen')).toBeDisabled()
    await capture(learner, room, 'progress-web')
    const data = await api(learner, 'get', path)
    const updated = await api(reviewer, 'get', '/admin/learning/courses?q=' + suffix)
    expect(updated).toMatchObject([{ id, status: 'published', quality_status: 'approved' }])
    expect(data.course).not.toHaveProperty('quality_note')
    expect(data.enrollment.progress_percent).toBe(50)
    const [intro, next] = data.sections[0].lessons
    expect(intro.completed).toBe(true)
    expect(next).toMatchObject({ content: null, locked: true, completed: false })
    await api(learner, 'put', path + '/lessons/' + next.id + '/complete', {}, 403)
    if (withApp) await flutter(baseURL, sessions, 'participant')
    await learner.goto(cards)
    await expect(learner.locator('article').filter({ hasText: title })).toContainText('50%')

    // The changes made through Flutter must be legible in every reviewer locale.
    for (const [locale, published, approved, cancel] of [
        ['en', 'Published', 'Approved', 'Cancel'],
        ['fr', 'Publié', 'Approuvé', 'Annuler'],
        ['ar', 'منشور', 'تمت الموافقة', 'إلغاء'],
    ]) {
        await api(reviewer, 'patch', '/me/language', { language: locale })
        await reviewer.goto('/learning/my-courses')
        await expect(reviewer.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr')
        await list.locator('summary').click()
        await list.locator('input').fill(suffix)
        await list.locator('button[type="submit"]').click()
        await expect(card).toContainText(published)
        await expect(card).toContainText(approved)
        await card.locator('button').click()
        await expect(form.locator('textarea')).toHaveValue('QA Freigabe ' + suffix)
        await expect(form.locator('textarea')).toHaveCSS('direction', 'ltr')
        await expect(form.locator('p bdi')).toHaveCSS('direction', 'ltr')
        await expect(form.locator('select')).toHaveValue('approved')
        await capture(reviewer, form, 'published-' + locale)
        await button(form, cancel).click()
        await expect(form).toBeHidden()
    }

    // The backend test revokes a real role. Here simulate that response while the dialog is open.
    await card.locator('button').click()
    await reviewer.route('**' + quality, route => route.fulfill({ status: 403, json: {} }), { times: 1 })
    await button(form, 'حفظ').click()
    await expect(list.getByRole('alert')).toHaveText('الوصول مرفوض')
    await expect(list.locator('article')).toHaveCount(0)
    await expect(form).toBeHidden()
})
