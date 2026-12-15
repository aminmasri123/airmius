const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')

function compile(path, name) {
    const source = readFileSync(path, 'utf8')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', `<script setup>
            const { computed, ref, reactive, watch } = Vue
            const useForm = value => Vue.reactive({...value,errors:{}})
            const useI18n = () => ({t: key => key, n: String, te: () => false, locale: ref('de')})
        `)
    const compiled = compileScript(parse(source, { filename:path }).descriptor, { id:name, inlineTemplate:true })
    return compiled.content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
}

test('T33-21 audit filtering retains late job pages and disappears on loss of rights', async ({page}) => {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({path:require.resolve('vue/dist/vue.global.prod.js')})
    for (const [file, name] of [
        ['resources/js/Components/Admin/MailCenter/MailHistoryPager.vue', 'MailHistoryPager'],
        ['resources/js/Pages/Auth/Dashboard/Admin/MailCenter/Index.vue', 'MailCenter'],
    ]) {
        await page.addScriptTag({content:'(() => {' + compile(file, name) + '})()'})
    }
    await page.evaluate(() => {
        window.route = name => name
        const props = Vue.reactive({
            deliveries:{data:[], links:[], current_page:6,total:101},
            filters:{status:'failed',type:'invoice.created'},types:['invoice.created'],
            queue:{queue_name:'qa_mail',jobs_pagination:{current_page:3,last_page:3,total:51},
                failures_pagination:{current_page:2,last_page:3,total:11}},
            canManageSecrets:true, audit_categories:['billing','system'],
            audit_pagination:{current_page:1,last_page:3,total:41,category:''},
            audits:[{id:1,category:'billing',action:'sender.updated',actor_id:52,after:{from_address:'a@example.test'}}],
        })
        window.hideAudit = () => {props.canManageSecrets = false}
        window.router = {get(path,query) {
            window.lastRequest = {path,query}
            props.audit_pagination = {...props.audit_pagination, category:query.audit_category || '',
                current_page:query.audit_page || 1 }
            props.audits[0].after.from_address = 'page-' + props.audit_pagination.current_page + '@example.test'
        }}
        const app = Vue.createApp({render:()=>Vue.h(window.MailCenter,{...props})})
        app.component('MailHistoryPager', window.MailHistoryPager)
        app.component('Head',{template:'<span></span>'})
        app.component('Link',{template:'<a><slot/></a>'})
        app.mount('#app')
    })
    const audit=page.locator('[data-mail-audits]')
    const nav=audit.locator('[data-mail-pages=audit]')
    await audit.getByRole('combobox').selectOption('billing')
    await nav.locator('button').last().click()
    await nav.locator('button').last().click()
    await expect(audit).toContainText('page-3@example.test')
    await expect(nav.locator('button').last()).toBeDisabled()
    expect(await page.evaluate(()=>window.lastRequest)).toEqual({
        path:'admin.mail-center.index',query:{status:'failed',type:'invoice.created',page:6,
            queue_name:'qa_mail',jobs_page:3,failures_page:2,audit_page:3,audit_category:'billing'},
    })
    await nav.locator('button').first().click()
    await expect(audit).toContainText('page-2@example.test')
    await audit.getByRole('combobox').selectOption('system')
    await expect(audit).toContainText('page-1@example.test')
    expect(await page.evaluate(()=>window.lastRequest.query.audit_page)).toBeUndefined()
    await page.evaluate(()=>window.hideAudit())
    await expect(audit).toHaveCount(0)
})
