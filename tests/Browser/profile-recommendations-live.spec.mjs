import { execFile } from 'node:child_process'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const fits = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

test('R30-38 T35-01/02/04/12 | recommendations, decisions and skill endorsement', async ({ browser, page, request, baseURL }, info) => {
    test.setTimeout(125000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-workspace',
    ])
    const users = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    const { viewport, isMobile, hasTouch } = info.project.use
    const another = () => browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
    const author = await another()
    const third = await another()
    try {
        const owner = users.clubs.A.memberLogin
        const { id } = db.prepare('select id from users where email=?').get(owner + '@airmius.test')
        const sport = db.prepare('insert into sports (name,slug,is_active) values (?,?,0)').run('QA Sport ' + users.login, users.login).lastInsertRowid
        const skill = db.prepare('insert into sport_skills (sport_id,key,name) values (?,?,?)').run(sport,'start','Sprintstart').lastInsertRowid
        db.prepare('insert into user_sports (user_id,sport_id) values (?,?)').run(id, sport)
        const link = db.prepare('insert into user_sport_skills (user_id,sport_id,sport_skill_id) values (?,?,?)').run(id, sport, skill).lastInsertRowid
        const url = '/users/' + id
        const rec = url + '?tab=recommendations'
        const login = async (p, account) => {
            await p.route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
            await p.routeWebSocket('**/*', socket => socket.close())
            await p.goto('/login?locale=de&redirect=' + encodeURIComponent(rec))
            await button(p, 'Nur notwendige').click()
            await p.locator('#email').fill(account + '@airmius.test')
            await p.locator('#password').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, password)
            await button(p.locator('form'), 'Anmelden').click()
            await expect(p.locator('.profile-feedback')).toBeVisible({ timeout: 18000 })
        }
        await login(page, owner)
        await login(author, users.login)
        await login(third, users.clubs.B.memberLogin)
        const form = author.locator('.profile-feedback form')
        const body = form.locator('textarea')
        const send = button(form, 'Senden')
        expect(await form.locator('option').allTextContents()).toEqual(['Besucher', 'Verein'])
        expect(await third.locator('.profile-feedback option').allTextContents()).toEqual(['Besucher'])
        for (const invalid of ['    ', 'a'.repeat(19), 'b'.repeat(1001)]) {
            await body.fill(invalid)
            await send.click()
            await expect(form.getByRole('alert')).toHaveText('20 bis 1000 Zeichen.')
        }
        await button(form, 'Abbrechen').click()
        await expect(body).toHaveValue('')
        const rows = () => db.prepare('select id,status from profile_recommendations where profile_user_id=? order by id').all(id)
        expect(rows()).toHaveLength(0)
        const approve = 'Äé' + 'x'.repeat(997) + '🏅'
        const reject = 'ü'.repeat(19) + '🏅'
        for (const value of [approve, reject]) {
            await body.fill(value)
            const saved = author.waitForResponse(r => r.url().endsWith(url + '/recommendations') && r.request().method() === 'POST')
            await send.click()
            expect([302, 303]).toContain((await saved).status())
            await expect(body).toHaveValue('')
            await expect(author.getByText(value, { exact: true })).toBeVisible()
        }
        await fits(author)
        await third.reload()
        await expect(third.locator('.profile-feedback article')).toHaveCount(0)
        await page.reload()
        await fits(page)
        for (const [value, action, method] of [[approve,'Freigeben','approve'], [reject,'Ablehnen','reject']]) {
            const item = page.locator('.profile-feedback article').filter({ hasText: value })
            const change = page.waitForResponse(r => r.url().endsWith('/' + method) && r.request().method() === 'PUT')
            await button(item, action).click()
            expect((await change).status()).toBe(303)
            await expect(button(item, action)).toHaveCount(0)
        }
        expect(rows().map(row => row.status)).toEqual(['approved','rejected'])
        await third.reload()
        await expect(third.getByText(approve, { exact: true })).toBeVisible()
        await expect(third.getByText(reject, { exact: true })).toHaveCount(0)
        await fits(third)
        await author.goto(url + '?tab=skills')
        if (isMobile) await author.setViewportSize({ width: 320, height: 640 })
        const block = author.locator('.profile-feedback')
        const comment = block.getByPlaceholder('Kommentar, optional')
        await comment.fill('x'.repeat(401))
        await button(block, 'Bestätigen').click()
        await expect(block.getByRole('alert')).toContainText('400')
        await fits(author)
        if (isMobile) await author.setViewportSize({ width: 640, height: 320 })
        await comment.fill('Ö'.repeat(399) + '🏅')
        await block.locator('select').first().selectOption('club_admin')
        const posted = author.waitForResponse(r => r.url().endsWith('/skills/' + link + '/endorse') && r.request().method() === 'POST')
        await button(block, 'Bestätigen').click()
        expect([302, 303]).toContain((await posted).status())
        await expect(button(block, 'Bestätigt')).toBeDisabled()
        await fits(author)
        await page.goto(url + '?tab=skills')
        const editor = page.locator('.profile-feedback form')
        await editor.getByPlaceholder('Kurze Notiz, optional').fill('x'.repeat(501))
        await button(editor, 'Speichern').click()
        await expect(page.locator('.profile-feedback').getByRole('alert')).toContainText('500')
        await editor.getByPlaceholder('Kurze Notiz, optional').fill('Ä'.repeat(499) + '🏅')
        await editor.getByRole('checkbox').uncheck()
        const updated = page.waitForResponse(r => r.url().endsWith('/profile/skills/' + link) && r.request().method() === 'PUT')
        await button(editor, 'Speichern').click()
        expect((await updated).status()).toBe(303)
        await page.reload()
        await expect(editor.getByRole('checkbox')).not.toBeChecked()
        await expect(editor.getByPlaceholder('Kurze Notiz, optional')).toHaveValue('Ä'.repeat(499) + '🏅')
        await author.reload()
        await expect(author.getByText('Sprintstart')).toHaveCount(0)
    } finally {
        db.close()
        await Promise.all([author.close(), third.close()])
    }
})
