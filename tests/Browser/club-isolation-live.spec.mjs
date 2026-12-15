import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ isolationFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })
const suffix = () => randomBytes(5).toString('hex')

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
const clubFiles = club => '/files?scope=club&club_id=' + club.id
const teamFiles = club => '/files?scope=team&team_id=' + club.teamId

async function roster(page, own, other) {
    await expect(page.locator('#team-members')).toContainText(own.player.name)
    await expect(page.locator('#team-members')).toContainText(own.coach.name)
    await expect(main(page)).not.toContainText(other.player.name)
    await expect(main(page)).not.toContainText(other.coach.name)
    await fits(page)
}

test('T34-02 T37-04 | Zwei gleichnamige Teams, Trainer und getrennte Kader', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        for (const [own, other] of [[A, B], [B, A]]) {
            const tab = await signIn(own.owner, '/teams?club_id=' + own.id)
            const toggle = button(tab, own.name + ' · Teams')
            if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
            const link = tab.getByRole('link',{name:own.team,exact:true})
            await expect(link).toHaveCount(1)
            await expect(main(tab)).toContainText(own.player.name)
            await expect(main(tab)).not.toContainText(other.player.name)
            const tabs = main(tab).getByRole('tablist').filter({has:tab.getByRole('tab',{name:/Kader/})})
            for (const index of [1,2,0]) {
                await tabs.getByRole('tab').nth(index).click()
                await expect(tabs.getByRole('tab').nth(index)).toHaveAttribute('aria-selected','true')
                await expect(main(tab)).not.toContainText(other.player.name)
            }
            await link.click()
            await expect(tab).toHaveURL(new RegExp(teamUrl(own)+'$'))
            await roster(tab,own,other)
            const rosterApi = await api(tab,'get','/api/v1'+teamUrl(own))
            expect(rosterApi.users.map(member => member.id)).toContain(own.player.id)
            expect(rosterApi.users.map(member => member.id)).not.toContain(other.player.id)
            await api(tab,'get','/api/v1'+teamUrl(other),undefined,404)
            await api(tab,'get','/api/v1/teams?club_id='+other.id,undefined,403)
            await api(tab,'get','/api/v1'+teamFiles(other),undefined,404)
            const rejected = await tab.request.get(teamUrl(other), {maxRedirects:0})
            expect(rejected.status()).toBe(403)
            await expect(main(tab)).toContainText(own.player.name)
            await tab.goBack()
            await expect(link).toBeVisible()
            await tab.goto('/teams?search='+encodeURIComponent(other.name))
            await expect(link).toHaveCount(0)
            await expect(main(tab)).not.toContainText(other.player.name)
        }
    })
})

async function searchFiles(tab,query) {
    const field = main(tab).getByRole('textbox',{name:'Dateien und Ordner durchsuchen'})
    if (!await field.isVisible()) await main(tab).locator('button:has(.la-sliders-h)').click()
    await field.fill(query)
    await tab.waitForURL(url => url.searchParams.get('search') === query,{timeout:15000})
}

const nameOf = club => 'Intern-' + club.id + '.txt'
async function upload(page, club) {
    await main(page).getByRole('button',{name:/hochladen/i}).first().click()
    const form = page.locator('form').filter({ has:page.locator('button:has(.la-paperclip)') })
    await expect(form.locator('select').first()).toHaveValue(String(club.id))
    await main(page).locator('input[type="file"]').first().setInputFiles({
        name:nameOf(club), mimeType:'text/plain', buffer:Buffer.from('Interne Liste ' + club.name),
    })
    const pending = submitted(page,'POST','/api/v1/uploads')
    await form.locator('button[type="submit"]').click()
    const response = await pending
    expect(response.status()).toBe(201)
    const file = (await response.json()).data
    await expect(main(page)).toContainText(nameOf(club))
    return file
}

