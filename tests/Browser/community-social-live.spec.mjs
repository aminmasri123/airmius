import { randomBytes } from 'node:crypto'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'

const button = (page, name) => page.getByRole('button', { name, exact: true })
const textButton = (page, label) => page.locator('button').filter({ has: page.getByText(label, { exact: true }) })
const feed = '/feed?locale=de'
const friends = '/friends?locale=de'
const profile = user => '/users/' + user.id + '?locale=de'
const props = async page => JSON.parse(await page.locator('#app').getAttribute('data-page')).props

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
            const email = 'qa-community-' + label.toLowerCase() + '-' + tag + '@airmius.test'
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
            await page.goto('/login?redirect=' + encodeURIComponent('/feed'))
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(email)
            await page.locator('#password').evaluate((input, value) => {
                input.value = value
                input.dispatchEvent(new Event('input', { bubbles: true }))
            }, password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(textButton(page, 'Story')).toBeVisible({ timeout: 15000 })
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

const image = {
    name: 'training.png', mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
}

async function publishStory(db, author, caption) {
    await textButton(author.page, 'Story').click()
    await author.page.locator('input[type=file]').filter({ visible: false }).last().setInputFiles(image)
    await author.page.getByPlaceholder('Kurzer Text zur Story...').fill(caption)
    await button(author.page, 'Story posten').click()
    const story = () => db.prepare('SELECT * FROM stories WHERE user_id=? AND caption=?').get(author.id, caption)
    await expect.poll(story).toBeTruthy()
    await expect(textButton(author.page, 'Deine Story')).toBeVisible()
    return story()
}

async function checkMedia(page, path, status) {
    const response = await page.evaluate(async url => {
        const res = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } })
        return { status: res.status, cache: res.headers.get('cache-control'), type: res.headers.get('content-type'), size: (await res.blob()).size }
    }, path)
    expect(response.status, path).toBe(status)
    if (status === 200) {
        expect(response.cache).toContain('no-store')
        expect(response.type).toMatch(/^image\//)
        expect(response.size).toBeGreaterThan(0)
    }
}

test('T04-06 – Story veröffentlichen, ansehen, reagieren, ablaufen lassen und löschen', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 3, async (db, a, b, c) => {
        const first = await publishStory(db, a, 'Spieltag ' + a.id)
        const media = '/api/v1/stories/' + first.id + '/media'
        expect(first.media_path).toMatch(/^private-files\//)
        await b.page.reload()
        await textButton(b.page, a.name).click()
        await expect(b.page.getByText(first.caption, { exact: true })).toBeVisible()
        await expect.poll(() => b.page.locator('img').evaluateAll((images, path) => images.some(i =>
            new URL(i.src).pathname === path && i.naturalWidth === 1), media)).toBe(true)
        await b.page.getByTitle('Liebe', { exact: true }).click()
        await expect.poll(() => db.prepare('SELECT reaction FROM story_reactions WHERE story_id=? AND user_id=?').get(first.id, b.id)?.reaction).toBe('heart')
        expect(db.prepare('SELECT count(*) AS n FROM story_views WHERE story_id=? AND user_id=?').get(first.id, b.id).n).toBe(1)
        await checkMedia(b.page, media, 200)
        await a.page.reload()
        const own = (await props(a.page)).stories.find(item => item.id === first.id)
        expect(own.viewer_preview.map(user => user.id)).toContain(b.id)
        await c.page.reload()
        const data = (await props(c.page)).stories.find(item => item.id === first.id)
        expect(new URL(data.media_url).pathname).toBe(media)
        expect(data.viewer_preview).toEqual([])
        for (const key of ['views', 'media_path', 'media_thumbnail_path']) expect(data).not.toHaveProperty(key)
        await api(c.page, 'delete', '/api/v1/stories/' + first.id, 403)
        const expiry = Date.parse(data.expires_at)
        await c.page.clock.install({ time: new Date(expiry - 15000) })
        await c.page.reload()
        await textButton(c.page, a.name).click()
        await expect(c.page.getByText(first.caption, { exact: true })).toBeVisible()
        await c.page.clock.fastForward(16000)
        await expect(textButton(c.page, a.name)).toHaveCount(0)
        await expect(c.page.getByText(first.caption, { exact: true })).toHaveCount(0)
        db.prepare("UPDATE stories SET expires_at='2020-01-01 00:00:00' WHERE id=? AND user_id=?").run(first.id, a.id)
        await checkMedia(b.page, media, 404)
        await api(b.page, 'post', '/api/v1/stories/' + first.id + '/react', 403, { reaction: 'wow' })
        await b.page.goto(feed)
        await expect(textButton(b.page, a.name)).toHaveCount(0)
        await a.page.goto(feed)
        const second = await publishStory(db, a, 'Zweite Story ' + a.id)
        await textButton(a.page, 'Deine Story').click()
        await a.page.getByTitle('Story löschen').click()
        await expect.poll(() => db.prepare('SELECT id FROM stories WHERE id=?').get(second.id)).toBeUndefined()
        await checkMedia(b.page, '/api/v1/stories/' + second.id + '/media', 404)
    })
})

