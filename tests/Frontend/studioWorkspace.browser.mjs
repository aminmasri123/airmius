import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { build } from 'vite'
import vue from '@vitejs/plugin-vue'
import { chromium } from '@playwright/test'

const entry = resolve('studio-fixture.js')
const { output } = await build({
    configFile: false, envFile: false, logLevel: 'error',
    resolve: { alias: { '@': resolve('resources/js') } },
    plugins: [{
        name: 'studio-fixture', enforce: 'pre',
        resolveId(id) {
            if (id === 'studio-test') return entry
            if (id.endsWith('/AppLayout.vue')) return '\0layout'
        },
        load(id) {
            if (id === '\0layout') return 'export default {}'
            if (id === entry) return `
                import './resources/css/app.css'
                import { createApp, h } from 'vue'
                import { createInertiaApp } from '@inertiajs/vue3'
                import { createI18n } from 'vue-i18n'
                import Studio from '@/Pages/Auth/Dashboard/Learning/Studio.vue'
                import de from '@/lang/de.json'
                import ar from '@/lang/ar.json'
                import en from '@/lang/en.json'
                import fr from '@/lang/fr.json'
                Studio.layout = undefined
                window.route = name => name === 'auth.learning.studio.create' ? '/learning/studio/create' : '/' + name
                const course = {id:1,title:'Sprint'.repeat(32),language:'de',status:'draft',level:'beginner',
                    sections:[],lessons_count:0,assignments:[],quizzes:[],enrollments:[],questions:[],coupons:[],
                    publish_checklist:{done_count:0,items:[{key:'cover',label:'Cover'}]}}
                createInertiaApp({
                    page:{component:'Studio',url:location.pathname+location.search,version:'1',
                        props:{canCreateCourses:true,auth:{user:{id:5}},...(location.pathname.endsWith('/create')
                            ? {createMode:true} : {courses:[course],selectedCourse:course})}},
                    resolve:()=>Studio,
                    setup({el,App,props,plugin}) {
                        const app=createApp({render:()=>h(App,props)})
                        app.use(plugin)
                        app.use(createI18n({legacy:false,locale:document.documentElement.lang,messages:{de,ar,en,fr}}))
                        app.config.globalProperties.route=window.route
                        app.mount(el)
                    }
                })
            `
        },
    }, vue()],
    build:{write:false,cssCodeSplit:false,rollupOptions:{input:'studio-test',output:{inlineDynamicImports:true}}},
})
const browser = await chromium.launch()
try {
    for (const [width, lang] of [[360,'de'],[768,'ar'],[1366,'de'],[390,'fr'],[1024,'en']]) {
        const page = await browser.newPage({ viewport:{ width,height:800 } })
        page.setDefaultTimeout(3000)
        page.on('pageerror', e => { throw e })
        await page.route('**/*', route => route.fulfill({ contentType:'text/html',
            body:`<!doctype html><html lang="${lang}" dir="${lang==='ar'?'rtl':'ltr'}"><body><div id="app"></div></body></html>` }))
        async function open(query='') {
            await page.goto('http://127.0.0.1/learning/studio'+query)
            await page.addStyleTag({content:output.find(o=>o.fileName.endsWith('.css')).source})
            await page.addScriptTag({type:'module',content:output.find(o=>o.type==='chunk').code})
            await page.locator('.studio').waitFor()
            await fits()
        }
        async function fits() {
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth), 'overflow '+width)
        }
        await open()
        await page.locator('[type=search]').fill('missing')
        assert.equal(await page.locator('h2').filter({hasText:'Sprint'}).count(),0)
        await page.locator('[type=search]').fill('sprint')
        await page.locator('h2').filter({hasText:'Sprint'}).waitFor()
        assert.equal(await page.locator('header a').last().getAttribute('href'), '/learning/studio/create')
        await open('/create')
        await page.locator('form input:focus').waitFor()
        await page.locator('form input:focus').fill('Training 2026')
        await page.locator('aside h2').filter({hasText:'Training 2026'}).waitFor()
        await open('/create')
        assert.equal(await page.locator('form input').first().inputValue(), 'Training 2026')
        await fits()
        await page.route('**/auth.learning.studio.courses.store', async route => {
            const draft = route.request().postDataJSON()
            assert.equal(draft.status, 'draft')
            assert.equal(draft.is_public, false)
            assert.equal(draft.title, 'Training 2026')
            await route.fulfill({headers:{'X-Inertia':'true'},json:{
                component:'Studio',url:'/learning/studio?course=2',version:'1',
                props:{errors:{},canCreateCourses:true,selectedCourse:{...draft,id:2,sections:[]}},
            }})
        })
        await page.locator('form button').last().click()
        await page.locator('#studio-structure').waitFor()
        assert.equal(await page.evaluate(()=>sessionStorage.getItem('studio:new:5')),null)
        await open('?course=1')
        assert.equal(await page.locator('header [role=status]').first().innerText(),'')
        const steps = page.locator('ol > li > button')
        await steps.nth(2).click()
        await page.locator('#studio-price').waitFor()
        await steps.nth(3).click()
        await page.locator('#studio-status').waitFor()
        await steps.nth(0).click()
        await page.locator('#studio-cover').waitFor()
        await steps.nth(1).click()
        await page.locator('#studio-structure').waitFor()
        await page.locator('summary').first().click()
        await page.locator('details button').filter({hasText:'Cover'}).first().click()
        await page.locator('#studio-cover:focus').waitFor()
        await fits()
        await page.locator('#studio-cover').fill('https://example.org/image.png')
        assert.ok(await page.locator('header [role=status]').first().innerText())
        if(width>1100) await page.locator('[role=tab][aria-selected=true]').press('ArrowUp')
        else await page.locator('nav select').selectOption('structure')
        await page.locator('#studio-structure').waitFor()
        await fits()
        for (const key of ['details','sales','quiz','assignments','students','questions']) {
            if (width > 1100) await page.locator('#learning-studio-tab-'+key).click()
            else await page.locator('nav select').selectOption(key)
            await page.locator('#learning-studio-panel-'+key).waitFor()
            await fits()
        }
        await page.close()
        console.log(width,lang,'OK')
    }
} finally { await browser.close() }
