import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const execFileAsync = promisify(execFile)
const credentialsPath = new URL('../../tmp/browser-qa/credentials.json', import.meta.url)

async function seed(mode, key) {
    const { stdout } = await execFileAsync(process.execPath, ['scripts/browser-qa.mjs', mode])
    const line = stdout.split(/\r?\n/).find(item => item.startsWith(`${key}=`))
    if (!line) throw new Error(`Browser QA fixture did not produce ${key}`)
    return JSON.parse(line.slice(key.length + 1))
}

async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    signIn: async ({ browser, baseURL, request }, use, testInfo) => {
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.status()).toBe(200)
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(credentialsPath, 'utf8'))
        const contexts = []
        const origin = new URL(baseURL).origin
        const project = testInfo.project.use

        try {
            await use(async (email, { secondDevice = false, recoveryCode } = {}) => {
                const mobile = secondDevice ? !project.isMobile : Boolean(project.isMobile)
                const viewport = secondDevice ? (mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 }) : project.viewport
                const context = await browser.newContext({
                    baseURL, viewport, isMobile: mobile, hasTouch: secondDevice ? mobile : Boolean(project.hasTouch),
                    locale: 'de-DE', serviceWorkers: 'block',
                })
                contexts.push(context)
                await context.route('**/*', route =>
                    new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
                await context.routeWebSocket('**/*', socket => socket.close())
                const page = await context.newPage()
                page.setDefaultTimeout(15_000)
                await page.goto('/login?locale=de', { waitUntil: 'domcontentloaded' })
                await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
                await page.locator('#email').fill(email)
                await fillSecret(page, '#password', password)
                await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
                if (recoveryCode) {
                    await expect(page).toHaveURL(/\/two-factor-challenge(?:[/?]|$)/, { timeout: 20_000 })
                    await page.getByRole('button', { name: /Wiederherstellungscode|Recovery Code/ }).click()
                    await fillSecret(page, '#recovery_code', recoveryCode)
                    await page.locator('form').getByRole('button', { name: /Anmelden|Log in/ }).click()
                }
                await expect(page).not.toHaveURL(/\/(?:login|two-factor-challenge)(?:[/?]|$)/, { timeout: 20_000 })
                if (recoveryCode) {
                    await page.goto('/user/confirm-password?locale=de')
                    await fillSecret(page, '#password', password)
                    await page.locator('form').getByRole('button', { name: /Bestätigen|Confirm/ }).click()
                    await expect(page).not.toHaveURL(/\/user\/confirm-password(?:[/?]|$)/, { timeout: 20_000 })
                }
                return page
            })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

test('Login loads its own assets without prefetching unrelated modules', async ({ page, request }) => {
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const origin = new URL(health.url()).origin
    await page.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    const background = []
    page.on('request', request => {
        if (request.headers()['sec-purpose']?.includes('prefetch')) background.push(request.url())
    })
    const response = await page.goto('/login?locale=de')
    const html = await response.text()
    await expect(page.locator('#email')).toBeVisible()
    await expect(page.locator('link[rel="prefetch"]')).toHaveCount(0)
    expect(background).toEqual([])
    expect(html).not.toContain('loadNext(JSON.parse(')
})

async function openAllGroups(page) {
    const menu = page.locator('#app-navigation')
    await expect(menu).toBeAttached()
    if (!await menu.isVisible()) await page.locator('button[aria-controls="app-navigation"]').click()
    await expect(menu).toBeInViewport()
    await menu.locator('nav button[aria-expanded="false"]').evaluateAll(buttons => buttons.forEach(button => button.click()))
    await expect(menu.locator('nav button[aria-expanded="false"]')).toHaveCount(0)
    return menu.locator('nav a')
}

for (const account of ['sportler', 'verein', 'admin', 'trainer', 'sponsor', 'elternteil', 'kind', 'sicherheit']) {
    test('T03-01 Jede sichtbare Seitenleistenaktion öffnet ihr Ziel und führt zurück für ' + account, async ({ signIn }) => {
        test.setTimeout(360_000)
        const staff = ['admin', 'sicherheit'].includes(account)
        const fixture = staff && await seed('seed-pdf-qa-moderation', 'BROWSER_QA_MODERATION')
        const page = account === 'admin'
            ? await signIn(fixture.moderator_email, { recoveryCode: fixture.recovery_code })
            : account === 'sicherheit'
                ? await signIn(fixture.limited_email, { recoveryCode: fixture.limited_code })
                : await signIn(account + '@airmius.test')
        const errors = []
        page.on('pageerror', e => errors.push(e.message))
        const start = '/settings?locale=de&tab=design'
        await page.goto(start)
        const origin = page.url()
        const entries = await (await openAllGroups(page)).evaluateAll(links =>
            links.map(link => ({ href: link.href, name: link.innerText.trim().split('\n')[0], storage: link.parentElement.tagName === 'NAV' })))
        expect(entries.length).toBeGreaterThan(5)
        const destinations = entries.filter(entry => !entry.storage).map(entry => entry.href)
        expect(new Set(destinations).size).toBe(destinations.length)
        for (const [index, { href, name }] of entries.entries()) {
            await test.step(name + ' ' + new URL(href).pathname, async () => {
                const link = (await openAllGroups(page)).nth(index)
                await expect(link).toHaveJSProperty('href', href)
                const target = new URL(href)
                await Promise.all([
                    page.waitForURL(url => url.href !== origin && url.pathname === target.pathname &&
                        [...target.searchParams].every(([key, value]) => url.searchParams.get(key) === value),
                    { waitUntil: 'domcontentloaded', timeout: 15_000 }),
                    link.click(),
                ])
                const main = page.locator('main').first()
                await expect(main).toBeVisible()
                await expect(main).toHaveText(/\S/)
                await expect(main).not.toContainText(/Du hast dafür keine Berechtigung|Server Error|Page Not Found|creator\.title/i)
                if (target.pathname === '/learning/my-courses') {
                    await expect(main.getByRole('link', { name: 'Kurs-Creator werden', exact: true })).toBeVisible()
                }
                const width = page.viewportSize().width
                if (['/vereine', '/marketplace', '/abos', '/blog', '/'].includes(target.pathname)) {
                    if (target.pathname === '/') {
                        await expect(page.locator('#nav button[aria-current="page"]')).toBeVisible()
                    } else {
                        if (width < 1024 && target.pathname === '/blog') {
                            await page.locator('[aria-controls="guest-mobile-menu"]').click()
                        } else if (width < 768 && target.pathname === '/marketplace') {
                            await page.locator('[aria-controls="guest-mobile-subnav"]').click()
                        } else if (width < 768 && target.pathname === '/abos') {
                            await page.locator('[role="navigation"] button[aria-haspopup="dialog"]').first().click()
                        }
                        await expect(page.locator('a[aria-current="page"]:visible').first()).toHaveJSProperty('href', href)
                    }
                } else {
                    if (width < 768) await expect(page.locator('#app-navigation')).toBeHidden()
                    await openAllGroups(page)
                    const current = page.locator('#app-navigation nav a[aria-current="page"]')
                    await expect(current).toHaveCount(1)
                    await expect(current).toHaveJSProperty('href', href)
                    if (width < 768) await page.keyboard.press('Escape')
                }
                await page.goBack({ waitUntil: 'domcontentloaded' })
                await expect(page).toHaveURL(origin)
                await expect(page.locator('main').first()).toContainText('Einstellungen')
                await openAllGroups(page)
                await expect(page.locator('#app-navigation nav a[aria-current="page"]')).toHaveAttribute('href', /\/settings$/)
                expect(errors).toEqual([])
            })
        }
        console.log('T03-01', account, entries.length, 'Hin- und Rückwege')
    })
}

const mutationResponse = (page, method, path) => page.waitForResponse(item =>
    item.request().method() === method && new URL(item.url()).pathname === path,
{ timeout: 30_000 })

for (const [login, clubs, moderation] of [
    ['admin', true, true],
    ['sicherheit', false, true],
    ['verein', false, false],
]) {
    test('T03-04 Administration reflects actual permissions for ' + login, async ({ signIn }) => {
        const fixture = await seed('seed-pdf-qa-moderation', 'BROWSER_QA_MODERATION')
        const page = login === 'admin'
            ? await signIn(fixture.moderator_email, { recoveryCode: fixture.recovery_code })
            : login === 'sicherheit'
                ? await signIn(fixture.limited_email, { recoveryCode: fixture.limited_code })
                : await signIn('verein@airmius.test')
        await page.goto('/feed?locale=de')
        const side = page.locator('#app-navigation')
        await expect(side).toBeAttached()
        if (page.viewportSize().width < 768) await page.locator('button[aria-controls="app-navigation"]').click()
        for (const section of await side.locator('nav button[aria-expanded]').all()) {
            if (await section.getAttribute('aria-expanded') === 'false') await section.click()
        }
        for (const [path, allowed] of [['/admin/clubs', clubs], ['/admin/moderation', moderation]]) {
            const item = side.locator('nav a[href$="' + path + '"]')
            if (allowed) await expect(item.first(), path).toBeVisible()
            else await expect(item, path).toHaveCount(0)
        }
        if (moderation) {
            await side.locator('nav a[href$="/admin/moderation"]').first().click()
            await expect(page).toHaveURL(url => url.pathname === '/admin/moderation')
            await expect(page.locator('main')).not.toContainText(/keine Berechtigung|Server Error/i)
        }
        for (const [path, allowed] of [['/admin/clubs', clubs], ['/admin/moderation', moderation]]) {
            const response = await page.goto(path, { waitUntil: 'domcontentloaded' })
            expect(response.status(), login + ' ' + path).toBe(allowed ? 200 : 403)
        }
    })
}

test('T03-09 Revoking a role while moderation is open also removes its navigation', async ({ signIn }) => {
    test.setTimeout(100000)
    const fixture = await seed('seed-pdf-qa-moderation', 'BROWSER_QA_MODERATION')
    const page = await signIn(fixture.moderator_email, { recoveryCode: fixture.recovery_code })
    await page.goto('/admin/moderation?locale=de')
    const user = await signIn(fixture.limited_email, { recoveryCode: fixture.limited_code })
    const allowed = await user.goto('/admin/moderation?locale=de')
    expect(allowed.status()).toBe(200)
    const side = user.locator('#app-navigation')
    const item = side.locator('nav a[href$="/admin/moderation"]')
    const expand = async () => {
        await expect(side).toBeAttached()
        if (user.viewportSize().width < 768) await user.locator('button[aria-controls="app-navigation"]').click()
        for (const section of await side.locator('nav button[aria-expanded]').all()) {
            if (await section.getAttribute('aria-expanded') === 'false') await section.click()
        }
    }
    await expand()
    await expect(item.first()).toBeVisible()
    const roles = await page.evaluate(async id => {
        const result = await window.axios.patch('/admin/role-assignments/' + id, {
            expected_roles: ['security_admin'], roles: ['player'],
        })
        return result.data.data.roles
    }, fixture.limited_id)
    expect(roles).toEqual(['player'])
    expect((await user.reload()).status()).toBe(403)
    await user.goto('/feed?locale=de')
    await expand()
    await expect(item).toHaveCount(0)
    expect((await user.goto('/admin/moderation')).status()).toBe(403)
})

test('T48-02 Beitrag melden, Entfernung begründen und Einspruch des Autors entscheiden', async ({ signIn }, testInfo) => {
    test.setTimeout(150_000)
    const text = `T48-02 Synthetischer Trainingsbeitrag ${randomBytes(8).toString('hex')}`
    const details = 'Synthetische Meldung für die Moderationsprüfung.'
    const reason = 'Die Moderation hat diesen synthetischen Testbeitrag entfernt.'
    const appeal = 'Bitte prüft die Entfernung des synthetischen Trainingsbeitrags erneut.'
    const outcome = 'Nach erneuter Prüfung bleibt der synthetische Beitrag entfernt.'
    const accounts = await seed('seed-pdf-qa-moderation', 'BROWSER_QA_MODERATION')
    const author = await signIn(accounts.author_email)
    const reporter = await signIn(accounts.reporter_email, { secondDevice: true })
    const moderator = await signIn(accounts.moderator_email, { recoveryCode: accounts.recovery_code })
    const feedText = page => page.getByText(text, { exact: true })

    await author.goto('/feed?locale=de')
    await author.getByRole('button', { name: /Was gibt es Neues\?/ }).click()
    await author.getByPlaceholder('Was gibt es Neues?').fill(text)
    await author.getByRole('button', { name: /Zielgruppe, Sport & Typ/ }).click()
    await author.locator('select').filter({ has: author.locator('option[value=public]') }).selectOption('public')
    await author.getByRole('button', { name: /Posten$/ }).click()
    await expect(feedText(author)).toBeVisible()

    await reporter.goto('/feed?locale=de')
    const reportedPost = reporter.locator('article').filter({ has: feedText(reporter) })
    await expect(reportedPost).toBeVisible()
    await reportedPost.getByTitle('Beitrag melden', { exact: true }).click()
    const reportForm = reporter.locator('form').filter({ hasText: 'Warum soll dieser Inhalt geprüft werden?' })
    await reportForm.locator('select').selectOption('other')
    await reportForm.getByPlaceholder('Was ist dir aufgefallen?').fill(details)
    await reportForm.getByRole('button', { name: 'Meldung senden', exact: true }).click()
    await expect(reportForm).toHaveCount(0)
    await expect(feedText(reporter)).toHaveCount(0)
    await author.reload()
    await expect(feedText(author)).toBeVisible()

    await moderator.goto('/admin/moderation?locale=de')
    const report = moderator.locator('article').filter({ has: feedText(moderator) })
    await expect(report.getByText(details, { exact: false })).toBeVisible()
    const postNumber = (await report.getByText(/^Post #\d+$/).textContent()).match(/\d+/)[0]
    const reasonField = report.locator('textarea[id^="report-reason-"]')
    await reasonField.fill(reason).catch(async (error) => {
        await testInfo.attach('Moderationskarte', { body: await report.ariaSnapshot(), contentType: 'text/plain' })
        throw error
    })
    const reportId = (await reasonField.getAttribute('id')).split('-').at(-1)
    await report.getByRole('button', { name: 'Inhalt entfernen', exact: true }).click()
    const [removal] = await Promise.all([
        mutationResponse(moderator, 'PUT', `/admin/moderation/reports/${reportId}`),
        moderator.getByRole('button', { name: 'Endgültig entfernen', exact: true }).click(),
    ])
    expect([302, 303]).toContain(removal.status())
    expect(new URL(removal.headers().location, moderator.url()).pathname).toBe('/admin/moderation')
    await expect(report.getByText(reason, { exact: true })).toBeVisible({ timeout: 15_000 })

    for (const page of [author, reporter]) {
        await page.goto(`/feed?post=${postNumber}&locale=de`)
        await expect(feedText(page)).toHaveCount(0)
    }

    await author.goto('/notifications?locale=de')
    const notice = title => author.getByRole('heading', { name: title, exact: true }).locator('../..')
        .getByRole('link', { name: 'Öffnen', exact: true })
    const decisionNotice = notice(`Moderationsentscheidung zu Beitrag #${postNumber}`)
    const decisionUrl = await decisionNotice.getAttribute('href')
    expect(decisionUrl).toMatch(/^\/reports\/\d+\/decision$/)
    expect((await reporter.request.get(decisionUrl, { maxRedirects: 0 })).status()).toBe(404)
    await decisionNotice.click()
    await expect(author.getByRole('heading', { name: `Beitrag #${postNumber}`, exact: true })).toBeVisible()
    await expect(author.getByText(reason, { exact: true })).toBeVisible()
    await expect(feedText(author)).toBeVisible()
    await author.getByLabel('Einspruch', { exact: true }).fill(appeal)
    await author.getByRole('button', { name: 'Einspruch einreichen', exact: true }).click()
    await expect(author.getByText('Einspruch in Prüfung', { exact: true })).toBeVisible()
    await author.goto(`/feed?post=${postNumber}&locale=de`)
    await expect(feedText(author)).toHaveCount(0)
    await reporter.reload()
    await expect(feedText(reporter)).toHaveCount(0)

    await moderator.reload()
    await expect(report.getByText(appeal, { exact: true })).toBeVisible()
    await expect(report.getByText(`Post #${postNumber}`, { exact: true })).toBeVisible()
    await report.locator('textarea[id^="appeal-decision-"]').fill(outcome)
    const [resolution] = await Promise.all([
        mutationResponse(moderator, 'PUT', `/admin/moderation/reports/${reportId}/appeal`),
        report.getByRole('button', { name: 'Einspruch ablehnen', exact: true }).click(),
    ])
    expect([302, 303]).toContain(resolution.status())
    expect(new URL(resolution.headers().location, moderator.url()).pathname).toBe('/admin/moderation')
    await expect(report.getByText('Einspruch abgelehnt', { exact: true })).toBeVisible({ timeout: 15_000 })
    await author.goto('/notifications?locale=de')
    const appealNotice = notice(`Einspruchsentscheidung zu Beitrag #${postNumber}`)
    await expect(appealNotice).toHaveAttribute('href', decisionUrl)
    await appealNotice.click()
    await expect(author.getByText(outcome, { exact: true })).toBeVisible()
    await expect(author.getByRole('heading', { name: `Beitrag #${postNumber}`, exact: true })).toBeVisible()
    for (const page of [author, reporter]) {
        await page.goto(`/feed?post=${postNumber}&locale=de`)
        await expect(feedText(page)).toHaveCount(0)
    }
})

test('T48-03 Familienkalender trennt zwei Kinder und entzieht Zugriff in beiden Gerätesitzungen', async ({ signIn }) => {
    test.setTimeout(150_000)
    const { guardian_email: email, guardian_name: guardianName, month, children: { A, B } } =
        await seed('seed-pdf-qa-family', 'BROWSER_QA_FAMILY')
    const first = await signIn(email)
    const second = await signIn(email, { secondDevice: true })
    const clubA = await signIn('verein@airmius.test')
    const clubB = await signIn('verein-b@airmius.test')
    const calendarPath = `/api/v1/family-calendar?month=${month}`
    const person = page => page.getByRole('combobox', { name: 'Person', exact: true })
    const event = (page, child) => page.locator('article').filter({
        has: page.getByRole('heading', { name: child.event_title, exact: true }),
    })
    const calendar = async page => {
        await page.goto('/family-calendar?locale=de')
        const monthField = page.locator('input[type=month]')
        await expect(monthField).toBeEnabled()
        if ((await monthField.inputValue()) !== month) await monthField.fill(month)
        await expect(person(page)).toBeVisible()
    }
    const responsePath = child => `/api/v1/family-calendar/events/${child.event_id}/people/${child.id}/response`
    const webPost = (page, path, body) => page.evaluate(async ({ path, body }) => {
        try {
            const response = await window.axios.post(path, body, { headers: { Accept: 'application/json' } })
            return { status: response.status, data: response.data.data }
        } catch (error) {
            return { status: error.response?.status }
        }
    }, { path, body })
    const saveRsvp = async (page, child) => {
        await event(page, child).getByRole('button', { name: /Teilnahme beantworten$/ }).click()
        const form = page.locator('form').filter({
            has: page.getByRole('heading', { name: `${child.event_title} · ${child.name}`, exact: true }),
        })
        await form.getByRole('button', { name: /Speichern$/ }).click()
        await expect(event(page, child).getByText(`${child.name} · Zusage`, { exact: true })).toBeVisible()
    }

    await calendar(first)
    await calendar(second)
    await person(first).selectOption({ label: A.name })
    await saveRsvp(first, A)
    await calendar(second)
    await expect(event(second, A).getByText(`${A.name} · Zusage`, { exact: true })).toBeVisible()
    await person(first).selectOption({ label: B.name })
    await expect(event(first, B).getByText(`${B.name} · Unbeantwortet`, { exact: true })).toBeVisible()
    await expect(event(first, A)).toHaveCount(0)
    const initialData = await first.evaluate(async (path) => {
        const { data } = await window.axios.get(path, { headers: { Accept: 'application/json' } })
        return data.data
    }, calendarPath)
    expect(initialData.children).toEqual(expect.arrayContaining([
        { id: A.id, name: A.name, club_id: A.club_id },
        { id: B.id, name: B.name, club_id: B.club_id },
    ]))
    expect(initialData.events.find(item => item.id === A.event_id).response_status).toBe('yes')
    expect(initialData.events.find(item => item.id === B.event_id).response_status).toBeNull()

    const revokePath = `/clubs/${A.club_id}/members/${A.id}/guardians/${A.relationship_id}/revoke`
    await clubA.goto(`/club-memberships?tab=members&club_id=${A.club_id}&locale=de`)
    await clubB.goto('/club-cockpit?locale=de')
    const workspaceA = JSON.parse(await clubA.locator('#app').getAttribute('data-page')).props.workspaceContext
    const workspaceB = JSON.parse(await clubB.locator('#app').getAttribute('data-page')).props.workspaceContext
    expect(workspaceA.clubs.map(club => club.name)).toEqual([A.club_name])
    expect(workspaceB.clubs.map(club => club.name)).toEqual([B.club_name])
    expect([403, 404]).toContain((await webPost(clubB, revokePath, {})).status)
    const childMember = clubA.locator('article').filter({
        has: clubA.getByRole('link', { name: A.name, exact: true }),
    })
    await childMember.getByText('Zuordnungen für Sorgeberechtigte', { exact: true }).click()
    const assignment = childMember.getByRole('listitem').filter({ hasText: guardianName })
    await expect(assignment.getByText('Aktiv', { exact: true })).toBeVisible()
    await assignment.getByRole('button', { name: 'Zuordnung widerrufen', exact: true }).click()
    const [revoked] = await Promise.all([
        mutationResponse(clubA, 'POST', revokePath),
        clubA.getByRole('dialog').getByRole('button', { name: 'Zuordnung widerrufen', exact: true }).click(),
    ])
    expect(revoked.status()).toBe(200)
    await expect(assignment.getByText('Widerrufen', { exact: true })).toBeVisible()

    for (const page of [first, second]) {
        await calendar(page)
        await expect(person(page).locator('option', { hasText: B.name })).toHaveCount(1)
        await expect(person(page).locator('option', { hasText: A.name })).toHaveCount(0)
        await expect(event(page, A)).toHaveCount(0)
        expect((await webPost(page, responsePath(A), { status: 'no' })).status).toBe(403)
        await person(page).selectOption({ label: B.name })
        await expect(event(page, B).getByText(`${B.name} · Unbeantwortet`, { exact: true })).toBeVisible()
    }
    await saveRsvp(second, B)
    await calendar(first)
    await expect(event(first, B).getByText(`${B.name} · Zusage`, { exact: true })).toBeVisible()
})
