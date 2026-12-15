import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'

const page = await readFile(new URL('../../resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue', import.meta.url), 'utf8')
const start = page.indexOf('<div v-if="bankImportPreview.rows?.length"')
const template = page.slice(start, page.indexOf('</div>', start) + 6)

test('bank preview shows a duplicate reason once and retains invoice references', async () => {
    const app = createSSRApp({
        template,
        data: () => ({
            bankImportPreview: { rows: [
                { row: 2, amount: 80, invoice: { number: 'PART-100' }, reason: 'Restbetrag' },
                { row: 3, amount: 80, status: 'duplicate', reason: 'Wie Zeile 2' },
                { row: 4, amount: 20, status: 'conflict' },
            ] },
        }),
        methods: { tx: (_, fallback) => fallback, formatDate: () => '', formatMoney: String },
    })
    const html = await renderToString(app)
    assert.match(html, /tabindex="0"/)
    assert.match(html, /PART-100.*Restbetrag.*Wie Zeile 2.*conflict/s)
    assert.equal(html.split('Wie Zeile 2').length, 2)
    assert.doesNotMatch(html, /duplicate/)
})
