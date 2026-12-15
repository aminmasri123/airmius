import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({ organizationFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })
const suffix = () => randomBytes(5).toString('hex')

async function accounts({ page, browser, baseURL, organizationFixture, request }, scenario, seed = 'seed-org') {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition']).toContain(organizationFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = organizationFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated20.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, seed])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_ORG=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + organizationFixture + '/credentials.json', import.meta.url), 'utf8'))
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



const endpoint = club => '/api/v1/clubs/' + club.id
const members = club => '/club-memberships?club_id=' + club.id + '&tab=members'
const heading = (page, name) => page.getByRole('heading', { name, exact: true })
const panel = (page, name) => heading(page, name).locator('..')
const section = (page, name) => heading(page, name).locator('xpath=ancestor::section[1]')
const clickAndRead = async (page, target, method, url, expected = 200) => {
    const pending = submitted(page, method, url)
    await target.click()
    const result = await pending
    expect(result.status(), method + ' ' + url).toBe(expected)
    return (await result.json()).data
}

test('T22-01 | Struktur bearbeiten, Mannschaft zuordnen und Löschschutz prüfen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, A, B }) => {
        const page = await signIn(owner)
        const area = section(page, 'Vereinsorganisation')
        const url = endpoint(A) + '/organization'
        const create = async (group, value, path, setup = null) => {
            const form = panel(page, group).locator('form')
            await form.getByPlaceholder('Name', {exact:true}).fill(value)
            if (setup) await setup(form)
            const item = await clickAndRead(page, button(form, 'Anlegen'), 'POST', url + path, 201)
            const card = area.locator('article').filter({ hasText: value })
            await button(card, 'Bearbeiten').click()
            await form.getByPlaceholder('Name', {exact:true}).fill(value + ' Neu')
            await clickAndRead(page, button(form, 'Speichern'), 'PUT', url + path + '/' + item.id)
            await expect(card).toContainText(value + ' Neu')
            return item.id
        }
        const dep = await create('Abteilungen', 'Leichtathletik', '/departments')
        const site = await create('Standorte', 'Sportpark', '/locations')
        const group = await create('Trainingsgruppen', 'Lauftreff', '/training-groups', async form => {
            await form.getByLabel('Abteilung').selectOption(String(dep))
            await form.getByLabel('Standort').selectOption(String(site))
        })
        const team = A.teams[0]
        const teamForm = area.locator('form').filter({hasText:team.name})
        await teamForm.getByLabel(team.name + ': Trainingsgruppe').selectOption(String(group))
        await expect(teamForm.getByLabel(team.name + ': Abteilung')).toHaveValue(String(dep))
        await expect(teamForm.getByLabel(team.name + ': Standort')).toHaveValue(String(site))
        await clickAndRead(page, button(teamForm,'Zuordnung speichern'), 'PUT', '/api/v1/teams/' + team.id)
        await page.reload()
        await expect(teamForm.getByLabel(team.name + ': Trainingsgruppe')).toHaveValue(String(group))
        const inUse = area.locator('article').filter({hasText:'Lauftreff Neu'})
        await button(inUse, 'Löschen').click()
        await button(page, 'Abbrechen').last().click()
        await expect(inUse).toBeVisible()
        await button(inUse, 'Löschen').click()
        await clickAndRead(page,button(page, 'Löschen').last(),'DELETE',url + '/training-groups/' + group,422)
        await expect(area.getByRole('alert')).toBeVisible()
        await expect(inUse).toBeVisible()
        const other = await api(page,'get',endpoint(B) + '/organization')
        expect(other.training_groups).toHaveLength(0)
        expect(other.team_assignments.map(t => t.id)).toEqual(expect.arrayContaining(B.teams.map(t => t.id)))
        await fits(page)
    })
})

