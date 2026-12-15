import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_SUPPORT_LISTS !== '1', 'Requires isolated support tickets and the Flutter SDK')
const run = promisify(execFile)
const state = resolve('tmp/browser-qa-support-lists')

async function inspectOnApp(baseURL, fixture) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const result = await run(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/support_lists_bridge_test.dart'], {
        cwd: process.env.AIRMIUS_QA_SUPPORT_MIRROR === '1' ? join(state, 'mobile') : resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 100000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state,
            QA_SUPPORT_DATA: JSON.stringify(fixture),
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
    const samples = await readFile(join(state, 'timings-' + fixture.key + '.json'), 'utf8')
    console.log('Support app timings', samples)
}

async function signIn(page, request, baseURL, directory = false) {
    expect(baseURL).toBe('http://127.0.0.1:45185')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('support-lists')
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', '--support-lists', directory ? 'seed-support-clubs' : 'seed-support-lists'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith(directory ? 'QA_SUPPORT_CLUBS=' : 'QA_SUPPORT_LISTS=')).split('=')[1])
    expect(fixture.key).toMatch(/^[a-f0-9]{10}$/)
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    const writes = []
    await page.context().route('**/*', route => {
        const url = new URL(route.request().url())
        if (url.origin !== baseURL) return route.abort()
        if (url.pathname.includes('/support/') && route.request().method() !== 'GET') {
            if (directory || route.request().method() !== 'PATCH'
                || ![fixture.oldest, fixture.readOnly].some(id => url.pathname === '/api/v1/admin/support/tickets/' + id)) return route.abort()
            writes.push(url.pathname)
        }
        return route.continue()
    })
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill((directory ? 'qa-clubs-' : 'qa-support-') + fixture.key + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/feed/)
    return { fixture, writes }
}