const tab = (page, index) => page.getByRole('tablist').getByRole('tab').nth(index)
const count = (page, index, value) => expect(tab(page, index)).toContainText(String(value))

test('T04-07 – annehmen, entfernen, ablehnen und zurückziehen mit getrennten Konten', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 4, async (db, a, b, c, d) => {
        const links = peer => db.prepare('SELECT count(*) AS n FROM friendships WHERE (user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)').get(a.id, peer.id, peer.id, a.id).n
        const pending = peer => db.prepare("SELECT count(*) AS n FROM friend_invitations WHERE sender_id=? AND recipient_id=? AND status='pending'").get(a.id, peer.id).n
        for (const peer of [b, c, d]) {
            await a.page.goto(profile(peer))
            await textButton(a.page, 'Freund').click()
            await expect.poll(() => pending(peer)).toBe(1)
            await expect(a.page.getByText('Anfrage', { exact: true })).toBeVisible()
            await a.page.reload()
            await expect(textButton(a.page, 'Freund')).toHaveCount(0)
            expect(links(peer)).toBe(0)
        }
        await a.page.goto(friends)
        await count(a.page, 2, 3)
        for (const peer of [b, c, d]) {
            await peer.page.goto(friends)
            await count(peer.page, 1, 1)
            await tab(peer.page, 1).click()
            await expect(peer.page.getByRole('tabpanel')).toContainText(a.name)
        }
        await button(b.page, 'Annehmen').click()
        await count(b.page, 0, 1)
        await count(b.page, 1, 0)
        await expect.poll(() => links(b)).toBe(2)
        expect(pending(b)).toBe(0)
        await button(c.page, 'Ablehnen').click()
        await count(c.page, 1, 0)
        expect(links(c)).toBe(0)
        await expect.poll(() => pending(c)).toBe(0)
        await a.page.reload()
        await count(a.page, 0, 1)
        await count(a.page, 2, 1)
        await tab(a.page, 2).click()
        await expect(a.page.getByRole('tabpanel')).toContainText(d.name)
        await a.page.getByRole('tabpanel').locator('button').filter({ hasText: /zurückziehen/i }).click()
        await count(a.page, 2, 0)
        await expect.poll(() => pending(d)).toBe(0)
        expect(links(d)).toBe(0)
        await d.page.reload()
        await count(d.page, 1, 0)
        await tab(a.page, 0).click()
        await a.page.getByRole('button', { name: new RegExp('Aktionen für ' + b.name) }).click()
        await a.page.locator('button').filter({ hasText: 'Freundschaft beenden' }).click()
        await button(a.page.getByRole('dialog'), 'Beenden').click()
        await count(a.page, 0, 0)
        await b.page.reload()
        await count(b.page, 0, 0)
        await expect.poll(() => links(b)).toBe(0)
    }, false)
})

function post(db, author, visibility, content, type = 'normal') {
    return db.prepare(`INSERT INTO posts (user_id, visibility, content, post_type, moderation_status, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`).run(author.id, visibility, content, type).lastInsertRowid
}

