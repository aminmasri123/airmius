import { randomBytes } from 'node:crypto'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'
import { useApp, withFlutter } from './flutter-client.mjs'

const button = (page, name) => page.getByRole('button', { name, exact: true })
const input = page => page.getByPlaceholder('Nachricht schreiben...')
const bubble = (page, text) => page.locator('[title="Nachricht anklicken für Reaktionen"]').filter({ hasText: text })
const inbox = '/conversations?locale=de'
const endpoint = id => '/api/v1/chat/conversations/' + id
const thread = id => '/conversations?conversation=' + id + '&locale=de'

async function participants({ browser, request, baseURL }, testInfo, count, action, friends = true) {
    test.setTimeout(150000)
    const origin = new URL(baseURL).origin
    expect(new URL(baseURL).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const isolated = origin === 'http://127.0.0.1:44917' && testInfo.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(origin).toBe('http://127.0.0.1:43211')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    db.exec('PRAGMA busy_timeout = 5000')
    const people = []
    const { viewport, isMobile, hasTouch } = testInfo.project.use
    try {
        const tag = randomBytes(5).toString('hex')
        for (const label of ['Ada', 'Ben', 'Caro', 'Dani'].slice(0, count)) {
            const name = label + ' ' + tag
            const email = 'qa-chat-' + label.toLowerCase() + '-' + tag + '@airmius.test'
            const row = db.prepare(`INSERT INTO users (name, first_name, last_name, country, gender, email, password, email_verified_at, birth_date, direct_message_privacy, created_at, updated_at)
                SELECT ?, ?, ?, 'DE', gender, ?, password, CURRENT_TIMESTAMP, '1990-01-01', 'everyone', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM users WHERE email = 'sportler@airmius.test'`).run(name, label, tag, email)
            expect(row.changes).toBe(1)
            const id = row.lastInsertRowid
            expect(db.prepare("INSERT INTO model_has_roles (model_id, model_type, role_id) SELECT ?, ?, id FROM roles WHERE name='player' AND guard_name='web'")
                .run(id, 'App\\Models\\User').changes).toBe(1)
            if (friends && people.length) {
                const attach = db.prepare('INSERT INTO friendships (user_id, friend_id, created_at, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
                attach.run(people[0].id, id)
                attach.run(id, people[0].id)
            }
            const page = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
            people.push({ id, name, email, page })
        }
        await Promise.all(people.map(async ({ page, email }) => {
            page.setDefaultTimeout(15000)
            await page.context().route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await page.context().routeWebSocket('**/*', socket => socket.close())
            await page.goto('/login?redirect=' + encodeURIComponent('/conversations'))
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(email)
            await page.locator('#password').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(button(page, 'Neue Konversation')).toBeVisible({ timeout: 15000 })
        }))
        await action(db, ...people)
    } finally {
        db.close()
        await Promise.all(people.map(({ page }) => page.close()))
    }
}

async function api(page, method, url, status, data = undefined) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const res = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: res.status, data: res.data.data }
    }, { method, url, data })
    expect(response.status, url).toBe(status)
    return response.data
}

async function open(page, ...contacts) {
    await button(page, 'Neue Konversation').click()
    if (contacts.length > 1) await button(page, 'Gruppe').click()
    for (const contact of contacts) {
        await page.locator('button').filter({ hasText: contact.name }).click()
    }
    if (contacts.length > 1) await button(page, 'Chat starten').click()
    await expect(input(page)).toBeVisible()
}

async function send(page, text) {
    await input(page).fill(text)
    const response = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/messages')
    await button(page, 'Nachricht senden').click()
    const result = await response
    expect(result.ok()).toBe(true)
    await expect(bubble(page, text)).toHaveCount(1)
    return (await result.json()).message
}

