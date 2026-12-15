import { execFile } from 'node:child_process'
import { readFile, realpath, writeFile } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const row = (page, text) => page.getByRole('row').filter({ hasText: text })
const item = (page, id) => page.locator('[data-notification-id="' + id + '"]')
const bell = page => page.locator('button[aria-controls="notification-popover"]')
const center = '/notifications'
const noOverflow = async page => expect(await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

async function setup({ page, browser, request, baseURL }, info, mode, action) {
    test.setTimeout(150000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', mode,
    ])
    const line = stdout.split(/\r?\n/).find(s => /^BROWSER_QA_(WORKSPACE|BILLING)=/.test(s))
    const data = JSON.parse(line.slice(line.indexOf('=') + 1))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    db.exec('PRAGMA busy_timeout = 5000')
    const sessions = []
    const { viewport, isMobile, hasTouch } = info.project.use
    const additional = async () => {
        const tab = await browser.newPage({ baseURL, viewport, isMobile, hasTouch, locale: 'de-DE', serviceWorkers: 'block' })
        sessions.push(tab)
        return tab
    }
    const signIn = async (tab, email, path = center, direct = false, returning = false) => {
        await tab.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await tab.goto(direct ? path : '/login?redirect=' + encodeURIComponent(path))
        await expect(tab).toHaveURL(/\/login/)
        await expect(tab.locator('[data-notification-id]')).toHaveCount(0)
        if (!returning) await button(tab, 'Nur notwendige').click()
        await tab.locator('#email').fill(email)
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        await button(tab.locator('form'), 'Anmelden').click()
        await expect(tab).toHaveURL(new URL(path, baseURL).href, { timeout: 20000 })
    }
    const add = (user, type, title, payload = {}, read = false) =>
        db.prepare('INSERT INTO notifications (user_id, type, data, read, created_at, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
            .run(user, type, JSON.stringify({ title, ...payload }), Number(read)).lastInsertRowid
    const person = email => db.prepare('SELECT id FROM users WHERE email = ?').get(email).id
    try {
        await action({ page, data, db, signIn, additional, add, person, baseURL })
    } finally {
        db.close()
        for (const tab of sessions) await tab.close()
    }
}

test('T06-01 T06-11 Glocke, Folgeseite, Lesestatus in zwei Sitzungen und Löschung', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-workspace', async ({ data, db, signIn, additional, add, person }) => {
        const email = data.login + '@airmius.test'
        const user = person(email)
        const older = add(user, 'system.news', 'Ältester ungelesener Hinweis')
        const chat = add(user, 'chat.message', 'Separater Chat')
        for (let i = 1; i < 20; i++) add(user, 'system.news', 'Hinweis ' + i, {}, true)
        const newest = add(user, 'system.news', 'Neuester Hinweis')
        const isRead = id => db.prepare('SELECT read FROM notifications WHERE id = ?').get(id)?.read
        await signIn(page, email)
        await expect(bell(page)).toHaveText('2')
        await bell(page).click()
        const popup = page.locator('#notification-popover')
        await expect(item(popup, newest)).toContainText('Neuester Hinweis')
        await item(popup, newest).click()
        await expect(bell(page)).toHaveText('1')
        await bell(page).click()
        await expect(item(page, newest)).toHaveClass(/opacity-75/)
        const all = page.getByRole('button', { name: /Alle.*gelesen/i }).filter({ visible: true })
        await expect(all).toBeVisible()
        await item(page, newest).getByRole('button', { name: /ungelesen/i }).click()
        await expect(bell(page)).toHaveText('2')
        const second = await additional()
        await signIn(second, email)
        await expect(bell(second)).toHaveText('2')
        await item(second, newest).getByRole('button', { name: /gelesen/i }).first().click()
        await expect(bell(second)).toHaveText('1')
        await page.reload()
        await expect(bell(page)).toHaveText('1')
        await all.click()
        await expect(bell(page)).toHaveText('')
        expect(isRead(older)).toBe(1)
        expect(isRead(chat)).toBe(0)
        await button(page, '2').click()
        await expect(item(page, older)).toBeVisible()
        await item(page, older).getByRole('button', { name: /löschen/i }).click()
        await expect(item(page, newest)).toBeVisible()
        expect(isRead(older)).toBeUndefined()
        await noOverflow(page)
    })
})