test('T33-21 | T36-11 | Support bis zum ältesten Treffer in Edge und Flutter', async ({ page, request, baseURL }) => {
    test.setTimeout(180000)
    const { fixture, writes } = await signIn(page, request, baseURL)
    const index = '/api/v1/admin/support/tickets'
    const form = page.locator('[data-support-filters]')
    const list = page.locator('section[aria-labelledby=operation-tickets-title]')
    const subject = 'Rückfrage ' + fixture.key
    const card = page.locator('#support-ticket-' + fixture.oldest)
    const totals = list.locator('p[role=status]')
    const pager = list.locator('span[aria-live=polite]')
    const times = []
    const refresh = async (action, total, position) => {
        const response = page.waitForResponse(r => new URL(r.url()).pathname === index)
        const start = Date.now()
        await action()
        const res = await response
        expect(res.status()).toBe(200)
        const data = (await res.json()).data
        expect(data.pagination.total).toBe(total)
        expect(data.tickets.length).toBeLessThanOrEqual(25)
        await expect(totals).toHaveText('Gesamt · ' + total)
        if (position) await expect(pager).toHaveText(position)
        times.push({ ms: Date.now() - start, bytes: (await res.body()).length, rows: data.tickets.length })
        return data
    }
    await refresh(() => page.goto('/support?tab=operations'), 108, '1 / 5')
    await form.getByRole('searchbox').fill(subject)
    const choices = form.locator('select')
    for (const [i, value] of ['open', 'normal', 'technical', String(fixture.club)].entries()) {
        await choices.nth(i).selectOption(value)
    }
    await form.getByRole('checkbox').check()
    const submit = () => form.locator('[type=submit]').click()
    const first = await refresh(submit, 102, '1 / 5')
    expect(first.filters).toMatchObject({ query: subject, status: 'open', priority: 'normal', category: 'technical', overdue: true })
    expect(Number(first.filters.club_id)).toBe(fixture.club)
    for (let n = 2; n <= 5; n++) {
        const result = await refresh(() => list.locator('span[aria-live=polite] + button').click(), 102, n + ' / 5')
        expect(result.filters).toEqual(first.filters)
    }
    await expect(card.getByRole('heading', { name: subject + ' 0', exact: true })).toBeVisible()
    const detail = page.waitForResponse(r => new URL(r.url()).pathname === '/api/v1/support/tickets/' + fixture.oldest)
    const detailStart = Date.now()
    await card.getByRole('button', { name: 'Verlauf öffnen' }).click()
    expect((await detail).status()).toBe(200)
    await expect(card.getByRole('region', { name: 'Nachrichtenverlauf' })).toContainText('Gespräch ' + subject + ' 0')
    console.log('Support detail ms', Date.now() - detailStart)
    await card.getByRole('button', { name: 'Verlauf schließen' }).click()
    await expect(pager).toHaveText('5 / 5')
    await expect(form.getByRole('searchbox')).toHaveValue(subject)
    await card.locator('select').first().selectOption('in_progress')
    const save = page.waitForResponse(r => r.request().method() === 'PATCH' && new URL(r.url()).pathname === index + '/' + fixture.oldest)
    await refresh(() => card.getByRole('button', { name: 'Änderungen speichern' }).click(), 101, '5 / 5')
    expect((await save).status()).toBe(200)
    await expect(card).toHaveCount(0)
    await refresh(() => form.locator('button[type=button]').click(), 108, '1 / 5')
    const searchId = async (id, count) => {
        await form.getByRole('searchbox').fill('#' + id)
        await refresh(submit, count)
    }
    await searchId(fixture.oldest, 1)
    await expect(card.locator('select').first()).toHaveValue('in_progress')
    await searchId(fixture.hidden, 0)
    await searchId(fixture.confidential, 0)
    await searchId(fixture.readOnly, 1)
    const readOnly = page.locator('#support-ticket-' + fixture.readOnly)
    await expect(readOnly.locator('select').first()).toBeDisabled()
    await expect(readOnly.getByRole('button', { name: 'Änderungen speichern' })).toHaveCount(0)
    expect(await page.evaluate(async url => {
        try {
            return (await window.axios.patch(url, { priority: 'urgent' })).status
        } catch (error) {
            return error.response.status
        }
    }, index + '/' + fixture.readOnly)).toBe(403)
    expect(writes).toEqual([index + '/' + fixture.oldest, index + '/' + fixture.readOnly])
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true)
    console.log('Support list timings', JSON.stringify(times))
    await inspectOnApp(baseURL, { ...fixture, width: page.viewportSize().width })
    expect(await page.evaluate(async url => {
        try {
            return (await window.axios.get(url)).status
        } catch (error) {
            return error.response.status
        }
    }, index)).toBe(403)
    await page.reload()
    await expect(form).toHaveCount(0)
    await expect(readOnly).toHaveCount(0)
    await expect(page.getByText('Lesefall ' + fixture.key)).toHaveCount(0)
})

