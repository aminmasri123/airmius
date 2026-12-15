import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_SAFETY_INBOX !== '1', 'Run with SafetyInbox.config.cjs and the local Flutter SDK.')
const run = promisify(execFile)
const state = resolve('tmp/qa41safety')
const api = '/api/v1/support/tickets'
const operations = '/api/v1/admin/support/tickets'
const button = (where, name) => where.getByRole('button', { name, exact: true })
const record = (where, id) => where.locator('#support-ticket-' + id)
const next = (page, path, method = 'POST') => page.waitForResponse(r =>
    new URL(r.url()).pathname === path && r.request().method() === method)
const overflow = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

async function signIn(tab, baseURL, key, role) {
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    await tab.context().route('**/*', route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await tab.context().routeWebSocket('**/*', socket => socket.close())
    await tab.goto('/login?locale=de&redirect=%2Fsupport')
    await button(tab, 'Nur notwendige').click()
    await tab.locator('#email').fill('qa-safety-' + role + '-' + key + '@airmius.test')
    await tab.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(tab.locator('form'), 'Anmelden').click()
    await expect(tab.locator('#support-title')).toBeVisible({ timeout: 15000 })
}

async function onApp(baseURL, data) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const result = await run(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/SafetyInbox/safety_inbox_bridge_test.dart'], {
        cwd: process.env.AIRMIUS_QA_SAFETY_MIRROR === '1' ? join(state, 'mobile') : resolve('mobile/airmius_mobile'),
        windowsHide: true, timeout: 145000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state, QA_SAFETY_DATA: JSON.stringify(data),
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 3600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T39-07 T33-21 T35-01 T35-02 | Vertrauliche Anfrage zwischen Web und App', async ({ browser, page, request, baseURL }) => {
    expect(baseURL).toBe('http://127.0.0.1:44941')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('safety-inbox')
    const { stdout } = await run(process.execPath, ['tests/Fixtures/SafetyInbox.mjs', 'seed'])
    const data = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('QA_SAFETY_INBOX=')).split('=')[1])
    expect(data.key).toMatch(/^[a-f0-9]{10}$/)
    const subject = data.key + 'Ü'.repeat(149) + '🙂'
    const body = 'ö'.repeat(9999) + '🙂'
    const viewport = page.viewportSize()
    await signIn(page, baseURL, data.key, 'member')
    const form = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Neue Anfrage' }) })
    await form.locator('select').first().selectOption('safety')
    await form.locator('select').nth(2).selectOption(String(data.club))
    const writes = []
    page.on('request', r => {
        if (r.method() === 'POST' && new URL(r.url()).pathname.startsWith(api)) writes.push(r.url())
    })
    await form.getByLabel('Betreff').fill('   ')
    await form.getByLabel('Beschreibung').fill('    ')
    await button(form, 'Ticket senden').click()
    await expect(form.getByLabel('Betreff')).toHaveAttribute('aria-invalid', 'true')
    expect(writes).toHaveLength(0)
    for (const [title, text] of [['🙂', 'Ü'.repeat(8) + '🙂'], [subject + 'a', body + 'a']]) {
        await form.getByLabel('Betreff').fill(title)
        await form.getByLabel('Beschreibung').fill(text)
        await button(form, 'Ticket senden').click()
        if (title !== '🙂') await expect(form.getByText('Bitte gib 1 bis 160 Zeichen ein.')).toBeVisible()
        await expect(form.getByText('Bitte gib 10 bis 10000 Zeichen ein.')).toBeVisible()
        expect(writes).toHaveLength(0)
    }
    await form.getByLabel('Betreff').fill(subject)
    await form.getByLabel('Beschreibung').fill(body)
    const posted = next(page, api)
    await button(form, 'Ticket senden').click()
    const result = await posted
    expect(result.status()).toBe(201)
    const { data: ticket } = await result.json()
    expect(ticket).toMatchObject({ subject, category: 'safety', is_confidential: true })
    await expect(record(page, ticket.id)).toContainText(subject)
    await overflow(page)
    const lead = await browser.newPage({ baseURL, viewport, serviceWorkers: 'block' })
    const normal = await browser.newPage({ baseURL, viewport, serviceWorkers: 'block' })
    try {
        await signIn(lead, baseURL, data.key, 'lead')
        await lead.goto('/support?tab=operations')
        const picker = lead.locator('select').filter({ has: lead.locator('option[value=safety]') }).first()
        await picker.selectOption('safety')
        const list = lead.locator('section[aria-labelledby=operation-tickets-title]')
        await expect(list.locator('p[role=status]')).toHaveText('Gesamt · 27')
        await expect(list.locator('article')).toHaveCount(25)
        await list.locator('span[aria-live=polite] + button').click()
        await expect(record(lead, data.oldest)).toContainText('Schutz ' + data.key + ' 1')
        const filter = lead.locator('[data-support-filters]')
        await filter.getByRole('searchbox').fill(data.key + 'Ü')
        await filter.locator('[type=submit]').click()
        const card = record(lead, ticket.id)
        await expect(list.locator('p[role=status]')).toHaveText('Gesamt · 1')
        await button(card, 'Verlauf öffnen').click()
        await expect(card).toContainText(body)
        const staff = card.locator('select').nth(2)
        await expect(staff.locator('option[value="' + data.normal + '"]')).toHaveCount(0)
        await staff.selectOption(String(data.staff))
        await card.locator('textarea[maxlength="4000"]').fill('Nur für das Schutzteam')
        const patch = next(lead, operations + '/' + ticket.id, 'PATCH')
        await button(card, 'Änderungen speichern').click()
        const changed = await patch
        expect(changed.status()).toBe(200)
        expect((await changed.json()).data.assignee.id).toBe(data.staff)
        await overflow(lead)
        await signIn(normal, baseURL, data.key, 'normal')
        await normal.goto('/support?tab=operations')
        await expect(normal.locator('section[aria-labelledby=operation-tickets-title] p[role=status]')).toHaveText('Gesamt · 0')
        await expect(record(normal, ticket.id)).toHaveCount(0)
        await onApp(baseURL, { ...data, id: ticket.id, width: viewport.width })

        await page.goto('/support?ticket=' + ticket.id)
        const mine = record(page, ticket.id)
        await expect(mine).toContainText('Wartet auf deine Antwort')
        await expect(mine).toContainText('Ö🙂')
        await expect(mine).not.toContainText('Nur für das Schutzteam')
        for (const invalid of ['  ', ' 🙂 ', body + 'a']) {
            await mine.getByPlaceholder('Deine Antwort …').fill(invalid)
            await button(mine, 'Antwort senden').click()
            await expect(mine.getByRole('alert')).toContainText('Bitte gib 2 bis 10000 Zeichen ein.')
            expect(writes).toHaveLength(1)
        }
        await mine.getByPlaceholder('Deine Antwort …').fill(' Danke für die Rückmeldung 🙂 ')
        await button(mine, 'Antwort senden').click()
        await expect(mine).toContainText('In Bearbeitung')
        expect(writes).toHaveLength(2)
        await lead.goto('/support?tab=operations&inbox=safety&ticket=' + ticket.id)
        await expect(card).toContainText('Danke für die Rückmeldung 🙂')
        await expect(card.locator('textarea[maxlength="4000"]')).toHaveValue('Nur für das Schutzteam')
        await card.locator('select').first().selectOption('closed')
        const close = next(lead, operations + '/' + ticket.id, 'PATCH')
        await button(card, 'Änderungen speichern').click()
        expect((await (await close).json()).data.status).toBe('closed')
        await page.reload()
        await expect(mine).toContainText('Geschlossen')
        await expect(mine).toContainText('Ö🙂')
        await expect(mine.getByPlaceholder('Deine Antwort …')).toHaveCount(0)
        await overflow(page)

        // Same reporter and club, ordinary category: the general team sees only this one.
        await page.goto('/support?locale=de')
        await form.getByLabel('Betreff').fill('🙂')
        await form.getByLabel('Beschreibung').fill('É'.repeat(9) + '🙂')
        await form.locator('select').nth(2).selectOption(String(data.club))
        const plain = next(page, api)
        await button(form, 'Ticket senden').click()
        const ordinary = (await (await plain).json()).data
        expect(ordinary).toMatchObject({ subject: '🙂', is_confidential: false, message: 'É'.repeat(9) + '🙂' })
        await normal.reload()
        await expect(normal.locator('section[aria-labelledby=operation-tickets-title] p[role=status]')).toHaveText('Gesamt · 1')
        await expect(record(normal, ticket.id)).toHaveCount(0)
        const plainCard = record(normal, ordinary.id)
        await button(plainCard, 'Verlauf öffnen').click()
        await plainCard.getByPlaceholder('Deine Antwort …').fill(body)
        const answered = next(normal, api + '/' + ordinary.id + '/messages')
        await button(plainCard, 'Antwort senden').click()
        expect((await (await answered).json()).data.message.body).toBe(body)
        await page.goto('/support?ticket=' + ordinary.id)
        await expect(record(page, ordinary.id)).toContainText(body)
        await overflow(page)
    } finally {
        await lead.context().close()
        await normal.context().close()
    }
})
