import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { randomBytes } from 'node:crypto'
import { expect, test } from '@playwright/test'
import { login } from './bridge-session.mjs'
import { useApp, withFlutter } from './flutter-client.mjs'

const run = promisify(execFile)
const key = () => randomBytes(6).toString('hex')
const button = (root, name) => root.getByRole('button', { name: new RegExp(name + '$') })
const fileRow = (tab, name) => button(tab, 'Datei-Vorschau öffnen').filter({ hasText: name }).locator('..')
const folderRow = (tab, name) => button(tab, 'Ordner öffnen').filter({ hasText: name }).locator('..')
const uploadUrl = '/api/v1/uploads'
const result = (tab, path, method = 'POST') => tab.waitForResponse(r => r.request().method() === method && new URL(r.url()).pathname === path)
const imageFile = name => ({
    name, mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
})

test.beforeEach(async ({ baseURL, request, page }) => {
    test.setTimeout(155_000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    page.setDefaultTimeout(9_000)
})

async function start(page, baseURL, name = 'sportler') {
    await login(page, baseURL, name + '@airmius.test')
    await page.goto('/files?locale=de')
    await expect(button(page, 'Datei hochladen').first()).toBeVisible()
}

async function beginUpload(page, file) {
    await button(page, 'Datei hochladen').first().click()
    const form = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Datei sicher hinzufügen' }) })
    await expect(form).toBeVisible()
    await page.locator('input[type=file]').setInputFiles(file)
    await expect(form).toContainText(file.name)
    return form
}

async function finishUpload(page, form, name) {
    const saved = result(page, uploadUrl)
    await button(form, 'Datei hochladen').click()
    const response = await saved
    expect(response.status()).toBe(201)
    const { data, meta } = await response.json()
    expect(data.display_name).toBe(name)
    await expect(form).toBeHidden()
    const row = fileRow(page, name)
    await expect(row).toBeVisible()
    await expect(row.getByText(name, { exact: true })).toBeVisible()
    await fits(page)
    return { data, row, meta }
}

async function rename(page, row, name, kind = 'Datei') {
    await button(row, kind + ' umbenennen').click()
    const form = page.locator('form').filter({ has: page.getByRole('heading', { name: kind + ' Umbenennen', exact: true }) })
    await form.locator('input').first().fill(name)
    await button(form, 'Speichern').click()
    await expect(form).toBeHidden()
    await expect(page.getByText(name, { exact: true }).first()).toBeVisible()
}

async function remove(page, row, kind = 'Datei') {
    await button(row, kind + ' löschen').click()
    if (kind === 'Ordner') await expect(page.getByText('Der Ordner und seine Dateien werden entfernt.')).toBeVisible()
    const submit = button(page, 'Endgültig löschen')
    await expect(submit).toBeDisabled()
    await page.getByPlaceholder('löschen', { exact: true }).fill('löschen')
    await submit.click()
    await expect(page.getByPlaceholder('löschen', { exact: true })).toBeHidden()
    await expect(row).toHaveCount(0)
}

const fits = async page => expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1)

