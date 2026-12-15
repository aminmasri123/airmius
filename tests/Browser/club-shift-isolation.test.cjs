const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { chromium } = require('playwright')
const { parse, compileScript } = require('@vue/compiler-sfc')
const { transformSync } = require('esbuild')

test('a late club response cannot replace the selected shift list', async () => {
    const source = readFileSync('resources/js/Pages/Auth/Dashboard/ClubStaffScheduling/Index.vue', 'utf8')
    const script = compileScript(parse(source).descriptor, { id: 'planner', inlineTemplate: true })
    const { code } = transformSync(script.content, { format: 'cjs' })
    const browser = await chromium.launch()
    try {
        for (const width of [360, 768, 1366]) {
            const page = await browser.newPage({ viewport: { width, height: 900 } })
            await page.setContent('<div id="app"></div>')
            await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
            await page.evaluate(() => {
                window.module = { exports: {} }
                window.require = name => {
                    if (name === 'vue') return Vue
                    if (name === 'vue-i18n') return { useI18n: () => ({ t: key => key, locale: Vue.ref('de') }) }
                    return { Head: () => null, default: () => null, __esModule: true }
                }
                window.pending = []
                window.axios = { get: () => new Promise(resolve => pending.push(resolve)) }
                window.respond = (index, role) => pending[index]({ data: { data: {
                    assignments: [1, 2].map(team_id => ({
                        role, team_id, id: team_id, status: 'open', can_edit: true,
                        starts_at: '2030-01-01T10:00Z', ends_at: '2030-01-01T11:00Z',
                        signup_deadline: team_id === 1 ? '2020-01-01T09:00Z' : null,
                    })),
                    external_members: [{ id: 33, name: 'Gast' }],
                    current_user_id: 7, members: [], teams: [], events: [],
                    change_requests: index === 1 ? [{
                        id: 8, type: 'substitute', status: 'pending', target_user_id: 7,
                        assignment_role: 'Vertretung B', assignment_starts_at: '2030-01-01T10:00Z',
                    }] : [],
                } } })
                if (innerWidth === 360) {
                    document.body.dir = 'rtl'
                    document.body.style.fontSize = '24px'
                }
            })
            await page.addScriptTag({ content: code })
            await page.evaluate(() => {
                Vue.createApp(module.exports.default, { clubs: [{ id: 1, name: 'A' }, { id: 2, name: 'B' }] }).mount('#app')
            })
            const select = page.locator('select').first()
            await select.focus()
            await select.press('ArrowDown')
            await page.waitForFunction(() => pending.length === 2, null, { timeout: 3000 })
            await page.evaluate(() => respond(1, 'Einlass B'))
            await page.evaluate(() => respond(0, 'Einlass A'))
            const body = await page.locator('body').innerText()
            assert.match(body, /Einlass B/)
            assert.match(body, /Vertretung B/)
            assert.doesNotMatch(body, /Einlass A/)
            assert.match(body, /Die Anmeldefrist ist abgelaufen/)
            assert.equal(await page.getByRole('button', { name: 'Anmelden', exact: true }).count(), 1)
            const draft = page.locator('textarea').first()
            const external = page.locator('select').filter({ hasText: 'Gast' }).first()
            await draft.fill('Interne Frage')
            await external.selectOption('33')
            await select.selectOption('1')
            assert.doesNotMatch(await page.locator('body').innerText(), /Vertretung B|Einlass B/)
            await page.evaluate(() => respond(2, 'Einlass A'))
            await select.selectOption('2')
            await page.evaluate(() => respond(3, 'Einlass B'))
            assert.equal(await draft.inputValue(), '')
            assert.notEqual(await external.inputValue(), '33')
            await page.evaluate(() => {
                axios.get = async () => { throw { response: { data: { message: 'Kein Zugriff' } } } }
            })
            await select.selectOption('1')
            assert.equal(await page.getByRole('alert').innerText(), 'Kein Zugriff')
            assert.doesNotMatch(await page.locator('body').innerText(), /Einlass B|Noch keine kommenden Einsätze/)
            await page.close()
        }
    } finally {
        await browser.close()
    }
})
