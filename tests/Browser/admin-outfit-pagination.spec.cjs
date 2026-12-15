const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')

function compile(path, name) {
    const source = readFileSync(path, 'utf8')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', `<script setup>
            const { computed, ref } = Vue
            const useForm = value => window.outfitForm?.(value) ?? Vue.reactive(value)
            const useI18n = () => ({t: key => key, te: key => !key.startsWith('sports.'), locale: ref('de')})
        `)
    const compiled = compileScript(parse(source, { filename:path }).descriptor, { id:name, inlineTemplate:true })
    return compiled.content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
}

test('T33-21 outfit lists retain the other page when switching tabs', async ({page}) => {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({path:require.resolve('vue/dist/vue.global.prod.js')})
    for (const name of ['AdminOutfitTabNav', 'AdminOutfitPaymentsPanel', 'AdminOutfitDeliveriesPanel', 'Outfits']) {
        const path = name === 'Outfits'
            ? 'resources/js/Pages/Auth/Dashboard/Admin/OutfitSubscriptions/Index.vue'
            : 'resources/js/Components/Admin/OutfitSubscriptions/' + name + '.vue'
        await page.addScriptTag({content:'(() => {' + compile(path, name) + '})()'})
    }
    await page.evaluate(() => {
        window.route = (key,id) => id ? key + '/' + id : key
        const state = Vue.reactive({})
        window.updates = []
        let reminders = 2
        let issue = {type:'exchange',status:'open', admin_note:'QA-Web'}
        window.router = {get(path, params, options) {
            window.requested = {path, params}
            render(params.subscriptions_page, params.deliveries_page)
            options.onFinish()
        }, post(path, params, options) {
            window.updates.push({path,params})
            state.subscriptions[0].payment_reminders_sent = ++reminders
            state.subscriptions[0].can_send_payment_reminder = false
            options.onFinish()
        }, put(path, params) {
            window.updates.push({path,params})
            issue = {type:'exchange',status:params.issue_status,admin_note:params.issue_admin_note}
            state.deliveries[0].issue = issue
        }}
        function render(sub, delivery) {
            state.subscriptions = [{id:sub, user:{name:'Abo ' + sub}, status:'pending_payment', payment_status:'pending',
                can_send_payment_reminder:sub === 5 && reminders < 3, payment_reminders_sent:reminders}]
            state.deliveries = [{id:delivery, subscription:{user:{name:'Lieferung ' + delivery}}, status:'planned',
                issue:delivery === 7 ? issue : null}]
            state.pagination = {
                subscriptions:{current_page:sub, last_page:5, total:101},
                deliveries:{current_page:delivery, last_page:7, total:151},
            }
        }
        render(4,6)
        const app = Vue.createApp({render:() => Vue.h(window.Outfits,{...state})})
        for (const name of ['AdminOutfitTabNav','AdminOutfitPaymentsPanel','AdminOutfitDeliveriesPanel']) {
            app.component(name,window[name])
        }
        app.mount('#app')
    })
    const button = name => page.getByRole('button',{name})
    await button('files.next').click()
    await expect(page.getByText('Abo 5',{exact:true})).toBeVisible()
    await expect(page.getByText('Gesamt · 101',{exact:true})).toBeVisible()
    await expect(button('files.next')).toBeDisabled()
    await button('Erinnern').click()
    await expect(button('Erinnern')).toBeDisabled()
    await button(/Lieferungen/).first().click()
    await button('files.next').click()
    await expect(page.getByText('Lieferung 7',{exact:true})).toBeVisible()
    await expect(page.getByText('Gesamt · 151',{exact:true})).toBeVisible()
    expect(await page.evaluate(() => window.requested)).toEqual({
        path:'admin.outfit-subscriptions.index',
        params:{tab:'deliveries',subscriptions_page:5,deliveries_page:7},
    })
    await page.locator('select').filter({has:page.locator('option[value="resolved"]')}).selectOption('resolved')
    const note = page.getByPlaceholder('outfit_admin.ui.customer_visible_note')
    await note.fill('QA-App')
    await button('Support speichern').click()
    expect(await page.evaluate(() => window.updates)).toMatchObject([
        {path:'admin.outfit-subscriptions.payment-reminder/5'},
        {path:'admin.outfit-deliveries.issue.update/7',params:{issue_status:'resolved',issue_admin_note:'QA-App'}},
    ])
    await button('files.back').click()
    await button('files.next').click()
    await expect(note).toHaveValue('QA-App')
    await button(/Zahlungen/).first().click()
    await button('files.back').click()
    await expect(page.getByText('Abo 4',{exact:true})).toBeVisible()
    expect(await page.evaluate(() => window.requested.params.deliveries_page)).toBe(7)
})

test('T33-21 outfit editor links the last sponsor and sport and removes both from the same plan', async ({page}) => {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({path:require.resolve('vue/dist/vue.global.prod.js')})
    for (const name of ['AdminOutfitPlansPanel', 'AdminOutfitSponsorChoice', 'Outfits']) {
        const path = name === 'Outfits'
            ? 'resources/js/Pages/Auth/Dashboard/Admin/OutfitSubscriptions/Index.vue'
            : 'resources/js/Components/Admin/OutfitSubscriptions/' + name + '.vue'
        await page.addScriptTag({content:'(() => {' + compile(path, name) + '})()'})
    }
    await page.evaluate(() => {
        window.route = (key,id) => key + '/' + id
        window.changes = []
        const state = Vue.reactive({
            selectedTab: 'plans',
            plans: Array.from({length:102}, (_, index) => ({
                id:index + 1, name:'Outfit ' + (index + 1), currency:'EUR', monthly_price_cents:1299,
                sports:index === 101 ? ['retired'] : [], items_per_box:3, is_active:true,
            })),
            sponsors: Array.from({length:501}, (_, index) => ({id:index+1,name:'Sponsor ' + (index+1)})),
            sports: Array.from({length:501}, (_, index) => ({id:index+1,name:'Game ' + (index+1),slug:'game-' + (index+1)})),
        })
        window.outfitForm = value => Vue.reactive({
            ...value, errors:{}, reset(){Object.assign(this,value);return this},clearErrors(){return this},
            transform(convert) {
                return { put:(url, options) => {
                    const data = convert(this)
                    window.changes.push({url, data:JSON.parse(JSON.stringify(data))})
                    Object.assign(state.plans[101], data)
                    options.onSuccess()
                }}
            },
        })
        const app = Vue.createApp({render:() => Vue.h(window.Outfits,{...state})})
        for (const name of ['AdminOutfitPlansPanel','AdminOutfitSponsorChoice']) app.component(name,window[name])
        app.mount('#app')
    })
    const button = name => page.getByRole('button',{name,exact:true})
    await expect(page.locator('article')).toHaveCount(25)
    await page.getByRole('searchbox',{name:'Pläne durchsuchen'}).fill('Outfit 102')
    await expect(page.locator('article')).toHaveCount(1)
    await button('Bearbeiten').click()
    await page.getByRole('searchbox',{name:'Sponsor suchen'}).fill('Sponsor 501')
    const sponsor = page.getByRole('combobox',{name:'Sponsor',exact:true})
    await sponsor.selectOption('501')
    await page.getByRole('searchbox',{name:'Sponsor suchen'}).fill('nichts')
    await expect(sponsor).toHaveValue('501')
    await page.getByPlaceholder('Sportart filtern und aus Liste wählen').fill('game-501')
    await button('Game 501').click()
    await button('Speichern').click()
    expect(await page.evaluate(() => window.changes[0])).toMatchObject({
        url:'admin.outfit-subscription-plans.update/102',
        data:{sponsor_id:501, sports:['retired','game-501'], monthly_price_cents:1299},
    })
    await button('Bearbeiten').click()
    await expect(sponsor).toHaveValue('501')
    await sponsor.selectOption('')
    await button('commerce.ui.remove retired').click()
    await button('commerce.ui.remove Game 501').click()
    await button('Speichern').click()
    expect(await page.evaluate(() => window.changes[1])).toMatchObject({
        url:'admin.outfit-subscription-plans.update/102',data:{sponsor_id:null,sports:[]},
    })
})