test('T07-01 T07-04 T07-06 preview, guest link, revoke, rename and delete', async ({ page, baseURL, request }) => {
    await start(page, baseURL)
    const name = 'Bild-' + key() + '.png'
    const { data, row } = await finishUpload(page, await beginUpload(page, imageFile(name)), name)
    const href = await row.getByRole('link', { name: 'Datei herunterladen' }).getAttribute('href')
    const downloaded = await page.request.get(href)
    expect(downloaded.status()).toBe(200)
    expect(downloaded.headers()['content-disposition']).toContain(name)
    const content = await downloaded.body()
    expect(content.length).toBe(Number(data.size))
    expect((await request.get(href, { maxRedirects: 0 })).status()).not.toBe(200)
    await button(row, 'Datei-Vorschau öffnen').click()
    await expect(page.getByRole('heading', { name })).toBeVisible()
    await expect.poll(() => page.getByRole('img', { name, exact: true }).last().evaluate(img => img.naturalWidth)).toBe(1)
    await fits(page)
    await button(page, 'Dialog schließen').last().click()
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
        configurable: true, value: { writeText: async () => { throw new Error('Clipboard unavailable') } },
    }))
    const path = uploadUrl + '/' + data.id + '/public-share'
    const shared = result(page, path)
    await button(row, 'Öffentlichen Link kopieren').click()
    const share = (await (await shared).json()).data
    const manual = page.getByLabel('Öffentlicher Link', { exact: true })
    await expect(manual).toHaveValue(share.url)
    await fits(page)
    await button(page, 'Schließen').last().click()
    await expect(button(row, 'Öffentliche Links widerrufen')).toBeVisible()
    const view = await request.get(share.url)
    expect(view.status()).toBe(200)
    const html = await view.text()
    expect(html).toContain(name)
    expect(html).not.toMatch(/@if|@endif|\$expiresAt/)
    expect(await (await request.get(share.download_url)).body()).toEqual(content)
    await page.reload()
    const revoke = result(page, path, 'DELETE')
    await button(row, 'Öffentliche Links widerrufen').click()
    expect((await revoke).ok()).toBeTruthy()
    for (const url of [share.url, share.download_url, share.url + '/content']) {
        expect((await request.get(url)).status()).toBe(404)
    }
    const updated = 'Archiv-' + name
    await rename(page, row, updated)
    await page.reload()
    await fits(page)
    const renamed = fileRow(page, updated)
    await expect(renamed).toBeVisible()
    await remove(page, renamed)
    expect((await page.request.get(href)).status()).toBe(404)
})

async function account(browser, page, baseURL, name) {
    const session = await browser.newContext({ baseURL, viewport: page.viewportSize() })
    const tab = await session.newPage()
    tab.setDefaultTimeout(9_000)
    await login(tab, baseURL, name + '@airmius.test')
    return tab
}

async function setup(page, baseURL, fixture = 'seed-workspace') {
    page.setDefaultTimeout(9_000)
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', fixture])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs, login: username } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await login(page, baseURL, username + '@airmius.test')
    return clubs
}

test('T07-02 T07-08 invalid files, retry after dropped upload, consistent quota', async ({ page, baseURL }) => {
    await start(page, baseURL)
    await button(page, 'Datei hochladen').first().click()
    const form = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Datei sicher hinzufügen' }) })
    const chooser = page.locator('input[type=file]')
    const send = button(form, 'Datei hochladen')
    const hint = form.getByRole('alert')
    await chooser.setInputFiles({ name: 'Leer.txt', mimeType: 'text/plain', buffer: Buffer.alloc(0) })
    await expect(hint).toContainText('Datei ist leer')
    await expect(send).toBeDisabled()
    await chooser.evaluate(input => {
        const transfer = new DataTransfer()
        transfer.items.add(new File([new Uint8Array(50 * 1024 * 1024 + 1)], 'zu-gross.txt'))
        input.files = transfer.files
        input.dispatchEvent(new Event('change', { bubbles: true }))
    })
    await expect(hint).toContainText('50 MB')
    await expect(send).toBeDisabled()
    const name = 'Test-' + key() + '.txt'
    await chooser.setInputFiles({ name: name + '.exe', mimeType: 'text/plain', buffer: Buffer.from('Text') })
    const rejected = result(page, uploadUrl)
    await send.click()
    expect((await rejected).status()).toBe(422)
    await expect(hint).toContainText('Dateityp')
    const content = Buffer.alloc(256 * 1024, 'A')
    await chooser.setInputFiles({ name, mimeType: 'text/plain', buffer: content })
    await expect(hint).toHaveCount(0)
    await page.route('**/api/v1/uploads', route => route.abort('failed'), { times: 1 })
    await send.click()
    await expect(hint).toBeVisible()
    await expect(form).toContainText(name)
    await expect(send).toBeEnabled()
    await fits(page)
    const { row, meta, data } = await finishUpload(page, form, name)
    const usage = meta.storage_usage
    expect(usage.used_bytes).toBeGreaterThanOrEqual(Number(data.size))
    expect(usage.limit_bytes - usage.remaining_bytes).toEqual(usage.used_bytes)
    expect(Number(data.size)).toBe(content.length)
    const used = usage.used_bytes < 1024 * 1024 ? Math.round(usage.used_bytes / 1024) + ' KB'
        : (usage.used_bytes / 1024 / 1024).toFixed(1) + ' MB'
    const shown = page.getByText(page.viewportSize().width < 768
        ? 'Speicher: ' + used + ' von ' + usage.limit_gb + ' GB' : used + ' genutzt', { exact: true })
    await expect(shown).toBeVisible()
    await page.reload()
    await expect(shown).toBeVisible()
    await expect(row).toHaveCount(1)
    await expect(fileRow(page, name + '.exe')).toHaveCount(0)
    await remove(page, row)
})