test('T36-07 – Gesprächswechsel trennt den persönlichen Kanal und ignoriert späte Nachrichten', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 3, async (db, a, b, c) => {
        await open(b.page, a)
        const first = await send(b.page, 'Erster Chat ' + b.id)
        await open(c.page, a)
        const second = await send(c.page, 'Zweiter Chat ' + c.id)
        const channel = message => 'chat.conversation.' + message.conversation_id + '.user.' + a.id
        const { page } = a
        await page.reload()
        await expect(page.locator('a').filter({ hasText: b.name })).toBeVisible()
        // The isolated browser server forbids broadcasts. Replay callbacks here and
        // exercise real authorization and transport in tests/Integration separately.
        await page.evaluate(() => {
            const active = new Map()
            window.Echo = {
                active,
                socketId: () => undefined,
                connector: { pusher: { connection: { state: 'connected' } } },
                private(name) {
                    if (!active.has(name)) active.set(name, {
                        handlers: {},
                        subscribed(fn) { fn(); return this },
                        error() { return this },
                        listen(type, fn) { this.handlers[type] = fn; return this },
                        stopListening() { return this },
                    })
                    return active.get(name)
                },
                leave(name) { active.delete(name) },
            }
        })
        await page.locator('a').filter({ hasText: b.name }).click()
        await expect(input(page)).toBeVisible()
        const channels = () => page.evaluate(() => [...window.Echo.active.keys()].filter(k => k.startsWith('chat.conversation.')))
        await expect.poll(channels).toEqual([channel(first)])
        await page.evaluate(name => {
            window.delayedMessage = window.Echo.active.get(name).handlers['.message.sent']
        }, channel(first))
        if (info.project.use.viewport.width < 1024) await page.locator('button').filter({ has: page.locator('.la-arrow-left') }).first().click()
        await page.locator('a').filter({ hasText: c.name }).click()
        await expect.poll(channels).toEqual([channel(second)])
        const liveText = 'Neue Nachricht ' + c.id
        const oldText = 'Verspätet ' + b.id
        await page.evaluate(({ name, second, first, liveText, oldText }) => {
            window.delayedMessage({ message: { ...first, id: first.id + 1000000, message: oldText } })
            const current = window.Echo.active.get(name).handlers['.message.sent']
            const message = { ...second, id: second.id + 1000000, message: liveText }
            current({ message })
            current({ message })
        }, { name: channel(second), first, second, liveText, oldText })
        await expect(bubble(page, liveText)).toHaveCount(1)
        await expect(bubble(page, oldText)).toHaveCount(0, { timeout: 2000 })
    })
})

test('T05-01/09 – Direktchat, Netzausfall vor Versand, Wiederholen und Lesestatus', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        await open(a.page, b)
        const text = 'Trainingszeit ' + a.id
        const count = () => db.prepare('SELECT count(*) AS n FROM messages WHERE sender_id=? AND message=?').get(a.id, text).n
        await a.page.context().setOffline(true)
        await input(a.page).fill(text)
        await button(a.page, 'Nachricht senden').click()
        await expect(bubble(a.page, text).getByTitle('Nicht gesendet')).toBeAttached()
        expect(count()).toBe(0)
        await a.page.context().setOffline(false)
        await bubble(a.page, text).click()
        await a.page.locator('button').filter({ hasText: 'Erneut senden' }).click()
        await expect.poll(count).toBe(1)
        await b.page.reload()
        await b.page.locator('a').filter({ hasText: a.name }).click()
        await expect(bubble(b.page, text)).toHaveCount(1)
        const reply = 'Bestätigung ' + b.id
        await send(b.page, reply)
        await a.page.reload()
        await expect(bubble(a.page, reply)).toHaveCount(1)
        await expect(bubble(a.page, text).getByTitle(/Gelesen/)).toBeAttached()
        expect(count()).toBe(1)
    })
})

test('T05-02 – fremde Kontakte annehmen oder ablehnen und Schreibrechte prüfen', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 3, async (db, a, b, c) => {
        for (const contact of [b, c]) {
            await a.page.goto('/users/' + contact.id + '?locale=de')
            await a.page.locator('button').filter({ hasText: /^\s*Nachricht\s*$/ }).click()
            const text = 'Trainingsanfrage ' + contact.id
            const message = await send(a.page, text)
            const path = endpoint(message.conversation_id) + '/messages'
            await expect(a.page.getByText('Anfrage gesendet.', { exact: false })).toBeVisible()
            await api(a.page, 'post', path, 403, { message: 'Doppelt' })
            await contact.page.reload()
            await contact.page.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
            await contact.page.locator('a').filter({ hasText: a.name }).click()
            await expect(bubble(contact.page, text)).toHaveCount(1)
            await expect(input(contact.page)).toHaveCount(0)
            await api(contact.page, 'post', path, 403, { message: 'Vor Entscheidung' })
            if (contact === b) {
                await button(contact.page, 'Annehmen').click()
                await send(contact.page, 'Zusage ' + a.id)
                await a.page.reload()
                await expect(bubble(a.page, 'Zusage ' + a.id)).toHaveCount(1)
                await send(a.page, 'Bestätigt ' + b.id)
            } else {
                await button(contact.page, 'Ablehnen').click()
                await expect.poll(() => db.prepare('SELECT request_status FROM conversations WHERE id=?').get(message.conversation_id).request_status).toBe('declined')
                await contact.page.goto(inbox)
                await contact.page.getByRole('button', { name: /Nachrichtenanfragen/ }).click()
                await expect(contact.page.locator('a').filter({ hasText: a.name })).toHaveCount(0)
                for (const user of [a, contact]) await api(user.page, 'post', path, 403, { message: 'Nach Ablehnung' })
                expect(db.prepare('SELECT count(*) AS n FROM messages WHERE conversation_id=?').get(message.conversation_id).n).toBe(1)
            }
        }
    }, false)
})