test('T34-04 | Öffentliche Vereinsseite, eigenes Profil, Mitgliederverwaltung und Vereinsdokument', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        const owner = await signIn(A.owner, clubFiles(A))
        const file = await upload(owner, A)
        const download = '/files/' + file.id + '/download'
        const directory = '/vereine?search=' + encodeURIComponent(A.name)
        const publicUrl = '/vereine/' + A.id
        const profile = '/clubs/' + A.id
        const management = '/club-memberships?club_id=' + A.id + '&tab=members'
        const profileLink = root => root.locator('a[href$="' + profile + '"]')
        const openProfile = async (tab, linked) => {
            const item = main(tab).locator('article').filter({hasText:A.name})
            await expect(item).toBeVisible()
            await expect(button(item,'Mitgliedschaft anfragen')).toHaveCount(linked ? 0 : 1)
            await expect(profileLink(item)).toHaveCount(linked ? 1 : 0)
            await item.getByRole('link',{name:A.name, exact:true}).click()
            await expect(tab).toHaveURL(publicUrl)
            await expect(main(tab)).toContainText(A.team)
            await expect(main(tab)).not.toContainText(A.player.name)
            await expect(main(tab).locator('a[href*="/register"]')).toHaveCount(0)
            await fits(tab)
            await profileLink(main(tab)).click()
            await expect(tab).toHaveURL(profile)
        }

        await owner.goto(directory)
        await openProfile(owner, true)
        await expect(main(owner).locator('a[href$="' + profile + '/newsletter"]')).toBeVisible()
        await owner.goto(management)
        await expect(main(owner)).toContainText(A.player.name)
        for (const name of [/Anfragen/, /Mitglieder/]) {
            const tab = main(owner).getByRole('tab',{name})
            await tab.click()
            await expect(tab).toHaveAttribute('aria-selected','true')
        }
        await expect(main(owner)).toContainText(A.player.name)
        await expect(main(owner)).not.toContainText(B.player.name)

        const member = await signIn(A.player, directory)
        await openProfile(member, true)
        await member.locator('#member-card').getByRole('button',{name:/Mitgliedskarte anzeigen/}).click()
        await expect(member.locator('#member-card')).toContainText(A.player.name, {timeout:15000})
        await expect(main(member).locator('a[href$="/newsletter"]')).toHaveCount(0)
        expect((await member.request.get(management, {maxRedirects:0})).status()).toBe(403)
        await member.goto(clubFiles(A))
        const pending = member.waitForEvent('download')
        await main(member).locator('a[href$="' + download + '"]').first().click()
        expect(await readFile(await (await pending).path(),'utf8')).toBe('Interne Liste ' + A.name)

        const other = await signIn(B.player, directory)
        await openProfile(other, false)
        await expect(button(main(other), 'Mitgliedschaft anfragen')).toBeVisible()
        await expect(main(other)).not.toContainText(A.player.name)
        await expect(main(other).locator('#member-card, a[href$="/newsletter"]')).toHaveCount(0)
        for (const path of [management, download]) {
            expect((await other.request.get(path, {maxRedirects:0})).status()).toBe(403)
        }
        const otherOwner = await signIn(B.owner, publicUrl)
        await expect(main(otherOwner)).toContainText(A.team)
        await expect(profileLink(main(otherOwner))).toHaveCount(0)
        await expect(main(otherOwner).locator('a[href*="/register"]')).toHaveCount(0)

        // A separate guest session revisits the very same public URL after all three roles.
        const guest = await browser.newPage({baseURL, viewport:page.viewportSize()})
        try {
            await guest.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin
                ? route.continue() : route.abort())
            await guest.routeWebSocket('**/*',socket => socket.close())
            await guest.goto(publicUrl)
            await expect(main(guest)).toContainText(A.team)
            await expect(main(guest)).not.toContainText(A.player.name)
            await expect(profileLink(main(guest))).toHaveCount(0)
            await expect(main(guest).locator('a[href*="/register"]')).toBeVisible()
            for (const path of [profile, management, download]) {
                const redirect = await guest.request.get(path, {maxRedirects:0})
                expect(redirect.status()).toBe(302)
                expect(new URL(redirect.headers().location, baseURL).pathname).toBe('/login')
            }
        } finally {
            await guest.context().close()
        }
    })
})

test('T34-01 | Vereinsdateien anlegen, suchen und getrennt herunterladen', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        for (const club of [A,B]) {
            club.tab = await signIn(club.owner,clubFiles(club))
            club.file = await upload(club.tab,club)
        }
        for (const [own,other] of [[A,B],[B,A]]) {
            const tab = own.tab
            await tab.reload()
            await expect(main(tab)).toContainText(nameOf(own))
            await expect(main(tab)).not.toContainText(nameOf(other))
            await searchFiles(tab,nameOf(other))
            await expect(main(tab)).not.toContainText(nameOf(own))
            await searchFiles(tab,'Intern-')
            await expect(main(tab)).toContainText(nameOf(own))
            await expect(main(tab)).not.toContainText(nameOf(other))
            const files = await api(tab,'get','/api/v1'+clubFiles(own)+'&search=Intern-')
            expect(files.files.map(file=>file.id)).toEqual([own.file.id])
            await api(tab,'get','/api/v1'+clubFiles(other),undefined,404)
            const download = club => tab.request.get('/files/'+club.file.id+'/download',{maxRedirects:0})
            const response = await download(own)
            expect(response.status()).toBe(200)
            expect(response.headers()['cache-control']).toContain('no-store')
            expect(await response.text()).toBe('Interne Liste ' + own.name)
            expect((await download(other)).status()).toBe(403)
            await fits(tab)
        }
    })
})

