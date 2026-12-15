import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect as baseExpect, test as base } from '@playwright/test'

const expect = baseExpect.configure({ timeout: 15000 })
const test = base.extend({ lifecycleFixture: ['browser-qa', { option: true }] })
const button = (root, name) => root.getByRole('button', { name, exact: true })
const submitted = (page, method, path) => page.waitForResponse(response =>
    response.request().method() === method && new URL(response.url()).pathname === path, { timeout: 20000 })

async function accounts({ page, browser, baseURL, lifecycleFixture, request }, scenario) {
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(['browser-qa', 'qa15-nutrition', 'browser-qa-club-keys']).toContain(lifecycleFixture)
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = lifecycleFixture !== 'qa15-nutrition' ? 'scripts/browser-qa.mjs' : 'tmp/qa15-nutrition/isolated24.mjs'
    const { stdout } = await promisify(execFile)(process.execPath, [script, ...(lifecycleFixture === 'browser-qa-club-keys' ? ['--club-keys'] : []), 'seed-club-lifecycle'])
    const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_CLUB_LIFECYCLE=')).split('=')[1])
    const { password } = JSON.parse(await readFile(new URL('../../tmp/' + lifecycleFixture + '/credentials.json', import.meta.url), 'utf8'))
    const sessions = []
    const loginAs = async (tab,{login,recovery},path) => {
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
        if (recovery) {
            await tab.waitForURL(/two-factor-challenge/)
            await button(tab, 'Wiederherstellungscode').click()
            await enterSecret(tab.locator('#recovery_code'), recovery)
            await tab.locator('form button[type="submit"]').click()
            await expect(tab).not.toHaveURL(/two-factor-challenge/)
            await tab.goto('/user/confirm-password?locale=de')
            await enterSecret(tab.locator('#password'),password)
            await tab.locator('form').getByRole('button',{name:/Bestätigen|Confirm/}).click()
            await expect(tab).not.toHaveURL(/confirm-password/)
            await tab.goto(path)
        }
        await tab.waitForURL(url => url.pathname === path.split('?')[0], {timeout: 26000})
        await expect(tab.locator('main')).toBeVisible()
    }
    const signIn = async (account, path) => {
        const tab = sessions.length ? await browser.newPage({ baseURL, viewport: page.viewportSize() }) : page
        sessions.push(tab)
        await tab.context().route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await tab.context().routeWebSocket('**/*', socket => socket.close())
        await loginAs(tab,account,path)
        return tab
    }
    try {
        await scenario({ ...fixture, signIn, script })
    } finally {
        for (const other of sessions.slice(1)) await other.context().close()
    }
}

