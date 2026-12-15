const { test } = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const { chromium } = require('@playwright/test')
const { parse, compileScript } = require('vue/compiler-sfc')

test('T03-10 saved views ignore late loads and lock writes while loading', async t => {
    const compile = (filename, id) => {
        const { descriptor } = parse(fs.readFileSync(filename, 'utf8'), { filename })
        const script = compileScript(descriptor, { id, inlineTemplate: true }).content
            .replace(/import \{([^}]+)\} from ['"]vue['"]/g, (_, names) =>
                'const {' + names.replaceAll(' as ', ': ') + '} = Vue')
            .replace(/^import .*$/gm, '')
            .replace('export default', 'return')
        return 'const ' + id + ' = (() => { ' + script + '\n})()'
    }
    const rename = compile('resources/js/Components/SavedViewRename.vue', 'SavedViewRename')
    const component = compile('resources/js/Components/Auth/Layouts/AppMobileSearchOverlay.vue', 'Overlay')
    const browser = await chromium.launch({ executablePath: process.env.AIRMIUS_QA_BROWSER || undefined })
    t.after(() => browser.close())
    for (const width of [360, 768, 1366]) {
        const page = await browser.newPage({ viewport: { width, height: 640 } })
        page.setDefaultTimeout(4000)
        const errors = []
        page.on('pageerror', error => errors.push(error.message))
        const css = fs.readdirSync('public/build/assets').find(file => /^app-.*\.css$/.test(file))
        await page.addStyleTag({ path: 'public/build/assets/' + css })
        await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.js') })
        await page.addScriptTag({ content: `
            const useI18n = () => ({ t: key => key })
            const AppSearchResults = { template: '<div>Results</div>' }
            const route = key => key
            const pending = []
            window.axios = {
                get: () => new Promise((resolve, reject) => pending.push({ resolve, reject })),
                post: async (_, data) => ({data:{data:{id:3,...data}}}),
                put: async (_, data) => ({data:{data:{id:3,...data}}}),
            }
            ${rename}
            ${component}
            const shown = Vue.ref(false)
            const app = Vue.createApp({render: () => Vue.h(Overlay, {open:shown.value})})
            app.config.globalProperties.$t = key => key
            app.mount(document.body.appendChild(document.createElement('div')))
        ` })
        assert.deepEqual(errors, [])
        await page.evaluate(() => {
            document.dir = 'rtl'
            document.documentElement.style.fontSize = '150%'
            shown.value = true
        })
        await page.evaluate(() => { shown.value = false })
        await page.evaluate(() => { shown.value = true })
        await page.getByText('search.save_view', { exact: true }).click()
        const name = page.getByLabel('search.saved_view_name')
        await name.fill('Training')
        assert.ok(await page.locator('button[type=submit]').isDisabled())
        await page.evaluate(() => pending[1].reject(new Error('offline')))
        await page.getByRole('alert').waitFor()
        assert.ok(await page.locator('button[type=submit]').isDisabled())
        await page.getByText('search.retry').click()
        await page.evaluate(() => pending[2].resolve({ data: { data: Array.from(
            { length: 24 }, (_, i) => ({ id: i + 10, name: String(i) + 'ت'.repeat(78) }),
        ) } }))
        const panel = page.getByRole('dialog').locator(':scope > div').first()
        assert.ok(await panel.evaluate(el => el.scrollHeight > el.clientHeight &&
            getComputedStyle(el).overflowY === 'auto' && el.scrollWidth <= el.clientWidth))
        await name.press('Enter')
        await page.getByText('Training').waitFor()
        await page.evaluate(() => pending[0].resolve({ data: { data: [{ id: 1, name: 'Old' }] } }))
        assert.equal(await page.getByText('Training').count(), 1)
        assert.equal(await page.getByText('Old').count(), 0)
        await page.getByLabel('search.rename_saved_view').first().click()
        await name.fill('تدريب')
        assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth))
        await name.press('Enter')
        await page.getByText('تدريب', { exact: true }).waitFor()
        assert.equal(await page.getByText('Training').count(), 0)
        assert.deepEqual(errors, [])
        await page.close()
    }
})
