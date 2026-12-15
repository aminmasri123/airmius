const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')

// Mount the actual view with a local recorder in place of every Inertia request.
const filename = 'resources/js/Pages/Auth/Dashboard/Admin/Commerce/ClubPayouts.vue'
const source = readFileSync(filename, 'utf8')
    .replace(/^import .*$/gm, '')
    .replace('defineOptions({ layout: AppLayout })', '')
    .replace('<script setup>', `<script setup>
        const { reactive, ref } = Vue
        const Link = { template: '<a><slot /></a>' }
        const useI18n = ({ messages }) => ({ t: key => messages.de[key] })
        const route = (action, id) => action + '/' + id
        const record = (path, data) => window.actions.push({ path, data })
        const router = { post: record, put: record }
    `)
const view = compileScript(parse(source, { filename }).descriptor, { id: 'payout', inlineTemplate: true }).content
    .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
    .replace('export default', 'window.ClubPayouts =')

test('T34-10 | only the intended payout destination and open reviews are actionable', async ({ page }) => {
    await page.route('**/*', route => route.abort())
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.addScriptTag({ content: '(() => {' + view + '})()' })
    await page.evaluate(() => {
        window.actions = []
        Vue.createApp(window.ClubPayouts, {
            accounts: [
                { id: 1, club_id: 1, club_name: 'Eigenes Konto', status: 'pending', can_review: false },
                { id: 2, club_id: 2, club_name: 'Prüfverein', status: 'pending', can_review: true, holder: 'Prüfverein', iban: 'QA-CHECK' },
                { id: 3, club_id: 3, club_name: 'Verkauf', status: 'verified' },
                { id: 4, club_id: 4, club_name: 'Sport', status: 'verified' },
                { id: 5, club_id: 4, club_name: 'Sport', status: 'verified', holder: 'Sport', iban: 'QA-MATCH' },
            ],
            reviewPage: { current_page: 2, last_page: 2, prev_page_url: '/local?review_page=1&page=2' },
            items: {
                current_page: 2, last_page: 2, prev_page_url: '/local?review_page=2&page=1',
                data: [
                    { id: 10, title: 'Artikel A', shop_club_id: 3 },
                    { id: 11, title: 'Artikel B', shop_club_id: 4, club_payout_account_id: 5, club_payout_cents: 900, currency: 'EUR' },
                    { id: 12, title: 'Artikel C', shop_club_id: 3, club_payout_account_id: 5 },
                ],
            },
        }).mount('#app')
    })
    const self = page.locator('section').filter({ hasText: 'Eigenes Konto' })
    await expect(self.locator('button')).toHaveCount(0)
    await expect(self).toContainText('Eine andere Person')
    await expect(page.getByText('QA-CHECK')).toBeVisible()
    await page.getByRole('button', { name: 'Kontoinhaberschaft bestätigen' }).click()
    const article = title => page.locator('article').filter({ hasText: title })
    await expect(article('Artikel C')).not.toContainText('QA-MATCH')
    await expect(article('Artikel C').locator('button')).toHaveCount(0)
    await expect(article('Artikel B')).toContainText('9.00 EUR')
    await expect(article('Artikel B')).toContainText('QA-MATCH')
    await expect(article('Artikel B').getByRole('button', { name: /ausgeführt buchen/ })).toBeDisabled()
    await article('Artikel B').getByRole('button', { name: /verwerfen/ }).click()
    await article('Artikel A').getByRole('button', { name: /vorbereiten/ }).click()
    expect(await page.evaluate(() => window.actions)).toEqual([
        { path: 'admin.club-payouts.review/2', data: { status: 'verified' } },
        { path: 'admin.club-payouts.transfer/11', data: { action: 'release', account_id: 5 } },
        { path: 'admin.club-payouts.transfer/10', data: { action: 'prepare', account_id: 3 } },
    ])
    await expect(page.getByRole('navigation', { name: 'Kontoprüfungen' }).getByRole('link')).toHaveAttribute('href', '/local?review_page=1&page=2')
    await expect(page.getByRole('navigation', { name: 'Verkaufspositionen' }).getByRole('link')).toHaveAttribute('href', '/local?review_page=2&page=1')
})