test('T06-02 T06-03 vier echte Rechnungsnachrichten öffnen dieselbe Mitgliedsrechnung', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-pdf-qa-billing', async ({ data, db, signIn, additional }) => {
        const member = await additional()
        const path = '/club-memberships?club_id=' + data.club_id + '&tab=members'
        await signIn(page, data.owner_email, path)
        const person = page.getByRole('article').filter({ hasText: data.member_email })
        await button(person, 'Rechnung').click()
        const form = person.locator('form').filter({ has: page.getByLabel('Titel', { exact: true }) })
        const title = 'T06 Jahresbeitrag'
        await form.getByLabel('Titel', { exact: true }).fill(title)
        await form.getByLabel('Betrag', { exact: true }).fill('80')
        const due = new Date(Date.now() + 86400000 * 7).toISOString().slice(0, 10)
        for (const label of ['Zeitraum von', 'Zeitraum bis', 'Fällig am']) await form.getByLabel(label, { exact: true }).fill(due)
        await button(form, 'Erstellen').click()
        await expect(row(page, title)).toContainText(/80,00\s*€/, { timeout: 12000 })
        const invoice = db.prepare('SELECT id, number FROM invoices WHERE club_id = ? AND title = ?').get(data.club_id, title)
        const billing = '/settings?invoice=club_invoice-' + invoice.id + '&tab=billing#billing-club_invoice-' + invoice.id
        const check = async (type, status, first = false) => {
            const find = () => db.prepare('SELECT id, data, read FROM notifications WHERE user_id = ? AND type = ? AND json_extract(data, \'$.invoice_id\') = ?')
                .all(data.member_id, type, invoice.id)
            await expect.poll(() => find().length).toBe(1)
            const [notification] = find()
            expect(notification.read).toBe(0)
            expect(JSON.parse(notification.data)).toMatchObject({ invoice_id: invoice.id, invoice_kind: 'club_invoice' })
            if (first) {
                await signIn(member, data.member_email)
                await bell(member).click()
                const direct = item(member.locator('#notification-popover'), notification.id)
                await expect(direct).toHaveAttribute('href', billing)
                await direct.click()
            } else {
                await member.goto(center)
                const direct = item(member, notification.id).getByRole('link')
                await expect(direct).toHaveAttribute('href', billing)
                await direct.click()
            }
            await expect(member).toHaveURL(new URL(billing, baseURL).href, { timeout: 15000 })
            await expect(row(member, title)).toHaveCount(1)
            await expect(row(member, title)).toHaveAttribute('aria-current', 'true')
            await expect(row(member, title)).toBeInViewport()
            await expect(row(member, title)).toContainText(invoice.number)
            await expect(row(member, title)).toContainText(status)
            expect(find()[0].read).toBe(1)
            await noOverflow(member)
        }
        await check('invoice.created', /80,00\s*€/, true)
        // The invoice to be opened is now older than the 30-item window.
        const insert = db.prepare(`INSERT INTO invoices
            (club_id, user_id, title, number, amount, status, due_date, created_at, updated_at)
            VALUES (?, ?, ?, ?, 1, 'paid', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`)
        for (let n = 0; n < 30; n++) {
            insert.run(data.club_id, data.member_id, 'Spätere Rechnung ' + n, 'QA-' + invoice.id + '-' + n)
        }
        await button(row(page, title), 'Mahnung').click()
        await check('invoice.reminder', /Überfällig/i)
        for (const amount of ['10', '70']) {
            await button(row(page, title), 'Zahlung erfassen').click()
            const payment = page.locator('form').filter({ has: page.locator('#club-invoice-payment-amount') })
            await payment.locator('#club-invoice-payment-method').selectOption('cash')
            if (amount === '10') {
                await payment.getByRole('checkbox').check()
                await payment.locator('#club-invoice-payment-amount').fill(amount)
            }
            await button(payment, 'Zahlung erfassen').click()
            await expect(payment).toBeHidden()
            if (amount === '10') await check('invoice.payment_received', /Restbetrag:\s*70,00\s*€/)
            else await check('invoice.paid', /Bezahlt/i)
        }
        await member.goto(center)
        await expect(member.locator('[data-notification-id]').filter({ hasText: title })).toHaveCount(1)
        await expect(member.locator('[data-notification-id]').filter({ hasText: invoice.number })).toHaveCount(3)
    })
})

