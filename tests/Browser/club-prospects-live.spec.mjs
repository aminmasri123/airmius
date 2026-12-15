import { execFile } from 'node:child_process'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const title = 'Interessenten & Probetrainings'
test.use({ timezoneId: 'Europe/Berlin' })

test('T18-13 Interessenten über Seitengrenze, Ortszeit, Archiv und Vereinswechsel', async ({ page, baseURL, request }, testInfo) => {
    test.setTimeout(95000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && testInfo.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-workspace',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { login, clubs: { A, B } } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    db.exec('PRAGMA busy_timeout = 5000')
    try {
        const seed = db.prepare("INSERT INTO club_membership_prospects (club_id, name, trial_at, status) VALUES (?, ?, '2026-03-05 10:00:00', 'trial_scheduled')")
        for (let i = 1; i <= 25; i++) seed.run(A.id, 'Test A ' + i)
        seed.run(B.id, 'Test B')
        const members = () => db.prepare('SELECT user_id FROM club_user WHERE club_id = ? ORDER BY user_id').all(A.id)
        const before = members()
        const email = 'probe-' + login + '@airmius.test'
        const record = () => db.prepare('SELECT * FROM club_membership_prospects WHERE email = ?').get(email)
        const name = 'Karin Test'
        const path = '/club-memberships?club_id=' + A.id + '&tab=prospects'
        await page.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
        await page.routeWebSocket('**/*', socket => socket.close())
        await page.goto('/login?redirect=' + encodeURIComponent(path))
        await button(page, 'Nur notwendige').click()
        await page.locator('#email').fill(login + '@airmius.test')
        await page.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await button(page.locator('form'), 'Anmelden').click()
        await expect(page).not.toHaveURL(/\/login/, { timeout: 20000 })
        if (!page.url().includes('tab=prospects')) await page.goto(path)
        const section = page.locator('section').filter({ has: page.getByRole('heading', { name: title }) }).last()
        const form = section.locator('form')
        const articles = section.locator('article')
        const card = articles.filter({ hasText: name })
        const nav = section.getByRole('navigation', { name: title })
        const trial = form.locator('input[type=datetime-local]')
        const noOverflow = async () => expect(await page.evaluate(() =>
            document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)
        await expect(articles).toHaveCount(25, { timeout: 15000 })
        await form.getByLabel('Name', { exact: true }).fill(name)
        await form.locator('[type=email]').fill(email)
        await form.locator('select').nth(0).selectOption('trial_scheduled')
        await trial.fill('2027-07-14T18:30')
        await form.locator('select').nth(2).selectOption({ label: A.team })
        await form.locator('textarea').fill('Telefonisch zugesagt')
        await button(form, 'Speichern').click()
        await expect(nav).toContainText('1 / 2')
        expect(record()).toMatchObject({ club_id: A.id, user_id: null, status: 'trial_scheduled', trial_at: '2027-07-14 16:30:00' })
        await button(nav, 'Weiter').click()
        await expect(articles).toHaveCount(1)
        await expect(card).toContainText('18:30')
        await expect(card).toContainText(A.team)
        await noOverflow()
        await button(card, 'Bearbeiten').click()
        await expect(trial).toHaveValue('2027-07-14T18:30')
        await expect(form.locator('textarea')).toHaveValue('Telefonisch zugesagt')
        await form.locator('select').nth(0).selectOption('trial_completed')
        await form.locator('select').nth(1).selectOption('interested')
        await button(form, 'Speichern').click()
        await expect(card).toContainText('Probetraining abgeschlossen')
        expect(record()).toMatchObject({ trial_outcome: 'interested', trial_at: '2027-07-14 16:30:00' })
        await button(nav, 'Zurück').click()
        await expect(articles).toHaveCount(25)
        await button(nav, 'Weiter').click()
        await button(card, 'Bearbeiten').click()
        await expect(form.locator('select').nth(1)).toHaveValue('interested')
        await button(card, 'Archivieren').click()
        await button(page.getByRole('dialog'), 'Archivieren').click()
        await expect(card).toContainText('Archiviert')
        await expect(button(card, 'Archivieren')).toHaveCount(0)
        await expect(form.getByLabel('Name', { exact: true })).toHaveValue('')
        expect(record()).toMatchObject({ club_id: A.id, status: 'archived', user_id: null })
        expect(members()).toEqual(before)
        expect(db.prepare('SELECT id FROM users WHERE email = ?').get(email)).toBeUndefined()
        await button(card, 'Bearbeiten').click()
        const pending = Promise.withResolvers()
        const resume = Promise.withResolvers()
        const delayed = Promise.withResolvers()
        await page.route('**/clubs/' + A.id + '/membership-prospects?*', async route => {
            const response = await route.fetch()
            pending.resolve()
            await resume.promise
            await route.fulfill({ response })
            delayed.resolve()
        }, { times: 1 })
        await button(section, 'Aktualisieren').click()
        await pending.promise
        try {
            await page.getByRole('combobox', { name: /Aktiver Verein/i }).selectOption(String(B.id))
            await expect(articles).toHaveCount(1, { timeout: 12000 })
            await expect(articles).toContainText('Test B')
        } finally {
            resume.resolve()
        }
        await delayed.promise
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
        await expect(articles).toContainText('Test B')
        await expect(card).toHaveCount(0)
        await expect(form.getByLabel('Name', { exact: true })).toHaveValue('')
        await expect(nav).toHaveCount(0)
        await noOverflow()
    } finally {
        db.close()
    }
})