const access = async (page, member, name) => {
    await button(page.locator('[data-member-id="' + member.id + '"]'), 'Zugriff').click()
    const dialog = page.getByRole('dialog', {name:'Rollen und Zugriff'})
    await dialog.getByRole('tab', {name, exact:true}).click()
    await expect(dialog.locator('[aria-busy="true"]')).toHaveCount(0, {timeout:20000})
    await expect(dialog.getByRole('alert')).toHaveCount(0)
    return dialog
}

test('T22-02 T22-03 T45-01 | Bereichsrolle für eine Mannschaft erteilen und bei offener Ansicht entziehen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, member, A, B }) => {
        const page = await signIn(owner,members(A))
        const modal = await access(page, member, 'Rollen')
        const roles = endpoint(A) + '/role-definitions'
        const assignment = endpoint(A) + '/members/' + member.id + '/role-definitions'
        const creator = modal.locator('form')
        await creator.getByLabel('Name',{exact:true}).fill('Mannschaftsleitung')
        await creator.locator('input[value="teams.edit"]').check()
        const role = await clickAndRead(page, button(creator,'Anlegen'), 'POST', roles,201)
        await expect(modal.getByRole('status')).toBeVisible()
        await button(modal,'Rollenzuweisung hinzufügen').click()
        await modal.getByLabel('Rolle',{exact:true}).selectOption(String(role.id))
        await modal.getByLabel('Bereich',{exact:true}).selectOption('team')
        await modal.getByLabel('Bereich auswählen',{exact:true}).selectOption(String(A.teams[0].id))
        await clickAndRead(page, button(modal,'Speichern'), 'PUT', assignment)
        const peer = await signIn(member)
        const form = section(peer,'Vereinsorganisation').locator('form')
        await expect(form.filter({hasText:A.teams[0].name})).toBeVisible()
        await expect(form.filter({hasText:A.teams[1].name})).toHaveCount(0)
        const modify = (team,status) => api(peer,'put','/api/v1/teams/' + team.id,{ name:'Neu ' + team.name, sport_type:'fussball' },status)
        await modify(A.teams[0],200)
        await modify(A.teams[1],403)
        await modify(B.teams[0],403)
        await api(peer,'get',roles,undefined,403)
        await button(modal,'Entfernen').click()
        await clickAndRead(page, button(modal,'Speichern'), 'PUT', assignment)
        await modify(A.teams[0],403)
        await peer.reload()
        await expect(heading(peer,'Vereinsorganisation')).toBeVisible()
        await expect(form.filter({hasText:A.teams[0].name})).toHaveCount(0)
        await fits(peer)
        await fits(page)
    })
})

test.describe('Lokale Zeit', () => {
    test.use({ timezoneId:'Europe/Paris' })
    test('T22-04 | Zeitliche Vertretung in lokaler Zeitzone sofort nutzen und widerrufen', async ({ page, browser, baseURL, organizationFixture, request }) => {
        await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, member, A }) => {
            const page = await signIn(owner,members(A))
            const modal = await access(page, member, 'Vertretungen')
            const url = endpoint(A) + '/permission-delegations'
            await modal.locator('input[value="organization.edit"]').check()
            const grant = await clickAndRead(page,button(modal,'Vertretung vergeben'),'POST',url,201)
            expect(grant.status).toBe('active')
            const peer = await signIn(member)
            const endpointUrl = endpoint(A) + '/organization/departments'
            await api(peer,'post',endpointUrl,{name:'Vertretung',is_public:false},201)
            await button(modal,'Widerrufen').click()
            await button(modal, 'Abbrechen').last().click()
            await expect(button(modal, 'Widerrufen')).toBeVisible()
            await api(peer,'post',endpointUrl,{name:'Nach Abbruch',is_public:false},201)
            await button(modal,'Widerrufen').click()
            const revoke = await clickAndRead(page,button(modal, 'Bestätigen'),'POST',url + '/' + grant.id + '/revoke')
            expect(revoke.status).toBe('revoked')
            await api(peer,'post',endpointUrl,{name:'Gesperrt',is_public:false},403)
            await fits(page)
        })
    })
})