async function lostAccess(user, id, url) {
    expect((await user.page.goto(url)).status()).toBe(404)
    await expect(input(user.page)).toHaveCount(0)
    await api(user.page, 'get', endpoint(id) + '/messages', 403)
    await api(user.page, 'post', endpoint(id) + '/messages', 403, { message: 'Nicht zugelassen' })
}

async function leave(user, last = false) {
    await button(user.page, 'Gruppe verlassen').click()
    await expect(user.page.getByRole('heading', { name: 'Gruppe verlassen?' })).toBeVisible()
    await expect(user.page.getByRole('checkbox', { name: /Gruppe direkt löschen/ })).toHaveCount(0)
    await button(user.page, last ? 'Verlassen und löschen' : 'Gruppe verlassen').last().click()
    await expect(user.page.getByRole('heading', { name: 'Gruppe verlassen?' })).toBeHidden()
}

test('T05-03/04/08 – Gruppe, Einladung, Rollenwechsel, Ausschluss und letzter Austritt', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 4, async (db, a, b, c, d) => {
        await open(a.page, b, c)
        const text = 'Privates Gruppentraining ' + a.id
        const msg = await send(a.page, text)
        const id = msg.conversation_id
        const group = () => db.prepare('SELECT * FROM conversations WHERE id=?').get(id)
        const url = '/conversations/' + group().public_id
        const members = () => db.prepare('SELECT user_id FROM conversation_users WHERE conversation_id=? ORDER BY user_id').all(id).map(row => row.user_id)
        expect(members()).toEqual([a.id, b.id, c.id])
        await b.page.goto(url)
        await expect(bubble(b.page, text)).toHaveCount(1)
        await api(b.page, 'put', endpoint(id), 403, { name: 'Unbefugt' })
        await button(a.page, 'Personen hinzufügen').click()
        await a.page.locator('button').filter({ hasText: d.name }).click()
        await button(a.page, 'Einladung senden').click()
        await expect(button(a.page, 'Einladung senden')).toBeHidden()
        await lostAccess(d, id, url)
        expect(members()).toEqual([a.id, b.id, c.id])
        await d.page.goto(inbox)
        await button(d.page, 'Annehmen').click()
        await expect.poll(members).toEqual([a.id, b.id, c.id, d.id])
        await d.page.goto(url)
        await expect(input(d.page)).toBeVisible()
        await expect(bubble(d.page, text)).toHaveCount(0)
        await send(d.page, 'Nach dem Beitritt ' + d.id)

        await a.page.goto(url)
        await button(a.page, 'Gruppenprofil').click()
        const title = 'Trainingsgruppe ' + a.id
        await a.page.getByPlaceholder('Gruppenname').fill(title)
        await a.page.locator('#group-posting-policy').selectOption('management')
        await button(a.page, 'Speichern').click()
        await expect.poll(() => group().name).toBe(title)
        await b.page.goto(url)
        await expect(b.page.getByText('Nur die Gruppenleitung kann derzeit schreiben.')).toBeVisible()
        await api(b.page, 'post', endpoint(id) + '/messages', 403, { message: 'Unbefugt' })
        await button(a.page, 'Gruppenprofil').click()
        await a.page.getByLabel('Rolle von ' + b.name + ' ändern').selectOption('owner')
        await expect.poll(() => db.prepare('SELECT role FROM conversation_users WHERE user_id=? AND conversation_id=?').get(b.id, id).role).toBe('owner')
        await button(a.page, 'Schließen').last().click()
        await leave(a)
        expect(members()).toEqual([b.id, c.id, d.id])
        expect(group().owner_id).toBe(b.id)
        await lostAccess(a, id, url)
        await b.page.goto(url)
        await expect(bubble(b.page, text)).toHaveCount(1)
        await send(b.page, 'Neue Leitung ' + b.id)
        await button(b.page, 'Gruppenprofil').click()
        await b.page.getByLabel('Rolle von ' + c.name + ' ändern').locator('..').getByRole('button', { name: 'Entfernen' }).click()
        await expect.poll(members).toEqual([b.id, d.id])
        await lostAccess(c, id, url)
        await d.page.goto(url)
        await leave(d)
        expect(members()).toEqual([b.id])
        await b.page.goto(url)
        await expect(bubble(b.page, text)).toHaveCount(1)
        await leave(b, true)
        expect(group()).toBeUndefined()
        expect(members()).toEqual([])
        expect(db.prepare('SELECT count(*) AS n FROM messages WHERE conversation_id=?').get(id).n).toBe(0)
    })
})

