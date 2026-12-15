import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ routeFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })
const suffix = () => randomBytes(5).toString('hex')

async function accounts({ page, browser, baseURL, routeFixture, request }, scenario, seed = 'seed-routes') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(routeFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = routeFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated19.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ROUTES=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + routeFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const signIn = async login => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.setExtraHTTPHeaders({ 'X-Airmius-QA-Routes': 'local' })
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await tab.goto('/login?redirect=%2Fsport-map', { waitUntil: 'domcontentloaded' })
        await button(tab, 'Nur notwendige').click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        await expect(tab).toHaveURL(/\/sport-map(?:[/?]|$)/, { timeout: 20000 })
        return tab
    }
    try {
        await scenario({ ...fixture, signIn })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data }
    }, { method, url, data })
    expect(response.status, method + ' ' + url).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}


const main = page => page.locator('main')
const open = (page, name) => main(page).getByRole('button', { name: new RegExp(name) }).first().click()
const input = (page, name) => main(page).getByRole('textbox', { name, exact: true })
const named = (page, value) => main(page).locator('article').filter({ hasText: value })
const mapButtons = (page, name) => page.getByRole('button', { name }).filter({ visible: true })

test('T11-02 T11-03 | Route auf Karte zeichnen, neu öffnen, umbenennen und nur die Kopie löschen', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, runner, outsider }) => {
        await signIn(runner)
        await open(page, 'Route selbst planen')
        const map = main(page).getByRole('application', { name: 'Interaktive Sportkarte' })
        await expect(map).toBeVisible()
        await map.scrollIntoViewIfNeeded()
        const bounds = await map.boundingBox()
        for (const [x, y] of [[.26, .26], [.35, .71], [.65, .32], [.53, .54], [.65, .6]]) {
            await map.click({ position: { x: Math.round(bounds.width * x), y: Math.round(bounds.height * y) } })
            if (await main(page).getByPlaceholder('Breitengrad').nth(1).inputValue()) break
        }
        const latitudes = main(page).getByPlaceholder('Breitengrad')
        await expect(latitudes.nth(1)).not.toHaveValue('')
        await open(page, 'Punkt hinzufügen')
        await expect(latitudes).toHaveCount(3)
        await latitudes.last().fill('52.96')
        await main(page).getByPlaceholder('Längengrad').last().fill('5.13')
        const title = 'Laufweg ' + suffix()
        await input(page, 'Titel').fill(title)
        await expect(main(page).getByRole('combobox', { name: 'Sichtbarkeit' })).toHaveValue('private')
        const create = submitted(page, 'POST', '/sport-routes')
        await open(page, 'Route speichern')
        expect((await create).status()).toBe(302)
        await expect(named(page, title)).toBeVisible()
        const list = await api(page, 'get', '/api/v1/sport-routes')
        const route = list.find(r => r.title === title)
        expect(route.waypoints).toHaveLength(3)
        expect(route.visibility).toBe('private')
        expect(route.distance_meters).toBeGreaterThan(0)
        const path = '/sport-routes/' + route.id
        const visitor = await signIn(outsider)
        await api(visitor, 'get', '/api/v1' + path, undefined, 404)
        await api(visitor, 'post', '/api/v1' + path + '/duplicate', {}, 404)
        await page.goto('/sport-map?route_id=' + route.id)
        await expect(named(page, title)).toBeVisible()
        await named(page, title).getByRole('button', { name: /Bearbeiten/i }).click()
        const editor = main(page).locator('article form').filter({ has: page.getByRole('textbox', { name: 'Titel' }) })
        const renamed = 'Waldlauf ' + suffix()
        await editor.getByRole('textbox', { name: 'Titel' }).fill(renamed)
        const saved = submitted(page, 'PUT', path)
        await editor.getByRole('button', { name: 'Route speichern' }).click()
        expect((await saved).status()).toBe(303)
        const duplicated = submitted(page, 'POST', '/api/v1' + path + '/duplicate')
        await button(named(page, renamed), 'Duplizieren').click()
        const copy = (await (await duplicated).json()).data
        expect(copy.id).not.toBe(route.id)
        expect(copy.visibility).toBe('private')
        expect(copy.waypoints).toEqual(route.waypoints)
        expect(copy.route_geometry).toEqual(route.route_geometry)
        page.once('dialog', d => d.accept())
        const removed = submitted(page, 'DELETE', '/sport-routes/' + copy.id)
        await named(page, copy.title).getByRole('button', { name: /Löschen/i }).click()
        expect((await removed).status()).toBe(303)
        await expect(named(page, copy.title)).toHaveCount(0)
        expect(await api(page, 'get', '/api/v1' + path)).toMatchObject({
            title: renamed, route_geometry: route.route_geometry, waypoints: route.waypoints,
        })
        await fits(page)
    })
})

