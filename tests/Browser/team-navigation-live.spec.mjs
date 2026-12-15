import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ isolationFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })

async function accounts({ page, browser, baseURL, isolationFixture, request }, scenario, seed = 'seed-isolation') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(isolationFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = isolationFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated22.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ISOLATION=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + isolationFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const loginAs = async (tab,{login},path) => {
        await tab.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
        const consent = button(tab,'Nur notwendige')
        await tab.locator('#email').waitFor()
        if (await consent.isVisible()) await consent.click()
        await tab.locator('#email').fill(login + '@airmius.test')
        await tab.locator('#password').evaluate((input, value) => {
            input.value = value
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }, password)
        const accepted = submitted(tab, 'POST', '/login')
        await button(tab.locator('form'), 'Anmelden').click()
        expect((await accepted).status()).toBe(302)
        await tab.waitForURL(url => url.pathname === path.split('?')[0], {timeout: 26000})
        await expect(tab.locator('main')).toBeVisible()
    }
    const signIn = async (account, path='/teams') => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await loginAs(tab,account,path)
        return tab
    }
    try {
        await scenario({ ...fixture, signIn, loginAs })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    const response = await page.evaluate(async ({ method, url, data }) => {
        const result = await window.axios({ method, url, data, validateStatus: () => true })
        return { status: result.status, data: result.data.data, errors: result.data.errors }
    }, { method, url, data })
    expect(response.status, method + ' ' + url + ' ' + JSON.stringify(response.errors)).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

const main = page => page.locator('main')

const teamUrl = club => '/teams/' + club.teamId
const teamFiles = club => '/files?scope=team&team_id=' + club.teamId

async function roster(page, own, other) {
    await expect(page.locator('#team-members')).toContainText(own.player.name)
    await expect(page.locator('#team-members')).toContainText(own.coach.name)
    await expect(main(page)).not.toContainText(other.player.name)
    await expect(main(page)).not.toContainText(other.coach.name)
    await fits(page)
}

const inClub = club => '/teams?club_id=' + club.id
const fromProfile = (tab,club) => main(tab).locator('a[href$="' + inClub(club) + '"]').filter({hasText:/^Teams$/})
const calendar = club => '/events?team_id=' + club.teamId

test('T37-04 T23-11 | Gleichnamige Teams, Tagesaktion und expliziter Rückweg', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B, shared}) => {
        const tab = await signIn(shared,teamUrl(A))
        for (const [own, other] of [[A,B],[B,A]]) {
            if (own === B) await tab.goto(teamUrl(own))
            await roster(tab,own,other)
            const back = fromProfile(tab,own)
            const daily = tab.locator('#team-today a').first()
            await expect(back).toBeVisible()
            await expect(daily).toHaveAttribute('href', new RegExp(inClub(own).replace('?','\\?')+'$'))
            await daily.click()
            await expect(tab).toHaveURL(url => url.pathname + url.search === inClub(own))
            const profile = main(tab).locator('a[href$="'+teamUrl(own)+'"]')
            await expect(profile).toBeVisible()
            await expect(main(tab)).not.toContainText(other.player.name)
            await expect(main(tab).locator('a[href$="'+teamUrl(other)+'"]')).toHaveCount(0)
            await profile.click()
            await roster(tab,own,other)
            await back.click()
            await expect(tab).toHaveURL(url => url.pathname + url.search === inClub(own))
            await expect(profile).toBeVisible()
            await fits(tab)
        }
    })
})