test('T06-04 sieben Fachlinks mit konkreten Objekten', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-search', async ({ data, db, signIn, add, person }) => {
        const { A } = data.clubs
        const email = data.login + '@airmius.test'
        const user = person(email)
        const actor = person(A.memberLogin + '@airmius.test')
        const event = db.prepare('SELECT id FROM events WHERE title = ?').get(data.search.event).id
        const team = db.prepare('SELECT id FROM teams WHERE club_id = ?').get(A.id).id
        const course = db.prepare('SELECT id FROM learning_courses WHERE title = ?').get(data.search.course).id
        const title = 'T06 Aufgabe ' + A.name
        const task = db.prepare('INSERT INTO club_tasks (club_id, created_by, assigned_to, title, created_at, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
            .run(A.id, user, user, title).lastInsertRowid
        const chat = db.prepare("INSERT INTO conversations (type, name, owner_id, public_id, request_status, created_at, updated_at) VALUES ('group', ?, ?, ?, 'accepted', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")
            .run('Gespräch ' + A.name, user, crypto.randomUUID()).lastInsertRowid
        for (const id of [user, actor]) db.prepare('INSERT INTO conversation_users (conversation_id, user_id, role, joined_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
            .run(chat, id, id === user ? 'owner' : 'member')
        const message = 'Hallo ' + A.name
        db.prepare('INSERT INTO messages (conversation_id, sender_id, message, created_at, updated_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
            .run(chat, actor, message)
        const targets = [
            ['team.changed', { team_id: team }, '/teams/' + team, A.team],
            ['club.announcement', { club_id: A.id }, '/clubs/' + A.id, A.name],
            ['club.task.assigned', { club_id: A.id, task_id: task }, '/club-cockpit?panel=tasks&club_id=' + A.id + '&task_id=' + task, title],
            ['event.reminder', { event_id: event }, '/events/' + event, data.search.event],
            ['chat.group.created', { conversation_id: chat, url: '/chat?conversation=' + chat }, '/conversations?conversation=' + chat, message],
            ['friend.accepted', { actor_id: actor }, '/users/' + actor, A.member],
            ['learning.assignment.reviewed', { course_id: course }, '/e-learning/courses/' + course + '?course=' + course, data.search.course],
        ].map(([type, payload, path, text]) => [add(user, type, type, payload), path, text])
        await signIn(page, email)
        for (const [id, path, text] of targets) {
            await test.step(path, async () => {
                const link = item(page, id).getByRole('link')
                await expect(link).toHaveAttribute('href', path)
                await link.click()
                const target = new URL(path, baseURL)
                await expect(page).toHaveURL(url => url.pathname === target.pathname
                    && [...target.searchParams].every(([key, value]) => url.searchParams.get(key) === value), { timeout: 10000 })
                await expect(page.getByText(text, { exact: true }).filter({ visible: true }).first()).toBeVisible({ timeout: 8000 })
                await page.goto(center)
                await expect(item(page, id)).toHaveClass(/opacity-75/)
            })
        }
    })
})

async function api(page, method, path, data, statuses = [200, 201]) {
    const result = await page.evaluate(async ({ method, path, data }) => {
        const response = await window.axios({ method, url: '/api/v1' + path, data,
            headers: { Accept: 'application/json' }, validateStatus: () => true })
        return { status: response.status, body: response.data }
    }, { method, path, data })
    expect(statuses, method + ' ' + path + ' ' + JSON.stringify(result.body.errors ?? result.body.message)).toContain(result.status)
    return result.body
}