test('T11-06 | Teamroute nach Veranstaltungsfreigabe und Planveröffentlichung, Entzug je Quelle', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, owner, runner, outsider, teamId, planId }) => {
        await signIn(owner)
        const member = await signIn(runner)
        const foreign = await signIn(outsider)
        const route = await api(page, 'post', '/api/v1/sport-routes', {
            title: 'Routenprobe ' + suffix(), sport_type: 'running', visibility: 'private',
            waypoints: [{ latitude: 50, longitude: 9 }, { latitude: 50.001, longitude: 9 }],
        }, 201)
        const path = '/api/v1/sport-routes/' + route.id
        const plan = '/api/v1/training/plans/' + planId
        const onMap = async () => {
            await member.goto('/sport-map?route_id=' + route.id)
            await expect(named(member, route.title)).toBeVisible()
            await fits(member)
            expect((await api(member, 'get', path)).route_geometry).toEqual(route.route_geometry)
            await api(foreign, 'get', path, undefined, 404)
        }
        await api(member, 'get', path, undefined, 404)
        const event = await api(page, 'post', '/api/v1/events', {
            title: 'Waldlauf ' + suffix(), type: 'training', visibility: 'private',
            team_id: teamId, sport_route_id: route.id, start_time: new Date(Date.now() + 86400000).toISOString(),
        })
        const eventPath = '/api/v1/events/' + event.id
        const summary = (await api(member, 'get', eventPath)).sport_route
        expect(summary.id).toBe(route.id)
        expect(summary).not.toHaveProperty('waypoints')
        expect(summary).not.toHaveProperty('route_geometry')
        await onMap()
        await api(page, 'put', eventPath, {sport_route_id: null})
        await api(member, 'get', path, undefined, 404)
        const draft = await api(page, 'post', plan + '/items', {title: 'Routentest', sport_type: 'laufen', sport_route_id: route.id}, 201)
        await api(member, 'get', path, undefined, 404)
        await api(page, 'post', plan + '/publish', {})
        const visible = (await api(member, 'get', plan)).items[0].sport_route
        expect(visible.id).toBe(route.id)
        expect(visible).not.toHaveProperty('route_geometry')
        await onMap()
        await api(page, 'delete', plan + '/items/' + draft.items[0].id)
        await api(member, 'get', path, undefined, 404)
        await member.reload()
        await open(member, 'Route selbst planen')
        await expect(named(member, route.title)).toHaveCount(0)
    })
})

test('T09-11 | Signierte Web-Vorschau nur mit ausdrücklicher Annahme als App-Entwurf speichern', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({signIn, owner}) => {
        await signIn(owner)
        const post = (url, data) => page.evaluate(async ({url,data}) => {
            const response = await window.axios.post(url, data, {validateStatus: () => true})
            return {status: response.status, plan: response.data.plan, errors: response.data.errors, code: response.data.code}
        }, {url,data})
        const preview = '/training/ai/plans/preview'
        const params = {
            goal: 'Regelmäßig laufen', sport_type:'laufen', level:'beginner', phase:'base',
            weeks:1, sessions_per_week:1, allow_profile_estimate:true, async:false,
        }
        expect((await post(preview, {...params,weeks:27})).status).toBe(422)
        const result = await post(preview, params)
        expect(result).toMatchObject({status:200, plan:{title:'Lokale Vorschau',provider:'qa'}})
        const save = '/api/v1/training/ai/plans'
        const payload = {
            plan: result.plan, accepted_ai_safety:false, status:'draft', share_permission:'read',
            starts_on:new Date(Date.now()+86400000).toISOString().slice(0,10),
        }
        const refused = await post(save, payload)
        expect(refused.status).toBe(422)
        expect(refused.errors).toHaveProperty('accepted_ai_safety')
        const accepted = await post(save, {...payload, accepted_ai_safety:true})
        expect(accepted).toMatchObject({status:201,plan:{title:'Lokale Vorschau',status:'draft'}})
    })
})