test('T33-21 | T36-11 | T35-04 | T35-12 | Vereinsseiten im Support und Rückkehr nach Rechtewechsel', async ({ page, request, baseURL }) => {
    test.setTimeout(240000)
    const { fixture, writes } = await signIn(page, request, baseURL, true)
    const narrow = page.viewportSize().width === 390
    if (narrow) await page.setViewportSize({ width: 320, height: 640 })
    const form = page.locator('[data-support-filters]')
    const clubs = form.locator('[data-support-club]')
    const clubPager = form.locator('[data-support-tenant-pager]')
    const list = page.locator('section[aria-labelledby=operation-tickets-title]')
    const card = page.locator('#support-ticket-' + fixture.oldest)
    const target = 'QA Büro 103'
    const times = []
    const refresh = async (action, expected = 200) => {
        const response = page.waitForResponse(r => new URL(r.url()).pathname === '/api/v1/admin/support/tickets')
        const start = Date.now()
        await action()
        const res = await response
        expect(res.status()).toBe(expected)
        if (expected !== 200) return
        const data = (await res.json()).data
        expect(data.tenants.length).toBeLessThanOrEqual(25)
        expect(data.tickets.length).toBeLessThanOrEqual(25)
        expect(data.tenants.some(row => row.club_id === fixture.hiddenClub)).toBe(false)
        await expect(list.locator('p[role=status]')).toHaveText('Gesamt · ' + data.pagination.total)
        const meta = data.tenant_pagination
        if (meta.last_page > 1) await expect(clubPager.locator('[aria-live]')).toHaveText(meta.current_page + ' / ' + meta.last_page)
        times.push({ ms: Date.now() - start, bytes: (await res.body()).length, clubs: data.tenants.length, rows: data.tickets.length })
        return data
    }
    const checkWidth = async () => {
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true)
    }
    const first = await refresh(() => page.goto('/support?tab=operations'))
    const last = first.tenant_pagination.last_page
    const total = first.tenant_pagination.total
    expect(total).toBeGreaterThanOrEqual(103)
    await expect(clubs.locator('option[value="' + fixture.club + '"]')).toHaveCount(0)
    const seen = new Set(first.tenants.map(row => row.club_id))
    for (let n = 2; n <= last; n++) {
        const data = await refresh(() => clubPager.locator('button').last().click())
        expect(data.tenant_pagination.current_page).toBe(n)
        expect(data.pagination.current_page).toBe(1)
        for (const row of data.tenants) seen.add(row.club_id)
    }
    expect(seen.size).toBe(total)
    expect(fixture.ids.every(id => seen.has(id))).toBe(true)
    await clubs.selectOption({ label: target })
    const submit = () => form.locator('button[type=submit]').click()
    const match = await refresh(submit)
    expect(match.pagination.total).toBe(26)
    expect(match.filters.club_id).toBe(fixture.club)
    await checkWidth()
    const older = await refresh(() => list.locator('span[aria-live=polite] + button').click())
    expect(older.pagination.current_page).toBe(2)
    expect(older.tenant_pagination.current_page).toBe(last)
    const earlier = await refresh(() => clubPager.locator('button').first().click())
    expect(earlier.pagination.current_page).toBe(2)
    expect(earlier.tenant_pagination.current_page).toBe(last - 1)
    expect(earlier.tenants.some(row => row.club_id === fixture.club)).toBe(false)
    expect(earlier.selected_tenant).toEqual({ club_id: fixture.club, club_name: target })
    await expect(clubs).toHaveValue(String(fixture.club))
    await expect(card.getByRole('heading', { name: target + ' Ticket 1', exact: true })).toBeVisible()
    const note = card.locator('textarea').first()
    await note.fill('Nur Entwurf')
    if (narrow) await page.setViewportSize({ width: 640, height: 320 })
    await card.getByRole('button', { name: 'Verlauf öffnen' }).click()
    await expect(card.getByRole('region', { name: 'Nachrichtenverlauf' })).toContainText(target + ' Testverlauf 1')
    await card.getByRole('button', { name: 'Verlauf schließen' }).click()
    await expect(note).toHaveValue('Nur Entwurf')
    await expect(clubs).toHaveValue(String(fixture.club))
    await expect(list.locator('span[aria-live]')).toHaveText('2 / 2')
    await checkWidth()
    await note.clear()
    expect(writes).toEqual([])
    if (narrow) await page.setViewportSize({ width: 320, height: 640 })
    await inspectOnApp(baseURL, { ...fixture, width: page.viewportSize().width, total, last })
    await refresh(submit, 403)
    await expect(card).toHaveCount(0)
    await expect(clubs.locator('option[value="' + fixture.club + '"]')).toHaveCount(0)
    const reduced = await refresh(() => form.locator('button[type=button]').last().click())
    expect(reduced.tenant_pagination.total).toBe(1)
    await expect(list).toContainText('QA Büro 001 Ticket 1')
    await expect(clubPager).toHaveCount(0)
    await checkWidth()
    console.log('Support clubs', total, JSON.stringify(times))
})
