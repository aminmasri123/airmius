const test = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { chromium } = require('playwright')
const { parse, compileScript } = require('@vue/compiler-sfc')
const { buildSync } = require('esbuild')

// Mount the production page with real Vue and Inertia forms. Only the shell,
// translation service and network boundary are replaced.
test('recipe submission stays on the loaded day during navigation and retry', async () => {
    const filename = 'resources/js/Pages/Auth/Dashboard/Nutrition/Index.vue'
    const { descriptor, errors } = parse(readFileSync(filename, 'utf8'), { filename })
    assert.deepEqual(errors, [])
    const component = compileScript(descriptor, { id: 'diary', inlineTemplate: true }).content
        .replace("import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'", 'const AppLayout = {}')
        .replace("import { Head, Link, router, useForm } from '@inertiajs/vue3'", `import { Link, router, useForm } from '@inertiajs/vue3'
            const Head = () => null`)
        .replace("import { useI18n } from 'vue-i18n'", "const useI18n = () => ({locale: ref('de')})")
        .replace('export default', 'const Diary =')
    const script = buildSync({
        stdin: { contents: component + `
            import { createApp } from 'vue'
            window.route = name => name
            window.posts = []
            window.visits = []
            router.post = (url, body, options) => {
                options.onStart?.({})
                posts.push(body)
                window.finish = async success => {
                    if (success) await options.onSuccess({})
                    else if (success === false) options.onError({title:'Test'})
                    options.onFinish({})
                }
            }
            router.get = (_, query) => visits.push(query)
            const app = createApp(Diary, {
                selectedDate:'2026-12-31', todayDate:'2027-01-01',
                recipes:[{key:'oats',title:'Haferbrei',category:'Vor dem Lauf',calories:321,
                    protein_g:12.5,carbs_g:44,fat_g:5,ingredients:['Hafer','Milch'],steps:['Kochen.']}],
                catalog:{meal_types:[{key:'breakfast',label:'Frühstück'}],source_types:[{key:'recipe',label:'Rezept'}]}
            })
            app.config.globalProperties.route = window.route
            app.mount('#app')
        `, resolveDir: process.cwd() },
        alias: { '@': require('node:path').resolve('resources/js') },
        nodePaths: [require('node:path').dirname(require.resolve('vue/package.json')) + '/..'],
        define: { 'process.env.NODE_ENV': '"production"' },
        bundle: true, write: false,
    }).outputFiles[0].text
    const browser = await chromium.launch()
    try {
        for (const width of [1280, 360]) {
            const page = await browser.newPage({ viewport: { width, height: 900 } })
            page.setDefaultTimeout(2500)
            const failures = []
            page.on('pageerror', e => failures.push(e.message))
            await page.route('**/*', route => route.fulfill({ contentType:'text/html', body:'<div id="app"></div>' }))
            await page.goto('https://airmius.test/nutrition?section=ideas')
            await page.addScriptTag({ content: script })
            assert.deepEqual(failures, [])
            const apply = page.getByText('Nutzen', { exact:true })
            await apply.click()
            const water = page.getByLabel('Wasser ml')
            await water.fill('500')
            page.once('dialog', dialog => dialog.accept())
            await page.getByText('Ideen', {exact:true}).click()
            await apply.click()
            assert.equal(await water.inputValue(), '')
            const submit = page.locator('form button[type=submit]')
            await submit.press('Enter')
            await page.locator('form').evaluate(form => form.requestSubmit())
            const today = page.locator('fieldset button').nth(1)
            assert.equal(await today.isDisabled(), true)
            await today.evaluate(button => button.click())
            assert.deepEqual(await page.evaluate(() => visits), [])
            await page.evaluate(() => finish(false))
            await submit.click()
            const posts = await page.evaluate(() => window.posts)
            assert.equal(posts.length, 2)
            assert.match(posts[0].submission_id, /^[0-9a-f]{32}$/)
            assert.deepEqual(posts[0], posts[1])
            assert.equal(posts[0].eaten_on, '2026-12-31')
            assert.equal(posts[0].protein_g, 12.5)
            assert.equal(posts[0].source, 'recipe')
            assert.equal(posts[0].items.length, 2)
            await page.evaluate(() => finish(true))
            const glass = page.getByRole('button', { name: '+250 ml', exact: true })
            await glass.click()
            assert.equal(await glass.isDisabled(), true)
            assert.equal(await today.isDisabled(), true)
            // A dropped response runs only onFinish. The form must unlock.
            await page.evaluate(() => finish(null))
            await glass.click()
            await page.evaluate(() => finish(true))
            await glass.click()
            await page.evaluate(() => finish(true))
            const drinks = await page.evaluate(() => window.posts.slice(2))
            assert.equal(drinks.length, 3)
            assert.match(drinks[0].submission_id, /^[0-9a-f]{32}$/)
            assert.equal(drinks[0].eaten_on, '2026-12-31')
            assert.equal(drinks[0].amount_ml, 250)
            assert.deepEqual(drinks[0], drinks[1])
            assert.notEqual(drinks[1].submission_id, drinks[2].submission_id)
            await today.click()
            assert.equal(await page.evaluate(() => visits[0].date), null)
            assert.deepEqual(failures, [])
            await page.close()
        }
    } finally {
        await browser.close()
    }
})