test('T22-05 | Übergabe vorschlagen und durch eine zweite Person genehmigen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, deputy, member, departing, A }) => {
        const page = await signIn(owner,members(A))
        const dialog = await access(page, departing, 'Übergabe')
        const path = endpoint(A) + '/access-handover-reviews/' + A.reviewId
        await dialog.getByLabel('Entscheidung').selectOption('assign_successor')
        await dialog.getByRole('combobox').nth(1).selectOption(String(member.id))
        await dialog.getByLabel('Begründung').fill('Übergabe nach Austritt')
        const change = await clickAndRead(page,button(dialog,'Zur zweiten Prüfung vorlegen'),'POST',path + '/propose')
        expect(change.status).toBe('proposed')
        await api(page,'post',path + '/approve',{},422)
        const second = await signIn(deputy,members(A))
        const verify = await access(second, departing, 'Übergabe')
        await expect(verify.getByLabel('Begründung')).toHaveValue('Übergabe nach Austritt')
        const done = await clickAndRead(second,button(verify,'Als zweite Person freigeben'),'POST',path + '/approve')
        expect(done.status).toBe('approved')
        expect(done.successor.id).toBe(member.id)
        expect(done.approver.id).toBe(deputy.id)
        await expect(verify.getByText('Freigegeben',{exact:true})).toBeVisible()
        await fits(second)
    })
})

test('T22-06 | Gremium mit befristetem Amt und verantwortlicher Person', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, member, A }) => {
        const page = await signIn(owner)
        const area = section(page,'Gremien und Verantwortlichkeiten')
        const url = endpoint(A) + '/governance/bodies'
        const form = area.locator('form').filter({ has: page.getByLabel('Name',{exact:true}) }).first()
        await form.getByLabel('Name',{exact:true}).fill('Sportbeirat')
        await form.getByLabel('Beginn').fill('2026-01-01')
        await form.getByLabel('Ende').fill('2028-01-01')
        const body = await clickAndRead(page, button(form,'Anlegen'),'POST',url,201)
        const card = area.locator('article').filter({hasText:'Sportbeirat'}).first()
        await button(card,'Verantwortlichkeit zuordnen').click()
        const responsibility = area.locator('form').filter({has:page.getByPlaceholder('Funktion',{exact:true})})
        await responsibility.getByLabel('Person').selectOption('user:' + member.id)
        await responsibility.getByLabel('Funktion').fill('Sprecher')
        await responsibility.getByLabel('Beginn').fill('2026-01-02')
        await responsibility.getByLabel('Ende').fill('2027-01-01')
        const assignments = url + '/' + body.id + '/assignments'
        const assigned = await clickAndRead(page,button(responsibility,'Anlegen'),'POST',assignments,201)
        await expect(card).toContainText(member.name)
        await button(card,'Bearbeiten').first().click()
        await responsibility.getByLabel('Funktion').fill('Protokoll')
        const path = assignments + '/' + assigned.id
        const update = await clickAndRead(page,button(responsibility,'Speichern'),'PUT',path)
        expect(update.ends_on).toBe('2027-01-01')
        await expect(card).toContainText('Protokoll')
        const peer = await signIn(member)
        await api(peer,'get',endpoint(A)+'/role-definitions',undefined,403)
        await api(peer,'delete',path,undefined,403)
        await button(card,'Löschen').first().click()
        await clickAndRead(page,button(page,'Löschen').last(),'DELETE',path)
        await expect(card).not.toContainText(member.name)
        await fits(page)
    })
})