test('T05-05/06 – Anhang, private Vorschau, Reaktion, Ausblenden und Löschen', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 3, async (db, a, b, outsider) => {
        await open(a.page, b)
        const unsent = 'Veraltete Zeit ' + a.id
        const original = await send(a.page, unsent)
        await bubble(a.page, unsent).click()
        await a.page.locator('button').filter({ hasText: 'Für alle löschen' }).click()
        await expect(bubble(a.page, unsent)).toHaveCount(0)
        expect(db.prepare('SELECT count(*) AS n FROM messages WHERE id=? AND deleted_at IS NULL').get(original.id).n).toBe(0)
        const text = 'Trainingsplan ' + a.id
        const image = {
            name: 'training.png', mimeType: 'image/png',
            buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
        }
        await a.page.locator('input[type=file]').last().setInputFiles(image)
        const sent = await send(a.page, text)
        const file = sent.attachments[0].file
        const preview = '/files/' + file.id + '/preview'
        const download = '/files/' + file.id + '/download'
        await b.page.goto(thread(sent.conversation_id))
        await expect(bubble(b.page, unsent)).toHaveCount(0)
        await bubble(b.page, text).getByRole('button', { name: /training.*ansehen/ }).click()
        await expect.poll(() => b.page.locator('img').evaluateAll((images, path) => images.some(i =>
            new URL(i.src).pathname === path && !new URL(i.src).search && i.naturalWidth === 1), preview)).toBe(true)
        await button(b.page, 'Schließen').last().click()
        const response = await b.page.request.get(download)
        expect(response.status()).toBe(200)
        // GD optimizes PNG uploads to WebP. The full preview and download must serve the same stored image.
        const stored = await response.body()
        const fullPreview = await b.page.request.get(preview)
        expect(fullPreview.status()).toBe(200)
        expect(await fullPreview.body()).toEqual(stored)
        expect(response.headers()['content-type']).toBe(file.type)
        expect(response.headers()['cache-control']).toContain('no-store')
        if (file.type === 'image/webp') {
            expect(stored.subarray(0, 4).toString()).toBe('RIFF')
            expect(stored.subarray(8, 12).toString()).toBe('WEBP')
            expect(response.headers()['content-disposition']).toContain('training.webp')
        } else {
            expect(file.type).toBe('image/png')
            expect(stored).toEqual(image.buffer)
        }
        for (const url of [preview, download]) {
            expect((await outsider.page.request.get(url, { headers: { Accept: 'application/json' } })).status()).toBe(403)
        }
        await bubble(b.page, text).getByText(text, { exact: true }).click()
        await b.page.getByTitle('Herz', { exact: true }).click()
        await expect.poll(() => db.prepare('SELECT reaction FROM message_reactions WHERE message_id=? AND user_id=?').get(sent.id, b.id)?.reaction).toBe('heart')
        await a.page.reload()
        await bubble(a.page, text).getByText(text, { exact: true }).click()
        await expect(a.page.getByTitle('Herz', { exact: true })).toContainText('1')
        await expect(a.page.locator('button').filter({ hasText: 'Für alle löschen' })).toHaveCount(0)
        await bubble(b.page, text).getByText(text, { exact: true }).click()
        await b.page.locator('button').filter({ hasText: 'Nur für mich ausblenden' }).click()
        await expect(bubble(b.page, text)).toHaveCount(0)
        await b.page.reload()
        await expect(bubble(b.page, text)).toHaveCount(0)
        expect((await b.page.request.get(download, { headers: { Accept: 'application/json' } })).status()).toBe(403)
        await a.page.reload()
        await expect(bubble(a.page, text)).toHaveCount(1)
        expect((await a.page.request.get(download)).status()).toBe(200)
    })
})

