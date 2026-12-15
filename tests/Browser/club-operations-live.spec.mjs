import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ operationsFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })
const suffix = () => randomBytes(5).toString('hex')

async function accounts({ page, browser, baseURL, operationsFixture, request }, scenario, seed = 'seed-operations') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(operationsFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = operationsFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated21.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_OPERATIONS=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + operationsFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const signIn = async ({ login }, path='/clubs/'+fixture.A.id) => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await tab.goto('/login?redirect=' + encodeURIComponent(path), { waitUntil: 'domcontentloaded' })
        await button(tab, 'Nur notwendige').click()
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
        return { status: result.status, data: result.data.data, errors: result.data.errors }
    }, { method, url, data })
    expect(response.status, method + ' ' + url + ' ' + JSON.stringify(response.errors)).toBe(expected)
    return response.data
}

async function fits(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1)
}

const main = page => page.locator('main')

async function openNavigationItem(page, group, label, path) {
    const opener = button(page, 'Navigation öffnen')
    if (await opener.isVisible()) await opener.click()
    const navigation = page.getByRole('complementary', { name: 'Hauptnavigation' })
    const toggle = button(navigation, group)
    await expect(toggle).toBeVisible()
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await navigation.getByRole('link', { name: label, exact: true }).click()
    await page.waitForURL(url => url.pathname === path)
    await expect(page.getByRole('main')).toHaveCount(1)
}

const endpoint = club => '/api/v1/clubs/' + club.id
const heading = (page, name) => page.getByRole('heading', { name, exact: true })
const section = (page, name) => heading(page, name).locator('xpath=ancestor::section[1]')
const clickAndRead = async (page, target, method, url, expected = 200) => {
    const pending = submitted(page, method, url)
    await target.click()
    const result = await pending
    expect(result.status(), method + ' ' + url).toBe(expected)
    return (await result.json()).data
}

const inventory = club => '/club-inventory?club_id=' + club.id
const inventoryApi = club => endpoint(club) + '/inventory'
const day = delta => new Date(Date.now()+delta*86400000).toISOString().slice(0,10)
const itemCard = (page, name) => main(page).locator('article').filter({ hasText:name }).first()
async function createItem(page, club, { name, approval = false, hall = false }) {
    if (hall) await page.getByRole('tab',{name:/Ressourcen/}).click()
    await page.locator('#inventory-name').fill(name)
    await page.locator('#inventory-location').fill('Lager Nord')
    const form = page.locator('form').filter({has:page.locator('#inventory-name')})
    const toggles = form.locator('input[type="checkbox"]')
    await toggles.first().check()
    if (approval) await toggles.nth(1).check()
    const result = await clickAndRead(page, button(form,'Speichern'),'POST',inventoryApi(club),201)
    await expect(itemCard(page,name)).toBeVisible()
    return result
}

test('T27-01 T27-03 T27-04 | Inventar ändern, signierte Codes rotieren, Bestandsbewegungen und Schäden', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn, owner, member, A, B}) => {
        const page = await signIn(owner,inventory(A))
        const base = inventoryApi(A)
        const name = 'Trainingsball'
        const item = await createItem(page,A,{name})
        const url = base+'/'+item.id
        const card = itemCard(page,name)
        await button(card,'Bearbeiten').click()
        await page.locator('#inventory-location').fill('Halle 2')
        await page.locator('#inventory-quantity').fill('4')
        const updated = await clickAndRead(page,button(page,'Speichern'),'PUT',url)
        expect(updated.quantity_available).toBe(4)
        await page.reload()
        await expect(card).toContainText('Halle 2')
        const peer = await signIn(member,inventory(A))
        const scan = (qr_token,status=200) => api(peer,'post',base+'/scan',{qr_token},status)
        expect((await scan(item.qr_payload)).id).toBe(item.id)
        await button(card,'QR-Code').click()
        page.on('dialog',dialog=>dialog.accept())
        const next = await clickAndRead(page,button(page,'Neu ausstellen'),'POST',url+'/qr/reissue')
        await scan(item.qr_payload,404)
        expect((await scan(next.qr_payload)).id).toBe(item.id)
        await clickAndRead(page,button(page,'Widerrufen'),'POST',url+'/qr/revoke')
        await scan(next.qr_payload,410)
        const movement = quantity => ({type:'consumption', quantity, reason:'Verbrauch'})
        await api(peer,'post',url+'/movements',movement(1),403)
        await api(page,'post',url+'/movements',movement(5),422)
        const posted = await api(page,'post',url+'/movements',movement(1),201)
        expect(posted.item.quantity_total).toBe(3)
        const damage = await api(page,'post',url+'/damage-reports',{
            title:'Naht beschädigt', severity:'minor', booking_impact:'warning',
        },201)
        const state = await api(page,'get',base)
        expect(state.items[0].quantity_available).toBe(3)
        expect(state.items[0].movements[0]).toMatchObject({ type:'consumption', quantity_before:4, quantity_delta:-1, quantity_after:3 })
        expect(state.maintenance.some(row => row.id === damage.id && row.type === 'damage')).toBe(true)
        expect((await api(page,'get',inventoryApi(B))).items).toHaveLength(0)
        await fits(peer)
        await fits(page)
    })
})

