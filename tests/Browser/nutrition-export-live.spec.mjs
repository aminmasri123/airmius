import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_NUTRITION_EXPORT !== '1', 'Requires an isolated nutrition QA database')

test('T02-07 T35-02 | Ernährungstagebuch einmalig in die eigene Datenauskunft aufnehmen', async ({ page, request, baseURL }, info) => {
    test.setTimeout(120000)
    expect(baseURL).toBe('http://127.0.0.1:44916')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const { password } = JSON.parse(await readFile('tmp/qa37editorial/credentials.json', 'utf8'))
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())

    const privacy = '/settings?tab=privacy&locale=de'
    const original = baseURL + '/settings/privacy/export'
    const extended = original + '?include_nutrition=1'
    const include = page.getByRole('checkbox', { name: 'Ernährungstagebuch einbeziehen', exact: true })
    const exportLink = page.locator('a[href*="/settings/privacy/export"]')
    const checkDefault = async () => {
        await expect(include).toBeVisible()
        await expect(include).not.toBeChecked()
        await expect(exportLink).toHaveAttribute('href', original)
    }
    const signIn = async (account, first) => {
        await page.goto('/login?locale=de&redirect=%2Fsettings%3Ftab%3Dprivacy')
        if (first) await page.getByRole('button', { name: 'Nur notwendige' }).click()
        await page.locator('#email').fill(account + '@airmius.test')
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
        await page.waitForURL(/\/settings(?:\?|$)/)
        await page.goto(privacy)
        await checkDefault()
    }
    const record = async (kind, body) => {
        const status = await page.evaluate(async ({ kind, body }) => {
            const response = await window.axios.post('/api/v1/nutrition/' + kind, body, { validateStatus: () => true })
            return response.status
        }, { kind, body })
        expect(status, kind).toBe(201)
    }
    const download = async (account, withNutrition) => {
        const url = withNutrition ? extended : original
        await expect(exportLink).toHaveAttribute('href', url)
        const [file] = await Promise.all([page.waitForEvent('download'), exportLink.click()])
        expect(file.url()).toBe(url)
        expect(file.suggestedFilename()).toMatch(/^airmius-datenauskunft-\d+-\d{4}-\d{2}-\d{2}\.json$/)
        const payload = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(await readFile(await file.path())))
        expect(payload.profile.email).toBe(account + '@airmius.test')
        expect(file.suggestedFilename()).toContain('datenauskunft-' + payload.account.id + '-')
        await checkDefault()
        return payload
    }

    const token = randomBytes(8).toString('hex')
    const day = '2026-12-14'
    const meal = {
        title: 'Hüttenkäse, Crème brûlée 🥣 ' + 'Ü'.repeat(84) + token,
        notes: 'Équipe 🌍\nمشروب ' + 'ä'.repeat(1000) + token,
        items: [{ name: 'Müsli, café & تمر 🥝 ' + token, amount: '125 g' }],
        calories: 300, eaten_on: day, meal_type: 'breakfast',
    }
    const drink = { eaten_on: day, title: 'Grüner Tee 🍵 ' + token, amount_ml: 325 }
    const other = { eaten_on: day, title: 'Boisson privée 🥤 ' + token, amount_ml: 225 }

    await signIn('sportler', true)
    const catalog = JSON.parse(await readFile('resources/js/i18n/settingsPrivacyLocalization.json', 'utf8'))
    for (const locale of ['en', 'fr', 'ar', 'de']) {
        await page.goto('/settings?tab=privacy&locale=' + locale)
        const copy = catalog[locale].privacy
        const choice = page.getByRole('checkbox', { name: copy.include_nutrition, exact: true })
        await expect(choice).toBeVisible()
        await expect(choice).toHaveAccessibleDescription(copy.include_nutrition_hint)
        await expect(choice).not.toBeChecked()
        await expect(exportLink).toHaveAttribute('href', original)
        if (locale === 'ar') await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
        await choice.focus()
        await choice.press('Space')
        await expect(exportLink).toHaveAttribute('href', extended)
        await choice.uncheck()
        await expect(exportLink).toHaveAttribute('href', original)
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    }
    await record('meals', meal)
    await record('water', drink)
    await expect(include).toHaveAccessibleDescription(/persönlichen Mahlzeiten, Getränke und Notizen/)
    await include.check()
    await expect(exportLink).toHaveAttribute('href', extended)
    await page.reload()
    await checkDefault()
    const plain = await download('sportler', false)
    expect(plain).not.toHaveProperty('nutrition')
    expect(JSON.stringify(plain)).not.toContain(token)
    await include.check()
    await include.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    await page.screenshot({ path: info.outputPath('nutrition-choice.png'), animations: 'disabled' })
    const diary = await download('sportler', true)
    expect(await download('sportler', false)).not.toHaveProperty('nutrition')

    // Switch accounts in the same browser profile with an unused opt-in.
    await include.check()
    await page.evaluate(async () => { await window.axios.post('/logout') })
    await signIn('trainer', false)
    await record('water', other)
    expect(await download('trainer', false)).not.toHaveProperty('nutrition')
    await include.check()
    const second = await download('trainer', true)
    expect(second.account.id).not.toBe(diary.account.id)
    for (const url of [original, extended]) {
        const guest = await request.get(url, { maxRedirects: 0 })
        expect(guest.status()).toBe(302)
        expect(guest.headers().location).toContain('/login')
    }
    expect(diary.nutrition?.entries).toBeDefined()
    expect(second.nutrition?.entries).toBeDefined()
    const entries = diary.nutrition.entries
    expect(entries.find(row => row.title === meal.title)).toMatchObject({
        eaten_on: day, notes: meal.notes, items: meal.items,
    })
    expect(entries.find(row => row.title === drink.title)).toMatchObject({ eaten_on: day, water_ml: 325 })
    expect(second.nutrition.entries.some(row => row.title === other.title)).toBe(true)
    expect(JSON.stringify(second)).not.toContain(meal.title)
    expect(JSON.stringify(second)).not.toContain(drink.title)
    expect(JSON.stringify(second)).not.toContain(meal.notes)
})
