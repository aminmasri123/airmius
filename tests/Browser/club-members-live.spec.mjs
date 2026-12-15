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

async function setup(page, baseURL, fixture = 'seed-members') {
    page.setDefaultTimeout(9_000)
    const { stdout } = await run(process.execPath, ['scripts/browser-qa.mjs', fixture])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const { clubs, login: username } = JSON.parse(line.slice('BROWSER_QA_WORKSPACE='.length))
    await login(page, baseURL, username + '@airmius.test')
    return clubs
}

const visit = (page, club, suffix = '') =>
    page.goto('/club-memberships?club_id=' + club.id + '&tab=members' + suffix)

const file = (text) => ({ name: 'Mitglieder.csv', mimeType: 'text/csv', buffer: Buffer.from(text) })
const choose = async (page, text) => {
    await page.locator('#club-member-import-file').setInputFiles(file(text))
    await button(page, 'Vorschau prüfen').click()
    await expect(page.locator('#club-member-import-preview-title')).toBeVisible()
}

const record = (page, name) => page.locator('article').filter({ has: page.getByRole('heading', { name, exact: true }) })

test('T18-05 T18-06 T18-07 Import, Spalten, Fehlerbericht und Wiederholung', async ({page, baseURL}) => {
    const { A, B } = await setup(page, baseURL)
    await visit(page, A)
    const preview = page.locator('form:has(#club-member-import-file)')
    const importButton = button(page, 'Importieren').first()
    const csv = [
        'Name;Kontakt;Eintritt;Mitgliedsnummer', '',
        'Jörg Müller;joerg@example.test;01.12.2026;M-12',
        'Doppelt;JOERG@example.test;;',
        'Fehler;falsch@example.test;31.02.2026;',
        'Fehlend;;;',
        'Andere Person;' + B.memberLogin + '@airmius.test;01.12.2026;',
    ].join('\n')
    await importButton.click()
    await choose(page, csv)
    await expect(button(preview, 'Import starten')).toBeDisabled()
    await preview.getByRole('combobox', { name:'E-Mail', exact:true }).selectOption('1')
    await button(preview, 'Vorschau prüfen').click()
    await expect(preview).toContainText('2 von 5 Zeilen')
    await expect(preview).toContainText('Zeile 4')
    await expect(preview).toContainText('Zeile 5: Ungültiges Datum')
    await expect(preview).toContainText('Zeile 6')
    await expect(preview).not.toContainText('Konto verknüpfen')
    await expect(preview).not.toContainText('{valid}')
    await expect(preview.getByRole('row')).toHaveCount(3)
    await expect(record(page, 'Jörg Müller')).toHaveCount(0)
    await noOverflow(page)
    await button(preview, 'Import starten').click()
    await expect(preview).toBeHidden()
    await expect(page.getByRole('status').filter({hasText:'2 gespeichert'})).toContainText('3 übersprungen')
    await expect(record(page, 'Jörg Müller')).toContainText('M-12')
    await expect(record(page, 'Andere Person')).toContainText('nicht gesendet')
    await expect(record(page, 'Fehler')).toHaveCount(0)
    await importButton.click()
    await choose(page, 'Name;E-Mail;Eintritt\nJörg Neu;joerg@example.test;\nKorrigiert;falsch@example.test;28.02.2026')
    await expect(preview).toContainText('Mitglied aktualisieren')
    await button(preview, 'Import starten').click()
    await expect(preview).toBeHidden()
    await expect(record(page, 'Jörg Neu')).toContainText('M-12')
    await expect(record(page, 'Jörg Müller')).toHaveCount(0)
    await expect(record(page, 'Korrigiert')).toHaveCount(1)
    await noOverflow(page)
    await visit(page, B)
    await expect(record(page, 'Jörg Neu')).toHaveCount(0)
    await visit(page, A)
    await expect(record(page, 'Jörg Neu')).toHaveCount(1)
    await expect(record(page, 'Korrigiert')).toHaveCount(1)
})

test('T18-01 T18-03 Externes Mitglied über den Cockpit-Einstieg anlegen, bearbeiten und einladen', async ({page, baseURL}) => {
    const { A, B } = await setup(page, baseURL)
    await visit(page, A, '&add_member=1')
    const form = page.locator('form:has(#email-member-0-name)')
    await form.getByRole('checkbox').first().uncheck()
    await form.locator('#email-member-0-name').fill('Nele Neu')
    await form.locator('#email-member-0-email').fill('nele@example.test')
    await noOverflow(page)
    await form.locator('button:not([type]),button[type=submit]').last().click()
    await expect(form).toBeHidden()
    const old = record(page, 'Nele Neu')
    await expect(old).toContainText('nicht gesendet')
    await button(old, 'Bearbeiten').click()
    const edit = page.locator('form').filter({has:page.getByRole('heading', {name:'Externe Personenakte bearbeiten'})})
    await edit.getByLabel('Name',{exact:true}).fill('Nele Geändert')
    await button(edit, 'Speichern').click()
    const updated = record(page, 'Nele Geändert')
    await expect(updated).toHaveCount(1)
    await button(updated, 'Einladung/Verknüpfung').click()
    await expect(updated).toContainText('Einladung: gesendet')
    await visit(page, B)
    await expect(record(page, 'Nele Geändert')).toHaveCount(0)
    await visit(page, A)
    await expect(updated).toContainText('Einladung: gesendet')
    await noOverflow(page)
})

