// Standalone Chromium check of the actual profile card with synthetic HTTP responses.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'

const require = createRequire(import.meta.url)
const { chromium } = require('playwright')
const profile = readFileSync(new URL(
    '../../resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue', import.meta.url,
), 'utf8')
const start = profile.indexOf('<section id="member-card"')
const template = profile.slice(start, profile.indexOf('</section>', start) + 10)
const script = profile.slice(profile.indexOf('let cardContext'), profile.indexOf('const intervalLabel'))
const browser = await chromium.launch()
try {
    for (const width of [390, 768, 1440]) {
        const page = await browser.newPage({ viewport: { width, height: 844 } })
        await page.setContent('<div id="app"></div>')
        await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
        await page.evaluate(({ template, script }) => {
            const { ref, reactive, createApp } = Vue
            const props = reactive({ clubProfile: { id: 7 }, viewer: { is_member: true } })
            window.requests = []
            window.axios = {
                get: id => new Promise((resolve, reject) => requests.push({ id, resolve, reject })),
            }
            window.answer = (index, status) => {
                const { id, resolve, reject } = requests[index]
                if (status !== 200) return reject({ response: { status, data: { message: 'Denied' } } })
                resolve({ data: { data: {
                    club: { name: 'Club ' + id },
                    member: { name: 'Mira ' + id },
                    token: { expires_at: new Date(Date.now() + 240000).toISOString() },
                } } })
            }
            const state = {
                props, viewer: props.viewer, route: (_, id) => id, tAuto: s => s,
                clubRoleLabel: s => s, formatDateTime: s => s,
                memberCard: ref(null), memberCardLoading: ref(false), memberCardCountdown: ref(''),
                memberCardDesignSaving: ref(false), memberCardDesignOpen: ref(false),
                memberCardError: ref(''), memberCardDesign: ref({}), memberCardStyle: {},
            }
            const setup = new Function(...Object.keys(state), `
                const { watch, onMounted, onUnmounted } = Vue
                let memberCardTimer, memberCardRetryAfter = 0
                ${script}
                return { loadMemberCard, openMemberCardDesign }
            `)
            window.card = createApp({
                template, setup: () => ({ ...state, ...setup(...Object.values(state)) }),
            }).mount('#app')
        }, { template, script })
        const image = page.locator('#member-card img')
        const button = page.locator('#member-card button').first()
        await button.click()
        await page.evaluate(() => answer(0, 200))
        assert(await image.isVisible())
        await page.evaluate(() => {
            Object.defineProperty(document, 'hidden', { configurable: true, value: true })
            document.dispatchEvent(new Event('visibilitychange'))
        })
        assert.equal(await image.count(), 0)
        await page.evaluate(() => {
            delete document.hidden
            document.dispatchEvent(new Event('visibilitychange'))
        })
        assert.equal(await image.count(), 0)
        await page.evaluate(() => answer(1, 403))
        assert(await page.getByRole('alert').isVisible())
        assert.equal(await image.count(), 0)
        await page.evaluate(() => { card.props.clubProfile.id = 42 })
        await button.click()
        await page.evaluate(() => answer(2, 200))
        assert(await page.getByText('Mira 42').isVisible())
        await page.evaluate(() => {
            window.dispatchEvent(new Event('pagehide'))
            window.dispatchEvent(new Event('pageshow'))
            card.props.clubProfile.id = 7
        })
        await page.evaluate(() => answer(3, 200))
        assert.equal(await image.count(), 0)
        assert.deepEqual(await page.evaluate(() => requests.map(r => r.id)), [7, 7, 42, 42])
        await page.close()
        console.log(width, 'OK')
    }
} finally {
    await browser.close()
}
