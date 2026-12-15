import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import assert from 'node:assert/strict'
import test from 'node:test'

const require = createRequire(import.meta.url)
const { chromium } = require('playwright')
const { parse, compileScript } = require('vue/compiler-sfc')
const file = 'resources/js/Pages/Auth/Dashboard/TrainerCockpit/Index.vue'

test('Cockpit roster keeps long names and keyboard access to the team', async () => {
    const { descriptor } = parse(readFileSync(file, 'utf8'))
    compileScript(descriptor, { id: 'trainer', inlineTemplate: true })
    const template = descriptor.template.content.match(/<section [^>]*activeTab === 'teams'[\s\S]*?<\/section>/)[0]
    const css = await require('postcss')([
        require('tailwindcss')({ content: [{ raw: template, extension: 'vue' }] }),
    ]).process('@tailwind base; @tailwind utilities;', { from: undefined })
    const browser = await chromium.launch()
    try {
        for (const width of [320, 768, 1280]) {
            const page = await browser.newPage({ viewport: { width, height: 800 } })
            await page.setContent('<main></main>')
            await page.addStyleTag({ content: css.css + ' html { font-size: 24px }' })
            await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.js') })
            await page.evaluate(({ template, width }) => {
                document.documentElement.dir = width === 320 ? 'rtl' : 'ltr'
                const teams = [{ id: 8, name: 'Team'.repeat(20), athletes: Array.from(
                    { length: 12 }, (_, id) => ({ id, name: 'Player'.repeat(12) + id }),
                ) }]
                Vue.createApp({
                    template,
                    components: { Link: { template: '<a><slot /></a>' } },
                    setup: () => ({
                        teams, props: { teams }, activeTab: 'teams', t: key => key,
                        formatNumber: Number, route: (name, id) => '#' + name + id,
                    }),
                }).mount('main')
            }, { template, width })
            assert.equal(await page.locator('article span').count(), 12)
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width)
            await page.keyboard.press('Tab')
            await page.keyboard.press('Enter')
            await page.waitForURL('**#auth.teams.show8', { timeout: 2000 })
            await page.close()
        }
    } finally {
        await browser.close()
    }
})