test('T34-05 | Bei Vereinswechsel keine privaten Dateien des alten Bereichs unter dem neuen Namen', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, loginAs, A, B, shared}) => {
        for (const club of [A,B]) {
            const owner = await signIn(club.owner,clubFiles(club))
            club.file = await upload(owner,club)
        }
        const tab = await signIn(shared,clubFiles(A))
        await expect(main(tab)).toContainText(nameOf(A))
        const choices = main(tab).locator('select').filter({has:tab.locator('option[value="'+B.id+'"]')}).first()
        await expect(choices).toHaveValue(String(A.id))
        let resume
        const held = new Promise(resolve => { resume = resolve })
        const switched = tab.waitForRequest(req => new URL(req.url()).searchParams.get('club_id') === String(B.id))
        await tab.route('**/files?**',async route=>{
            if (new URL(route.request().url()).searchParams.get('club_id') === String(B.id)) await held
            await route.fallback()
        })
        try {
            await choices.selectOption(String(B.id))
            await switched
            await expect(main(tab)).not.toContainText(nameOf(A),{timeout:1200})
        } finally {
            resume()
        }
        await expect(main(tab)).toContainText(nameOf(B))
        await expect(main(tab)).not.toContainText(nameOf(A))
        await tab.context().setOffline(true)
        try {
            await expect(main(tab)).not.toContainText(nameOf(A))
            await expect(choices).toHaveValue(String(B.id))
        } finally {
            await tab.context().setOffline(false)
        }
        await tab.goBack()
        await expect(choices).toHaveValue(String(A.id))
        await expect(main(tab)).toContainText(nameOf(A))
        await expect(main(tab)).not.toContainText(nameOf(B))
        await fits(tab)
        await main(tab).locator('select').filter({ has:tab.locator('option[value="team"]') }).first().selectOption('team')
        const chooser = main(tab).getByRole('combobox',{name:'Team',exact:true})
        await expect(chooser).toContainText(A.name)
        await expect(chooser).toContainText(B.name)
        await chooser.selectOption(String(B.teamId))
        await expect(tab).toHaveURL(new RegExp('team_id='+B.teamId+'(?:&|$)'))
        await api(tab,'get','/api/v1'+teamFiles(B)+'&club_id='+A.id,undefined,404)
        await tab.goto(clubFiles(A))
        await expect(main(tab)).toContainText(nameOf(A))
        const csrf = (await tab.context().cookies(baseURL)).find(cookie=>cookie.name==='XSRF-TOKEN')
        await tab.goto('about:blank')
        const logout = await tab.request.post('/logout',{ headers:{'X-XSRF-TOKEN':decodeURIComponent(csrf.value)},maxRedirects:0 })
        expect([302,303]).toContain(logout.status())
        await loginAs(tab,B.player,clubFiles(B))
        await expect(main(tab)).toContainText(nameOf(B))
        await expect(main(tab)).not.toContainText(nameOf(A))
        await api(tab,'get','/api/v1'+clubFiles(A),undefined,404)
        await searchFiles(tab,nameOf(A))
        await expect(main(tab)).toContainText('Keine Treffer')
        await expect(main(tab).getByText(nameOf(A),{exact:true})).toHaveCount(0)
        await tab.context().setOffline(true)
        try {
            await tab.goBack()
            await expect(main(tab)).toContainText(nameOf(B))
            await expect(main(tab)).not.toContainText(nameOf(A))
        } finally {
            await tab.context().setOffline(false)
        }
        const forbidden = await tab.request.get(clubFiles(A),{maxRedirects:0})
        expect(forbidden.status()).toBe(404)
        await tab.goBack()
        if (tab.url() === 'about:blank') await tab.goBack()
        await expect(tab.locator('body')).not.toContainText(nameOf(A))
    })
})

