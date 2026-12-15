import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

test.skip(process.env.AIRMIUS_QA_ROLE_LISTS !== '1', 'Requires isolated role applications and the Flutter SDK')
const run = promisify(execFile)
const state = resolve('tmp/browser-qa-role-lists')

async function inspectOnApp(baseURL, fixture) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const result = await run(dart, [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub',
        '--concurrency=1', '--reporter=expanded', 'test_qa/role_lists_bridge_test.dart'], {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 100000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: state,
            QA_ROLE_KIND: fixture.catalog ? 'catalog' : 'applications',
            QA_ROLE_KEY: fixture.key, QA_TRAINER_ID: String(fixture.trainer), QA_SPONSOR_ID: String(fixture.sponsor),
            QA_WITHDRAWN_ID: String(fixture.withdrawn),
        },
    }).catch(error => {
        throw new Error('Flutter failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T33-21 | Trainer- und Sponsoranträge bis zum ältesten Treffer in Edge und Flutter', async ({ page, request, baseURL }) => {
    test.setTimeout(180000)
    expect(baseURL).toBe('http://127.0.0.1:45184')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('role-lists')
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', '--role-lists', 'seed-role-lists'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(line => line.startsWith('QA_ROLE_LISTS=')).split('=')[1])
    expect(fixture.key).toMatch(/^[a-f0-9]{10}$/)
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    const writes = []
    await page.context().route('**/*', route => {
        const url = new URL(route.request().url())
        if (url.origin !== baseURL) return route.abort()
        if (/\/admin\/(trainer|sponsor)-applications\//.test(url.pathname) && route.request().method() !== 'GET') {
            writes.push(url.pathname)
            if (url.pathname !== '/admin/trainer-applications/' + fixture.trainer + '/reject') return route.abort()
        }
        return route.continue()
    })
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill('qa-review-' + fixture.key + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/feed/)
    const group = 'Müller ' + fixture.key
    const list = page.locator('[data-role-list]')
    const search = async text => {
        await list.locator('input[type=search]').fill(text)
        await list.locator('input[type=search]').press('Enter')
        await expect.poll(() => new URL(page.url()).searchParams.get('query')).toBe(text)
    }
    const filter = label => list.getByRole('button', { name: new RegExp('^' + label + ' ') })
    const card = id => list.locator('[data-application-id="' + id + '"]')
    const pageNumber = () => list.locator('[aria-current=page]')
    for (const type of ['trainer', 'sponsor']) {
        await page.goto('/admin/' + type + '-applications')
        await search(group)
        await expect(filter('Offen')).toContainText('151')
        await expect(card(fixture[type])).toHaveCount(0)
        await expect(pageNumber()).toHaveText('1 / 7')
        for (let n = 2; n <= 7; ++n) {
            await list.getByRole('link', { name: 'Weiter', exact: true }).click()
            await expect(pageNumber()).toHaveText(n + ' / 7')
            await expect(list.locator('input[type=search]')).toHaveValue(group)
        }
        await page.reload()
        const oldest = card(fixture[type])
        await expect(oldest).toContainText(group + ' 0')
        await expect(oldest).toContainText((type === 'trainer' ? 'Lizenz ' : 'Förderung ') + fixture.key + ' 0')
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBeTruthy()
        if (type === 'trainer') {
            await oldest.locator('textarea').fill('Lizenz prüfen · ' + fixture.key)
            await oldest.getByRole('button', { name: 'Ablehnen' }).click()
            await expect(pageNumber()).toHaveText('6 / 6')
            await expect(filter('Offen')).toContainText('150')
            await expect(oldest).toHaveCount(0)
            await filter('Abgelehnt').click()
            await expect(oldest).toContainText('Lizenz prüfen · ' + fixture.key)
            await expect(oldest.getByRole('button')).toHaveCount(0)
        } else {
            await filter('Zurückgezogen').click()
            await expect(card(fixture.withdrawn)).toContainText(group + ' Archiv')
            await expect(card(fixture.withdrawn).getByRole('button')).toHaveCount(0)
        }
        await filter('Bearbeitet').click()
        await expect(list.locator('article')).toHaveCount(1)
        await search('fehlend-' + fixture.key)
        await expect(list.locator('article')).toHaveCount(0)
        await list.getByRole('button', { name: 'Zurücksetzen' }).click()
        await expect(list.locator('article')).toHaveCount(25)
        await page.goto('/admin/' + type + '-applications?application_id=' + fixture[type])
        await expect(list.locator('article')).toHaveCount(1)
        await expect(card(fixture[type])).toContainText(group + ' 0')
    }
    await inspectOnApp(baseURL, fixture)
    expect((await page.reload()).status()).toBe(403)
    await expect(list).toHaveCount(0)
    expect(await page.content()).not.toContain(group)
    expect(writes).toEqual(['/admin/trainer-applications/' + fixture.trainer + '/reject'])
})

test('T33-07 | Nur erlaubte Rollenrechte bearbeiten und in Flutter wieder öffnen', async ({ page, request, baseURL }) => {
    test.setTimeout(150000)
    expect(baseURL).toBe('http://127.0.0.1:45184')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    expect(health.headers()['x-airmius-qa-suite']).toBe('role-lists')
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', '--role-lists', 'seed-role-catalog'])
    const key = stdout.match(/QA_ROLE_CATALOG=([a-f0-9]{10})/)[1]
    const { password } = JSON.parse(await readFile(join(state, 'credentials.json'), 'utf8'))
    const writes = []
    await page.context().route('**/*', route => {
        const url = new URL(route.request().url())
        if (url.origin !== baseURL) return route.abort()
        if (url.pathname.startsWith('/admin/') && route.request().method() !== 'GET') {
            if (route.request().method() !== 'PUT' || writes.length) return route.abort()
            writes.push(route.request().postDataJSON().permissions)
        }
        return route.continue()
    })
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?locale=de&redirect=%2Ffeed')
    await page.getByRole('button', { name: 'Nur notwendige' }).click()
    await page.locator('#email').fill('qa-manager-' + key + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    await page.waitForURL(/\/feed/)
    expect((await page.goto('/admin/roles-permissions')).status()).toBe(200)
    const role = name => page.getByRole('button').filter({ hasText: 'qa_' + name + '_' + key })
    const editor = page.locator('section').filter({ has: page.locator('#role-description') })
    const description = editor.locator('#role-description')
    const button = name => editor.getByRole('button', { name, exact: true })
    const visible = async () => expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    await role('locked').click()
    await expect(description).toHaveAttribute('readonly', '')
    await expect(button('Speichern')).toHaveCount(0)
    await expect(page.getByRole('heading', { name: 'Neue Berechtigung' })).toHaveCount(0)
    await expect(editor.getByText('qa' + key + '.right_7', { exact: true }).first()).toBeVisible()
    await visible()
    await role('enabled').click()
    await expect(button('Löschen')).toHaveCount(0)
    await description.fill('Rolle ' + key)
    page.once('dialog', d => d.dismiss())
    await role('locked').click()
    await expect(description).toHaveValue('Rolle ' + key)
    await button('Alle').click()
    await expect(editor.getByRole('button', { name: 'qa' + key + '.right_1 Nur lesen' })).toBeDisabled()
    await button('Speichern').click()
    await expect(page.getByText('Gespeichert', { exact: true }).first()).toBeVisible()
    expect(writes).toEqual([['qa' + key + '.read']])
    await page.reload()
    await role('enabled').click()
    await expect(description).toHaveValue('Rolle ' + key)
    await expect(editor.locator('[aria-pressed=true]').filter({ hasText: 'qa' + key + '.read' })).toHaveCount(1)
    await visible()
    await inspectOnApp(baseURL, { key, catalog: true })
})