test('T27-02 | Antrag freigeben, Rückgabe melden und getrennt bestätigen', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn, owner, member, A}) => {
        const page = await signIn(owner,inventory(A))
        const base = inventoryApi(A)
        const name = 'Vereinsschläger'
        const item = await createItem(page,A,{name,approval:true})
        const peer = await signIn(member,inventory(A))
        await button(itemCard(peer,name),'Ausleihe anfragen').click()
        await peer.locator('#loan-notes').fill('Für das Jugendtraining')
        const loan = await clickAndRead(peer,button(peer,'Ausleihe anfragen'),'POST',base+'/'+item.id+'/checkout',201)
        expect(loan).toMatchObject({status:'pending',borrower_id:member.id})
        const path = base+'/loans/'+loan.id
        await api(peer,'post',path+'/approve',{},403)
        await page.goto(inventory(A)+'&tab=loans')
        await clickAndRead(page,button(page,'Freigeben'),'POST',path+'/approve')
        const check = () => api(page,'get',base)
        expect((await check()).items[0].quantity_available).toBe(0)
        await peer.goto(inventory(A)+'&tab=loans')
        const returned = await clickAndRead(peer,button(peer,'Rückgabe buchen'),'POST',path+'/return')
        expect(returned.status).toBe('return_pending')
        expect((await check()).items[0].quantity_available).toBe(0)
        await page.reload()
        await clickAndRead(page,page.getByRole('button',{name:/Rückgabe bestätigen/}),'POST',path+'/return')
        const result = await check()
        expect(result.items[0].quantity_available).toBe(1)
        expect(result.loans[0]).toMatchObject({status:'returned',responsible_user_id:null})
        await fits(page)
        await fits(peer)
    })
})

