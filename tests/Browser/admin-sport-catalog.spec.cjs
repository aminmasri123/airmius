const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')

function compile(path, name) {
    const source = readFileSync(path, 'utf8')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', `<script setup>
            const { computed, ref, reactive, watch } = Vue
            const useForm = value => window.adminForm?.(value) ?? Vue.reactive(value)
            const useI18n = () => ({t: key => key, te: key => !key.startsWith('sports.'), locale: ref('de')})
        `)
    const compiled = compileScript(parse(source, { filename:path }).descriptor, { id:name, inlineTemplate:true })
    return compiled.content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
}


async function mount(page, name) {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({path:require.resolve('vue/dist/vue.global.prod.js')})
    const path = 'resources/js/Pages/Auth/Dashboard/' + name + '/Index.vue'
    await page.addScriptTag({content:'(() => {' + compile(path, name) + '})()'})
    await page.evaluate((name) => {
        window.route = (key,id) => id ? key + '/' + id : key
        window.writes = []
        window.adminForm = (defaults) => {
            const keys = Object.keys(defaults)
            let transform = data => data
            const form = Vue.reactive({
                ...defaults, errors:{}, processing:false,
                data() { return Object.fromEntries(keys.map(key => [key,form[key]])) },
                get isDirty() { return JSON.stringify(form.data()) !== JSON.stringify(defaults) },
                defaults(value) { defaults = value },
                clearErrors() { form.errors = {} },
                transform(fn) { transform = fn; return form },
                put(path) { window.writes.push({path,body:JSON.parse(JSON.stringify(transform(form.data())))}) },
            })
            return form
        }
        const entries = Array.from({length:151},(_,n) => ({
            id:n+1, name:'Läufe 🥇 '+(n+1), label:'Läufe 🥇 '+(n+1), key:'run_'+(n+1),
            icon:'las la-medal', trigger:'xp', threshold:n+1, actor_type:'sportler',
            is_active:true, xp_amount:4, category:'QA', trust_delta:1, slug:'qa-'+(n+1),
            usage_count:n===150?1:0, users_count:n===150?1:0,
        }))
        const props = name === 'Sports' ? {sports:entries} : name === 'Badges' ? {badges:entries}
            : {rules:{sportler:{QA:entries},trainer:{QA:[]}}}
        const app = Vue.createApp(window[name],props)
        app.component('AppLayout',{template:'<div><slot /></div>'})
        app.component('Head',{template:'<span></span>'})
        app.component('DeleteConfirmModal',{template:'<span></span>'})
        app.config.globalProperties.route = window.route
        app.mount('#app')
    },name)
}

test('T33-21 badge at 151 previews a new icon and keeps its award',async({page})=>{
    await mount(page,'Badges')
    await expect(page.locator('article')).toHaveCount(25)
    await page.getByRole('searchbox').fill('151')
    const row = page.locator('article')
    await expect(row).toHaveCount(1)
    await row.getByPlaceholder('las la-medal').fill('las la-star')
    await expect(row.locator('i.la-star')).toHaveCount(1)
    await expect(row.getByText('Löschen')).toBeDisabled()
    await row.getByText('Speichern').click()
    expect(await page.evaluate(()=>window.writes[0])).toMatchObject({path:'admin.badges.update/151',body:{key:'run_151',icon:'las la-star'}})
})

test('T33-21 T35-12 only changed XP rule is submitted after switching actor',async({page})=>{
    await mount(page,'GamificationRules')
    await page.getByRole('searchbox').fill('151')
    await page.locator('article input[type=number]').first().fill('42')
    await page.getByText('gamification_rules.actors.trainer',{exact:true}).click()
    await page.getByText('gamification_rules.actors.sportler',{exact:true}).click()
    await page.getByRole('searchbox').fill('151')
    await expect(page.locator('article input[type=number]').first()).toHaveValue('42')
    await page.getByText('gamification_rules.save',{exact:true}).click()
    expect(await page.evaluate(()=>window.writes[0].body.rules)).toEqual([expect.objectContaining({id:151,xp_amount:42})])
})

test('T33-21 T35-12 used sport protected and draft is retained when changing selection',async({page})=>{
    await mount(page,'Sports')
    const select = id => page.getByText('Läufe 🥇 '+id,{exact:true}).first().click()
    await select(151)
    await expect(page.getByText('sports_admin.actions.delete',{exact:true})).toBeDisabled()
    await page.getByLabel('sports_admin.fields.name').first().fill('Zwischenstand 🥇')
    await select(150)
    await expect(page.getByText('sports_admin.actions.delete',{exact:true})).toBeEnabled()
    await select(151)
    expect(await page.locator('input').evaluateAll(inputs=>inputs.some(el=>el.value==='Zwischenstand 🥇'))).toBe(true)
    await page.getByLabel('sports_admin.fields.name').first().fill('Läufe 🥇 151')
    await select(150)
    await select(151)
    await expect(page.getByLabel('sports_admin.fields.name').first()).toHaveValue('Läufe 🥇 151')
})