test('T07-03 folder names, placement and explicit removal with contents', async ({ page, baseURL }) => {
    await start(page, baseURL)
    const create = async name => {
        const input = page.getByPlaceholder('Ordnername').filter({ visible: true }).first()
        if (!await input.isVisible()) await button(page, 'Ordner erstellen').click()
        await input.fill(name)
        await button(input.locator('..'), 'Erstellen').click()
        await expect(folderRow(page, name)).toBeVisible()
    }
    const original = 'A-' + key(), updated = 'B-' + key(), empty = 'C-' + key()
    await create(empty)
    await remove(page, folderRow(page, empty), 'Ordner')
    await create(original)
    await rename(page, folderRow(page, original), updated, 'Ordner')
    await page.reload()
    await button(folderRow(page, updated), 'Ordner öffnen').click()
    await expect(page).toHaveURL(/folder_id=\d+/)
    const name = 'Ablage-' + key() + '.png'
    const { row } = await finishUpload(page, await beginUpload(page, imageFile(name)), name)
    await page.reload()
    const href = await row.getByRole('link', { name: 'Datei herunterladen' }).getAttribute('href')
    await page.goto('/files?locale=de')
    await expect(row).toHaveCount(0)
    await remove(page, folderRow(page, updated), 'Ordner')
    expect((await page.request.get(href)).status()).toBe(404)
})

test('T07-05 T07-07 isolated board and team audiences, membership removal and saved links', async ({ browser, page, baseURL }, info) => {
    const { A, B } = await setup(page, baseURL)
    const recipient = await account(browser, page, baseURL, A.memberLogin)
    const other = await account(browser, page, baseURL, B.memberLogin)
    const link = row => row.getByRole('link', { name: 'Datei herunterladen' }).getAttribute('href')
    const denied = async (tab, href) => {
        const response = await tab.request.get(href, { headers: { Accept: 'application/json' }, maxRedirects: 0 })
        expect([403, 404]).toContain(response.status())
    }
    try {
        const clubPath = '/files?locale=de&scope=club&club_id=' + A.id
        const teamPath = '/files?locale=de&scope=team&team_id=' + A.teamId
        await page.goto(clubPath)
        const secret = 'Vorstand-' + key() + '.png'
        const form = await beginUpload(page, imageFile(secret))
        await form.locator('select').last().selectOption('board')
        const restricted = await finishUpload(page, form, secret)
        expect(restricted.data.audience).toBe('board')
        const boardHref = await link(restricted.row)
        expect((await page.request.get(boardHref)).status()).toBe(200)
        expect((await recipient.goto(clubPath)).status()).toBe(200)
        await expect(recipient.getByRole('heading', { name: 'Dateimanager', exact: true }).first()).toBeAttached()
        await expect(fileRow(recipient, secret)).toHaveCount(0)
        await denied(recipient, boardHref)
        await denied(other, boardHref)
        await page.goto(teamPath)
        const digest = randomBytes(16).toString('hex')
        const name = 'Team-' + digest + '.png'
        const team = await finishUpload(page, await beginUpload(page, imageFile(name)), name)
        const href = await link(team.row)
        expect((await recipient.goto(teamPath)).status()).toBe(200)
        await expect(fileRow(recipient, name)).toBeVisible()
        await fits(recipient)
        expect(await link(fileRow(recipient, name))).toBe(href)
        expect(await (await recipient.request.get(href)).body()).toEqual(await (await page.request.get(href)).body())
        await denied(other, href)
        if (withFlutter && info.project.name === 'desktop') {
            await useApp(baseURL, digest + ':' + A.teamId, 'verify', 'files', A.memberLogin + '@airmius.test')
        }
        const status = await page.evaluate(async path => (await window.axios.delete(path)).status,
            '/api/v1/teams/' + A.teamId + '/members/' + A.memberId)
        expect([200, 204]).toContain(status)
        await denied(recipient, href)
        expect((await page.request.get(href)).status()).toBe(200)
    } finally {
        await recipient.context().close()
        await other.context().close()
    }
})