test('T22-11 T45-04 | Jahresgrenzen, gespeicherte Zuordnung und Schutz von Sitzung und Termin', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, member, A }) => {
        const page = await signIn(owner)
        const area = section(page,'Vereinsjahre')
        const path = endpoint(A) + '/year-periods'
        const form = area.locator('form').filter({visible:true}).first()
        const create = async (label, start, end) => {
            await form.getByLabel('Jahrestyp').selectOption('sport')
            await form.getByLabel('Bezeichnung').fill(label)
            await form.getByLabel('Beginn').fill(start)
            await form.getByLabel('Ende').fill(end)
            return clickAndRead(page,button(form,'Anlegen'),'POST',path,201)
        }
        const first = await create('Vorrunde','2028-01-01','2028-06-30')
        await api(page,'post',path,{type:'sport',name:'Konflikt',starts_on:'2028-06-30',ends_on:'2028-08-31'},422)
        const second = await create('Rückrunde','2028-07-01','2028-12-31')
        const meeting = await api(page,'post',endpoint(A) + '/governance/meetings',{
            type:'board',status:'draft',title:'Vereinsrat',participant_scope:'custom',
            scheduled_at:'2028-07-01T10:00:00Z',club_year_period_id:second.id,
            recipients:[{user_id:member.id,delivery_status:'pending'}],
        },201)
        expect(meeting.year_period.id).toBe(second.id)
        await api(page,'delete',path+'/'+second.id,undefined,422)
        for (const [title,start] of [['Saisonende','2028-06-30'],['Saisonbeginn','2028-07-01']]) {
            await api(page,'post','/api/v1/events',{
                title,type:'training',visibility:'private',team_id:A.teams[0].id,club_id:A.id,start_time:start + 'T10:00:00Z',
            })
        }
        const card = area.locator('article').filter({hasText:'Vorrunde'})
        await button(card,'Bearbeiten').click()
        await form.getByLabel('Ende').fill('2028-06-29')
        await clickAndRead(page,button(form,'Speichern'),'PUT',path+'/'+first.id)
        for (const period of [first,second]) {
            const report = await clickAndRead(page,button(area.locator('article').filter({hasText:period.name}),'Auswerten'),'GET',path+'/report')
            expect(report.period.id).toBe(period.id)
            expect(report.summary.events.total_count).toBe(1)
            await button(area,'Schließen').first().click()
        }
        await api(page,'delete',path+'/'+first.id,undefined,422)
        await fits(page)
    })
})

test('T22-09 T22-12 | Stammdatenantrag ablehnen und genehmigen, Verlauf ohne Steuerwerte', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, deputy, member, A, B }) => {
        const page = await signIn(owner)
        const peer = await signIn(deputy)
        const path = endpoint(A) + '/master-data-change-requests'
        const check = async expected => expect((await api(page,'get',endpoint(A))).tax_number).toBe(expected)
        await check('TEST-A')
        for (const [decision, status] of [['reject','rejected'],['approve','approved']]) {
            const proposal = await api(page,'post',path,{tax_number:'NEU-' + decision},201)
            expect(proposal.status).toBe('pending')
            await check('TEST-A')
            const action = path + '/' + proposal.id + '/' + decision
            if (decision === 'approve') await api(page,'post',action,{},422)
            const reviewed = await api(peer,'post',action,{review_note:'Testprüfung'})
            expect(reviewed.status).toBe(status)
            await check(decision === 'approve' ? 'NEU-approve':'TEST-A')
        }
        expect((await api(page,'get',endpoint(B))).tax_number).toBe('TEST-B')
        await page.goto('/club-memberships?club_id=' + A.id + '&tab=audit')
        const history = main(page).locator('table').filter({hasText:deputy.name})
        await expect(history).toBeVisible()
        await expect(history).not.toContainText('NEU-')
        await expect(history).not.toContainText('TEST-A')
        const approved = history.getByRole('row').filter({hasText:'Stammdatenänderung freigegeben'})
        await expect(approved).toContainText('Steuernummer')
        await expect(approved).toContainText(deputy.name)
        await expect(approved).toContainText(/#\d+/)
        await expect(approved).toContainText(/\d{2}:\d{2}/)
        const athlete = await signIn(member)
        await api(athlete,'get',path,undefined,403)
        await fits(page)
    })
})

