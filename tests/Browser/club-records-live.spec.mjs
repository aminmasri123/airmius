import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { login } from './bridge-session.mjs'

const run = promisify(execFile)
const button = (root, name) => root.getByRole('button', { name, exact: true })
const noOverflow = async tab => expect(await tab.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1)

test.beforeEach(async ({ baseURL, request }) => {
    test.setTimeout(155_000)
    expect(baseURL).toMatch(/^http:\/\/127\.0\.0\.1:[0-9]+$/)
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
})

async function account(browser, page, baseURL, name) {
    const session = await browser.newContext({ baseURL, viewport: page.viewportSize() })
    const tab = await session.newPage()
    tab.setDefaultTimeout(9_000)
    await login(tab, baseURL, name + '@airmius.test')
    return tab
}

async function setup(page, baseURL, fixture = 'seed-member-records') {
    page.setDefaultTimeout(9_000)
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', fixture])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs, login: username } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await login(page, baseURL, username + '@airmius.test')
    return clubs
}

const visit = (page, club, suffix = '') =>
    page.goto('/club-memberships?club_id=' + club.id + '&tab=members' + suffix)

const currentClub = async (page, A) => {
    const response = await page.request.get('/club-memberships?club_id=' + A.id + '&tab=members', {
        headers:{'X-Inertia':'true', 'Accept':'text/html, application/xhtml+xml'},
    })
    expect(response.status()).toBe(200)
    const { props } = await response.json()
    return props.clubs.find(c => c.id === A.id)
}

async function openClubNotification(tab,club,title) {
    await tab.goto('/notifications')
    const notification = tab.locator('[data-notification-id]').filter({
        has: tab.getByRole('heading', { name: title, exact: true }),
    })
    await expect(notification).toHaveCount(1)
    const link = notification.locator('a[href$="/clubs/'+club.id+'"]')
    await expect(link).toBeVisible()
    await link.click()
    await expect.poll(() => new URL(tab.url()).pathname).toBe('/clubs/'+club.id)
}

async function applyToClub(tab, club) {
    await tab.goto('/clubs/' + club.id + '?locale=de')
    await button(tab, 'Mitgliedschaft anfragen').click()
    for (const step of ['Personendaten', 'Kontaktdaten', 'Wohndaten', 'Weitere Angaben', 'Zahlung', 'Dokumente & Abschluss']) {
        await button(tab,'Weiter').click()
        await expect(tab.getByRole('tab', {name:new RegExp('^'+step)})).toHaveAttribute('aria-selected','true')
    }
    await tab.getByLabel('Nachricht', {exact:true}).fill('Aufnahme Laufgruppe')
    const privacy = tab.locator('label').filter({ hasText: 'Datenschutz im Testverein' }).getByRole('checkbox')
    await expect(privacy).toBeVisible()
    await button(tab,'Anfrage senden').click()
    await expect(button(tab,'Anfrage senden')).toBeVisible()
    await privacy.check()
    await button(tab,'Anfrage senden').click()
    await expect(tab.getByText('Anfrage gesendet',{exact:true})).toBeVisible()
    await noOverflow(tab)
}

test('T08-03 T08-04 T18-11 Rückfrage, Antwort, Warteliste und Aufnahme', async ({page, baseURL, browser}) => {
    const { A } = await setup(page,baseURL)
    const tab = await account(browser,page,baseURL,A.firstApplicant)
    try {
        await applyToClub(tab,A)
        await page.goto('/club-memberships?club_id='+A.id+'&tab=requests')
        const card = page.locator('article').filter({hasText:A.firstApplicant})
        await expect(card).toHaveCount(1)
        await expect(card).toContainText('Aufnahme Laufgruppe')
        expect((await currentClub(page,A)).members.some(m => m.email.startsWith(A.firstApplicant))).toBe(false)
        page.once('dialog', d=>d.accept('Welcher Trainingstag?'))
        await button(card,'Angaben nachfordern').click()
        await expect(card).toContainText('Welcher Trainingstag?')
        await openClubNotification(tab,A,'Ergänzende Angaben erforderlich')
        const form=tab.locator('form').filter({hasText:'Welcher Trainingstag?'})
        await form.locator('textarea').fill('Jeden Dienstag')
        await button(form, 'Antwort senden').click()
        await expect(form).toHaveCount(0)
        await page.reload()
        await expect(card).toContainText('Jeden Dienstag')
        page.once('dialog', d=>d.accept('Volle Gruppe'))
        await button(card,'Warteliste').click()
        await expect(card).toContainText('Volle Gruppe')
        await openClubNotification(tab,A,'Anfrage auf der Warteliste')
        await expect(tab.getByText('Auf Warteliste',{exact:true})).toBeVisible()
        await button(card, 'Annehmen').click()
        await expect(card).toHaveCount(0)
        await openClubNotification(tab,A,'Willkommen bei '+A.name)
        await expect(button(tab, 'Mitgliedschaft anfragen')).toHaveCount(0)
        expect((await currentClub(page,A)).members.filter(m => m.email.startsWith(A.firstApplicant))).toHaveLength(1)
        await noOverflow(page)
    } finally { await tab.context().close() }
})