test.describe('Hallenbelegung in Ortszeit', () => {
    test.use({ timezoneId:'Europe/Paris' })
    test('T27-05 T27-06 | Halle buchen, Konflikt und Wartung prüfen und wieder freigeben', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn, owner, member, A}) => {
        const page = await signIn(owner,inventory(A))
        const base = inventoryApi(A)
        const name = 'Sporthalle'
        const item = await createItem(page,A,{name,hall:true})
        const url = base+'/'+item.id
        const localDay = (new Date().getFullYear()+1)+'-02-02'
        await button(itemCard(page,name),'Zeitraum buchen').click()
        const form = page.locator('form').filter({has:page.locator('input[type=datetime-local]')}).first()
        await form.locator('input[type=datetime-local]').nth(0).fill(localDay+'T10:00')
        await form.locator('input[type=datetime-local]').nth(1).fill(localDay+'T11:00')
        await form.getByLabel('Zweck').fill('Training')
        const loan = await clickAndRead(page,button(form,'Verbindlich buchen'),'POST',url+'/checkout',201)
        expect(new Date(loan.starts_at).toISOString()).toBe(localDay+'T09:00:00.000Z')
        await page.goto(inventory(A)+'&tab=loans')
        await expect(itemCard(page,name)).toContainText('10:00')
        await expect(itemCard(page,name)).toContainText('11:00')
        const peer = await signIn(member,inventory(A)+'&tab=resources')
        const booking = (start,end) => ({quantity:1,starts_at:localDay+'T'+start+':00Z',due_at:localDay+'T'+end+':00Z'})
        await api(peer,'post',url+'/checkout',booking('09','10'),422)
        await api(peer,'post',url+'/checkout',{quantity:1},422)
        const slot = booking('10','11')
        const maintenance = await api(page,'post',url+'/maintenance',{
            title:'Bodenpflege',blocks_resource:true,starts_at:slot.starts_at,ends_at:slot.due_at,
        },201)
        await api(peer,'post',url+'/checkout',slot,422)
        const path = base+'/maintenance/'+maintenance.id
        await api(page,'put',path,{status:'in_progress'})
        await api(peer,'post',url+'/checkout',slot,422)
        await page.goto(inventory(A)+'&tab=maintenance')
        await clickAndRead(page,button(page,'Als erledigt markieren'),'PUT',path)
        const available = await api(peer,'post',url+'/checkout',slot,201)
        expect(available.borrower_id).toBe(member.id)
        await fits(page)
        await fits(peer)
    })
    })
})

test('T27-07 | Beschaffung von der getrennten Freigabe über Teillieferung zum Inventar', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn,owner,deputy,A,B}) => {
        const page = await signIn(owner,inventory(A))
        const peer = await signIn(deputy,inventory(A))
        const base = endpoint(A)+'/procurements'
        const product = {name:'Trainingskegel',sku:'KEGEL',quantity_requested:5,unit_price_cents:450}
        const request = () => api(page,'post',base,{title:'Trainingsbedarf',supplier:'QA Sports',status:'submitted',items:[product]},201)
        const rejected = await request()
        expect((await api(peer,'put',base+'/'+rejected.id+'/approval',{status:'rejected'})).status).toBe('rejected')
        const doc = await request()
        expect(doc.estimated_total_cents).toBe(2250)
        const path = base+'/'+doc.id
        await api(page,'put',path+'/approval',{status:'approved'},422)
        await api(peer,'put',path+'/approval',{status:'approved'})
        const ordered = await api(page,'post',path+'/order',{})
        expect(ordered.ordered_total_cents).toBe(2250)
        const receive = (quantity,status=200) => api(page,'post',path+'/receipts',{
            received_on:day(0),reference:'L-'+quantity,
            items:[{id:ordered.items[0].id,quantity_received:quantity}],
        },status)
        expect((await receive(2)).received_total_cents).toBe(900)
        await receive(4,422)
        const delivered = await receive(3)
        expect(delivered).toMatchObject({status:'received',received_total_cents:2250})
        await page.reload()
        await expect(itemCard(page,product.name)).toBeVisible()
        const stock = await api(page,'get',inventoryApi(A))
        expect(stock.items[0].quantity_available).toBe(5)
        expect((await api(page,'get',inventoryApi(B))).items).toHaveLength(0)
        await fits(page)
    })
})

