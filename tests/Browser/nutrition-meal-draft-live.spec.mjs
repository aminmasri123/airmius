import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const day = '2026-03-29'
const next = '2026-03-30'
const draft = 'Grüne Crème 🥗'

async function decide(page, discard, action) {
    const prompts = []
    const handler = async dialog => {
        prompts.push(dialog.message())
        await (discard ? dialog.accept() : dialog.dismiss())
    }
    page.on('dialog', handler)
    try {
        await action()
        await expect.poll(() => prompts, { timeout: 2500 }).toEqual(['Ungespeicherte Änderungen verwerfen?'])
    } finally {
        page.off('dialog', handler)
    }
}

test('T35-12 T35-01 T35-02 | Mahlzeitenentwurf, Tag, Verlauf und Neuöffnung', async ({ page, request, baseURL }, info) => {
    test.setTimeout(120000)
    const isolated = baseURL === 'http://127.0.0.1:44913' && info.project.use.teamFixture === 'qa15-nutrition'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const root = new URL(isolated ? '../../tmp/qa15-nutrition/' : '../../tmp/browser-qa/', import.meta.url)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-nutrition/isolated33.mjs' : 'scripts/browser-qa.mjs', 'seed-members',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { login } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', root), 'utf8'))
    await page.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    const failures = []
    page.on('pageerror', e => failures.push(e.message))
    await page.goto('/login?redirect=' + encodeURIComponent('/nutrition?section=add&date=' + day))
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    const loaded = page.waitForResponse(r => new URL(r.url()).pathname === '/nutrition')
    await button(page.locator('form'), 'Anmelden').click()
    expect((await accepted).status()).toBe(302)
    expect((await loaded).status()).toBe(200)
    const title = page.getByPlaceholder(/Bowl/)
    const form = page.locator('form').filter({ has: title })
    const kcal = form.getByPlaceholder(/520/)
    const selected = page.locator('input[aria-label="Datum"]')
    const add = button(form, 'Hinzufügen')
    const save = button(form, 'Speichern')
    const edit = page.getByTitle('Bearbeiten', { exact: true })
    const meals = date => page.evaluate(async date =>
        (await window.axios.get('/api/v1/nutrition?date=' + date)).data.data.meals, date)
    const warnsOnLeave = () => page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })))
    const checkWidth = () => form.evaluate(el => Array.from(el.querySelectorAll('input:not([type=hidden]), textarea, select, button'))
        .filter(field => {
            const rect = field.getBoundingClientRect()
            return rect.width && (rect.left < -1 || rect.right > document.documentElement.clientWidth + 1)
        }).map(field => field.placeholder || field.textContent.trim() || field.type))
    const writes = []
    page.on('request', r => {
        if (new URL(r.url()).pathname.startsWith('/nutrition/meals')) writes.push([r.method(), r.postDataJSON()])
    })
    await expect(selected).toHaveValue(day, { timeout: 20000 })

    await test.step('T35-12 | Abgelehnter Tageswechsel stellt auch die Datumsanzeige wieder her', async () => {
        await title.fill(draft)
        await kcal.fill('421')
        expect(await warnsOnLeave()).toBe(true)
        await decide(page, false, () => button(page, 'Nächster Tag').click())
        await expect(title).toHaveValue(draft)
        await expect(selected).toHaveValue(day)
        await decide(page, false, () => selected.fill(next))
        await expect(selected).toHaveValue(day)
        await decide(page, false, () => page.getByText('Ideen', { exact: true }).click())
        await expect(title).toHaveValue(draft)
        await decide(page, true, () => button(page, 'Nächster Tag').click())
        await expect(selected).toHaveValue(next)
        await expect(title).toHaveValue('')
        expect(await warnsOnLeave()).toBe(false)
        expect(writes).toEqual([])
    })

    await test.step('T35-12 | Zurück im Browser und vorwärts ohne automatisches Speichern', async () => {
        await title.fill(draft)
        const warning = page.waitForEvent('dialog', { timeout: 5000 })
        const reload = page.evaluate(() => window.location.reload())
        const dialog = await warning
        await dialog.dismiss()
        await reload
        expect(dialog.type()).toBe('beforeunload')
        await expect(title).toHaveValue(draft)
        await decide(page, false, () => page.evaluate(() => history.back()))
        await expect(title).toHaveValue(draft)
        await expect(selected).toHaveValue(next)
        await decide(page, true, () => page.goBack())
        await expect(selected).toHaveValue(day)
        await expect(title).toHaveValue('')
        await title.fill(draft)
        await decide(page, false, () => page.evaluate(() => history.forward()))
        await expect(selected).toHaveValue(day)
        await expect(title).toHaveValue(draft)
        expect(writes).toEqual([])
    })

    const long = count => 'Äé' + 'x'.repeat(count - 3) + '🍏'
    const mealDay = form.locator('input[type=date]')
    const protein = form.getByPlaceholder(/32/)
    const details = form.getByRole('button', { name: /Mehr Details/ })
    const notes = form.locator('textarea')
    const ingredient = form.getByPlaceholder('Lebensmittel', { exact: true })
    const amount = form.getByPlaceholder('Menge', { exact: true })
    const valid = field => field.evaluate(input => input.validity.valid)
    await test.step('T35-01 | Eingaben am Zeichenlimit und ungültige numerische Werte', async () => {
        await kcal.fill('421')
        for (const value of ['', '  ', '\u200b\u00ad ']) {
            await title.fill(value)
            await add.click()
            expect(await valid(title)).toBe(false)
        }
        await title.fill('Ö')
        expect(await valid(title)).toBe(true)
        for (const [field, over, maximum] of [[kcal, '20001', '20000'], [protein, '1001', '1000'], [mealDay, '', next]]) {
            await field.fill(over)
            await add.click()
            expect(await valid(field)).toBe(false)
            await field.fill(maximum)
            expect(await valid(field)).toBe(true)
        }
        await details.click()
        const water = form.getByLabel('Wasser ml')
        await water.fill('10001')
        await details.click()
        await expect(water).toBeVisible()
        await water.fill('10000')
        await form.locator('select').selectOption('pre_workout')
        for (const [field, limit] of [[title, 160], [ingredient, 120], [amount, 80], [notes, 1200]]) {
            await field.fill(long(limit + 1))
            await add.click()
            expect(await valid(field)).toBe(false)
            await expect(field).toHaveValue(long(limit + 1))
            await field.fill(long(limit))
            expect(await valid(field)).toBe(true)
        }
        expect(writes).toEqual([])
    })
    const heading = page.getByRole('heading', { name: long(160), exact: true })
    await test.step('T35-01 | Echte Laravel-Ablehnung nach abweichender Übertragung', async () => {
        await page.route('**/nutrition/meals', route => route.continue({
            postData: JSON.stringify({ ...route.request().postDataJSON(), title: long(161) }),
        }), { times: 1 })
        await add.click()
        await expect(title).toHaveAttribute('aria-invalid', 'true')
        await expect(form.locator('.form-feedback-field')).toContainText('160')
        await expect(title).toHaveValue(long(160))
        await expect(mealDay).toHaveValue(next)
        await expect(notes).toHaveValue(long(1200))
        expect(await meals(next)).toEqual([])
    })
    await test.step('T35-02 | Lange Identität vollständig im richtigen Tagebuch und nach Neuöffnung', async () => {
        await add.click()
        await expect(heading).toBeVisible()
        await expect(selected).toHaveValue(next)
        expect(await heading.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1)).toBe(true)
        expect(await meals(day)).toEqual([])
        expect(await meals(next)).toMatchObject([{
            title: long(160), calories: 20000, protein_g: 1000, eaten_on: next, notes: long(1200),
            training_context: 'pre_workout', items: [{ name: long(120), amount: long(80) }],
        }])
        await edit.click()
        await expect(title).toHaveValue(long(160))
        await expect(mealDay).toHaveValue(next)
        await expect(notes).toHaveValue(long(1200))
        await expect(ingredient).toHaveValue(long(120))
        await expect(amount).toHaveValue(long(80))
        expect(await warnsOnLeave()).toBe(false)
        expect(await checkWidth()).toEqual([])
    })
    await test.step('T35-12 | Neu, Abbruch, Verwerfen, erneute Bearbeitung und sparsames PATCH', async () => {
        await title.fill(draft)
        await decide(page, false, () => button(form, 'Neu').click())
        await expect(title).toHaveValue(draft)
        await decide(page, true, () => button(form, 'Neu').click())
        await expect(title).toHaveValue('')
        await expect(add).toBeVisible()
        await button(form, 'Abbrechen').click()
        await edit.click()
        await expect(title).toHaveValue(long(160))
        await title.fill(draft)
        await decide(page, false, () => button(form, 'Abbrechen').click())
        await expect(title).toHaveValue(draft)
        await decide(page, true, () => button(form, 'Abbrechen').click())
        await expect(heading).toBeVisible()
        await edit.click()
        await expect(title).toHaveValue(long(160))
        expect(writes.map(row => row[0])).toEqual(['POST', 'POST'])
        await title.fill(draft)
        await save.click()
        await expect(page.getByRole('heading', { name: draft, exact: true })).toBeVisible()
        expect(writes.at(-1)).toEqual(['PATCH', { title: draft }])
        await edit.click()
        await expect(title).toHaveValue(draft)
        await expect(amount).toHaveValue(long(80))
        await mealDay.fill(day)
        await protein.fill('')
        await kcal.fill('0')
        await form.locator('select').selectOption('')
        await save.click()
        await expect(selected).toHaveValue(day)
        expect(await meals(next)).toEqual([])
        expect(await meals(day)).toMatchObject([{ title: draft, calories: 0, protein_g: 0, training_context: null, eaten_on: day }])
        await edit.click()
        await expect(kcal).toHaveValue('0')
        await expect(mealDay).toHaveValue(day)
        await button(form, 'Abbrechen').click()
        await page.getByText('Erfassen', { exact: true }).click()
        await expect(title).toHaveValue('')
        await expect(mealDay).toHaveValue(day)
        expect(writes.map(row => row[0])).toEqual(['POST', 'POST', 'PATCH', 'PATCH'])
        expect(failures).toEqual([])
    })
})