async function openProduced(tab, type, url, expected, baseURL) {
    const list = (await api(tab, 'get', '/notifications')).data
    const matches = list.filter(entry => entry.type === type)
    expect(matches, type).toHaveLength(1)
    const [entry] = matches
    expect(entry.read).toBe(false)
    await tab.goto(center)
    const link = item(tab, entry.id).getByRole('link')
    const target = new URL(url, baseURL)
    await expect(link).toBeVisible()
    const href = new URL(await link.getAttribute('href'), baseURL)
    expect(href.origin + href.pathname).toBe(target.origin + target.pathname)
    for (const [key, value] of target.searchParams) expect(href.searchParams.get(key)).toBe(value)
    await link.click()
    await expect(tab).toHaveURL(actual => actual.pathname === target.pathname
        && [...target.searchParams].every(([key, value]) => actual.searchParams.get(key) === value))
    await expect(tab.getByRole('main')).toContainText(expected, { timeout: 12000 })
    await expect.poll(async () => (await api(tab, 'get', '/notifications/' + entry.id)).data.read).toBe(true)
    if (baseURL === 'http://127.0.0.1:44917' && process.env.QA_NOTIFICATION_TARGETS === '1') {
        await writeFile(new URL('../../tmp/qa15-family/notification-' + type + '.json', import.meta.url), JSON.stringify(entry))
    }
    return entry
}

test('T06-04 T06-07 echte Aufgabenmeldung, Vereinswechsel und fremdes Konto', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-search', async ({ data, signIn, additional, person }) => {
        const { A, B } = data.clubs
        const member = await additional()
        const other = await additional()
        await signIn(page, data.login + '@airmius.test', '/club-memberships?club_id=' + A.id + '&tab=members')
        const switcher = page.getByRole('combobox', { name: /Aktiver Verein/i })
        await switcher.selectOption(String(B.id))
        await expect(switcher).toHaveValue(String(B.id))
        await signIn(member, A.memberLogin + '@airmius.test')
        await signIn(other, B.memberLogin + '@airmius.test')
        const base = '/clubs/' + A.id + '/tasks'
        const title = 'Geräte prüfen ' + A.name
        const task = (await api(page, 'post', base, {
            title, assigned_to: person(A.memberLogin + '@airmius.test'), visibility: 'shared',
        })).data
        await api(page, 'post', base, { title: title + ' später' })
        const path = '/club-cockpit?panel=tasks&club_id=' + A.id + '&task_id=' + task.id
        const entry = await openProduced(member, 'club.task.assigned', path, title, baseURL)
        const current = tab => tab.getByRole('main').locator('article[aria-current="true"]')
        await expect(current(member)).toHaveCount(1)
        await expect(current(member)).toHaveAttribute('id', 'club-task-' + task.id)
        await expect(current(member)).toBeInViewport()
        await api(member, 'post', base + '/' + task.id + '/comments', { body: 'Ich übernehme das.' })
        const reply = (await api(page, 'get', '/notifications')).data.find(n => n.type === 'club.task.comment')
        await api(other, 'get', '/notifications/' + reply.id, undefined, [404])
        await api(other, 'post', '/notifications/' + reply.id + '/read', {}, [404])
        await api(other, 'get', base, undefined, [403, 404])
        await other.goto(path)
        await expect(other.getByRole('main')).not.toContainText(title)
        await expect(other.getByRole('main')).toContainText(/Konto.*Verein/)
        await expect(current(other)).toHaveCount(0)
        await openProduced(page, 'club.task.comment', path, title, baseURL)
        await expect(current(page)).toHaveAttribute('id', 'club-task-' + task.id)
        await expect(current(page)).toContainText(A.name)
        await expect(current(page)).toContainText(B.name)
        if (info.project.use.familyFixture === 'qa15-family' && process.env.QA_NOTIFICATION_TARGETS === '1') {
            await writeFile(new URL('../../tmp/qa15-family/notification-task.json', import.meta.url), JSON.stringify({
                entry, club: await api(member, 'get', '/clubs/' + A.id), tasks: await api(member, 'get', base),
            }))
        }
        await current(page).getByRole('button', { name: 'Verein wechseln' }).click()
        await expect(page).toHaveURL(url => url.searchParams.get('club_id') === String(A.id) && !url.searchParams.has('task_id'))
        await expect(current(page)).toHaveCount(0)
        await expect(page.getByRole('main')).toContainText(title)
        await noOverflow(page)
        await page.goto('/club-cockpit?panel=tasks&club_id=' + B.id + '&task_id=' + task.id)
        await expect(page.getByRole('main')).toContainText(/Konto.*Verein/)
        await expect(page.getByRole('main')).not.toContainText(title)
        await expect(current(page)).toHaveCount(0)
    })
})