test('T27-08 T27-10 | Profilfreigabe widerrufen und Arbeitsstunden im Beitragsjahr bestätigen', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn,member,owner,A}) => {
        const page = await signIn(member)
        const peer = await signIn(owner)
        const path = endpoint(A)
        const profile = path+'/volunteer-profile'
        const open = async label => {
            const loaded = submitted(page,'GET',profile)
            await button(page,label).click()
            await loaded
            return page.getByRole('dialog',{name:'Ehrenamtsprofil'})
        }
        const form = await open('Als Ehrenamt eintragen')
        await form.locator('textarea').first().fill('Samstagvormittag')
        await form.locator('textarea').nth(1).fill('Aufbau')
        await form.locator('select').selectOption('club_managers')
        await form.locator('input[type=checkbox]').first().check()
        await clickAndRead(page,button(form,'Ehrenamtsprofil speichern'),'PUT',profile)
        const other = path+'/members/'+member.id+'/volunteer-profile'
        expect((await api(peer,'get',other)).skills).toEqual(['Aufbau'])
        await open('Ehrenamtsprofil bearbeiten')
        await form.locator('textarea').nth(1).fill('Verpflegung')
        await form.locator('select').selectOption('private')
        await clickAndRead(page,button(form,'Ehrenamtsprofil speichern'),'PUT',profile)
        await api(peer,'get',other,undefined,403)
        const period = await api(peer,'post',path+'/year-periods',{type:'contribution',name:'Beitragsjahr',starts_on:day(-90),ends_on:day(90)},201)
        const requirement = path+'/service-hour-requirements'
        const rule = await api(peer,'post',requirement,{period_id:period.id,role_definition_id:A.roleId,required_minutes:600,replacement_rate_cents:1500},201)
        const records = path+'/service-hour-records'
        const entry = {period_id:period.id,user_id:member.id,served_on:day(-1),minutes:240,title:'Aufbau'}
        const record = await api(peer,'post',records,entry,201)
        const url = records+'/'+record.id
        await api(peer,'post',url+'/confirm',{},422)
        await api(page,'post',url+'/member-response',{decision:'accepted'})
        await api(peer,'post',url+'/confirm',{})
        await api(peer,'post',url+'/corrections',{minutes_delta:-30,reason:'Pause'},201)
        await api(peer,'post',path+'/service-hour-exemptions',{period_id:period.id,user_id:member.id,minutes:120,reason:'Befreiung'},201)
        const summary = await api(peer,'get',path+'/service-hours?period_id='+period.id)
        expect(summary.members.find(row=>row.user_id===member.id)).toMatchObject({credited_minutes:330,remaining_minutes:270})
        await api(peer,'post',requirement+'/'+rule.id+'/lock',{})
        await api(peer,'post',records,entry,422)
        await fits(page)
    })
})

test('T27-09 T27-14 | Einsatz im Familienkalender, Warteliste, Tausch und Vertretung', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn,owner,member,deputy,alternate,A}) => {
        const path = '/club-staff-scheduling?club_id='+A.id
        const base = endpoint(A)+'/staff-scheduling'
        const page = await signIn(owner,path)
        await page.getByRole('button',{name:/Einsatz anlegen/}).click()
        const form = page.locator('form').filter({has:page.getByLabel('Name des Einsatzes')})
        const role = 'Einlass '+suffix()
        await form.getByLabel('Name des Einsatzes').fill(role)
        await form.getByLabel('Beginn').fill(day(3)+'T14:00')
        await form.getByLabel('Ende',{exact:true}).fill(day(3)+'T16:00')
        await form.getByLabel('Kapazität').fill('1')
        const duty = await clickAndRead(page,button(form,'Einsatz speichern'),'POST',base+'/assignments',201)
        const slot = base+'/assignments/'+duty.id
        const first = await signIn(member,path)
        const signup = await clickAndRead(first,button(first,'Anmelden'),'POST',slot+'/signup')
        expect(signup.user_id).toBe(member.id)
        const second = await signIn(alternate,path)
        const waiting = await api(second,'post',slot+'/signup',{},201)
        expect(waiting.status).toBe('waitlisted')
        const month = day(3).slice(0,7)
        const calendar = async tab => (await api(tab,'get','/api/v1/family-calendar?month='+month)).services.map(r=>r.id)
        expect(await calendar(first)).toContain(duty.id)
        expect(await calendar(second)).not.toContain(duty.id)
        const checkCalendar = async () => {
            const picker = main(first).getByLabel('Monat', { exact: true })
            await picker.fill(month)
            const shift = main(first).getByRole('link', { name: role, exact: true })
            await expect(shift).toBeVisible()
            const url = new URL(await shift.getAttribute('href'), first.url())
            expect(url.searchParams.get('shift_id')).toBe(String(duty.id))
            expect(url.searchParams.get('club_id')).toBe(String(A.id))
        }
        await openNavigationItem(first, 'Verein & Team', 'Familienkalender', '/family-calendar')
        await checkCalendar()
        await first.reload()
        await checkCalendar()
        const released = await api(first,'post',slot+'/release',{})
        expect(released.promoted_assignment.user_id).toBe(alternate.id)
        expect(await calendar(first)).not.toContain(duty.id)
        expect(await calendar(second)).toContain(duty.id)
        const third = await signIn(deputy,path)
        const swap = await api(page,'post',slot+'/swap',{target_user_id:deputy.id},201)
        await api(page,'post',slot+'/substitute',{substitute_user_id:member.id},409)
        const respond = (tab,id) => api(tab,'post',base+'/change-requests/'+id+'/respond',{decision:'accept'})
        expect((await respond(third,swap.id)).assignment.user_id).toBe(deputy.id)
        const substitute = await api(page,'post',slot+'/substitute',{substitute_user_id:member.id},201)
        expect((await respond(first,substitute.id)).assignment.substitute_user_id).toBe(member.id)
        await fits(page)
        await fits(first)
    })
})