test('T22-07 | Zusatzfeld samt Kategorie verwenden, falsche Werte und Typwechsel ablehnen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, member, A, B }) => {
        const page = await signIn(owner)
        const area = page.locator('section[aria-labelledby="club-metadata-title"]')
        const form = area.locator('form').filter({visible:true}).first()
        const base = endpoint(A) + '/metadata'
        await form.getByLabel('Feldtyp').selectOption('number')
        await form.getByLabel('Bezeichnung').fill('Startplatz')
        await form.getByLabel('Technischer Schlüssel').fill('startplatz')
        const field = await clickAndRead(page, button(form,'Anlegen'),'POST',base + '/custom-fields',201)
        await area.getByRole('tab',{name:/Kategorien/}).click()
        await form.getByLabel('Bezeichnung').fill('Aktive')
        const category = await clickAndRead(page,button(form,'Anlegen'),'POST',base + '/categories',201)
        const url = base + '/subjects/member/' + member.id
        const payload = value => ({values:{[field.id]:value},category_ids:[category.id]})
        await api(page,'put',url,payload('falsch'),422)
        await api(page,'put',url,payload(42))
        const item = base + '/custom-fields/' + field.id
        const changed = {...field,field_type:'text',options:null}
        await api(page,'put',item,changed,422)
        await api(page,'delete',item,undefined,422)
        const result = await api(page,'get',url)
        expect(Number(result.fields.find(row => row.id === field.id).value)).toBe(42)
        await api(page,'put',endpoint(B) + '/metadata/custom-fields/' + field.id,changed,404)
        await fits(page)
    })
})

test('T22-08 T45-02 | Mitgliedsnummern bei paralleler Anlage und anschließender Bearbeitung', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, deputy, A }) => {
        const page = await signIn(owner)
        const area = page.locator('section[aria-labelledby="club-metadata-title"]')
        await area.getByRole('tab',{name:/Nummernkreise/}).click()
        const form = area.locator('form').filter({visible:true}).first()
        const path = endpoint(A)
        const base = path + '/metadata/number-ranges'
        await form.getByLabel('Bezeichnung').fill('Mitgliederkennung')
        await form.getByLabel('Präfix').fill('ORG-')
        await form.getByLabel('Startnummer').fill('72')
        const range = await clickAndRead(page, button(form,'Anlegen'),'POST',base,201)
        await clickAndRead(page,button(area,'Als Standard verwenden'),'PUT',base + '/' + range.id + '/default')
        const peer = await signIn(deputy)
        const parallel = async (target,lane,url,data,status) => {
            const response = await target.evaluate(async ({lane,url,data}) => {
                const result = await window.axios.post(url,data,{headers:{'X-QA-Lane':lane},validateStatus:()=>true})
                return {status:result.status,errors:result.data.errors}
            },{lane,url,data})
            expect(response.status,lane+' '+url+' '+JSON.stringify(response.errors)).toBe(status)
        }
        const rows = ['a','b'].map(lane => ({name:'Lauf ' + lane,email:'qa-' + suffix() + '@airmius.test',membership_status:'active'}))
        await Promise.all(rows.map((row,i) => parallel(i ? peer:page,i ? 'b':'a',path+'/members/bulk',{members:[row],send_invitation:false},201)))
        const register = async () => {
            const all = (await api(page,'get',path)).management.external_members
            return rows.map(row=>all.find(entry => entry.email === row.email))
        }
        const before = await register()
        expect(before[0].id).not.toBe(before[1].id)
        await Promise.all(before.map((row,i) => parallel(i ? peer:page,i ? 'b':'a',path + '/external-members/'+row.id+'/member-number',{},200)))
        const numbered = await register()
        expect(numbered.map(r=>r.member_number).sort()).toEqual(['ORG-0072','ORG-0073'])
        await api(page,'put',path + '/external-members/' + before[0].id,{...rows[0],name:'Überarbeitet'})
        expect((await register()).map(r=>r.member_number)).toEqual(numbered.map(r=>r.member_number))
        const metadata = await api(page,'get',path + '/metadata')
        expect(metadata.number_ranges.find(r => r.id === range.id).next_number).toBe(74)
        await fits(page)
    })
})