async function api(page, method, url, data, expected = 200) {
    await page.waitForFunction(() => typeof window.axios === 'function')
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

const clubPath = club => '/clubs/' + club.id
const adminPath = club => '/admin/clubs/' + club.id
const trigger = (page, club) => page.locator('#club-status-' + club.id + ':visible, #club-mobile-status-' + club.id + ':visible')
const row = (page, club) => trigger(page,club).locator('xpath=ancestor::tr | ancestor::article').last()
const enterSecret = (input, value) => input.evaluate((field, secret) => {
    field.value = secret
    field.dispatchEvent(new Event('input', { bubbles: true }))
}, value)

async function confirmClub(page, club, text) {
    await button(row(page,club), 'Verein endgültig löschen').click()
    await expect(page.getByText('Verein „' + club.name + '“ löschen')).toBeVisible()
    await expect(page.getByText(/sofort. Die 30-tägige Bedenkzeit für Besitzer entfällt/)).toBeVisible()
    await fits(page)
    if (!text) {
        await button(page, 'Abbrechen').last().click()
        return
    }
    await page.getByPlaceholder(club.name).fill(text)
    await button(page, 'Endgültig löschen').click()
}

test('T33-04 | Plattform braucht exakten Namen, beachtet Finanzsperre und löscht eigenen Testverein sofort', async ({page, browser, baseURL, lifecycleFixture, request}) => {
    await accounts({page, browser, baseURL, lifecycleFixture, request}, async ({admin, owner, member, signIn, id, A, B, C}) => {
        expect(C.name).toBe('QA24 C ' + id)
        await signIn(admin, '/admin/clubs?query=' + id)
        await expect(row(page,C)).toContainText(C.name)
        await confirmClub(page,C,null)
        await expect(row(page,C)).toContainText(C.name)
        await confirmClub(page,C,B.name)
        await expect(page.getByText(/eingegebene Vereinsname stimmt nicht/).first()).toBeVisible()
        await expect(row(page,C)).toContainText(C.name)
        await confirmClub(page,A,A.name)
        await expect(main(page)).toContainText('Vereine mit Finanzunterlagen')
        await expect(row(page,A)).toContainText(A.name)
        await fits(page)
        const manager = await signIn(owner, clubPath(C) + '/settings/deletion')
        await expect(main(manager)).toContainText('30-tägige Bedenkzeit')
        await expect(manager.locator('#club-deletion-identity')).toBeVisible()
        await api(manager,'delete','/api/v1' + adminPath(C), {confirmation_name:C.name}, 403)
        const athlete = await signIn(member,clubPath(C))
        await api(athlete,'get','/api/v1/events/' + C.event)
        await api(athlete,'get','/api/v1/teams/' + C.team)
        const deletion = submitted(page, 'DELETE', adminPath(C))
        await confirmClub(page,C,C.name)
        expect([302,303]).toContain((await deletion).status())
        await expect(trigger(page,C)).toHaveCount(0)
        await expect(row(page,B)).toContainText(B.name)
        await page.reload()
        await expect(trigger(page,C)).toHaveCount(0)
        await expect(row(page,A)).toContainText(A.name)
        await api(athlete,'get','/api/v1/events/' + C.event, undefined,404)
        await api(athlete,'get','/api/v1/teams/' + C.team, undefined,404)
        await api(athlete,'get','/api/v1/events/' + B.event)
        await api(manager,'get','/api/v1' + clubPath(C), undefined,404)
        await api(manager,'get','/api/v1' + clubPath(B))
        await manager.goto('/notifications')
        const note = main(manager).locator('[data-notification-id]').filter({hasText:C.name})
        await expect(note).toContainText('durch die Plattformverwaltung endgültig gelöscht')
        await expect(note).toHaveCount(1)
        await fits(manager)
    })
})

async function compareCalendar(page, A, B, active) {
    await page.goto('/events')
    const day = main(page).locator('button').filter({ hasText: B.training })
    await day.click()
    await expect(main(page).getByRole('link',{name:B.training, exact:true})).toBeVisible()
    await expect(main(page).getByRole('link',{name:A.training, exact:true})).toHaveCount(active ? 1 : 0)
    if (!active) await expect(main(page)).not.toContainText(A.training)
    await api(page,'get','/api/v1/events/' + A.event, undefined,active?200:404)
    await api(page,'get','/api/v1/events/' + B.event)
    await fits(page)
}

async function compareInvoices(page,A,B) {
    await page.goto('/settings?locale=de&tab=billing')
    for (const club of [A,B]) {
        const line = page.locator('tr[id^="billing-club_invoice-"]').filter({ hasText: club.bill })
        await expect(line).toContainText(/12,00\s*€/)
        const [file] = await Promise.all([
            page.waitForEvent('download'),
            line.getByRole('link',{name:'PDF'}).click(),
        ])
        const parts = []
        for await (const chunk of await file.createReadStream()) parts.push(chunk)
        expect(Buffer.concat(parts).toString('latin1').startsWith('%PDF-')).toBe(true)
    }
    await fits(page)
}

test('T08-09 T08-10 | Zwei Vereinskalender, Beiträge und genehmigter Austritt mit Stichtag', async ({page, browser, baseURL, lifecycleFixture, request}) => {
    await accounts({page, browser, baseURL, lifecycleFixture, request}, async ({owner, member, finance, signIn, script, id, exit, A, B}) => {
        await signIn(member, clubPath(B))
        await expect(main(page)).toContainText(B.name)
        await compareCalendar(page,A,B,true)
        await compareInvoices(page,A,B)
        await page.goto(clubPath(A))
        await button(main(page),'Austritt beantragen').first().click()
        const popup = page.getByRole('dialog',{ name:'Austritt beantragen' })
        await popup.locator('input[type=date]').fill(exit)
        const reason = 'Umzug ' + id
        await popup.locator('textarea').fill(reason)
        const send = submitted(page,'POST',clubPath(A) + '/membership-termination-requests')
        await button(popup,'Anfrage senden').click()
        expect([302,303]).toContain((await send).status())
        await expect(main(page)).toContainText('Austritt ist beantragt')
        const inbox = '/club-memberships?tab=requests&club_id=' + A.id
        const reviewer = await signIn(finance, inbox)
        await expect(main(reviewer)).not.toContainText(reason)
        await expect(main(reviewer).locator('article').filter({hasText:member.name})).toHaveCount(0)
        const manager = await signIn(owner, inbox)
        const card = main(manager).locator('article').filter({hasText:member.name})
        await expect(card).toContainText(/Austritt/)
        await expect(card).toContainText(reason)
        await expect(card).toContainText(exit.split('-').reverse().join('.'))
        await expect(button(card,'Angaben nachfordern')).toHaveCount(0)
        await expect(card).not.toContainText('möchte Vereinsmitglied werden')
        await expect(button(card,'Warteliste')).toHaveCount(0)
        await fits(manager)
        const approved = manager.waitForResponse(response => response.request().method()==='POST'
            && new URL(response.url()).pathname.startsWith('/api/v1' + clubPath(A) + '/membership-requests/')
            && new URL(response.url()).pathname.endsWith('/approve'))
        await button(card,'Annehmen').click()
        expect((await approved).status()).toBe(200)
        await expect(card).toHaveCount(0)
        await api(page,'get','/api/v1/events/' + A.event)
        const {stdout} = await promisify(execFile)(process.execPath, [script,'process-club-exit',id])
        expect(stdout.includes('BROWSER_QA_CLUB_EXIT=processed')).toBe(true)
        await compareCalendar(page,A,B,false)
        await compareInvoices(page,A,B)
        await api(page,'get','/api/v1/teams/' + A.team, undefined,404)
        await api(page,'get','/api/v1/teams/' + B.team)
        await page.goto(clubPath(B))
        await expect(button(main(page),'Austritt beantragen').first()).toBeVisible()
    })
})

test('T17-01 T17-05 | Neuanlage, unabhängige Prüfung, Ablehnung, Korrektur und Freigabe', async ({page, browser, baseURL, lifecycleFixture, request}) => {
    await accounts({page, browser, baseURL, lifecycleFixture, request}, async ({admin, member, signIn, id}) => {
        await signIn(member, '/teams')
        const before = await api(page, 'get', '/api/v1/clubs?mine=1')
        expect(before.some(club => club.can_delete)).toBe(false)
        const name = 'QA24 Prüfung ' + id
        const reference = 'REG-' + id
        await page.getByRole('button', { name: /Verein registrieren/ }).click()
        const modal = page.locator('body > div.fixed').filter({ hasText: 'Verein registrieren' })
        await modal.getByPlaceholder('Vereinsname', { exact: true }).fill(name)
        await modal.getByText('Offizielle Prüfung beantragen', { exact: true }).click()
        await modal.getByPlaceholder(/Verbandsnummer/).fill('VR 123A')
        await button(modal, 'Weiter').click()
        await modal.getByPlaceholder('Stadt', { exact: true }).fill('Testort')
        await modal.getByPlaceholder('PLZ', { exact: true }).fill('12345')
        await button(modal, 'Weiter').click()
        await expect(modal).toContainText('VR 123A')
        await fits(page)
        const posted = submitted(page, 'POST', '/clubs')
        await button(modal, 'Speichern').click()
        expect((await posted).status()).toBe(302)
        await expect(modal).toHaveCount(0)
        const clubs = await api(page, 'get', '/api/v1/clubs?mine=1')
        const club = clubs.find(c => c.name === name)
        expect(club).toMatchObject({ verification_status: 'pending_verification', city: 'Testort', is_official: false, can_delete: true, owner_id: member.id })
        const self = await api(page,'get','/api/v1/me')
        expect([...self.roles].sort()).toEqual(['club_owner','player'])
        expect(self.permissions).not.toContain('system.manage')
        await api(page,'patch','/api/v1/admin/platform/clubs/'+club.id+'/verification-status', {verification_status:'verified'},403)
        await page.goto(clubPath(club))
        const profile = page.locator('form').filter({hasText:'Vereinsdaten speichern'})
        const register = profile.locator('label').filter({hasText:/Registernummer/}).locator('+ input')
        const update = async number => {
            await register.fill(reference)
            await profile.getByPlaceholder(/Verbandsnummer/).fill(number)
            const saved = submitted(page,'PUT',clubPath(club))
            await button(profile,'Vereinsdaten speichern').click()
            expect((await saved).status()).toBe(303)
            await expect(button(profile,'Vereinsdaten speichern')).toBeEnabled()
            await page.reload()
            await expect(profile).toContainText('Wartet auf Prüfung')
            await expect(register).toHaveValue(reference)
            await expect(profile.getByPlaceholder(/Verbandsnummer/)).toHaveValue(number)
        }
        await update('A-' + id)
        const reviewer = await signIn(admin, '/admin/club-verifications?query=' + reference)
        const card = main(reviewer).locator('article').filter({hasText:name})
        await expect(card).toContainText(reference)
        const decide = async (label, action, note) => {
            await card.locator('textarea').fill(note)
            const saved = submitted(reviewer,'PUT','/admin/club-verifications/'+club.id+'/'+action)
            await button(card,label).click()
            expect([302,303]).toContain((await saved).status())
            await page.reload()
            await expect(profile).toContainText(note)
        }
        await decide('Ablehnen','reject','Register ergänzen')
        await expect(profile).toContainText('Abgelehnt')
        await update('B-' + id)
        await reviewer.reload()
        await expect(card.locator('input[type="checkbox"]')).toBeChecked()
        await decide('Freigeben','approve','Unterlagen vollständig')
        await expect(profile).toContainText('Freigegeben')
        const reviewed = await api(page,'get','/api/v1' + clubPath(club))
        expect(reviewed.verification_status).toBe('verified')
        expect(reviewed.is_official).toBe(true)
        await fits(page)
        await fits(reviewer)
    })
})