test('T06-04 echte Team-, Vereins-, Freundschafts-, Termin- und Chatmeldungen', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-search', async ({ data, db, signIn, additional, person }) => {
        const { A, B } = data.clubs
        const member = await additional()
        const email = B.secondLogin + '@airmius.test'
        const user = person(email)
        const team = db.prepare('SELECT id FROM teams WHERE club_id = ?').get(B.id).id
        const event = db.prepare('SELECT id FROM events WHERE title = ?').get(data.search.event).id
        await signIn(page, data.login + '@airmius.test')
        await signIn(member, email)
        await api(page, 'post', '/teams/' + team + '/members', { user_id: user, role: 'Player' })
        await openProduced(member, 'team.member_added', '/teams/' + team, B.team, baseURL)
        await api(page, 'put', '/clubs/' + B.id + '/members/' + user + '/role', { role: 'trainer' })
        await openProduced(member, 'club.member.role_updated', '/clubs/' + B.id, B.name, baseURL)
        await api(member, 'post', '/events/' + event + '/comments', { content: 'Bin dabei.' })
        await openProduced(page, 'event.comment', '/events/' + event, data.search.event, baseURL)
        const invitation = (await api(page, 'post', '/friends/invitations', { user_id: user })).data
        await api(member, 'post', '/friends/invitations/' + invitation.invitation_id + '/accept', {})
        await openProduced(page, 'friend.accepted', '/users/' + user, B.second, baseURL)
        const name = 'Einladung ' + A.name
        // A group can start only with contacts who already accepted an invitation.
        for (const club of [A, B]) {
            const tab = await additional()
            const email = club.memberLogin + '@airmius.test'
            await signIn(tab, email)
            const contact = (await api(page, 'post', '/friends/invitations', { user_id: person(email) })).data
            await api(tab, 'post', '/friends/invitations/' + contact.invitation_id + '/accept', {})
        }
        const chat = (await api(page, 'post', '/chat/conversations', { type: 'group', name,
            participant_ids: [A, B].map(club => person(club.memberLogin + '@airmius.test')),
        })).data
        await api(page, 'post', '/chat/conversations/' + chat.id + '/members', { participant_ids: [user] })
        const invite = (await api(member, 'get', '/chat/conversation-invitations')).data[0]
        await api(member, 'post', '/chat/conversation-invitations/' + invite.id + '/accept', {})
        await openProduced(page, 'chat.group_invite.accepted', '/conversations?conversation=' + chat.id, name, baseURL)
    })
})

test('T06-04 echte Lernmeldung nach bewerteter Abgabe', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-search', async ({ data, db, signIn, additional, person }) => {
        const member = await additional()
        const email = data.clubs.A.memberLogin + '@airmius.test'
        const course = db.prepare('SELECT id FROM learning_courses WHERE title = ?').get(data.search.course).id
        db.prepare("INSERT INTO learning_enrollments (learning_course_id, user_id, status, created_at, updated_at) VALUES (?, ?, 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)").run(course, person(email))
        await signIn(page, data.login + '@airmius.test')
        await signIn(member, email)
        const title = 'Abgabe ' + data.clubs.A.name
        const assignment = (await api(page, 'post', '/learning-studio/courses/' + course + '/assignments', {
            title, grading_mode: 'automatic', points: 10, pass_percent: 80, is_required: true,
            questions: [{ id: 'text', question: 'Vereinsfarbe?', question_type: 'short_text', correct_options: ['blau'] }],
        })).data
        const result = (await api(member, 'post', '/learning/courses/' + course + '/assignments/' + assignment.id + '/submissions',
            { assignment_revision: 1, answers: { text: 'blau' } })).data
        expect(result.status).toBe('passed')
        await openProduced(member, 'learning.assignment.graded',
            '/e-learning/courses/' + course + '?assignment=' + assignment.id + '&submission=' + result.id, title, baseURL)
    })
})