test('T05-09 – Antwort nach erfolgreichem Speichern verloren, einmaliger Empfang', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        await open(a.page, b)
        const text = 'Balltraining ' + a.id
        const rows = () => db.prepare('SELECT id, conversation_id FROM messages WHERE sender_id=? AND message=?').all(a.id, text)
        await a.page.route('**/messages', async route => {
            const response = await route.fetch()
            expect(response.status()).toBe(200)
            await route.abort('connectionreset')
        }, { times: 1 })
        await input(a.page).fill(text)
        await button(a.page, 'Nachricht senden').click()
        await expect.poll(() => rows().length).toBe(1)
        const first = rows()[0]
        const failed = bubble(a.page, text).filter({ has: a.page.getByTitle('Nicht gesendet') })
        await expect(failed).toBeVisible()
        await failed.click()
        const retry = a.page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/messages')
        await a.page.locator('button').filter({ hasText: 'Erneut senden' }).click()
        expect((await retry).status()).toBe(200)
        expect(rows()).toEqual([first])
        await a.page.reload()
        await expect(bubble(a.page, text)).toHaveCount(1)
        await b.page.goto(thread(first.conversation_id))
        await expect(bubble(b.page, text)).toHaveCount(1)
    })
})

test('T05-10 – eigenen Chat löschen, wieder öffnen, blockieren und freigeben', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        await open(a.page, b)
        const old = 'Hallenschlüssel ' + a.id
        const msg = await send(a.page, old)
        const id = msg.conversation_id
        const url = '/conversations/' + db.prepare('SELECT public_id FROM conversations WHERE id=?').get(id).public_id
        await b.page.goto(url)
        await expect(bubble(b.page, old)).toHaveCount(1)
        await button(a.page, 'Chat & Privatsphäre').click()
        await button(a.page, 'Chat für mich löschen').click()
        await expect(input(a.page)).toHaveCount(0)
        await a.page.goto(inbox)
        await expect(a.page.locator('a').filter({ hasText: b.name })).toHaveCount(0)
        expect((await a.page.goto(url)).status()).toBe(404)
        await api(a.page, 'get', '/api/v1/chat/messages/' + msg.id, 404)
        await b.page.reload()
        await expect(bubble(b.page, old)).toHaveCount(1)
        const current = 'Trainingsort ' + b.id
        await send(b.page, current)
        await a.page.goto(inbox)
        await a.page.locator('a').filter({ hasText: b.name }).click()
        await expect(bubble(a.page, current)).toHaveCount(1)
        await expect(bubble(a.page, old)).toHaveCount(0)
        await api(a.page, 'get', '/api/v1/chat/messages/' + msg.id, 404)
        await api(a.page, 'delete', endpoint(id) + '/delete-for-me', 200)
        expect((await a.page.goto(url)).status()).toBe(404)
        const latest = 'Spielplatz ' + b.id
        await api(b.page, 'post', endpoint(id) + '/messages', 201, { message: latest })
        await a.page.goto(url)
        await expect(bubble(a.page, latest)).toHaveCount(1)
        await expect(bubble(a.page, current)).toHaveCount(0)
        await b.page.reload()
        for (const text of [old, current, latest]) await expect(bubble(b.page, text)).toHaveCount(1)

        const pending = db.prepare("INSERT INTO friend_invitations (sender_id, recipient_id, status, created_at, updated_at) VALUES (?, ?, 'pending', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)").run(b.id, a.id)
        const block = () => db.prepare('SELECT count(*) AS n FROM user_blocks WHERE user_id=? AND blocked_user_id=?').get(a.id, b.id).n
        await button(a.page, 'Chat & Privatsphäre').click()
        await button(a.page, 'Person blockieren').click()
        await expect.poll(block).toBe(1)
        expect(db.prepare('SELECT count(*) AS n FROM friendships WHERE (user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)').get(a.id, b.id, b.id, a.id).n).toBe(0)
        expect(db.prepare('SELECT status FROM friend_invitations WHERE id=?').get(pending.lastInsertRowid).status).toBe('declined')
        for (const user of [a, b]) {
            expect((await api(user.page, 'get', endpoint(id), 200)).can_send_messages).toBe(false)
            await api(user.page, 'post', endpoint(id) + '/messages', 403, { message: 'Gesperrt' })
            await api(user.page, 'post', '/messages', 403, { conversation_id: id, message: 'Gesperrt' })
            await user.page.reload()
            await expect(input(user.page)).toHaveCount(0)
            await expect(user.page.getByText('Du kannst dieser Person derzeit keine Nachrichten senden.')).toBeVisible()
        }
        db.prepare("UPDATE users SET direct_message_privacy='friends' WHERE id=? AND email=?").run(a.id, a.email)
        await button(a.page, 'Chat & Privatsphäre').click()
        await button(a.page, 'Blockierung aufheben').click()
        await expect.poll(block).toBe(0)
        expect((await api(a.page, 'get', endpoint(id), 200)).can_send_messages).toBe(true)
        expect((await api(b.page, 'get', endpoint(id), 200)).can_send_messages).toBe(false)
        await api(b.page, 'post', endpoint(id) + '/messages', 403, { message: 'Nur Freunde' })
        await b.page.reload()
        await expect(input(b.page)).toHaveCount(0)
        await send(a.page, 'Freigegeben ' + b.id)
    })
})

