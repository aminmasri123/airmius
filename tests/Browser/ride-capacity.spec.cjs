const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')
const postcss = require('postcss')
const tailwindcss = require('tailwindcss')
const filename = 'resources/js/Pages/Auth/Dashboard/Rides/Index.vue'
let utilities

test.beforeAll(async () => {
    const config = { content: [filename] }
    const result = await postcss([tailwindcss(config)]).process('@tailwind base; @tailwind utilities;', { from: undefined })
    utilities = result.css
})

// Exercise the real rides page with deferred Inertia responses and no server.
function compileRides() {
    const source = readFileSync(filename, 'utf8')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', `<script setup>
            const { ref, computed, watch } = Vue
            const Head = {}, CountrySelect = {}, RideLocationField = {}, RidePriceFields = {}, RidePriceSummary = {}
            const Modal = { props: ['show'], template: '<div v-if="show" role="dialog"><slot /></div>' }
            const usePage = () => ({props: {}})
            const useForm = data => Vue.reactive({...data, errors: {}})
            const useI18n = () => ({t: key => key, locale: ref('de')})
            const rideCurrencyCatalog = () => ({})
            const ridePricingText = (_, key) => key
            const useRideLocationCopy = () => key => key
            const route = (name, args) => [name, ...[args].flat()].join('/')
            const router = {post(url, data, options) {
                window.writes.push(url)
                window.finish = () => { options.onSuccess?.(); options.onFinish() }
            }}
        `)
    return compileScript(parse(source, { filename }).descriptor, { id: 'rides', inlineTemplate: true }).content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.Rides =')
}

test.beforeEach(async ({ page }) => {
    await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><div id="app"></div>')
    await page.addStyleTag({ content: utilities })
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.addScriptTag({ content: '(() => { ' + compileRides() + ' })()' })
    await page.evaluate(() => {
        if (innerWidth < 500) {
            document.documentElement.dir = 'rtl'
            document.documentElement.style.fontSize = '22px'
        }
        window.writes = []
        window.ride = Vue.reactive({
            id: 8, from: 'Sportplatz', to: 'Stadion', visibility: 'public',
            departure_time: new Date(Date.now() + 3600000).toISOString(),
            seats: 2, participants_count: 1, available_seats: 1,
            driver_id: 1, driver: { id: 1, name: 'Fahrer' }, is_driver: true, is_joined: true,
            users: [{ id: 1, name: 'Fahrer' }],
            pending_requests: [{ id: 2, name: 'Anfrage A' }, { id: 3, name: 'Anfrage B' }],
        })
        const view = Vue.createApp(Rides, {rides: [ride]})
        view.config.globalProperties.$page = {props: {errors: {}}}
        view.mount('#app')
    })
})

test('T38-04 a second decision waits for the last seat to be confirmed', async ({ page }) => {
    const card = page.locator('article')
    const approvals = card.getByRole('button', { name: 'Annehmen' })
    await expect(card).toContainText('Freie Plätze 1')
    await page.evaluate(() => { ride.pending_requests[0].message = 'Sportverein'.repeat(10) })
    expect(await card.evaluate(node => node.scrollWidth <= node.clientWidth)).toBe(true)
    await approvals.evaluateAll(buttons => { buttons[0].click(); buttons[1].click() })
    await expect(approvals.last()).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual(['auth.rides.requests.approve/8/2'])
    await page.evaluate(() => {
        ride.pending_requests.shift()
        ride.available_seats = 0
        ride.participants_count = 2
        finish()
    })
    await expect(card).toContainText('Freie Plätze 0')
    await expect(approvals).toBeDisabled()
    await expect(card.getByRole('button', { name: 'Ablehnen' })).toBeEnabled()
    await page.evaluate(() => { ride.available_seats = 1; ride.participants_count = 1 })
    await expect(approvals).toBeEnabled()
    await page.evaluate(() => { ride.pending_requests[0].price_confirmation_required = true })
    await expect(approvals).toBeDisabled()
})

test('T38-06/07 withdrawal immediately hides old private fields and participant names', async ({ page }) => {
    await page.evaluate(() => Object.assign(ride, {
        is_driver: false, pickup_public_label: 'Sporthalle', pickup_private_label: 'Privater Start',
        destination_private_label: 'Privates Ziel', contact_details: 'Private Nummer',
        users: [{ id: 2, name: 'Privater Mitfahrer' }], available_seats: 0, participants_count: 2,
    }))
    const card = page.locator('article')
    await expect(card).toContainText('Privater Start')
    await expect(card).toContainText('Privater Mitfahrer')
    const leave = card.getByRole('button', { name: 'Verlassen' })
    await leave.evaluate(button => { button.click(); button.click() })
    await expect(leave).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual(['auth.rides.leave/8'])
    await page.evaluate(() => {
        Object.assign(ride, {is_joined: false, can_join: true, available_seats: 1, participants_count: 1})
        finish()
    })
    await expect(card).toContainText('Freie Plätze 1')
    await expect(card).toContainText('Sporthalle')
    await expect(card).not.toContainText(/Privater Start|Privates Ziel|Private Nummer|Privater Mitfahrer/)
    await expect(card).not.toContainText('Anfrage A')
})

test('T38-03 no approvals after departure, rejection stays available', async ({ page }) => {
    await page.evaluate(() => { ride.departure_time = '2020-01-01T10:00:00Z' })
    await expect(page.locator('article')).toHaveCount(0)
    await page.getByLabel('Vergangene Fahrten anzeigen').check()
    await expect(page.getByRole('button', { name: 'Annehmen' }).first()).toBeDisabled()
    await page.getByRole('button', { name: 'Ablehnen' }).first().click()
    expect(await page.evaluate(() => writes)).toEqual(['auth.rides.requests.reject/8/2'])
})
