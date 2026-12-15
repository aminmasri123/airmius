// Standalone component test: node --test tests/Browser/commerce-quote-review.cjs
const test = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const { chromium } = require('@playwright/test')
const { parse, compileScript } = require('vue/compiler-sfc')

function compile(name) {
    const filename = 'resources/js/Pages/Auth/Dashboard/Commerce/' + name + '.vue'
    const { descriptor, errors } = parse(fs.readFileSync(filename, 'utf8'), { filename })
    assert.deepEqual(errors, [])
    return compileScript(descriptor, { id: name, inlineTemplate: true }).content
}

test('checkout displays revised prices, requires consent again and preserves retry identity', async () => {
    compile('Index')
    const modules = {
        '/cart.js': compile('Cart'),
        '/leave.js': fs.readFileSync('resources/js/composables/useDraftLeave.js', 'utf8'),
        '/labels.js': 'export default ' + fs.readFileSync('resources/js/Components/Commerce/marketplaceCheckoutCopy.json', 'utf8'),
        '/vue.js': fs.readFileSync(require.resolve('vue/dist/vue.esm-browser.prod.js'), 'utf8'),
        '/checkout.js': fs.readFileSync('resources/js/composables/useIdempotentCheckout.js', 'utf8'),
        '/placeholder.js': 'export default "div"',
        '/inertia.js': `
            import {reactive} from 'vue'
            export const router = {on: (_, fn) => { window.visit = fn; return () => { window.visit = null } }}
            export const Link = 'a', Head = 'div'
            export const useForm = fields => reactive({
                ...fields, errors: {},
                clearErrors() { this.errors = {} },
                setError(k, v) { this.errors[k] = v },
                data() { return Object.fromEntries(Object.keys(fields).map(k => [k, this[k]])) }
            })`,
        '/locale.js': 'export const useI18n = () => ({t: s => s, locale: {value: "de"}})',
        '/axios.js': `
            export default { async post(url, body, config) {
                attempts.push({body, key: config.headers['Idempotency-Key']})
                if (attempts.length === 1) await new Promise(resolve => { window.release = resolve })
                if (attempts.length === 1) throw {response: {status: 422, data: {
                    errors: {quote_token: ['Preis neu prüfen']}, cart: quote('new', 3200)
                }}}
                if (attempts.length === 2) throw {response: {status: 503, data: {message: 'Testfehler'}}}
                return {data: {redirect_url: '#done'}}
            }}`,
    }
    const imports = {
        '@/composables/useDraftLeave': '/leave.js',
        vue: '/vue.js', 'vue-i18n': '/locale.js', '@inertiajs/vue3': '/inertia.js',
        '@/composables/useIdempotentCheckout': '/checkout.js', axios: '/axios.js',
        '@/Components/Commerce/marketplaceCheckoutCopy.json': '/labels.js',
        ...Object.fromEntries(['Subnav', 'Footer', 'SeoHead'].map(name =>
            ['@/Components/Guest/' + name + '.vue', '/placeholder.js'])),
    }
    const html = `<meta charset="utf-8"><div id="app"></div>
        <script type="importmap">${JSON.stringify({imports})}</script>
        <script type="module">
            import {createApp} from 'vue'
            import Cart from '/cart.js'
            window.attempts = []
            window.route = s => s
            window.quote = (quote_token, amount_cents) => ({
                quote_token, summary: {amount_cents, currency: 'EUR'},
                items: [{id: 4, quantity: 1, line_total_cents: amount_cents,
                    product: {id: 5, title: 'Shirt M', currency: 'EUR'}}]
            })
            const app = createApp(Cart, {cart: quote('old', 2500)})
            Object.assign(app.config.globalProperties, {route, $t: s => s})
            app.mount('#app')
        </script>`
    const browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL || undefined })
    try {
        for (const width of [1440, 768, 360]) {
            const page = await browser.newPage({ viewport: { width, height: 900 } })
            page.setDefaultTimeout(5000)
            await page.route('**/*', route => {
                const path = new URL(route.request().url()).pathname
                if (path === '/') return route.fulfill({ contentType: 'text/html', body: html })
                return modules[path] ? route.fulfill({ contentType: 'text/javascript', body: modules[path] }) : route.abort()
            })
            await page.goto('https://cart.test/')
            if (width === 360) await page.evaluate(() => {
                document.documentElement.dir = 'rtl'
                document.documentElement.style.fontSize = '22px'
            })
            const terms = page.locator('form input[type=checkbox]').last()
            const submit = page.locator('form button').last()
            await terms.check()
            await submit.press('Enter')
            await page.waitForFunction(() => window.release != null)
            for (const selector of ['article input[type=number]', 'article button', 'form select', 'form input[type=checkbox]', 'form button']) {
                const controls = page.locator(selector)
                assert.ok(await controls.count() > 0, selector)
                for (const control of await controls.all()) assert.ok(await control.isDisabled(), selector)
            }
            await page.evaluate(() => window.release())
            await page.getByText('Preis neu prüfen').waitFor()
            assert.match(await page.locator('form').innerText(), /32,00/)
            assert.equal(await terms.isChecked(), false)
            await submit.click()
            assert.equal(await page.evaluate(() => attempts.length), 1)
            const street = page.getByPlaceholder('Straße', {exact: true})
            await street.fill('École 🏃')
            await page.waitForFunction(() => !!window.visit)
            page.once('dialog', dialog => dialog.dismiss())
            assert.equal(await page.evaluate(() => {
                let allowed = true
                window.visit({detail: {visit: {method: 'get'}}, preventDefault: () => {allowed = false}})
                return allowed
            }), false)
            assert.equal(await street.inputValue(), 'École 🏃')
            await terms.check()
            await submit.click()
            await page.getByText('Testfehler').waitFor()
            await submit.click()
            await page.waitForURL('**/#done')
            const attempts = await page.evaluate(() => window.attempts)
            assert.deepEqual(attempts.map(a => a.body.quote_token), ['old', 'new', 'new'])
            assert.ok(attempts[1].key)
            assert.notEqual(attempts[0].key, attempts[1].key)
            assert.equal(attempts[1].key, attempts[2].key)
            await page.close()
        }
    } finally {
        await browser.close()
    }
})
