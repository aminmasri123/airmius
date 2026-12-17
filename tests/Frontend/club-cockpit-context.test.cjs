const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { chromium } = require('playwright')
const { parse, compileScript } = require('@vue/compiler-sfc')

test('cockpit isolates drafts, late tasks and revoked access across clubs', async () => {
    const filename = 'resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue'
    const { descriptor } = parse(readFileSync(filename, 'utf8'), { filename })
    const script = compileScript(descriptor, { id: 'cockpit', inlineTemplate: true }).content
        .replace(/^import \{ (.*) \} from ['"]vue['"]$/gm, (_, names) =>
            'const { ' + names.replaceAll(' as ', ': ') + ' } = Vue')
        .replace(/^import .*$/gm, '')
        .replace('export default', 'const Cockpit =')
    const helpers = ['support/clubWorkspace.js', 'utils/pendingSubmission.js', 'composables/useClubSwitch.js']
        .map(name => readFileSync('resources/js/' + name, 'utf8').replace(/^import .*$/gm, '').replace(/^export /gm, ''))
        .join('\n')
    const browser = await chromium.launch({ executablePath: process.env.QA_EDGE || undefined })
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 720 } })
        const errors = []
        page.on('pageerror', error => errors.push(error.message))
        await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<html></html>' }))
        await page.goto('http://club.test/')
        await page.setContent('<div id="app" dir="rtl" style="font-size:150%"></div>')
        await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.js') })
        await page.evaluate(source => {
            const Head = {}, Link = { template: '<a><slot /></a>' }, AppLayout = {}, Modal = { render: () => null }
            const { ref } = Vue
            const useRemember = value => Vue.reactive(value)
            window.route = (name, id) => '/' + name + '/' + id
            const state = window.state = Vue.reactive({ url: '/cockpit?panel=tasks', props: {} })
            const usePage = () => state
            const router = {
                push: ({ url }) => { state.url = url },
                on: () => () => {},
                visit: (target, options) => {
                    options.onStart()
                    state.url = '/club-cockpit?panel=tasks&club_id=' + target.split('/').pop()
                    options.onSuccess()
                    options.onFinish()
                },
            }
            const useI18n = () => ({ t: key => key })
            const usePermissions = () => ({ can: () => false })
            window.pending = {}
            window.axios = { get: path => new Promise(resolve => { pending[path] = resolve }) }
            const clubs = [{ id: 1, name: 'Alpha' }, { id: 2, name: 'Beta', stats: {}, upcoming_events: [], onboarding: {
                title: 'Setup Beta', steps: [
                    { key: 'profile', done: true, title: 'Vereinsprofil vervollständigen', action_path: '/clubs/2', action_label: 'Profil öffnen' },
                    { key: 'first', done: false, title: 'First step', action_path: '/beta', action_label: 'Start Beta' },
                    { key: 'next', done: false, title: 'Later step' },
                ],
            } }]
            eval(source + '\nconst app = Vue.createApp(Cockpit, { clubs }); app.config.globalProperties.route = window.route; app.mount("#app")')
        }, helpers + '\n' + script)
        page.setDefaultTimeout(10000)
        const picker = page.locator('select').first()
        const title = page.locator('input').filter({ visible: true }).and(page.locator('input:not([type]),input[type=text]')).first()
        // The current editor is inert until the first response. Only the refresh is delayed.
        await page.evaluate(() => pending['/api/v1/clubs/1/tasks']({ data: { data: [], meta: { members: [], teams: [] } } }))
        await title.fill('Alpha draft')
        await page.getByRole('button', { name: 'Aktualisieren', exact: true }).click()
        await picker.focus()
        await picker.press('ArrowDown')
        await picker.press('Enter')
        await page.waitForFunction(() => document.querySelector('select').value === '2')
        assert.equal(await picker.inputValue(), '2')
        assert.equal(await title.inputValue(), '')
        const finish = id => page.evaluate(id => {
            pending['/api/v1/clubs/' + id + '/tasks']({
                data: { data: [], meta: { members: [{ id, name: 'Member' + id }], teams: [], calendar_events: [
                    { id, title: 'Event' + id, start_time: new Date().toISOString() },
                ] } },
            })
        }, id)
        await finish(2)
        await finish(1)
        assert.match(await page.locator('body').textContent(), /Member2/)
        assert.doesNotMatch(await page.locator('body').textContent(), /Member1/)
        await page.setViewportSize({ width: 768, height: 900 })
        await page.locator('nav button').filter({ hasText: 'Kalender' }).click()
        await page.getByText('Event2', { exact: true }).first().waitFor()
        assert.doesNotMatch(await page.locator('body').textContent(), /Event1/)
        assert.match(await page.evaluate(() => state.url), /club_id=2/)
        await page.locator('nav button').filter({ hasText: 'To-dos' }).click()
        await title.waitFor()
        await page.setViewportSize({ width: 1280, height: 800 })
        await page.evaluate(() => { axios.get = async () => { throw { response: { status: 403, data: { message: 'Denied' } } } } })
        await picker.selectOption('1')
        await page.getByText('Denied').first().waitFor()
        assert.doesNotMatch(await page.locator('body').textContent(), /Member2/)
        assert.equal(await title.count(), 0)
        await page.evaluate(() => { state.url = '/cockpit?panel=calendar&club_id=99' })
        await page.getByRole('status').waitFor()
        assert.equal(await page.locator('nav').count(), 0)
        await page.evaluate(() => { state.url = '/cockpit?club_id=2' })
        await page.evaluate(() => Vue.nextTick())
        const toggle = page.locator('[aria-controls=club-setup-details]')
        assert.deepEqual(errors, [])
        await toggle.waitFor()
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false')
        assert.equal(await page.getByText('Start Beta').getAttribute('href'), '/beta')
        assert.equal(await page.getByText('Later step').count(), 0)
        await toggle.press('Enter')
        await page.getByText('Later step').waitFor()
        assert.equal(await page.getByText('Profil öffnen').getAttribute('href'), '/clubs/2')
        assert.deepEqual(errors, [])
    } finally {
        await browser.close()
    }
})