test('T27-11 T27-12 T45-04 | Sitzung beschließen und sichtbare Vorgänge am Jahresübergang prüfen', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn,owner,member,foreign,A,B}) => {
        const page = await signIn(owner)
        const base = endpoint(A)
        const periods = base+'/year-periods'
        const create = (name,starts_on,ends_on)=>api(page,'post',periods,{type:'sport',name,starts_on,ends_on},201)
        const first = await create('Vorrunde','2028-01-01','2028-06-30')
        const second = await create('Rückrunde','2028-07-01','2028-12-31')
        const task = await api(page,'post',base+'/tasks',{title:'Übergabe',visibility:'club',due_at:first.ends_on},201)
        expect(task.sport_year_period_id).toBe(first.id)
        const meetings = base+'/governance/meetings'
        const title = 'Saisonplanung'
        const meeting = await api(page,'post',meetings,{
            type:'board',status:'held',participant_scope:'custom',club_year_period_id:second.id,
            scheduled_at:second.starts_on+'T12:00:00Z',title,notes:'Tagesordnung bestätigt',
            recipients:[{user_id:member.id,attendance_eligible:true,voting_eligible:true,delivery_status:'delivered',delivered_at:day(-1)+'T10:00:00Z'}],
        },201)
        expect(meeting.recipients[0].delivery_status).toBe('delivered')
        const url = meetings+'/'+meeting.id
        const decision = await api(page,'post',url+'/decisions',{
            type:'motion',voting_mode:'named',title:'Sommercamp',majority_rule:'simple',
        },201)
        const ballot = url+'/decisions/'+decision.id
        await page.reload()
        const open = async tab => {
            const panel = tab.locator('section[aria-label="Sitzungen und Beschlüsse"]')
            await panel.getByRole('button',{name:/Saisonplanung/}).click()
            await expect(panel).toContainText('Tagesordnung bestätigt')
            return panel
        }
        const manager = await open(page)
        const peer = await signIn(member)
        const agenda = await open(peer)
        await button(agenda,'Ja').click()
        await clickAndRead(peer,button(peer,'Stimme abgeben'),'POST',ballot+'/vote')
        await expect(agenda).toContainText('Ihre Stimme wurde abgegeben.')
        await button(manager,'Abstimmung abschließen').click()
        const closed = await clickAndRead(page,button(page,'Abschließen'),'POST',ballot+'/close')
        expect(closed.result).toMatchObject({votes_cast:1,outcome:'accepted'})
        await expect(manager).toContainText('Angenommen')
        await api(peer,'post',ballot+'/vote',{recipient_id:meeting.recipients[0].id,choice:'no'},422)
        const outsider = await signIn(foreign, '/clubs/'+B.id)
        await api(outsider,'get',meetings,undefined,403)
        const area = section(page,'Vereinsjahre')
        for (const [period,tasks,meetingsCount] of [[first,1,0],[second,0,1]]) {
            const card = area.locator('article').filter({hasText:period.name})
            const result = await clickAndRead(page,button(card,'Auswerten'),'GET',periods+'/report')
            expect(result.summary.tasks.total_count).toBe(tasks)
            expect(result.summary.meetings.total_count).toBe(meetingsCount)
            await expect(area.getByText('Sichtbare Aufgaben',{exact:true}).first()).toBeVisible()
            await expect(area.getByText('Sichtbare Sitzungen',{exact:true}).first()).toBeVisible()
            await button(area,'Schließen').first().click()
        }
        await fits(page)
        await fits(peer)
    })
})