test('T37-09 | Vom CSV-Import mit bestehender Rechnung zu Einladung, Kader und Mitgliedskarte', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        const path = '/club-memberships?club_id='+A.id+'&tab=members'
        const base = '/api/v1/clubs/'+A.id
        const manager = await signIn(A.owner,path)
        const email = B.player.login+'@airmius.test'
        const number = 'M-'+A.id
        const csv = 'Name;E-Mail;Eintritt;Mitgliedsnummer\nExternes Mitglied;'+email+';01.12.2026;'+number
        const current = async () => {
            const response = await manager.request.get(path, { headers:{'X-Inertia':'true','Accept':'text/html, application/xhtml+xml'} })
            expect(response.status()).toBe(200)
            return (await response.json()).props.clubs.find(c=>c.id === A.id)
        }
        await button(manager,'Importieren').first().click()
        await manager.locator('#club-member-import-file').setInputFiles({name:'Mitglieder.csv',mimeType:'text/csv',buffer:Buffer.from(csv)})
        await button(manager,'Vorschau prüfen').click()
        await expect(manager.locator('#club-member-import-preview-title')).toBeVisible()
        await button(manager,'Import starten').click()
        const record = manager.locator('article').filter({ has: manager.getByRole('heading',{name:'Externes Mitglied',exact:true}) })
        await expect(record).toContainText(number)
        const external = (await current()).external_members.find(person=>person.email===email)
        const title = 'Vereinsbeitrag '+suffix()
        const created = await api(manager,'post',base+'/external-members/'+external.id+'/invoices',{
            title,amount:'12.50',due_date:new Date(Date.now()+864000000).toISOString().slice(0,10),
        },201)
        const invoice = created.invoices.find(invoice=>invoice.club_external_member_id===external.id)
        expect(invoice).toBeTruthy()
        await button(record,'Einladung/Verknüpfung').click()
        await expect(record).toContainText('Einladung: gesendet')
        const before = await current()
        expect(before.members.some(person=>person.id===B.player.id)).toBeFalsy()
        const url = new URL(before.external_members.find(person=>person.email===email).invitation_url).pathname
        const player = await signIn(B.player,teamUrl(B))
        await api(player,'get',base+'/member-card',undefined,403)
        expect((await manager.request.get(url,{maxRedirects:0})).status()).toBe(403)
        expect((await player.goto(url)).status()).toBe(200)
        const after = await current()
        expect(after.members.filter(person=>person.id===B.player.id)).toHaveLength(1)
        expect(after.external_members.some(person=>person.email===email)).toBeFalsy()
        await api(manager,'post','/api/v1'+teamUrl(A)+'/members',{user_id:B.player.id,role:'Player'},201)
        await player.goto(teamUrl(A))
        await expect(player.locator('#team-members')).toContainText(B.player.name)
        await player.goto(teamUrl(B))
        await expect(player.locator('#team-members')).toContainText(B.player.name)
        const card = await api(player,'get',base+'/member-card')
        expect(card.member).toMatchObject({id:B.player.id,member_number:number,membership_status:'active'})
        const approved = await api(manager,'post',base+'/member-card/verify',{token:card.token.value})
        expect(approved.verified).toBe(true)
        const invoices = await api(player,'get','/api/v1/portal/invoices')
        expect(invoices.filter(row=>row.id === invoice.id)).toHaveLength(1)
        await fits(manager)
        await fits(player)
    })
})

test('T37-04 | Zusatzfunktionen für das eigene Trainerkonto und fremde Team-IDs', async ({page, browser, baseURL, isolationFixture, request}) => {
    await accounts({page, browser, baseURL, isolationFixture, request}, async ({signIn, A, B}) => {
        const coach = await signIn(A.coach,teamUrl(A))
        await roster(coach,A,B)
        const base = '/api/v1'+teamUrl(A)
        const other = '/api/v1'+teamUrl(B)
        for (const resource of ['/daily-life','/competitiveness/insights','/attendance-stats','/penalties','/season-plans']) {
            const data = await api(coach,'get',base+resource)
            expect(JSON.stringify(data)).not.toContain(B.player.name)
            if (resource === '/daily-life') expect(data.team).toMatchObject({id:A.teamId,viewer_role:'Coach'})
            const denied = await coach.evaluate(async url=>{
                const result = await window.axios.get(url, {validateStatus:()=>true})
                return {status:result.status,body:result.data}
            },other+resource)
            expect([403,404],resource).toContain(denied.status)
            expect(JSON.stringify(denied.body)).not.toContain(B.player.name)
        }
        await api(coach,'post',other+'/members',{user_id:A.player.id,role:'Player'},403)
        await main(coach).getByRole('link',{name:/Saisonplanung/}).last().click()
        await expect(coach).toHaveURL(new RegExp('/planning.*team_id='+A.teamId+'(?:&|$)'))
        await expect(main(coach)).not.toContainText(B.name)
        await coach.goBack()
        await roster(coach,A,B)
    })
})
