import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

async function signIn(page, baseURL, login, password, path) {
    const origin = new URL(baseURL).origin
    await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Nutrition': 'local' })
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(url => url.pathname === path.split('?')[0], { timeout: 20000 })
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

const button = (root, name) => root.getByRole('button', { name, exact: true })
const operation = (page, method, path) => page.waitForResponse(r =>
    r.request().method() === method && new URL(r.url()).pathname === path)

async function submit(page, action, method, path, status) {
    const response = operation(page, method, path)
    await action.click()
    expect((await response).status(), method + ' ' + path).toBe(status)
}

test('T10-01–08 | Ernährung mit lokaler Lebensmittelsuche und Bildanalyse', async ({
    page, browser, baseURL, request,
}) => {
    test.setTimeout(180000)
    expect(new URL(baseURL).origin).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
    let start = Date.UTC(2026, 2, 29)
    const day = offset => new Date(start + offset * 86400000).toISOString().slice(0, 10)
    const route = section => '/nutrition?date=' + day(0) + '&section=' + section
    const diary = (offset = 0, user = page) => api(user, 'get', '/api/v1/nutrition?date=' + day(offset))
    const title = page.getByPlaceholder(/Bowl/)
    const kcal = page.getByPlaceholder(/520/)
    const protein = page.getByPlaceholder(/32/)
    const quantity = page.getByLabel('Menge (g)', { exact: true })
    const form = kcal.locator('xpath=ancestor::form')
    const entry = name => page.getByRole('heading', { name, exact: true })
    const caloriesCard = page.locator('article').filter({ has: page.getByText('Kalorien', { exact: true }) })
    const food = 'QA Hafer (QA Korn)'
    const foodCard = page.locator('article').filter({ hasText: 'QA Korn' })
    await signIn(page, baseURL, 'sportler', password, route('add'))
    // Repeated runs reuse the isolated fixture. Pick three consecutive unused days.
    for (let attempt = 0; attempt < 30; attempt++) {
        const days = (await diary(1)).weekly_summaries.slice(-3)
        if (days.every(row => !row.calories && !row.water_ml)) break
        start -= 3 * 86400000
    }
    if (new URL(page.url()).searchParams.get('date') !== day(0)) await page.goto(route('add'))
    await expect(page.locator('input[aria-label="Datum"]')).toHaveValue(day(0))
    expect((await diary()).meals).toEqual([])

    await test.step('T10-03 | Leerzustand, Ausfall und neue Suche mit zwei Marken', async () => {
        const search = async (term, status) => {
            await page.getByPlaceholder(/Skyr/).fill(term)
            await submit(page, button(page, 'Suchen'), 'GET', '/nutrition/foods/search', status)
        }
        await search('Leer', 200)
        await expect(page.getByText('Keine passenden Lebensmittel gefunden.')).toBeVisible()
        await search('Ausfall', 503)
        await expect(page.getByText(/Lebensmittel-Suche ist vorübergehend/)).toBeVisible()
        await search('Hafer', 200)
        await expect(page.locator('article').filter({ hasText: 'QA Hafer' })).toHaveCount(2)
        await expect(foodCard).toContainText('50 g')
        await expect(title).toHaveValue('')
    })

    await test.step('T10-02 | 50 g auf 100 g verdoppeln und speichern', async () => {
        await button(foodCard, 'Übernehmen').click()
        await expect(title).toHaveValue(food)
        await expect(kcal).toHaveValue('180')
        await expect(quantity).toHaveValue('50')
        await quantity.fill('100')
        await expect(kcal).toHaveValue('360')
        await expect(protein).toHaveValue('12')
        await submit(page, button(form, 'Hinzufügen'), 'POST', '/nutrition/meals', 302)
        await expect(entry(food)).toBeVisible()
        await expect(caloriesCard).toContainText('360 kcal')
        const result = await diary()
        expect(result.summary).toMatchObject({ calories: 360, protein_g: 12 })
        expect(result.meals).toMatchObject([{ title: food, items: [{ amount: '100 g' }] }])
    })

    await test.step('T10-01 | Vor- und Folgetag von der ausgewählten Mahlzeit trennen', async () => {
        const goal = (await diary()).goal.daily_calories_target
        for (const [direction, offset] of [['Vorheriger', -1], ['Nächster', 0], ['Nächster', 1], ['Vorheriger', 0]]) {
            await submit(page, button(page, direction + ' Tag'), 'GET', '/nutrition', 200)
            await expect(page.locator('input[aria-label="Datum"]')).toHaveValue(day(offset))
            await expect(entry(food)).toHaveCount(offset === 0 ? 1 : 0)
            await expect(caloriesCard).toContainText(offset === 0 ? /Kalorien\s*360\s*kcal/ : /Kalorien\s*0\s*kcal/)
            const result = await diary(offset)
            expect(result.goal.daily_calories_target).toBe(goal)
            expect(result.summary.calories).toBe(offset === 0 ? 360 : 0)
        }
    })

    await test.step('T10-08 | Trainer sieht kein Tagebuch und darf auch per ID nicht schreiben', async () => {
        const trainer = await browser.newPage()
        try {
            await signIn(trainer, baseURL, 'trainer', password, route('today'))
            await expect(trainer.locator('input[aria-label="Datum"]')).toHaveValue(day(0))
            await expect(trainer.getByText(food)).toHaveCount(0)
            const item = (await diary()).meals[0]
            expect((await diary(0, trainer)).meals).toEqual([])
            for (const prefix of ['', '/api/v1']) {
                const url = prefix + '/nutrition/meals/' + item.id
                await api(trainer, 'patch', url, { calories: 1 }, 403)
                await api(trainer, 'delete', url, {}, 403)
            }
            expect((await diary()).summary.calories).toBe(360)
        } finally {
            await trainer.close()
        }
    })

    await test.step('T10-06 | 100 g auf 25 g korrigieren, speichern und löschen', async () => {
        await entry(food).locator('../..').getByTitle('Bearbeiten').click()
        await expect(quantity).toHaveValue('100')
        await quantity.fill('25')
        await expect(kcal).toHaveValue('90')
        await submit(page, button(form, 'Speichern'), 'PATCH', '/nutrition/meals/' + (await diary()).meals[0].id, 303)
        await expect(entry(food)).toBeVisible()
        await expect(caloriesCard).toContainText('90 kcal')
        const corrected = await diary()
        expect(corrected.summary).toMatchObject({ calories: 90, protein_g: 3 })
        expect(corrected.meals).toMatchObject([{ items: [{ amount: '25 g' }] }])
        await entry(food).locator('../..').getByTitle('Löschen').click()
        await submit(page, page.getByText('Löschen', { exact: true }), 'DELETE', '/nutrition/meals/' + corrected.meals[0].id, 303)
        await expect(entry(food)).toHaveCount(0)
        await expect(caloriesCard).toContainText(/Kalorien\s*0\s*kcal/)
        expect((await diary()).summary).toMatchObject({ calories: 0, protein_g: 0 })
    })

    await test.step('T10-04 | Eingabe ohne Kamera, unbekannter und abweichender Code, Ausfall', async () => {
        await page.goto(route('add'))
        const code = page.getByPlaceholder('Barcode', { exact: true })
        const lookup = async (value, status) => {
            await code.fill(value)
            await submit(page, button(page, 'Barcode'), 'GET', '/nutrition/foods/barcode', status)
        }
        await code.fill('1-----')
        await button(page, 'Barcode').click()
        await expect(page.getByText('Bitte einen gültigen Barcode eingeben.')).toBeVisible()
        await lookup('4000000000006', 200)
        await expect(foodCard).toBeVisible()
        await expect(title).toHaveValue('')
        for (const value of ['4000000000013', '4000000000020']) {
            await lookup(value, 404)
            await expect(foodCard).toHaveCount(0)
            await expect(page.getByText(/kein Produkt gefunden/)).toBeVisible()
        }
        await lookup('4000000000037', 503)
        await expect(page.getByText(/Lebensmittel-Suche ist vorübergehend/)).toBeVisible()
        await lookup('4000000000006', 200)
        await button(foodCard, 'Übernehmen').click()
        await expect(title).toHaveValue(food)
        await expect(quantity).toHaveValue('50')
        expect((await diary()).meals).toEqual([])
    })

    await test.step('T10-05 | Zustimmung je Bild, Vorschlag überprüfen, berichtigen und bestätigen', async () => {
        const image = name => page.locator('input[type=file]').setInputFiles({
            name, mimeType: 'image/png',
            buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
        })
        const consent = page.getByRole('checkbox', { name: /Ich möchte dieses Bild/ })
        const analyze = button(page, 'Bild analysieren')
        await image('probe.png')
        await consent.check()
        await image('essen.png')
        await expect(consent).not.toBeChecked()
        await analyze.click()
        await expect(page.getByText(/Bitte bestätige zuerst/)).toBeVisible()
        await consent.check()
        // The diary still contains the unsaved barcode product.
        page.once('dialog', dialog => dialog.accept())
        await submit(page, analyze, 'POST', '/nutrition/ai/meal-image', 200)
        await expect(title).toHaveValue('QA Schätzung')
        await expect(kcal).toHaveValue('420')
        await expect(quantity).toHaveCount(0)
        await expect(page.getByText(/Sicherheit 70%/)).toBeVisible()
        await expect(form.locator('textarea')).toHaveValue(/Portionsgröße bitte prüfen/)
        expect((await diary()).meals).toEqual([])
        await title.fill('QA Reis geprüft')
        await kcal.fill('390')
        await submit(page, button(form, 'Hinzufügen'), 'POST', '/nutrition/meals', 302)
        await expect(entry('QA Reis geprüft')).toBeVisible()
        const result = await diary()
        expect(result.summary).toMatchObject({ calories: 390, carbs_g: 0 })
        expect(result.meals).toMatchObject([{ title: 'QA Reis geprüft', source: 'photo_estimate', items: [{ name: 'Reis' }] }])
    })

    await test.step('T10-07 | Tagesziel, Erinnerungen und 250 ml auf dem gewählten Tag', async () => {
        await page.goto(route('goals'))
        await page.getByLabel('Kalorienziel').fill('2400')
        await page.getByLabel(/Trinkziel/).selectOption('manual')
        await page.getByLabel(/Manuelles Wasserziel/).fill('2700')
        await page.getByRole('checkbox', { name: 'Trinkerinnerungen' }).check()
        await page.getByLabel(/Erinnerungen pro Tag/).selectOption('2')
        await page.getByLabel(/Erste Erinnerung/).selectOption('9')
        await page.getByLabel(/Letzte Erinnerung/).selectOption('18')
        await submit(page, button(page, 'Ziel speichern'), 'PATCH', '/nutrition/goal', 303)
        await page.goto(route('drink'))
        await submit(page, page.getByRole('button', { name: /^\+250( ml)?$/ }), 'POST', '/nutrition/water', 302)
        await page.reload()
        await expect(page.locator('input[aria-label="Datum"]')).toHaveValue(day(0))
        const result = await diary()
        expect(result.summary).toMatchObject({ water_ml: 250, calories: 390 })
        expect(result.goal).toMatchObject({
            daily_calories_target: 2400, water_target_mode: 'manual', water_target_ml: 2700,
            water_reminders_per_day: 2, water_reminder_start_hour: 9, water_reminder_end_hour: 18,
        })
        await submit(page, button(page, 'Nächster Tag'), 'GET', '/nutrition', 200)
        await expect(page.locator('input[aria-label="Datum"]')).toHaveValue(day(1))
        const next = await diary(1)
        expect(next.summary).toMatchObject({ water_ml: 0, calories: 0 })
        expect(next.goal).toEqual(result.goal)
    })
})