test('T11-01 T11-07 | Standort ablehnen, nachholen, Sportplatz speichern, suchen und Details prüfen', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, runner, outsider }) => {
        await signIn(runner)
        await open(page, 'Sportplatz hinzufügen')
        const lat = main(page).getByRole('spinbutton', {name:'Breitengrad'})
        const lng = main(page).getByRole('spinbutton', {name:'Längengrad'})
        await page.evaluate(() => {
            window.savedGeolocation = navigator.geolocation.getCurrentPosition.bind(navigator.geolocation)
            navigator.geolocation.getCurrentPosition = (_, reject) => reject({ code: 1 })
        })
        await open(page, 'Aktuellen Standort nutzen')
        await expect(lat).toHaveValue('')
        await expect(main(page).locator('p.text-readable-red').filter({visible:true}).first()).toBeVisible()
        await page.context().setGeolocation({ latitude: 50.42, longitude: 9.18, accuracy: 10 })
        await page.context().grantPermissions(['geolocation'], { origin: new URL(baseURL).origin })
        await page.evaluate(() => { navigator.geolocation.getCurrentPosition = window.savedGeolocation })
        await open(page, 'Aktuellen Standort nutzen')
        await expect.poll(async () => Number(await lat.inputValue())).toBeCloseTo(50.42)
        await expect.poll(async () => Number(await lng.inputValue())).toBeCloseTo(9.18)
        const name = 'Testpark ' + suffix()
        await input(page, 'Name').fill(name)
        await input(page, 'Straße und Hausnummer *').fill('Testweg 3')
        await input(page, 'PLZ *').fill('12345')
        await input(page, 'Ort / Stadt *').fill('Teststadt')
        await expect(main(page).getByRole('combobox', { name: 'Sichtbarkeit' })).toHaveValue('private')
        await lat.fill('91')
        await open(page, 'Sportplatz speichern')
        expect(await lat.evaluate(el => el.validity.rangeOverflow)).toBe(true)
        await lat.fill('50.42')
        const result = submitted(page, 'POST', '/sport-places')
        await open(page, 'Sportplatz speichern')
        expect((await result).status()).toBe(302)
        await expect(named(page, name)).toBeVisible()
        const place = (await api(page,'get','/api/v1/sport-places')).find(p => p.name === name)
        expect(place).toMatchObject({ visibility:'private', status:'active' })
        const visitor = await signIn(outsider)
        await api(visitor, 'get', '/api/v1/sport-places/' + place.id, undefined, 404)
        await page.reload()
        await open(page, 'Sportplatz finden')
        const search = main(page).getByRole('searchbox')
        await search.fill('nichtvorhanden')
        await expect(named(page, name)).toHaveCount(0)
        await search.fill('tESTstadt')
        await named(page, name).locator('summary').click()
        await expect(named(page, name)).toContainText('Testweg 3, 12345, Teststadt, DE')
        await fits(page)
    })
})