test('T06-06 T06-07 T06-08 Login, fremdes Konto, Rechteentzug und ungültige Altlinks', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-search', async ({ data, db, signIn, additional, add, person }) => {
        const { A, B } = data.clubs
        const email = data.login + '@airmius.test'
        const user = person(email)
        const account = person(A.memberLogin + '@airmius.test')
        const event = db.prepare('SELECT id FROM events WHERE title = ?').get(data.search.event).id
        const path = '/events/' + event
        const own = add(user, 'event.changed', 'Eigener Termin', { event_id: event })
        const old = add(account, 'event.changed', 'Ehemals sichtbarer Termin', { event_id: event })
        const unsafe = add(account, 'legacy.unknown', 'Ungültiger Link', { url: '//other.test/old' })
        await signIn(page, A.memberLogin + '@airmius.test')
        await expect(item(page, old)).toBeVisible()
        const token = (await page.context().cookies(baseURL)).find(cookie => cookie.name === 'XSRF-TOKEN')
        await page.goto('about:blank')
        const logout = await page.context().request.post('/logout', { headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) }, maxRedirects: 0 })
        expect([302, 303]).toContain(logout.status())
        await signIn(page, email, path, true, true)
        await expect(page.getByRole('main').getByText(data.search.event, { exact: true }).first()).toBeVisible()
        const other = await additional()
        await signIn(other, A.memberLogin + '@airmius.test')
        await expect(item(other, own)).toHaveCount(0)
        await expect(item(other, unsafe)).toContainText('Dieser Link ist nicht mehr verfügbar.')
        await expect(item(other, unsafe).getByRole('link')).toHaveCount(0)
        await expect(item(other, old)).toBeVisible()
        const denied = await other.evaluate(async id => {
            const results = []
            for (const [method, url] of [
                ['get', '/api/v1/notifications/' + id],
                ['post', '/api/v1/notifications/' + id + '/read'],
                ['delete', '/api/v1/notifications/' + id],
                ['post', '/notifications/' + id + '/unread'],
                ['delete', '/notifications/' + id],
            ]) results.push((await window.axios({ method, url, headers: { Accept: 'application/json' }, validateStatus: () => true })).status)
            return results
        }, own)
        expect(denied).toEqual([404, 404, 404, 403, 403])
        expect(db.prepare('SELECT read FROM notifications WHERE id = ?').get(own).read).toBe(0)
        db.prepare("UPDATE events SET visibility = 'private' WHERE id = ? AND user_id = ?").run(event, user)
        const forbidden = other.waitForResponse(r => new URL(r.url()).pathname === path)
        await item(other, old).getByRole('link').click()
        expect((await forbidden).status()).toBe(403)
        await expect(other.getByRole('main').locator('h1')).toContainText(/Berechtigung|Zugriff/i)
        await expect(other.getByText(data.search.event, { exact: true })).toHaveCount(0)
        await page.goto('/club-memberships?club_id=' + A.id + '&tab=members')
        await page.getByRole('combobox', { name: /Aktiver Verein/i }).selectOption(String(B.id))
        await expect(page.getByRole('combobox', { name: /Aktiver Verein/i })).toHaveValue(String(B.id))
        await page.goto(center)
        await item(page, own).getByRole('link').click()
        await expect(page.getByRole('main').getByText(data.search.event, { exact: true }).first()).toBeVisible()
    })
})

test('T06-09 Kategorien und Wochenendruhe nach erneutem Laden im Web', async ({ browser, page, request, baseURL }, info) => {
    await setup({ browser, page, request, baseURL }, info, 'seed-workspace', async ({ data, db, signIn, person }) => {
        const email = data.login + '@airmius.test'
        const id = person(email)
        await signIn(page, email, '/settings?tab=notifications')
        const quiet = page.locator('#notification-quiet-time')
        const form = page.locator('form').filter({ has: quiet })
        const channels = form.getByRole('checkbox')
        await expect(channels).toHaveCount(6)
        await channels.nth(0).check()
        await channels.nth(1).uncheck()
        await channels.nth(3).uncheck()
        await channels.nth(4).check()
        await quiet.selectOption('weekend')
        await form.locator('button[type=submit]').click()
        const saved = () => db.prepare('SELECT notification_channels, notification_quiet_time FROM users WHERE id = ?').get(id)
        await expect.poll(() => saved().notification_quiet_time).toBe('weekend')
        expect(JSON.parse(saved().notification_channels)).toMatchObject({ push: true, email: false, club: false, billing: true })
        await page.reload()
        await expect(quiet).toHaveValue('weekend')
        await expect(channels.nth(0)).toBeChecked()
        await expect(channels.nth(3)).not.toBeChecked()
        await noOverflow(page)
    })
})
