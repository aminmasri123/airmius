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

const waitForCard = (tab, suffix = '') => tab.waitForResponse(r => r.url().endsWith('/member-card' + suffix))
const memberRow = (tab, name) => tab.locator('[data-member-id]').filter({has:tab.getByRole('link',{name,exact:true})})

test('T08-08 Mitgliederkarte prüfen, sofort ersetzen und für den anderen Verein sperren', async ({page,baseURL,browser}) => {
    const { A,B } = await setup(page,baseURL)
    await visit(page,A)
    const tab = await account(browser,page,baseURL,A.memberLogin)
    const verify = (who, club, token) => who.evaluate(async ({club,token}) => {
        const response = await window.axios.post('/api/v1/clubs/'+club+'/member-card/verify',{token},{validateStatus:()=>true})
        return { status:response.status, user:response.data.data?.member?.id }
    }, {club:club.id,token})
    try {
        const initial = waitForCard(tab)
        await tab.goto('/clubs/'+A.id+'#member-card')
        const card = (await (await initial).json()).data
        expect(card.member.id).toBe(A.memberId)
        const qr = tab.getByAltText('QR-Code der digitalen Mitgliedskarte')
        await expect(qr).toBeVisible()
        expect(await qr.evaluate(el => el.complete && el.naturalWidth > 0)).toBe(true)
        const valid = {status:200,user:A.memberId}
        expect(await verify(page,A,card.token.value)).toEqual(valid)
        expect((await verify(page,B,card.token.value)).status).toBe(422)
        expect((await verify(tab,A,card.token.value)).status).toBe(403)
        const renewal = waitForCard(tab,'/rotate')
        await button(tab,'Neuen QR-Code erzeugen').click()
        const newCard = (await (await renewal).json()).data
        expect(newCard.token.value !== card.token.value).toBe(true)
        expect((await verify(page,A,card.token.value)).status).toBe(422)
        expect(await verify(page,A,newCard.token.value)).toEqual(valid)
        await noOverflow(tab)
    } finally {await tab.context().close()}
})

async function newType(page,A,name) {
    await page.goto('/club-memberships?club_id='+A.id+'&tab=rules')
    await page.getByRole('button',{name:/Neuen Typ erstellen/}).click()
    await page.getByPlaceholder('z. B. Jugendmitglied').fill(name)
    await page.getByLabel('Öffentlich sichtbar',{exact:true}).check()
    await button(page,'Typ speichern').click()
    await expect(button(page,'Typ aktualisieren')).toBeVisible()
    return (await currentClub(page,A)).membership_types.find(t=>t.name===name)
}

const wizard = (tab,n) => tab.getByRole('button',{name:new RegExp('^'+n+'[.] ')})
test('T19-01 T19-02 Beitragstyp anlegen, Regel eingrenzen und aktualisieren',async({page,baseURL})=>{
    const {A}=await setup(page,baseURL)
    const type = await newType(page,A,'Vereinslauf')
    expect(type.is_public).toBeTruthy()
    await wizard(page,3).click()
    const form=page.locator('form').filter({has:page.getByPlaceholder('Regelname')})
    await form.locator('select').first().selectOption(String(type.id))
    await form.getByPlaceholder('Regelname').fill('Laufbeitrag')
    await form.locator('input[type=number]').first().fill('32.55')
    await form.getByLabel('Intervall',{exact:true}).selectOption('quarterly')
    await form.getByLabel('Gültig ab').fill('2026-01-01')
    await button(form,'Regel speichern').click()
    const rule=page.locator('div').filter({has:page.getByText('Laufbeitrag',{exact:true})}).filter({has:button(page,'Bearbeiten')}).last()
    await expect(rule).toContainText('32,55')
    await button(rule,'Bearbeiten').click()
    await form.locator('input[type=number]').first().fill('29.95')
    await form.getByLabel('Gültig bis').fill('2027-01-31')
    await button(form,'Regel aktualisieren').click()
    await expect(rule).toContainText('29,95')
    const after=await currentClub(page,A)
    expect(after.contribution_rules).toHaveLength(1)
    expect(Number(after.contribution_rules[0].club_membership_type_id)).toBe(type.id)
    expect(after.contribution_rules[0].billing_interval).toBe('quarterly')
    expect(after.contribution_rules[0].valid_until).toContain('2027-01-31')
    await noOverflow(page)
})

test('T08-07 T19-05 Typwechsel erst nach Zustimmung wirksam', async ({page,baseURL,browser})=>{
    const {A} = await setup(page,baseURL)
    const target=await newType(page,A,'Freizeitlauf')
    const tab=await account(browser,page,baseURL,A.memberLogin)
    const snapshot=async()=> (await currentClub(page,A)).members.find(m=>m.id===A.memberId).pivot
    try {
        await tab.goto('/clubs/'+A.id)
        const selector=tab.locator('select').filter({has:tab.locator('option[value="'+target.id+'"]',{hasText:'Freizeitlauf'})})
        await selector.selectOption(String(target.id))
        const form=tab.locator('form').filter({has:selector})
        await form.getByRole('button').click()
        await expect(form).toHaveCount(0)
        expect((await snapshot()).club_membership_type_id).not.toBe(target.id)
        await page.goto('/club-memberships?club_id='+A.id+'&tab=requests')
        const card=page.locator('article').filter({hasText:A.memberLogin})
        await button(card,'Annehmen').click()
        await expect(card).toHaveCount(0)
        expect(Number((await snapshot()).club_membership_type_id)).toBe(target.id)
        await tab.reload()
        await expect(tab.getByText('Freizeitlauf',{exact:true}).first()).toBeVisible()
        await noOverflow(tab)
    } finally {await tab.context().close()}
})