test('T37-04 | Teamkalender, Training, Kasse und beide Planungen je Trainer', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        for (const [own,other] of [[A,B],[B,A]]) {
            const tab = await signIn(own.coach,teamUrl(own))
            await roster(tab,own,other)
            const period = main(tab).locator('select').filter({has:tab.locator('option[value="90"]')}).first()
            const attendance = submitted(tab,'GET',teamUrl(own)+'/attendance-stats')
            await period.selectOption('30')
            expect((await attendance).status()).toBe(200)
            const fees = submitted(tab,'GET',teamUrl(own)+'/penalties')
            await tab.locator('#team-cash-box button').first().click()
            expect((await fees).status()).toBe(200)
            const daily = tab.locator('#team-today a').first()
            await expect(daily).toHaveAttribute('href',new RegExp(calendar(own).replace('?','\\?')+'$'))
            await daily.click()
            await expect(tab).toHaveURL(url => url.pathname + url.search === calendar(own))
            await expect(main(tab)).not.toContainText(other.name)
            await fits(tab)
            await tab.goBack()
            await roster(tab,own,other)
            for (const label of ['Saisonplanung','Wettkampfplanung']) {
                await main(tab).getByRole('link',{name:label}).last().click()
                await expect(tab).toHaveURL(url=>url.pathname==='/planning' &&
                    url.searchParams.get('team_id')===String(own.teamId) && url.searchParams.get('club_id')===String(own.id))
                await expect(main(tab).locator('select').first()).toHaveValue(String(own.id))
                if (label==='Saisonplanung') await expect(main(tab).locator('select').nth(1)).toHaveValue(String(own.teamId))
                await expect(main(tab)).not.toContainText(other.name)
                await fits(tab)
                await tab.goBack()
                await roster(tab,own,other)
            }
            const base = '/api/v1'+teamUrl(own)
            for (const suffix of ['/daily-life','/competitiveness/insights','/attendance-stats','/penalties','/season-plans']) {
                const data = await api(tab,'get',base+suffix)
                expect(JSON.stringify(data)).not.toContain(other.player.name)
                const denied = await tab.evaluate(async url => {
                    const result = await window.axios.get(url, {validateStatus:()=>true})
                    return {status:result.status,body:result.data}
                }, '/api/v1'+teamUrl(other)+suffix)
                expect([403,404],suffix).toContain(denied.status)
                expect(JSON.stringify(denied.body)).not.toContain(other.player.name)
            }
            await api(tab,'get','/api/v1'+teamFiles(other),undefined,404)
            await api(tab,'get','/api/v1/teams?club_id='+other.id,undefined,403)
            await tab.goto('/teams?search='+encodeURIComponent(other.name))
            await expect(main(tab)).not.toContainText(other.player.name)
            await expect(main(tab).locator('a[href$="'+teamUrl(other)+'"]')).toHaveCount(0)
            const denied = await tab.request.get(teamUrl(other), {maxRedirects:0})
            expect(denied.status()).toBe(403)
        }
    })
})

test('T37-04 | Fremde oder veraltete Teamlinks ersetzen die Auswahl nicht durch das erste Team', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        const tab = await signIn(A.coach,teamUrl(A))
        const plans = []
        tab.on('request', req => {
            if (/^\/api\/v1\/(teams\/\d+\/season-plans|clubs\/\d+\/competitions)$/.test(new URL(req.url()).pathname)) {
                plans.push(new URL(req.url()).pathname)
            }
        })
        for (const mode of ['season', 'competition']) {
            await tab.goto('/planning?tab='+mode+'&club_id='+A.id+'&team_id='+B.teamId)
            await expect(main(tab).getByRole('alert')).toContainText('Team ist in diesem Verein nicht verfügbar')
            await expect(main(tab)).not.toContainText(B.name)
            expect(plans).toEqual([])
            await fits(tab)
        }
        await main(tab).locator('select').first().selectOption(String(A.id))
        await expect(tab).toHaveURL(url => url.pathname === '/planning' && !url.searchParams.has('team_id'))
        await expect(main(tab).locator('select').first()).toHaveValue(String(A.id))
        await expect.poll(() => plans).toContain('/api/v1/clubs/'+A.id+'/competitions')
        await expect(main(tab).getByRole('alert')).toHaveCount(0)
    })
})
