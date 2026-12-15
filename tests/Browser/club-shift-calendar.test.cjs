const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { chromium } = require('playwright')
const { parse, compileScript } = require('@vue/compiler-sfc')
const { transformSync } = require('esbuild')
function compile(path) {
    const source = readFileSync('resources/js/Pages/Auth/Dashboard/' + path + '.vue', 'utf8')
    const script = compileScript(parse(source).descriptor, { id: 'shift', inlineTemplate: true })
    return transformSync(script.content, { format: 'cjs' }).code
}

test('shift links round-trip with the account month and reload after release', async () => {
    const planner = compile('ClubStaffScheduling/Index')
    const calendar = compile('Planning/FamilyCalendar')
    const browser = await chromium.launch()
    try {
        const page = await browser.newPage({ viewport: { width: 360, height: 800 } })
        page.setDefaultTimeout(4000)
        const errors = []
        page.on('pageerror', error => errors.push(error.message))
        await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
        const mount = async (code) => {
            await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
            await page.evaluate(() => {
                window.module = { exports: {} }
                window.require = name => {
                    if (name === 'vue') return Vue
                    if (name === 'vue-i18n') return { useI18n: () => ({ t: key => key, locale: Vue.ref('de') }) }
                    return { Head: () => null, Link: () => null, default: () => null, __esModule: true }
                }
                const row = {
                    id: 42, role: 'Einlass', title: 'Einlass', club_id: 7, club_name: 'Club A',
                    person_id: 3, person_name: 'Alex', user_id: 3, calendar_month: '2027-02',
                    starts_at: '2027-01-31T23:15:00Z', ends_at: '2027-01-31T23:45:00Z',
                    status: 'confirmed',
                }
                window.axios = async ({ url }) => {
                    window.calendarUrl = url
                    return { data: { data: {
                        self: { id: 3, name: 'Alex' }, children: [{ id: 4, name: 'Robin', club_id: 7 }],
                        entries: [], events: [], services: [
                            ...(!sessionStorage.released ? [row] : []),
                            { ...row, id: 43, title: 'Kiosk', person_id: 4, person_name: 'Robin' },
                        ],
                    } } }
                }
                axios.get = async () => ({ data: { data: {
                    current_user_id: 3, members: [], teams: [], events: [],
                    assignments: [
                        sessionStorage.released ? { ...row, user_id: null, status: 'open' } : row,
                        { ...row, id: 44, role: 'Andere Schicht', user_id: null, status: 'open' },
                    ],
                } } })
                axios.post = async url => {
                    if (url !== '/api/v1/clubs/7/staff-scheduling/assignments/42/release') throw Error(url)
                    sessionStorage.released = 'yes'
                }
            })
            await page.addScriptTag({ content: code })
            await page.evaluate(() => {
                const app = Vue.createApp(module.exports.default, { clubs: [{ id: 7, name: 'Club A' }] })
                app.config.globalProperties.route = (name, args) => '/' + name + '?' + new URLSearchParams(args)
                app.mount('#app')
            })
        }
        await page.goto('https://example.test/planner')
        await mount(planner)
        await page.getByRole('link', { name: 'Familienkalender' }).click()
        await mount(calendar)
        assert.equal(await page.evaluate(() => calendarUrl), '/api/v1/family-calendar?month=2027-02')
        assert.equal(await page.getByRole('link', { name: 'Kiosk' }).count(), 0)
        await page.locator('select').first().selectOption('4')
        assert.equal(await page.getByText('Einlass').count(), 0)
        await page.locator('select').first().selectOption('3')
        await page.getByRole('link', { name: 'Einlass' }).click()
        assert.match(page.url(), /club_id=7&shift_id=42&shift_month=2027-02/)
        await mount(planner)
        assert.equal(await page.getByText('Andere Schicht').count(), 0)
        await page.evaluate(() => {
            window.savedGet = axios.get
            axios.get = async () => { throw { response: { data: { message: 'Kein Zugriff' } } } }
            dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))
        })
        await page.getByText('Kein Zugriff').waitFor()
        assert.equal(await page.getByRole('button', { name: 'Abmelden', exact: true }).count(), 0)
        await page.evaluate(() => {
            axios.get = savedGet
            dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))
        })
        await page.getByRole('button', { name: 'Abmelden', exact: true }).click()
        await page.getByRole('button', { name: 'Anmelden', exact: true }).waitFor()
        await page.goBack()
        await mount(calendar)
        assert.equal(await page.getByText('Einlass').count(), 0)
        await page.getByText('Kiosk').waitFor()
        assert.deepEqual(errors, [])
    } finally {
        await browser.close()
    }
})