async function applyToClub(tab, club, label) {
    await tab.goto('/clubs/' + club.id + '?locale=de')
    await button(tab, 'Mitgliedschaft anfragen').click()
    for (const step of ['Personendaten', 'Kontaktdaten', 'Wohndaten', 'Weitere Angaben', 'Zahlung', 'Dokumente & Abschluss']) {
        await button(tab,'Weiter').click()
        await expect(tab.getByRole('tab', {name:new RegExp('^'+step)})).toHaveAttribute('aria-selected','true')
    }
    await tab.getByLabel('Nachricht', {exact:true}).fill('Aufnahme Laufgruppe')
    const privacy = tab.locator('label').filter({ hasText: label }).getByRole('checkbox')
    await expect(privacy).toBeVisible()
    await button(tab,'Anfrage senden').click()
    await expect(button(tab,'Anfrage senden')).toBeVisible()
    await privacy.check()
    await button(tab,'Anfrage senden').click()
    await expect(tab.getByText('Anfrage gesendet',{exact:true})).toBeVisible()
    await noOverflow(tab)
}


test('T19-08 Pflichtdokument bearbeiten und nur für neue Anträge ändern',async({page,browser,baseURL})=>{
    const {A}=await setup(page,baseURL)
    const apply=async(login,title)=>{
        const tab=await account(browser,page,baseURL,login)
        try {await applyToClub(tab,A,title)} finally {await tab.context().close()}
    }
    const before='Datenschutz im Testverein'
    const after='Datenschutz für Laufgruppen'
    await apply(A.firstApplicant,before)
    await page.goto('/club-memberships?club_id='+A.id+'&tab=rules')
    await wizard(page,6).click()
    const doc=page.locator('article').filter({hasText:before})
    const title=page.getByPlaceholder('z. B. Datenschutzinformation')
    if(!await title.isVisible())await doc.getByRole('button',{name:/Datenschutz im Testverein/}).click()
    await title.fill(after)
    await expect(page.getByRole('checkbox',{name:/Bestätigung erforderlich/})).toBeChecked()
    await wizard(page,7).click()
    const saved=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/membership/settings'))
    await button(page,'Regeln speichern').click()
    expect((await saved).status()).toBeLessThan(400)
    await expect.poll(async()=>(await currentClub(page,A)).membership_application_documents[0]?.title).toBe(after)
    await apply(A.secondApplicant,after)
    const requests=(await currentClub(page,A)).club_requests
    for(const [name,label] of [[A.firstApplicant,before],[A.secondApplicant,after]]){
        const matches=requests.filter(r=>r.user?.email?.startsWith(name))
        expect(matches).toHaveLength(1)
        expect(JSON.stringify(matches[0].accepted_documents)).toContain(label)
    }
    await noOverflow(page)
})

test('T20-02 T20-03 Rechnung mit vollständiger Zahlung per Tastatur erfassen',async({page,baseURL})=>{
    const {A}=await setup(page,baseURL)
    await visit(page,A)
    const member=memberRow(page,'Laufgruppe 02')
    const memberId=(await currentClub(page,A)).members.find(m=>m.name==='Laufgruppe 02').id
    await button(member,'Rechnung').click()
    const form=member.locator('form').filter({has:page.getByLabel('Titel',{exact:true})})
    const field=(label)=>form.getByLabel(label,{exact:true})
    await expect(field('Betrag')).toHaveValue('12.00')
    await expect(field('Zeitraum bis')).toHaveValue('2026-04-30')
    await field('Titel').fill('Jahresauftakt')
    await field('Betrag').fill('29.95')
    await field('Zeitraum von').fill('2026-02-01')
    await field('Zeitraum bis').fill('2026-02-28')
    await field('Fällig am').fill('2026-02-20')
    await field('Beschreibung optional').fill('Lauftreff')
    const paid=form.getByRole('checkbox',{name:/Bereits bezahlt/})
    await paid.focus()
    await page.keyboard.press('Space')
    await expect(form.getByRole('checkbox',{name:/Kulanz/})).toBeDisabled()
    await form.getByRole('combobox',{name:'Zahlungsart'}).selectOption('bank_transfer')
    await field('Zahlungsdatum').fill('2099-01-01')
    await button(form,'Erstellen').click()
    const paymentDate=form.getByLabel(/^Zahlungsdatum/)
    await expect(paymentDate).toHaveAttribute('aria-invalid','true')
    await paymentDate.fill('2026-02-14')
    await field('Referenz').fill('ZAHL-01')
    await page.keyboard.press('Tab')
    await expect(field('Notiz')).toBeFocused()
    await field('Notiz').fill('Überweisung erhalten')
    await page.keyboard.press('Tab')
    await expect(button(form,'Erstellen')).toBeFocused()
    await noOverflow(page)
    const saved=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/members/'+memberId+'/invoices'))
    await page.keyboard.press('Enter')
    const response=await saved
    expect(response.status()).toBe(201)
    const entries=(await response.json()).data.invoices.filter(i=>i.title==='Jahresauftakt')
    expect(entries).toHaveLength(1)
    expect(entries[0]).toMatchObject({status:'paid',outstanding_amount:'0.00'})
    expect(entries[0].payments).toHaveLength(1)
    expect(entries[0].payments[0]).toMatchObject({method:'bank_transfer',reference:'ZAHL-01'})
    await expect(form).toHaveCount(0)
    await expect(page.getByText('Jahresauftakt',{exact:true}).first()).toBeVisible()
    await noOverflow(page)
})