test('T45-03 | Dublettenabgleich abbrechen, dann mit den externen Daten zusammenführen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request },async ({signIn,owner,member,A})=>{
        const page = await signIn(owner,members(A))
        const open = page.getByRole('button',{name:/Prüfen.*zusammenführen/}).first()
        const modal = page.getByRole('dialog').filter({has:page.locator('#duplicate-confirm-email')})
        const check = async () => (await api(page,'get',endpoint(A))).management
        await open.click()
        await button(modal,'Abbrechen').click()
        expect((await check()).external_members.some(item => item.id === A.duplicateId)).toBe(true)
        await open.click()
        await modal.locator('input[value="use_external"]').check()
        await modal.locator('#duplicate-confirm-email').fill(member.login+'@airmius.test')
        const pending = submitted(page,'POST','/clubs/'+A.id+'/club-external-members/'+A.duplicateId+'/merge/'+member.id)
        await button(modal,'Jetzt zusammenführen').click()
        expect((await pending).status()).toBe(302)
        await expect(modal).toHaveCount(0)
        const result = await check()
        expect(result.external_members.some(item => item.id === A.duplicateId)).toBe(false)
        expect(JSON.stringify(result.members.find(row => row.id === member.id))).toContain('EXT-007')
        expect(result.member_timeline_entries.some(item => item.subject_type === 'member' && item.subject_id === member.id && item.title === 'Erster Kontakt')).toBe(true)
        await fits(page)
    })
})

test('T22-10 | Interne Satzung hochladen, aktualisieren, berechtigt herunterladen', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, deputy, foreign, A, B }) => {
        const page = await signIn(owner)
        const area = section(page,'Satzungen und Ordnungen')
        const form = area.locator('form')
        await form.locator('select').first().selectOption('upload')
        const file = Buffer.from('%PDF-1.4\n% QA Satzung\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 0 /Kids [] >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n')
        await form.locator('input[type="file"]').setInputFiles({name:'satzung.pdf', mimeType:'application/pdf', buffer:file})
        await form.getByLabel('Titel',{exact:true}).fill('Vereinsordnung')
        await form.getByLabel('Version',{exact:true}).fill('1.0')
        await form.getByPlaceholder('TT.MM.JJJJ').first().fill('01.01.2026')
        const upload = submitted(page,'POST','/api/v1/uploads')
        const path = endpoint(A)+'/policy-documents'
        const save = submitted(page,'POST',path)
        await button(form,'Fassung anlegen').click()
        const res = await upload
        expect(res.status(),JSON.stringify((await res.json()).errors)).toBe(201)
        const result = await save
        expect(result.status()).toBe(201)
        const doc = (await result.json()).data
        const card = area.locator('article').filter({hasText:'Vereinsordnung'})
        await button(card,'Bearbeiten').click()
        await form.getByLabel('Version').fill('2.0')
        await form.getByPlaceholder('TT.MM.JJJJ').first().fill('01.02.2026')
        const next = await clickAndRead(page,button(form,'Speichern'),'PUT',path+'/'+doc.id)
        expect(next.version_label).toBe('2.0')
        expect(next.valid_from).toBe('2026-02-01')
        const peer = await signIn(deputy)
        const allowed = section(peer,'Satzungen und Ordnungen').locator('article').filter({hasText:'2.0'})
        await expect(allowed).toContainText('Aktuell')
        const filePending = peer.waitForEvent('download',{timeout:15000})
        await allowed.getByRole('link',{name:'Herunterladen'}).click()
        const downloaded = await filePending
        expect(await readFile(await downloaded.path())).toEqual(file)
        const outsider = await signIn(foreign,'/clubs/'+B.id)
        await api(outsider,'get',path+'/'+doc.id+'/download',undefined,404)
        await fits(page)
        await fits(peer)
    })
})

