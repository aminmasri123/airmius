import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const panel = (id, name) => '/learning/studio?locale=de&course=' + id + '&panel=' + name
const studio = id => '/learning-studio/courses/' + id
const selected = async (page, id) => (await api(page, 'get', '/learning-studio?course=' + id)).selectedCourse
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
    learningFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, learningFixture }, use, testInfo) => {
        test.setTimeout(180000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + learningFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = learningFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + learningFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-learning-studio'])
        const prefix = 'BROWSER_QA_LEARNING_STUDIO='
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
            await use({ login, ...fixture })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

test('T41-03 author edits a 50-question quiz and preserves other answers on errors', async ({ sessions }) => {
    const { id, login } = sessions
    const author = await login('tutor')
    const questions = Array.from({ length: 48 }, (_, i) => ({
        question_type: 'short_text', question: 'Trainingsort ' + i, correct_options: ['Halle ' + i],
    }))
    questions.push({
        question_type: 'single_choice', question: 'Vorbereitung',
        options: [{ id: 'a', text: 'Aufwärmen' }, { id: 'b', text: 'Abkühlen' }], correct_options: ['a'],
    })
    const path = studio(id) + '/quizzes'
    const initial = { title: 'Viele Fragen', pass_percent: 75, questions }
    const created = await api(author, 'post', path, initial, 201)
    await author.goto(panel(id, 'quiz'))
    const root = author.locator('#learning-studio-panel-quiz')
    await root.getByRole('button', { name: /Bearbeiten/i }).first().click()
    const quiz = root.locator('form')
    const add = button(quiz, 'Frage hinzufügen')
    await expect(quiz.locator('fieldset')).toHaveCount(49)
    await add.click()
    await expect(quiz.locator('fieldset')).toHaveCount(50)
    await expect(add).toBeDisabled()
    const last = quiz.locator('fieldset').last()
    await last.locator('textarea').first().fill('Letzte Frage')
    await last.getByLabel('Antwort 1', { exact: true }).fill('Ball')
    await last.getByRole('radio').first().check()
    await button(last, 'Antwort entfernen').last().click()
    await button(quiz, 'Quiz speichern').click()
    await expect(quiz).toContainText('Bitte mindestens zwei Antworten anlegen.')
    await expect(quiz.locator('fieldset').first().getByLabel(/Akzeptierte Antworten/)).toHaveValue('Halle 0')
    await expect(last.getByRole('radio').first()).toBeChecked()
    const addOption = button(last, 'Antwort hinzufügen')
    for (let count = 2; count <= 20; count++) {
        await addOption.click()
        await last.getByLabel('Antwort ' + count, { exact: true }).fill('Alternative ' + count)
    }
    await expect(addOption).toBeDisabled()
    await capture(author, add, 'T41-03-Grenzen')
    await button(quiz, 'Quiz speichern').click()
    await expect(root.getByText('50 Fragen', { exact: true })).toBeVisible()
    const getSaved = async () => (await selected(author, id)).quizzes.find(q => q.id === created.id)
    const saved = await getSaved()
    expect(saved.questions).toHaveLength(50)
    expect(saved.questions[48].options).toHaveLength(2)
    expect(saved.questions[48].correct_options).toEqual(['a'])
    expect(saved.questions[49].options).toHaveLength(20)
    const change = async (questions, key) => {
        const result = await send(author, 'put', '/api/v1' + path + '/' + created.id, { ...initial, questions }, 422)
        expect(result.errors[key]).toBeTruthy()
    }
    await change([...saved.questions, { ...questions[0], question: '51' }], 'questions')
    const final = saved.questions[49]
    await change([...questions, { ...final, options: [...final.options, { id: 'extra', text: '21' }] }], 'questions.49.options')
    await change([...questions, { ...final, options: final.options.slice(0, 1) }], 'questions.49.options')
    expect((await getSaved()).questions).toEqual(saved.questions)
})

test('T16-07 T41-06 coupon, authorized reports, deletion preserves invoice and other course', async ({ sessions }) => {
    const { id, title, login, product, participant } = sessions
    const author = await login('tutor')
    const buyer = await login('participant')
    const route = '/learning/studio/courses/' + id
    const path = studio(id)
    const other = await api(author, 'post', '/learning-studio/courses', {
        title: 'Unverändert ' + id, category: 'training', level: 'beginner', language: 'de',
        status: 'draft', is_free: true, is_public: false,
    }, 201)
    const untouched = await selected(author, other.id)
    await author.goto(panel(id, 'sales'))
    const form = author.locator('#learning-studio-panel-sales form')
    const code = 'TEAM' + id
    await form.locator('input').first().fill(code.toLowerCase())
    await form.locator('select').selectOption('percent')
    await form.locator('input[type="number"]').first().fill('101')
    expect(await form.locator('input[type="number"]').first().evaluate(field => field.validity.rangeOverflow)).toBe(true)
    await api(author, 'post', path + '/coupons', { code, discount_type: 'percent', discount_value: 101 }, 422)
    await form.locator('input[type="number"]').first().fill('20')
    await form.locator('input[type="number"]').nth(1).fill('1')
    await form.locator('input[type=date]').fill(new Date().toISOString().slice(0, 10))
    await button(form, 'Gutschein speichern').click()
    await expect(author.getByText(code, { exact: true })).toBeVisible()
    const coupon = (await selected(author, id)).coupons[0]
    expect(coupon).toMatchObject({ code, discount_value: 20, max_redemptions: 1 })
    await api(buyer, 'post', path + '/coupons', { code }, 403)
    const order = async (coupon_code, expected) => (await send(buyer, 'post', '/commerce/products/' + product, {
        accepted_terms: true, provider: 'bank_transfer', coupon_code, shipping_country: 'DE',
    }, expected)).data
    await order('UNGÜLTIG', 422)
    const result = await order(code.toLowerCase(), 201)
    expect(result.amount_cents).toBe(3920)
    const admin = await login('reviewer')
    const payment = '/admin/commerce/orders/' + result.id + '/mark-paid'
    await api(admin, 'post', payment, { payment_method: 'bank_transfer', confirmed: true })
    await order(code, 422)
    await author.reload()
    await expect(author.getByText('1 genutzt', { exact: true })).toBeVisible()
    await capture(author, author.getByText(code, { exact: true }), 'T16-07-Einloesung')
    for (const suffix of ['/report.csv', '/offer-evaluation.csv']) {
        const response = await author.request.get(route + suffix)
        expect(response.status()).toBe(200)
        expect(response.headers()['content-disposition']).toContain('attachment')
        const csv = await response.text()
        if (suffix === '/report.csv') expect(csv).toContain(participant)
        else {
            expect(csv).toContain('3920')
            expect(csv).not.toContain(participant)
        }
        expect((await buyer.request.get(route + suffix)).status()).toBe(403)
        await send(buyer, 'get', '/api/v1' + path + suffix, undefined, 403)
        expect(await send(author, 'get', '/api/v1' + path + suffix)).toBe(csv)
    }
    const orderPath = '/commerce/orders/' + result.id
    const completed = await api(buyer, 'get', orderPath)
    expect(completed.status).toBe('completed')
    expect(completed.invoice_number).toBeTruthy()
    const invoice = async () => {
        const pdf = await buyer.request.get(orderPath + '/invoice')
        expect(pdf.status()).toBe(200)
        expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-')
    }
    await invoice()
    await author.goto(panel(id, 'details'))
    const remove = button(author, 'Kurs dauerhaft löschen')
    const confirm = button(author, 'Endgültig löschen')
    await remove.click()
    await button(author, 'Abbrechen').click()
    await expect(confirm).toHaveCount(0)
    await remove.click()
    const dialog = author.getByRole('dialog')
    await dialog.locator('input').fill('delete')
    await expect(confirm).toBeDisabled()
    await api(author, 'delete', path, { confirmation: 'delete' }, 422)
    await api(buyer, 'delete', path, { confirmation: 'DELETE' }, 403)
    expect((await selected(author, id)).title).toBe(title)
    await dialog.locator('input').fill('DELETE')
    await capture(author, confirm, 'T41-06-Bestaetigung')
    await confirm.click()
    await expect(author).toHaveURL(/\/learning\/studio$/)
    await expect(author.getByText(title, { exact: true })).toHaveCount(0)
    await api(buyer, 'get', '/learning/courses/' + id, undefined, 404)
    await order(code, 404)
    const retained = await api(buyer, 'get', orderPath)
    expect(retained).toMatchObject({ amount_cents: 3920, invoice_number: completed.invoice_number, status: 'completed' })
    await invoice()
    await author.goto(panel(other.id, 'details'))
    expect(await selected(author, other.id)).toEqual(untouched)
})

test('T16-01 T16-02 T16-08 draft, sections, publication, admin review and learner access', async ({ sessions }) => {
    const { login } = sessions
    const author = await login('tutor')
    const learner = await login('participant')
    const title = 'Techniktraining ' + sessions.id
    const description = 'Dribbeln und Ballführung in der Halle'
    await author.goto('/learning/studio/create?locale=de')
    const creation = author.locator('form').filter({ has: author.locator('input[required][maxlength="255"]') })
    await creation.locator('input[required]').first().fill(title)
    await creation.locator('textarea').first().fill(description)
    await creation.locator('button[type="submit"]').click()
    await expect(author).toHaveURL(/\/learning\/studio\?course=\d+/)
    const id = Number(new URL(author.url()).searchParams.get('course'))
    const path = '/learning/courses/' + id
    const course = () => selected(author, id)
    expect(await course()).toMatchObject({ title, description, status: 'draft', is_public: false })
    await api(learner, 'get', path, undefined, 404)
    await api(learner, 'post', studio(id) + '/sections', { title: 'Unbefugt' }, 403)
    await author.goto(panel(id, 'details'))
    const details = author.locator('#learning-studio-panel-details form')
    await details.locator('#studio-price').uncheck()
    await details.locator('input[inputmode="decimal"]').fill('12,50')
    const save = button(details, 'Kursdaten speichern')
    await save.click()
    await expect.poll(async () => (await course()).price_cents).toBe(1250)
    await author.reload()
    await expect(details.locator('input[inputmode="decimal"]')).toHaveValue(/^12,5(0)?$/)
    expect(await course()).toMatchObject({ status: 'draft', is_public: false, is_free: false })
    await capture(author, save, 'T16-01-Entwurf')
    await author.goto(panel(id, 'structure'))
    const area = author.locator('#learning-studio-panel-structure')
    await area.locator('#studio-structure').fill('Dribbeln')
    await button(area, 'Kapitel erstellen').click()
    const editor = area.locator('form').filter({ has: author.locator('#studio-lessons') })
    const chapter = editor.locator('select').first()
    await expect(chapter.locator('option').filter({ hasText: 'Dribbeln' })).toHaveCount(1)
    const rows = area.locator('[draggable=true]')
    const row = text => rows.filter({ hasText: text })
    const lesson = async (label, duration) => {
        await chapter.selectOption({ label: 'Dribbeln' })
        await editor.locator('#studio-lessons').fill(label)
        await editor.locator('textarea[rows="7"]').fill('Inhalt ' + label)
        await editor.locator('input[type="number"]').first().fill(String(duration))
        await button(editor, 'Lektion erstellen').click()
        await expect(row(label)).toBeVisible()
    }
    await lesson('Slalom', 20)
    await lesson('Einstieg', 10)
    await lesson('Entfernen', 5)
    await expect(rows.first().getByText('Lektion', { exact: true })).toBeVisible()
    await expect(button(rows.first(), 'Hoch')).toBeDisabled()
    await expect(button(rows.last(), 'Runter')).toBeDisabled()
    await button(row('Einstieg'), 'Hoch').click()
    await expect(rows.first()).toContainText('Einstieg')
    await row('Slalom').getByRole('button').first().click()
    await editor.locator('#studio-lessons').fill('Slalom im Kreis')
    await button(editor, 'Lektion speichern').click()
    await expect(row('Slalom im Kreis')).toBeVisible()
    await button(row('Entfernen'), 'Löschen').click()
    await button(author.getByRole('dialog'), 'Löschen').click()
    await expect(rows).toHaveCount(2)
    await author.reload()
    await expect(rows.first()).toContainText('Einstieg')
    const structured = await course()
    expect(structured.sections[1].lessons.map(l => [l.title, l.position])).toEqual([['Einstieg', 1], ['Slalom im Kreis', 2]])
    expect(structured.estimated_minutes).toBe(30)
    await capture(author, rows.first(), 'T16-02-Struktur')
    await author.goto(panel(id, 'details'))
    await details.locator('#studio-price').check()
    await details.locator('button[type=button]').last().click()
    await details.locator('#studio-status').selectOption('review')
    await save.click()
    await expect.poll(async () => (await course()).status).toBe('review')
    await api(learner, 'get', path, undefined, 404)
    const quality = '/admin/learning/courses/' + id + '/quality'
    await api(author, 'put', quality, { quality_status: 'approved' }, 403)
    const reviewer = await login('reviewer')
    const note = 'Bitte eine Variante ergänzen'
    await send(reviewer, 'put', quality, { quality_status: 'changes_requested', quality_note: note })
    await author.goto(panel(id, 'sales'))
    const status = author.locator('#learning-studio-panel-sales')
    await expect(status).toContainText('Überarbeitung nötig')
    await expect(status).toContainText(note)
    expect(await course()).toMatchObject({ status: 'review', quality_status: 'changes_requested', quality_note: note })
    await api(reviewer, 'put', quality, { quality_status: 'approved', quality_note: 'Geprüft' })
    await author.reload()
    await expect(status).toContainText('Freigegeben')
    await expect(status).toContainText('Geprüft')
    await api(learner, 'get', path, undefined, 404)
    await capture(author, status, 'T16-08-Qualitaet')
    await author.goto(panel(id, 'details'))
    await details.locator('#studio-status').selectOption('published')
    await details.locator('#studio-public').check()
    await save.click()
    await expect.poll(async () => (await course()).status).toBe('published')
    expect(await course()).toMatchObject({ quality_status: 'approved', is_public: true, is_free: true, price_cents: 0 })
    await learner.goto('/e-learning/courses/' + id + '?locale=de')
    await button(learner, 'Kostenlos einschreiben').click()
    await expect(button(learner, 'Zum Lernraum')).toBeVisible()
    const view = await api(learner, 'get', path)
    expect(view.sections.flatMap(section => section.lessons.map(l => l.title))).toEqual(['Einstieg', 'Slalom im Kreis'])
    const plan = learner.locator('#course-plan')
    const toggle = learner.locator('[aria-controls="course-plan"]')
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await plan.getByRole('button', { name: /Slalom im Kreis/ }).click()
    await expect(learner.locator('#learning-room')).toContainText('Inhalt Slalom')
})

test('T16-03 aborted and invalid uploads, playable preview, then private lesson', async ({ sessions }) => {
    const { id, login } = sessions
    const author = await login('tutor')
    const guest = await login('participant')
    await author.goto(panel(id, 'structure'))
    const root = author.locator('#learning-studio-panel-structure')
    await root.locator('[draggable=true]').getByRole('button').first().click()
    const editor = root.locator('form').filter({ has: author.locator('#studio-lessons') })
    await editor.locator('select').nth(1).selectOption('video')
    const title = editor.locator('#studio-lessons')
    await title.fill('Dynamisches Aufwärmen')
    const save = button(editor, 'Lektion speichern')
    const source = editor.locator('input[type=url]')
    const input = editor.locator('input[type=file]').first()
    const upload = '/learning/studio/courses/' + id + '/uploads'
    const failed = responseFor(author, 'POST', upload)
    await input.setInputFiles({ name: 'Falsch.webm', mimeType: 'video/webm', buffer: Buffer.from('Kein Video') })
    expect((await failed).status()).toBe(422)
    await expect(editor.locator('.text-readable-red').first()).toBeVisible()
    await expect(source).toHaveValue('')
    const data = await author.evaluate(async () => {
        const canvas = document.createElement('canvas')
        canvas.width = 320
        canvas.height = 180
        const ctx = canvas.getContext('2d')
        const stream = canvas.captureStream(12)
        const recorder = new MediaRecorder(stream, { mimeType: 'video/webm;codecs=vp8' })
        const chunks = []
        recorder.ondataavailable = event => chunks.push(event.data)
        const stop = new Promise(resolve => { recorder.onstop = resolve })
        recorder.start()
        for (let frame = 0; frame < 12; frame++) {
            ctx.fillStyle = '#164a8c'
            ctx.fillRect(0, 0, 320, 180)
            ctx.fillStyle = '#fff'
            ctx.fillRect(10 + frame * 20, 70, 32, 32)
            await new Promise(resolve => setTimeout(resolve, 95))
        }
        recorder.stop()
        await stop
        stream.getTracks().forEach(track => track.stop())
        return [...new Uint8Array(await new Blob(chunks).arrayBuffer())]
    })
    const clip = { name: 'Training.webm', mimeType: 'video/webm', buffer: Buffer.from(data) }
    let hold
    const blocked = new Promise(resolve => { hold = resolve })
    await author.route('**' + upload, hold, { times: 1 })
    await input.setInputFiles(clip)
    const pending = await blocked
    await expect(save).toBeDisabled()
    await pending.abort('aborted')
    await expect(save).toBeEnabled()
    await expect(editor.locator('.text-readable-red').first()).toBeVisible()
    await expect(source).toHaveValue('')
    await expect(title).toHaveValue('Dynamisches Aufwärmen')
    const getLesson = async () => (await selected(author, id)).sections[0].lessons[0]
    expect((await getLesson()).video_url).toBeFalsy()
    const sent = responseFor(author, 'POST', upload)
    await input.setInputFiles(clip)
    const asset = await sent
    expect(asset.status()).toBe(200)
    const { url } = await asset.json()
    await expect(source).toHaveValue(url)
    await expect(editor.locator('.text-readable-red')).toHaveCount(0)
    const access = () => guest.evaluate(async url => (await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } })).status, url)
    expect(await access()).toBe(403)
    await editor.locator('input[type=checkbox]').check()
    await save.click()
    await expect(root.locator('[draggable=true]')).toContainText('Dynamisches Aufwärmen')
    expect(await getLesson()).toMatchObject({ is_preview: true, video_url: url })
    const view = '/e-learning/courses/' + id + '?locale=de'
    const errors = []
    guest.on('pageerror', err => errors.push(err.message))
    expect((await guest.goto(view)).status()).toBe(200)
    await expect(guest.locator('#course-plan'), JSON.stringify(errors)).toBeVisible({ timeout: 5000 })
    await guest.locator('#course-plan').getByRole('button', { name: /Dynamisches Aufwärmen/ }).first().click()
    const video = guest.locator('video')
    await expect(video).toBeVisible()
    await video.evaluate(el => el.play())
    await expect.poll(() => video.evaluate(el => el.currentTime)).toBeGreaterThan(0)
    await capture(guest, video, 'T16-03-Vorschau')
    await root.locator('[draggable=true]').getByRole('button').first().click()
    await editor.locator('input[type=checkbox]').uncheck()
    await save.click()
    await expect.poll(async () => (await getLesson()).is_preview).toBe(false)
    expect(await access()).toBe(403)
    await guest.reload()
    await expect(guest.locator('video')).toHaveCount(0)
})