test('T05-08 Flutter leaves with two others and later deletes the last membership', async ({ browser, baseURL, request }, info) => {
    test.skip(!withFlutter, 'Requires the isolated Flutter client')
    await participants({ browser, baseURL, request }, info, 3, async (db, a, b, c) => {
        await open(a.page, b, c)
        const key = randomBytes(16).toString('hex')
        const text = 'Gruppe ' + key.slice(0, 8)
        const id = (await send(a.page, text)).conversation_id
        const url = '/conversations/' + db.prepare('SELECT public_id FROM conversations WHERE id=?').get(id).public_id
        const count = table => db.prepare('SELECT count(*) AS n FROM ' + table + ' WHERE conversation_id=?').get(id).n
        await useApp(baseURL, key + ':' + id, 'start', 'chat_lifecycle', c.email)
        await lostAccess(c, id, url)
        expect(count('conversation_users')).toBe(2)
        expect(count('messages')).toBeGreaterThan(0)
        await b.page.goto(url)
        await expect(bubble(b.page, text)).toHaveCount(1)
        await leave(b)
        expect(count('conversation_users')).toBe(1)
        await useApp(baseURL, key + ':' + id, 'verify', 'chat_lifecycle', a.email)
        expect(db.prepare('SELECT id FROM conversations WHERE id=?').get(id)).toBeUndefined()
        expect(count('conversation_users')).toBe(0)
        expect(count('messages')).toBe(0)
        expect((await a.page.goto(url)).status()).toBe(404)
    })
})

test('T05-01 T05-10 Flutter answers, removes a chat locally and sees only the new section', async ({ browser, baseURL, request }, info) => {
    test.skip(!withFlutter, 'Requires the isolated Flutter client')
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        await open(a.page, b)
        const key = randomBytes(16).toString('hex')
        const old = 'Vorher ' + key.slice(0, 8)
        const reply = 'Antwort ' + key.slice(0, 8)
        const next = 'Danach ' + key.slice(0, 8)
        const sent = await send(a.page, old)
        const id = sent.conversation_id
        const url = '/conversations/' + db.prepare('SELECT public_id FROM conversations WHERE id=?').get(id).public_id
        await useApp(baseURL, key + ':' + id, 'start', 'chat_lifecycle', b.email)
        await a.page.goto(url)
        await expect(bubble(a.page, old).getByTitle(/Gelesen/)).toBeAttached()
        await expect(bubble(a.page, reply)).toHaveCount(1)
        expect((await b.page.goto(url)).status()).toBe(404)
        await api(b.page, 'get', '/api/v1/chat/messages/' + sent.id, 404)
        await send(a.page, next)
        await b.page.goto(url)
        await expect(bubble(b.page, next)).toHaveCount(1)
        for (const hidden of [old, reply]) await expect(bubble(b.page, hidden)).toHaveCount(0)
        await useApp(baseURL, key + ':' + id, 'verify', 'chat_lifecycle', b.email)
        await a.page.reload()
        for (const visible of [old, reply, next]) await expect(bubble(a.page, visible)).toHaveCount(1)
    })
})