test('T45-05 | Empfängerzahl prüfen und geplanten Arbeitsauftrag wiederfinden', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, owner, A }) => {
        const page = await signIn(owner,'/club-work-automation?club_id='+A.id)
        const form = page.locator('form').filter({has:page.locator('select[multiple]')}).first()
        await form.locator('input[maxlength="160"]').fill('Erinnerung an den Beschluss')
        await form.locator('textarea').fill('Übungsnachricht')
        const plan = new Date(Date.now()+7*86400000).toISOString().slice(0,10)+'T10:00'
        await form.locator('input[type=datetime-local]').fill(plan)
        const pending = page.waitForResponse(r => r.url().includes('/work-automation-recipients?') && r.url().includes('members.manage'), { timeout:16000 })
        await form.locator('select[multiple]').selectOption(['members.manage'])
        expect((await (await pending).json()).data.count).toBe(2)
        const created = await clickAndRead(page,form.locator('button[type="submit"]'),'POST',endpoint(A)+'/work-automation-jobs',202)
        expect(created.status).toBe('scheduled')
        await page.reload()
        await expect(page.locator('li').filter({hasText:'Erinnerung an den Beschluss'}).first()).toBeVisible()
        await fits(page)
    })
})

test('T17-02 T37-08 | Zwei eigene Vereine mit separaten Mitgliedern, Teams und Aufgaben', async ({ page, browser, baseURL, organizationFixture, request }) => {
    await accounts({ page, browser, baseURL, organizationFixture, request }, async ({ signIn, member }) => {
        const page = await signIn(member)
        const create = async () => {
            const tag = suffix()
            // The seeded membership-only club must sort before both managed clubs.
            const club = await api(page,'post','/api/v1/clubs',{name:'Verein Z '+tag, country:'DE'},201)
            expect(club.owner_id).toBe(member.id)
            const path = endpoint(club)
            const person = {name:'Anna '+tag, email:tag+'@airmius.test', membership_status:'active'}
            await api(page,'post',path+'/members/bulk',{members:[person], send_invitation:false},201)
            await api(page,'post','/teams',{club_id:club.id, name:'Team '+tag, sport_type:'fussball'})
            const task = await api(page,'post',path+'/tasks',{title:'Aufgabe '+tag},201)
            return {...club,tag,person,task}
        }
        const A = await create()
        const B = await create()
        expect(A.id).not.toBe(B.id)
        const errors = []
        page.on('pageerror', failure => errors.push(failure.stack))
        page.on('console', message => { if (message.type() === 'error' && !message.text().includes('Failed to load resource')) errors.push(message.text()) })
        await page.goto(members(A))
        const selector = page.getByLabel('Aktiver Verein').first()
        for (const [current,other] of [[A,B],[B,A],[A,B]]) {
            await expect.poll(async () => errors.length ? errors.join(' ') : await selector.count(), { timeout:8000 }).toBe(1)
            if (await selector.inputValue() !== String(current.id)) {
                await selector.selectOption(String(current.id))
                await expect(selector).toHaveValue(String(current.id), {timeout:14000})
            }
            expect(errors).toEqual([])
            await expect(main(page)).toContainText(current.person.name)
            await expect(main(page)).not.toContainText(other.person.name)
            const profile = await api(page,'get',endpoint(current))
            expect(profile.teams.map(team => team.name)).toEqual(['Team '+current.tag])
            expect(profile.management.external_members.map(row => row.email)).toEqual([current.person.email])
            const path = endpoint(current)+'/tasks'
            expect((await api(page,'get',path)).map(task => task.id)).toEqual([current.task.id])
            await api(page,'put',path+'/'+other.task.id,{completed:true},404)
            await fits(page)
        }
    })
})
