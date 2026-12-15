import { test, expect } from '@playwright/test'
import { readFile, readdir } from 'node:fs/promises'

const source = await readFile('resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue', 'utf8')
const start = source.lastIndexOf('<form', source.indexOf('id="bank-import-file"'))
const template = source.slice(start, source.indexOf('</form>', start) + 7)
const css = (await readdir('public/build/assets')).find(name => /^app-.*\.css$/.test(name))

for (const width of [360, 768, 1280]) {
    test('bank preview controls and scrolling at ' + width, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 })
        await page.setContent('<div id="app"></div>')
        await page.addStyleTag({ path: 'public/build/assets/' + css })
        await page.addScriptTag({ path: 'node_modules/vue/dist/vue.global.prod.js' })
        await page.evaluate(({ template, width }) => {
            document.documentElement.dir = width === 360 ? 'rtl' : 'ltr'
            document.documentElement.style.fontSize = width === 360 ? '24px' : '16px'
            window.vm = Vue.createApp({
                template,
                data: () => ({
                    financeOptions: { accounts: [{ id: 1, type: 'bank', name: 'Test' }] },
                    bankImportForm: { errors: {}, club_money_account_id: 1 },
                    bankImportMapping: {}, bankImportPreviewLoading: true,
                    bankImportSubmitting: false, bankImportPreview: null,
                }),
                methods: { tx: (_, text) => text, formatDate: () => '23.09.2026', formatMoney: String },
            }).mount('#app')
        }, { template, width })
        const file = page.getByLabel('CSV-Datei')
        await expect(file).toBeDisabled()
        await expect(page.locator('select')).toBeDisabled()
        await page.evaluate(() => {
            window.vm.bankImportPreviewLoading = false
            window.vm.bankImportPreview = {
                can_import: false, stats: { duplicates: 20, total: 20 },
                rows: Array.from({ length: 20 }, (_, row) => ({ row: row + 2, amount: 80, status: 'duplicate', reason: 'Identisch mit Zeile 2' })),
            }
        })
        await expect(file).toBeEnabled()
        await expect(page.locator('button').last()).toBeDisabled()
        await expect(page.getByText('Identisch mit Zeile 2')).toHaveCount(20)
        await file.focus()
        await page.keyboard.press('Tab')
        const region = page.locator('[tabindex="0"]')
        await expect(region).toBeFocused()
        await page.keyboard.press('PageDown')
        await expect.poll(() => region.evaluate(el => el.scrollTop)).toBeGreaterThan(0)
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
    })
}
