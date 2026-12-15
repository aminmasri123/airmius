import {execFile} from 'node:child_process'
import {readFile} from 'node:fs/promises'
import {promisify} from 'node:util'
import {expect, test as base} from '@playwright/test'

const test = base.extend({isolationFixture:['browser-qa',{option:true}]})
const button = (where,name) => where.getByRole('button',{name,exact:true})
const fit = async (area, stage) => {
    await expect.poll(() => area.evaluate(root => {
        const nodes = [document.documentElement, root, ...root.querySelectorAll(
            'h1, h2, h3, h4, p, button, a, article, table, td, [role=tabpanel], .club-person, select[multiple], select[multiple] option'
        )]
        return nodes.filter(n => n.clientWidth && n.scrollWidth > n.clientWidth+2)
            .map(n => [n.tagName, n.textContent.trim().slice(0,38), n.clientWidth, n.scrollWidth])
    }), {message:stage}).toEqual([])
}

test('T37-07 | Vereinsnamen, Rechnungen und Aufgaben bei doppelter Grundschrift', async ({page, baseURL, request, isolationFixture})=>{
    test.setTimeout(180000)
    const origin = new URL(baseURL).origin
    expect(new URL(origin).hostname).toBe('127.0.0.1')
    expect(['browser-qa','qa15-nutrition']).toContain(isolationFixture)
    const health = await request.get('/up',{maxRedirects:0})
    expect(health.status()).toBe(200)
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const script = isolationFixture==='browser-qa'?'scripts/browser-qa.mjs':'tmp/qa15-nutrition/isolated30.mjs'
    const {stdout} = await promisify(execFile)(process.execPath,[script,'seed-readability'])
    const prefix = 'BROWSER_QA_READABILITY='
    const state = JSON.parse(stdout.split(/\r?\n/).find(row=>row.startsWith(prefix)).slice(prefix.length))
    const {password} = JSON.parse(await readFile('tmp/'+isolationFixture+'/credentials.json','utf8'))
    await page.route('**/*', route=>new URL(route.request().url()).origin===origin ? route.continue() : route.abort())
    await page.routeWebSocket('**/*',socket=>socket.close())
    await page.goto('/login?locale=de&redirect=%2Fteams')
    await button(page,'Nur notwendige').click()
    await page.locator('#email').fill(state.email)
    await page.locator('#password').evaluate((input,value)=>{
        input.value=value
        input.dispatchEvent(new Event('input',{bubbles:true}))
    },password)
    await button(page.locator('form'),'Anmelden').click()
    await page.waitForURL(u=>u.pathname==='/teams')
    const main = page.locator('main')
    const enlarge = async () => {
        await page.addStyleTag({content:'html {font-size:200% !important;}'})
        await expect(page.locator('html')).toHaveCSS('font-size','32px')
        await expect(main).toBeVisible()
    }
    await enlarge()
    for (const club of [state.Nord,state.Süd]){
        await expect(main.getByRole('link',{name:club.name,exact:true})).toBeVisible()
        const toggle = button(main,club.name+' · Teams')
        if(await toggle.getAttribute('aria-expanded')!=='true') await toggle.click()
        await expect(main.getByRole('link',{name:club.team,exact:true})).toBeVisible()
        const member = main.locator('.club-person').filter({hasText:state.name})
        await expect(member).toBeVisible()
        await expect(member.getByText(state.name,{exact:true})).not.toHaveCSS('text-overflow','ellipsis')
        await fit(main,'clubs')
    }
    await main.locator('a[href$="/'+state.Süd.id+'#member-card"]').click()
    const card = main.locator('#member-card')
    await expect(card).toContainText(state.Süd.name,{timeout:20000})
    await expect(card).toContainText(state.name)
    await fit(card,'membership')
    expect(await card.getByText(state.Süd.name,{exact:true}).evaluate(el=>el.clientWidth)).toBeGreaterThan(180)
    await page.goto('/settings?tab=billing')
    await enlarge()
    const records = main.getByRole('row').filter({hasText:state.Nord.title})
    await expect(records).toBeVisible()
    await expect(main.getByRole('tab',{name:'Zahlungen',exact:true})).toHaveAttribute('aria-selected','true')
    for (const club of [state.Süd,state.Nord]) {
        const invoice = main.getByRole('row').filter({hasText:club.title})
        await expect(invoice).toContainText(club.name)
        await expect(invoice).toContainText(club.number)
        await expect(invoice).toContainText(club===state.Nord ? /73,46\s*€/ : /41,62\s*€/)
        await fit(invoice.locator('xpath=ancestor::table'),'billing')
        const downloading = page.waitForEvent('download')
        await invoice.locator('a[download]').click()
        const file = await downloading
        expect(file.suggestedFilename()).toContain(String(club.invoiceId))
        expect((await readFile(await file.path())).subarray(0,5).toString()).toBe('%PDF-')
    }
    await page.goto('/club-cockpit?club_id='+state.Nord.id+'&panel=tasks')
    await enlarge()
    const form = main.locator('form').filter({has:page.locator('input[maxlength="255"]')}).first()
    await expect(form).not.toHaveAttribute('inert','',{timeout:35000})
    const title = 'Vorbereitung der Leichtathletik-Jugendveranstaltung und Verpflegung '+state.suffix
    await form.locator('input[maxlength="255"]').first().fill(title)
    const description = 'Trainingszeiten und Abholung mit allen Beteiligten abstimmen.'
    await form.locator('textarea').first().fill(description)
    await fit(form,'basic')
    await form.getByRole('button',{name:/2 ·/}).click()
    await form.locator('select[multiple]').selectOption({label:state.name})
    await expect(form.locator('select[multiple] option:checked')).toHaveText(state.name)
    await form.locator('input[type=date]').fill(new Date().toISOString().slice(0,10))
    await fit(form,'planning')
    await form.getByRole('button',{name:/3 ·/}).click()
    await form.getByRole('button',{name:/Punkt hinzufügen/}).click()
    await form.locator('input[aria-label="Checkliste 1"]').fill('Hallenbelegung klären')
    await fit(form,'checklist')
    const created = page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith('/tasks'))
    await form.locator('button[type=submit]').click()
    const saved = await created
    expect(saved.status()).toBe(201)
    const task = (await saved.json()).data
    await expect(main.getByText(title,{exact:true}).first()).toBeVisible()
    await fit(main.locator('#club-task-'+task.id),'tasklist')
    await button(main,'Kalender').last().click()
    await main.getByText(title,{exact:true}).first().click()
    await expect(page.locator('#calendar-entry-title')).toHaveText(title)
    const modal = page.getByRole('dialog')
    await expect(modal).toContainText(description)
    await fit(modal,'modal')
    await modal.getByRole('button',{name:/Aufgabe bearbeiten/}).click()
    await expect(form.locator('input[maxlength="255"]').first()).toHaveValue(title)
    await form.locator('input[maxlength="255"]').first().fill(title+' korrigiert')
    const update = page.waitForResponse(r=>r.request().method()==='PUT'&&r.url().endsWith('/tasks/'+task.id))
    await button(form,'Speichern').click()
    expect((await update).status()).toBe(200)
    await page.reload()
    await enlarge()
    await expect(main.getByText(title+' korrigiert',{exact:true}).first()).toBeVisible()
})