test('T27-13 T27-14 | Lokale Nachholung und gespeicherter Wettkampf- und Saisonplan', async ({ page, browser, baseURL, operationsFixture, request }) => {
    await accounts({ page, browser, baseURL, operationsFixture, request }, async ({signIn,owner,A,B}) => {
        const base = endpoint(A)
        const page = await signIn(owner,'/club-work-automation?club_id='+A.id)
        const form = page.locator('form').filter({has:page.locator('select[multiple]')}).first()
        await form.locator('input[maxlength="160"]').fill('Aufbau planen')
        await form.locator('textarea').fill('Übungsnachricht')
        await form.locator('input[type=datetime-local]').fill(day(7)+'T10:00')
        await form.locator('select[multiple]').selectOption(['members.manage'])
        const jobs = base+'/work-automation-jobs'
        const created = await clickAndRead(page,form.locator('button[type="submit"]'),'POST',jobs,202)
        expect(created.status).toBe('scheduled')
        await page.reload()
        const row = main(page).locator('li').filter({hasText:'Übergabedienst'}).first()
        await expect(row).toContainText('Fehlgeschlagen')
        page.on('dialog',dialog=>dialog.accept())
        const retry = jobs+'/'+A.failedJob+'/retry'
        const result = await clickAndRead(page,button(row,'Wiederholen'),'POST',retry)
        expect(result).toMatchObject({status:'completed',attempts:2,result:{stored_notifications:2,skipped_notifications:0}})
        await expect(row).toContainText('Abgeschlossen')
        await expect(button(row,'Wiederholen')).toHaveCount(0)
        const title = 'Saisonauftakt '+suffix()
        await api(page,'post',endpoint(B)+'/competitions',{name:title,status:'open',starts_on:day(10),ends_on:day(11)},201)
        const period = await api(page,'post',endpoint(B)+'/year-periods',{type:'sport',name:'Frühjahr',starts_on:day(3),ends_on:day(90)},201)
        const team = B.teams[0]
        const plan = 'Vorbereitung '+suffix()
        await api(page,'post','/api/v1/teams/'+team.id+'/season-plans',{
            name:plan,sport_year_period_id:period.id,status:'draft',goals:'Ausdauer',
            phases:[{name:'Aufbau',starts_on:day(3),ends_on:day(32),goal:'Lauftraining'}],event_ids:[],
        },201)
        const checkPlan = async () => {
            const club = main(page).getByRole('combobox', { name: 'Verein', exact: true })
            await club.selectOption(String(B.id))
            await expect(club).toHaveValue(String(B.id))
            await button(main(page), 'Wettkampfplanung').click()
            await main(page).getByRole('navigation', { name: 'Wettkampfplanung' })
                .getByRole('button', { name: new RegExp(title) }).click()
            await expect(main(page).getByRole('heading', { name: new RegExp(title) })).toBeVisible()
            await button(main(page), 'Saisonplanung').click()
            const squad = main(page).getByRole('combobox', { name: 'Mannschaft', exact: true })
            await squad.selectOption(String(team.id))
            await expect(squad).toHaveValue(String(team.id))
            const saved = main(page).locator('section').filter({ hasText: plan })
            await expect(saved).toContainText('Ausdauer')
            await expect(saved).toContainText('Aufbau')
            await expect(saved).toContainText('Lauftraining')
        }
        await openNavigationItem(page, 'Mein Sport', 'Planung', '/planning')
        await checkPlan()
        await page.reload()
        await checkPlan()
        await fits(page)
    })
})