const currentClub = async (page, A) => {
    const response = await page.request.get('/club-memberships?club_id=' + A.id + '&tab=members', {
        headers:{'X-Inertia':'true', 'Accept':'text/html, application/xhtml+xml'},
    })
    expect(response.status()).toBe(200)
    const { props } = await response.json()
    return props.clubs.find(c => c.id === A.id)
}

test('T18-02 T18-04 Einladung erst nach Annahme mit passendem Konto', async ({page, baseURL, browser}) => {
    const { A, B, C } = await setup(page, baseURL)
    await visit(page, A, '&add_member=1')
    const email = B.memberLogin + '@airmius.test'
    const form = page.locator('form:has(#email-member-0-name)')
    await form.getByRole('checkbox').first().check()
    await form.locator('#email-member-0-name').fill('Eingeladene Person')
    await form.locator('#email-member-0-email').fill(email)
    await button(form, 'Mitglieder speichern').click()
    await expect(form).toBeHidden()
    const invited = record(page, 'Eingeladene Person')
    await expect(invited).toContainText('Einladung: gesendet')
    const before = await currentClub(page, A)
    expect(before.members.some(m => m.id === B.memberId)).toBeFalsy()
    const link = new URL(before.external_members.find(m => m.email === email).invitation_url).pathname
    const wrong = await account(browser, page, baseURL, A.memberLogin)
    const correct = await account(browser, page, baseURL, B.memberLogin)
    try {
        expect((await wrong.goto(link)).status()).toBe(403)
        expect((await correct.goto(C.expiredPath)).status()).toBe(410)
        expect((await currentClub(page, A)).members.some(m => m.id === B.memberId)).toBeFalsy()
        expect((await correct.goto(link)).status()).toBe(200)
        await visit(page,A)
        await expect(invited).toHaveCount(0)
        const after = await currentClub(page,A)
        expect(after.members.filter(m => m.id === B.memberId)).toHaveLength(1)
        expect(after.external_members.some(m => m.email === email)).toBeFalsy()
        expect((await correct.goto(link)).status()).toBe(404)
        expect((await currentClub(page, B)).members.filter(m => m.id === B.memberId)).toHaveLength(1)
        await noOverflow(page)
    } finally {
        await Promise.all([wrong.context().close(), correct.context().close()])
    }
})

test('T18-16 Verlauf verzeichnet das richtige Konto und bleibt in A', async ({page, baseURL}) => {
    const { A, B } = await setup(page, baseURL)
    await visit(page,A)
    await button(page, 'Importieren').first().click()
    await choose(page, 'Name;E-Mail\nIda;ida@example.test')
    await button(page, 'Import starten').click()
    const member = record(page, 'Ida')
    await button(member, 'Verlauf').click()
    const form = page.locator('form:has(input[type=date]):has(textarea)').filter({has:button(page,'Speichern')})
    await form.locator('select').first().selectOption('note')
    await form.locator('input:not([type])').first().fill('Erster Kontakt')
    await form.locator('textarea').fill('Notiz nur in A')
    await button(form,'Speichern').click()
    const note = record(page, 'Erster Kontakt')
    await expect(note).toContainText('Notiz nur in A')
    await expect(note).toContainText('QA Leitung')
    await noOverflow(page)
    await visit(page,B)
    expect((await currentClub(page,B)).member_timeline_entries.some(e=>e.title === 'Erster Kontakt')).toBeFalsy()
    await visit(page,A)
    await button(member,'Verlauf').click()
    await expect(note).toContainText('QA Leitung')
    await button(note,'Löschen').click()
    await expect(note).toHaveCount(0)
    expect((await currentClub(page,A)).member_timeline_entries.some(e=>e.title === 'Erster Kontakt')).toBeFalsy()
})

test('T18-08 Dublette erst nach Bestätigung mit passender Akte zusammenführen', async ({page, baseURL}) => {
    const { A, B } = await setup(page, baseURL)
    await visit(page, B)
    const email = B.secondLogin + '@airmius.test'
    const person = record(page, 'Externe Dublette')
    await expect(person).toContainText(B.second)
    await button(person, 'Prüfen & zusammenführen').click()
    const field = page.locator('#duplicate-confirm-email')
    const submit = button(page, 'Jetzt zusammenführen')
    await page.locator('input[value=keep_registered]').check()
    await field.fill('falsch@example.test')
    await submit.click()
    await expect(page.getByText('Die Bestätigungs-E-Mail stimmt nicht mit dem externen Datensatz überein.')).toBeVisible()
    await expect(person).toHaveCount(1)
    await field.fill(email)
    await submit.click()
    await expect(person).toHaveCount(0)
    await expect(field).toBeHidden()
    const after = await currentClub(page, B)
    const members = after.members.filter(m => m.email === email)
    expect(members).toHaveLength(1)
    expect(Number(members[0].pivot.contribution_amount)).toBe(14)
    expect(members[0].pivot.contribution_interval).toBe('monthly')
    expect(members[0].pivot.membership_status).toBe('active')
    expect(members[0].pivot.family_group_key).toBe('familie-zwei')
    const entry = after.member_timeline_entries.find(e => e.title === 'Erste Begegnung')
    expect(entry.subject_type).toBe('member')
    expect(entry.subject_id).toBe(members[0].id)
    expect((await currentClub(page, A)).member_timeline_entries.some(e=>e.title === 'Erste Begegnung')).toBeFalsy()
    await noOverflow(page)
})
