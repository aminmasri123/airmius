const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { dirname } = require('node:path')
const { parse, compileScript } = require('@vue/compiler-sfc')
const { buildSync } = require('esbuild')
const { chromium } = require('playwright')

function compile(file) {
    const filename = 'resources/js/' + file + '.vue'
    const { descriptor, errors } = parse(readFileSync(filename, 'utf8'), { filename })
    assert.deepEqual(errors, [])
    return compileScript(descriptor, { id: file, inlineTemplate: true }).content
}

test('media report labels keep the server reason keys in four languages', async () => {
    for (const screen of ['Feed/Index', 'Users/Profile']) {
        assert.match(compile('Pages/Auth/Dashboard/' + screen), /ReportReasonOptions/)
    }
    const component = compile('Components/ReportReasonOptions')
    const script = buildSync({
        stdin: {
            contents: component.replace('export default', 'const Options =') + `
                import { createApp, h } from 'vue'
                import { createI18n } from 'vue-i18n'
                window.mount = (locale, messages) => {
                    const app = createApp({render: () => h('select', [h(Options)])})
                    app.use(createI18n({legacy:false, locale, messages:{[locale]:messages}}))
                    app.mount('#app')
                }
            `,
            resolveDir: process.cwd(),
        },
        nodePaths: [dirname(require.resolve('vue/package.json')) + '/..'],
        define: { 'process.env.NODE_ENV': '"production"' },
        bundle: true, write: false,
    }).outputFiles[0].text
    const browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL || undefined })
    try {
        for (const [locale, width, nudity, violence] of [
            ['de', 1280, 'Nacktheit', 'Gewaltdarstellungen'],
            ['en', 768, 'Nudity', 'Violence'],
            ['fr', 360, 'Nudité', 'Violence'],
            ['ar', 360, 'عري', 'عنف'],
        ]) {
            const page = await browser.newPage({ viewport: { width, height: 800 } })
            await page.setContent('<div id="app" dir="' + (locale === 'ar' ? 'rtl' : 'ltr') + '"></div>')
            await page.addScriptTag({ content: script })
            const { chat } = JSON.parse(readFileSync('resources/js/lang/' + locale + '.json', 'utf8'))
            await page.evaluate(args => window.mount(...args), [locale, { chat }])
            const select = page.locator('select')
            assert.equal(await select.locator('option').count(), 9)
            await select.focus()
            for (const [value, term] of [['sexual', nudity], ['violence', violence]]) {
                await select.press('Home')
                for (let n = 0; n < (value === 'sexual' ? 3 : 4); n++) await select.press('ArrowDown')
                assert.equal(await select.inputValue(), value)
                assert.ok((await select.locator('option:checked').innerText()).includes(term))
            }
            await page.close()
        }
    } finally {
        await browser.close()
    }
})