test('T08-05 T18-11 Zurückziehen, neu beantragen und ablehnen', async ({page, baseURL, browser}) => {
    const { A } = await setup(page,baseURL)
    const tab = await account(browser,page,baseURL,A.secondApplicant)
    try {
        await applyToClub(tab,A)
        await button(tab,'Anfrage zurückziehen').click()
        await button(tab,'Zurückziehen').click()
        await expect(button(tab,'Mitgliedschaft anfragen')).toBeVisible()
        const requests = async () => (await currentClub(page,A)).club_requests.filter(r=>r.user?.email?.startsWith(A.secondApplicant))
        expect(await requests()).toHaveLength(0)
        await applyToClub(tab,A)
        await page.goto('/club-memberships?club_id='+A.id+'&tab=requests')
        const card=page.locator('article').filter({hasText:A.secondApplicant})
        await expect(card).toHaveCount(1)
        await button(card,'Ablehnen').click()
        await expect(card).toHaveCount(0)
        await openClubNotification(tab,A,'Anfrage abgelehnt')
        await expect(button(tab,'Mitgliedschaft anfragen')).toBeVisible()
        expect((await currentClub(page,A)).members.some(m => m.email.startsWith(A.secondApplicant))).toBe(false)
    } finally {await tab.context().close()}
})

const row = (tab,name) => tab.locator('[data-member-id]').filter({has:tab.getByRole('link',{name,exact:true})})
test('T18-09 T18-10 Filter, zweite Seite, Bearbeitung und zweiter Verein', async ({page,baseURL}) => {
    const { A,B } = await setup(page,baseURL)
    await visit(page,A)
    const search=page.getByPlaceholder('Mitglied suchen',{exact:true})
    const status=page.getByRole('combobox',{name:'Mitgliedschaft filtern'})
    await status.selectOption('paused')
    await expect(page.locator('[data-member-id]')).toHaveCount(1)
    await expect(row(page,'Laufgruppe 01')).toBeVisible()
    await status.selectOption('active')
    await search.fill('Laufgruppe')
    await expect(page.locator('[data-member-id]')).toHaveCount(20)
    await button(page,'Nächste Seite').click()
    await expect(page.locator('[data-member-id]')).toHaveCount(5)
    const member=row(page,'Laufgruppe 26')
    await button(member,'Bearbeiten').click()
    await member.locator('[id$="-membership-type"]').selectOption(String(A.tariff))
    await member.locator('[id$="-joined"]').fill('2026-03-01')
    const number=member.locator('[id$="-member-number"]')
    await number.fill('NUM-1')
    const save = async code => {
        const response=page.waitForResponse(r=>r.request().method()==='PUT' && r.url().includes('/members/'))
        await button(member,'Speichern').click()
        expect((await response).status()).toBe(code)
    }
    await save(422)
    await expect(number).toBeVisible()
    await number.fill('TEST-26')
    await save(200)
    await expect(number).toBeHidden()
    await expect(member).toContainText('TEST-26')
    await expect(search).toHaveValue('Laufgruppe')
    await expect(status).toHaveValue('active')
    await expect(page.locator('[data-member-pages]')).toContainText('2 / 2')
    const check = (await currentClub(page,A)).members.find(m=>m.name==='Laufgruppe 26').pivot
    expect(String(check.club_membership_type_id)).toBe(String(A.tariff))
    expect(check.joined_on).toContain('2026-03-01')
    await search.fill(A.member)
    await button(row(page,A.member),'Bearbeiten').click()
    await row(page,A.member).locator('[id$="-notes"]').fill('Unfertig in A')
    await noOverflow(page)
    await page.locator('select').filter({has:page.locator('option[value="'+B.id+'"]',{hasText:B.name})}).first().selectOption(String(B.id))
    await expect(row(page,A.member)).toContainText('ZWEITER-VEREIN')
    await expect(page.locator('[id$="-notes"]:visible')).toHaveCount(0)
    await expect(search).toHaveValue('')
    await noOverflow(page)
})

test('T18-12 Sammelvorschau, Rücksprung und Konflikt',async({page,baseURL})=>{
    const { A }=await setup(page,baseURL)
    await visit(page,A)
    const panel=page.locator('[data-member-selection]')
    const choose=name=>page.getByRole('checkbox',{name:'Auswählen '+name,exact:true}).check()
    await choose('Laufgruppe 02')
    await button(page,'Nächste Seite').click()
    await choose('Laufgruppe 26')
    await panel.locator('select').selectOption('paused')
    await button(panel,'Änderungen prüfen').click()
    await expect(panel).toContainText('Laufgruppe 26')
    await expect(panel).toContainText('Laufgruppe 02')
    await button(panel,'Zurück').click()
    const before=(await currentClub(page,A)).members
    expect(before.find(m=>m.name==='Laufgruppe 02').pivot.membership_status).toBe('active')
    await button(panel,'Änderungen prüfen').click()
    const id=before.find(m=>m.name==='Laufgruppe 02').id
    const code=await page.evaluate(async ({club,id})=>(await window.axios.put('/api/v1/clubs/'+club+'/membership/statuses',{
        membership_status:'pending',members:[{type:'member',id,previous_status:'active'}],
    })).status,{club:A.id,id})
    expect(code).toBe(200)
    await button(panel,'Bestätigen').click()
    await expect(panel).toContainText('Zwischenzeitlich geändert')
    await expect(panel).toContainText('Geändert')
    const after=(await currentClub(page,A)).members
    const get=(name)=>after.find(m=>m.name===name).pivot
    expect(get('Laufgruppe 02').membership_status).toBe('pending')
    expect(get('Laufgruppe 26').membership_status).toBe('paused')
    expect(Number(get('Laufgruppe 26').contribution_amount)).toBe(46)
    expect(get('Laufgruppe 03').membership_status).toBe('active')
    await noOverflow(page)
})