test('T36-06 T34-10 | Sportverbindung nach Ausfall, Timeout und Widerruf wiederherstellen', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, runner }) => {
        await signIn(runner)
        const connect = '/settings/sport-integrations/strava/connect'
        const callback = '/settings/sport-integrations/strava/callback'
        const accounts = '/api/v1/sport-integrations/accounts/'
        const settings = '/settings?tab=integrations'
        const state = () => api(page, 'get', '/api/v1/sport-integrations')
        const article = main(page).locator('article').filter({ hasText: 'Strava' }).first()
        await page.route('**' + connect, async route => {
            const response = await route.fetch({ maxRedirects: 0 })
            const provider = new URL(response.headers().location)
            expect(provider.origin).toBe('https://www.strava.com')
            const target = new URL(callback, baseURL)
            target.searchParams.set('state', provider.searchParams.get('state'))
            target.searchParams.set('code', 'qa-local')
            await route.fulfill({ response, headers: { ...response.headers(), location: target.href } })
        })
        await page.goto(settings)
        const authorize = async () => {
            const redirected = submitted(page, 'GET', callback)
            await article.locator('a[href$="' + connect + '"]').click()
            expect((await redirected).status()).toBe(302)
            await page.waitForURL(/\/settings\?tab=integrations$/)
            await page.goto(settings)
        }
        const sync = async (scenario, status) => {
            await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Routes': 'local', 'X-Airmius-QA-Sport-Sync': scenario })
            const waiting = page.waitForResponse(r => r.url().includes(accounts) && r.url().endsWith('/sync'))
            await article.getByRole('button', { name: /Sync/i }).click()
            const response = await waiting
            expect(response.status()).toBe(status)
            const data = await response.json()
            expect(JSON.stringify(data)).not.toContain('synthetic-provider-only')
            expect(JSON.stringify(data)).not.toContain('qa-route-')
            expect(await page.content()).not.toContain('synthetic-provider-only')
            return data.data
        }
        await authorize()
        const first = await sync('normal', 200)
        await expect(main(page).getByText('Lokaler Probelauf', { exact: true }).first()).toBeVisible()
        for (const issue of ['unavailable', 'timeout']) {
            const failure = await sync(issue, 422)
            expect(failure.account.last_synced_at).toBe(first.account.last_synced_at)
            expect(failure.account.sync_summary.sync_error).toBe('temporary')
            await expect(article).toContainText('erneut versuchen')
            await page.reload()
            await expect(article).toContainText('erneut versuchen')
            await fits(page)
        }
        expect((await sync('normal', 200)).ok).toBe(true)
        await expect(article).not.toContainText('erneut versuchen')
        expect((await sync('revoked', 422)).account.status).toBe('error')
        await expect(article.getByRole('button', { name: /Sync/i })).toHaveCount(0)
        await fits(page)
        await page.setExtraHTTPHeaders({ 'X-Airmius-QA-Routes': 'local' })
        await authorize()
        expect((await sync('normal', 200)).ok).toBe(true)
        const current = await state()
        expect(current.activities.filter(row => row.title === 'Lokaler Probelauf')).toHaveLength(1)
        expect(JSON.stringify(current)).not.toContain('synthetic-provider-only')
        expect(await page.content()).not.toContain('qa-route-')
        await fits(page)
    })
})

test('T09-10 | Strava mit lokalem OAuth-Doppel verbinden, synchronisieren und neu verbinden', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, runner }) => {
        await signIn(runner)
        const connect = '/settings/sport-integrations/strava/connect'
        const callback = '/settings/sport-integrations/strava/callback'
        const accounts = '/api/v1/sport-integrations/accounts/'
        const settings = '/settings?tab=integrations'
        const state = () => api(page, 'get', '/api/v1/sport-integrations')
        const article = main(page).locator('article').filter({ hasText: 'Strava' }).first()
        await page.route('**' + connect, async route => {
            const response = await route.fetch({ maxRedirects: 0 })
            const provider = new URL(response.headers().location)
            expect(provider.origin).toBe('https://www.strava.com')
            const target = new URL(callback, baseURL)
            target.searchParams.set('state', provider.searchParams.get('state'))
            target.searchParams.set('code', 'qa-local')
            await route.fulfill({ response, headers: { ...response.headers(), location: target.href } })
        })
        await page.goto(settings)
        for (let attempt = 0; attempt < 2; attempt++) {
            const redirected = submitted(page, 'GET', callback)
            await page.locator('a[href$="' + connect + '"]').first().click()
            expect((await redirected).status()).toBe(302)
            await page.waitForURL(/\/settings\?tab=integrations$/)
            await page.goto(settings)
            const endpoint = page.waitForResponse(r => r.url().includes(accounts) && r.url().endsWith('/sync'), {timeout: 17000})
            await article.getByRole('button', {name:/Sync/i}).click()
            const sync = await endpoint
            expect(sync.status()).toBe(200)
            const url = new URL(sync.url()).pathname.replace('/sync', '')
            expect((await api(page,'post',url + '/sync', {})).ok).toBe(true)
            const current = await state()
            expect(current.activities.filter(row => row.title === 'Lokaler Probelauf')).toHaveLength(1)
            expect(JSON.stringify(current)).not.toContain('qa-route-')
            expect(await page.content()).not.toContain('qa-route-access-only')
            expect(await page.content()).not.toContain('qa-route-refresh-only')
            if (attempt === 0) {
                await button(article, 'Entfernen').click()
                await page.getByPlaceholder('Entfernen').fill('Entfernen')
                const removed = submitted(page, 'DELETE', url)
                await button(page, 'Entfernen').last().click()
                expect((await removed).status()).toBe(200)
                await expect(page.locator('a[href$="' + connect + '"]').first()).toBeVisible()
                await api(page, 'post', url + '/sync', {}, 404)
            }
        }
        await fits(page)
    })
})