test('T04-08/09 – folgen, entfolgen, Profil melden und beide Kontaktrichtungen sperren', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        const name = 'Offenes Training ' + b.id
        const privateName = 'Privates Training ' + b.id
        const friendsName = 'Freundestreffen ' + b.id
        db.prepare("UPDATE users SET profile_visibility='private' WHERE id=? AND email=?").run(b.id, b.email)
        post(db, b, 'public', name)
        post(db, b, 'private', privateName)
        post(db, b, 'friends', friendsName)
        await publishStory(db, b, 'Gruppentag ' + b.id)
        const following = () => db.prepare('SELECT count(*) AS n FROM follows WHERE follower_id=? AND followed_id=?').get(a.id, b.id).n
        const checkFeed = async follows => {
            await a.page.goto(feed)
            await expect(a.page.getByText(name, { exact: true })).toBeVisible()
            await expect(a.page.getByText(privateName, { exact: true })).toHaveCount(0)
            await expect(a.page.getByText(friendsName, { exact: true })).toHaveCount(0)
            await expect(textButton(a.page, b.name)).toHaveCount(follows ? 1 : 0)
        }
        await checkFeed(false)
        for (const [label, expected] of [['Folgen', 1], ['Entfolgen', 0], ['Folgen', 1]]) {
            await a.page.goto(profile(b))
            await textButton(a.page, label).click()
            await expect.poll(following).toBe(expected)
            await expect(textButton(a.page, expected ? 'Entfolgen' : 'Folgen')).toBeVisible()
            await a.page.reload()
            expect((await props(a.page)).profileUser.email).toBeNull()
            await checkFeed(Boolean(expected))
        }
        await a.page.goto(profile(b))
        await button(a.page, 'Weitere Aktionen').click()
        await a.page.locator('button').filter({ hasText: /^\s*Melden\s*$/ }).click()
        const form = a.page.locator('form').filter({ hasText: 'Warum soll dieses Profil geprüft werden?' })
        const details = 'Synthetische Profilmeldung ' + b.id
        await form.locator('select').selectOption('spam')
        await form.getByPlaceholder('Details optional').fill(details)
        await button(form, 'Meldung senden').click()
        await expect(form).toHaveCount(0)
        const report = db.prepare('SELECT * FROM content_reports WHERE reporter_id=? AND reportable_id=? AND details=?').get(a.id, b.id, details)
        expect(report.reason).toBe('spam')
        expect(report.reportable_type).toBe('App\\Models\\User')
        await button(a.page, 'Weitere Aktionen').click()
        await a.page.locator('button').filter({ hasText: /^\s*Blockieren\s*$/ }).click()
        await button(a.page.getByRole('dialog'), 'Blockieren').click()
        await expect.poll(following).toBe(0)
        for (const [actor, target] of [[a, b], [b, a]]) {
            await actor.page.goto(profile(target))
            for (const label of ['Freund', 'Folgen', 'Entfolgen', 'Nachricht']) await expect(textButton(actor.page, label)).toHaveCount(0)
            await api(actor.page, 'post', '/users/' + target.id + '/follow', 403)
            await api(actor.page, 'post', '/api/v1/users/' + target.id + '/follow', 403)
            await api(actor.page, 'post', '/api/v1/chat/conversations', 403, { type: 'direct', participant_ids: [target.id] })
        }
        await checkFeed(false)
        expect(following()).toBe(0)
    }, false)
})

test('T04-10 – drei Seiten, Aktualisieren, Filter und Sprachwechsel ohne private Treffer', async ({ browser, baseURL, request }, info) => {
    await participants({ browser, baseURL, request }, info, 2, async (db, a, b) => {
        const prefix = 'QA Lauf ' + a.id + ' Nummer '
        const exposed = []
        for (let i = 1; i <= 30; i++) {
            const text = prefix + i
            post(db, a, 'public', text, i % 2 ? 'question' : 'knowledge')
            exposed.unshift(text)
        }
        const secret = 'Nur privat ' + a.id
        const friendsOnly = 'Nur für Freunde ' + a.id
        post(db, a, 'private', secret, 'question')
        post(db, a, 'friends', friendsOnly, 'question')
        await b.page.goto(feed)
        const verify = async entries => {
            const shown = b.page.getByText(new RegExp('^' + prefix + '[0-9]+$'))
            await expect(shown).toHaveText(entries)
            await expect(b.page.getByText(secret, { exact: true })).toHaveCount(0)
            await expect(b.page.getByText(friendsOnly, { exact: true })).toHaveCount(0)
        }
        const seen = new Set()
        for (let n = 1; n <= 3; n++) {
            if (n > 1) {
                const next = button(b.page, String(n))
                await next.scrollIntoViewIfNeeded()
                await next.click()
            }
            const batch = exposed.slice((n - 1) * 10, n * 10)
            await verify(batch)
            for (const text of batch) seen.add(text)
        }
        expect(seen.size).toBe(30)
        await button(b.page, '1').click()
        await verify(exposed.slice(0, 10))
        const fresh = prefix + 31
        post(db, a, 'public', fresh, 'question')
        await b.page.reload()
        await verify([fresh, ...exposed.slice(0, 9)])
        const tabs = b.page.getByRole('tablist').filter({ has: b.page.getByRole('tab', { name: /Fragen|Questions/ }) })
        await tabs.getByRole('tab', { name: /Fragen/ }).click()
        const questions = [fresh, ...exposed.filter((_, i) => i % 2 === 1)]
        await verify(questions.slice(0, 10))
        await b.page.goto('/feed?filter=questions&locale=en')
        await expect(tabs.getByRole('tab', { name: /Questions/ })).toHaveAttribute('aria-selected', 'true')
        await verify(questions.slice(0, 10))
        await tabs.getByRole('tab', { name: /Knowledge/ }).click()
        await verify(exposed.filter((_, i) => i % 2 === 0).slice(0, 10))
        await expect(b.page.locator('html')).toHaveAttribute('lang', 'en')
    }, false)
})