test('T08-11 T18-14 Entfernung widersprechen oder bestätigen, zweiter Verein bleibt', async ({page,baseURL,browser})=>{
    const { A,B }=await setup(page,baseURL)
    const tab=await account(browser,page,baseURL,A.memberLogin)
    try{
        async function remove(club){
            await visit(page,club)
            await page.getByPlaceholder('Mitglied suchen',{exact:true}).fill(A.member)
            await button(row(page,A.member),'Aus Verein entfernen').click()
            await button(page,'Entfernen').click()
            await page.getByPlaceholder('Begründung eingeben').fill('Testende in '+club.name)
            const saved=page.waitForResponse(r=>r.request().method()==='DELETE' && r.url().includes('/membership/'))
            await button(page,'Entfernen').click()
            expect([302,303]).toContain((await saved).status())
            await expect.poll(async()=> (await currentClub(page,club)).members.find(m=>m.id===A.memberId)?.pivot.membership_status).toBe('removal_pending')
            await tab.goto('/notifications')
            const link=tab.locator('a[href*="/member-removals/"]').first()
            await expect(link).toBeVisible()
            const url=await link.getAttribute('href')
            await link.click()
            await expect(tab.getByText('Testende in '+club.name,{exact:true})).toBeVisible()
            expect((await page.request.get(url)).status()).toBe(404)
            await noOverflow(tab)
        }
        await remove(B)
        await tab.getByRole('textbox',{name:/Begründung für deinen Widerspruch/}).fill('Ich bleibe im Verein')
        await button(tab,'Widersprechen').click()
        await expect(tab.getByText(/Widerspruch wurde erfasst/)).toBeVisible()
        await tab.reload()
        await expect(tab.getByText(/Widerspruch wurde erfasst/)).toBeVisible()
        await remove(A)
        tab.once('dialog',d=>d.accept())
        await button(tab,'Entfernung bestätigen').click()
        await expect(tab.getByText('Die Vereinszuordnung wurde beendet.')).toBeVisible()
        expect((await currentClub(page,A)).members.some(m=>m.id===A.memberId)).toBe(false)
        expect((await currentClub(page,B)).members.find(m=>m.id===A.memberId).pivot.membership_status).toBe('removal_objected')
    } finally {await tab.context().close()}
})

test('T18-15 Qualifikation prüfen, verlängern und vor anderen Konten schützen', async ({page, baseURL, browser}) => {
    const {A,B} = await setup(page,baseURL,'seed-members')
    await visit(page,A)
    const block = row(page,A.member).locator('details').filter({hasText:'Qualifikationen'})
    await block.locator('summary').click()
    await button(block,'Neue Qualifikation').click()
    await block.getByLabel('Titel').fill('Erste Hilfe QA')
    await block.getByLabel('Gültig ab').fill('2026-03-01')
    await block.getByLabel('Gültig bis').fill('2026-02-01')
    await button(block,'Speichern').click()
    await expect(block.getByRole('alert')).toContainText('Ende liegt vor')
    await block.getByLabel('Gültig bis').fill('2026-04-01')
    await button(block,'Speichern').click()
    await expect(block.getByText('Abgelaufen',{exact:true})).toBeVisible()
    await button(block,'Bearbeiten').click()
    await block.getByLabel('Gültig bis').fill('2099-12-31')
    await button(block,'Speichern').click()
    await expect(button(block,'Bearbeiten')).toBeVisible()
    await page.reload()
    await block.locator('summary').click()
    await expect(block.getByText('Erste Hilfe QA',{exact:true})).toBeVisible()
    await expect(block).toContainText('2099')
    await expect(block).not.toContainText('Abgelaufen')
    await noOverflow(page)
    await visit(page,B)
    await expect(row(page,B.member)).toBeVisible()
    await row(page,B.member).locator('details').filter({hasText:'Qualifikationen'}).locator('summary').click()
    await expect(row(page,B.member)).toContainText('Keine Qualifikationen')
    await expect(page.getByText('Erste Hilfe QA',{exact:true})).toHaveCount(0)
    const tab = await account(browser,page,baseURL,A.memberLogin)
    try {
        const data = await tab.evaluate(async id =>
            (await window.axios.get('/api/v1/clubs/'+id+'/member-qualifications')).data.data.qualifications, A.id)
        expect(data).toEqual([])
    } finally { await tab.context().close() }
})