test('T11-04 T11-05 | GPS bis zum Abbruch, keine Phantomstrecke nach Netz- und GPS-Verlust', async ({ page, browser, baseURL, routeFixture, request }) => {
    await accounts({ page, browser, baseURL, routeFixture, request }, async ({ signIn, runner }) => {
        await signIn(runner)
        await open(page, 'Training aufzeichnen')
        await page.evaluate(() => {
            window.cleared = []
            navigator.geolocation.watchPosition = (ok, fail) => {
                const start = Date.now()
                window.fix = (latitude, seconds) => ok({
                    coords: {latitude, longitude: 9, accuracy: 3, altitude: 100},
                    timestamp: start + seconds * 1000,
                })
                window.lose = () => fail({code: 2})
                return 4711
            }
            navigator.geolocation.clearWatch = id => window.cleared.push(id)
        })
        await mapButtons(page,/Starten|Tracking starten/i).first().click()
        await page.evaluate(() => window.fix(50, 1))
        await page.context().setOffline(true)
        await page.evaluate(() => {
            window.fix(50.0005, 15)
            window.fix(50.001, 30)
            window.lose()
            window.fix(51, 40)
        })
        await expect(page.getByText(/Aufzeichnung gestoppt/)).toBeVisible()
        expect(await page.evaluate(() => window.cleared)).toEqual([4711])
        await expect(mapButtons(page, /Pause|Weiter tracken/i)).toHaveCount(0)
        await page.context().setOffline(false)
        const saved = submitted(page, 'POST', '/sport-tracks')
        await mapButtons(page,/Speichern/i).last().click()
        expect((await saved).status()).toBe(302)
        await expect(page.getByText(/Aufzeichnung gestoppt/)).toHaveCount(0)
        const [track] = await api(page, 'get', '/api/v1/sport-tracks')
        expect(track.track_points).toHaveLength(3)
        expect(track.distance_meters).toBeCloseTo(111, 0)
        expect(track.duration_seconds).toBeGreaterThanOrEqual(29)
        expect(track.duration_seconds).toBeLessThanOrEqual(31)
        await expect(named(page, track.title)).toBeVisible()
        await mapButtons(page,/Starten|Tracking starten/i).first().click()
        await page.evaluate(() => {
            window.fix(50, 1)
            window.fix(50.001, 30)
        })
        await mapButtons(page, /Pause/).last().click()
        await page.evaluate(() => window.fix(51, 40))
        expect(await page.evaluate(() => window.cleared)).toEqual([4711, 4711])
        const second = submitted(page, 'POST', '/sport-tracks')
        await mapButtons(page, /Speichern/i).last().click()
        expect((await second).status()).toBe(302)
        const records = await api(page, 'get', '/api/v1/sport-tracks')
        expect(records).toHaveLength(2)
        const stopped = records.find(item => item.id !== track.id)
        expect(stopped.track_points).toHaveLength(2)
        expect(stopped.distance_meters).toBeCloseTo(111, 0)
        expect(stopped.duration_seconds).toBeGreaterThanOrEqual(29)
        expect(stopped.duration_seconds).toBeLessThanOrEqual(31)
        await expect(named(page, stopped.title).first()).toBeVisible()

        // No error callback during a suspended tab. A new location must start
        // a second polyline, even when the network returns before the save.
        await mapButtons(page,/Starten|Tracking starten/i).first().click()
        await page.evaluate(() => {
            window.fix(50, 1)
            window.fix(50.0005, 15)
            window.fix(50.1, 45)
            window.fix(50.1005, 55)
        })
        await expect(page.getByText(/Pausen und GPS-Lücken/).first()).toBeVisible()
        await mapButtons(page, /Pause/).last().click()
        const third = submitted(page, 'POST', '/sport-tracks')
        await mapButtons(page, /Speichern/i).last().click()
        expect((await third).status()).toBe(302)
        const afterGap = await api(page, 'get', '/api/v1/sport-tracks')
        const segmented = afterGap.find(item => item.id !== track.id && item.id !== stopped.id)
        expect(segmented.track_geometry.type).toBe('MultiLineString')
        expect(segmented.track_points[2].segment_start).toBe(true)
        expect(segmented.distance_meters).toBeCloseTo(111, 0)
        expect(segmented.track_geometry.coordinates.map(line => line.length)).toEqual([2, 2])
        await fits(page)
    })
})
