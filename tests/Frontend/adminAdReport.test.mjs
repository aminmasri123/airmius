import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import test from 'node:test'
import { compileScript, parse } from '@vue/compiler-sfc'

const require = createRequire(import.meta.url)
const { computed, createSSRApp, ref } = require('vue')
const { renderToString } = require('vue/server-renderer')
const source = readFileSync(new URL('../../resources/js/Components/Admin/Commerce/AdminCommerceAdsPanel.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)
compileScript(descriptor, { id: 'ad-report', inlineTemplate: true })
const script = descriptor.scriptSetup.content
const labels = new Function('computed', 'locale', script.slice(script.indexOf('const copy =')) + '\nreturn { c, reportLabel }')
const markup = descriptor.template.content
const report = markup.slice(markup.indexOf('<div v-if="adPlacementReport.length"'), markup.lastIndexOf('<div', markup.indexOf('v-if="campaignStatusError')))

for (const [language, surface, filter] of [
    ['de', 'Seitenleiste', 'Regionsfilter'],
    ['en', 'Sidebar', 'Region filter'],
    ['fr', 'Barre latérale', 'Filtre régional'],
    ['ar', 'الشريط الجانبي', 'تصفية حسب المنطقة'],
]) {
    test('T33-21 shows all campaigns on the filtered page and translated ad reasons in ' + language, async () => {
        const app = createSSRApp({
            components: { AdminListControls: { render: () => null } },
            template: report,
            setup: () => ({
                ...labels(computed, ref(language)),
                formatMoney: cents => String(cents),
                adPlacementReport: [{ placement: 'sidebar', impressions: 10, clicks: 1, ctr: 10, leads: 1, sales: 0, cost_cents: 500 }],
                adDiagnostics: Array.from({ length: 20 }, (_, id) => ({
                    id, name: 'QA-campaign-' + id, placement: 'feed', status: 'active',
                    daily_budget_cents: 10000, today_spent_cents: 5000, allowed_spend_cents: 6200,
                    reasons: ['filter_locations', 'conversions'], conversions_14d: 67,
                })),
            }),
        })
        const html = await renderToString(app)
        assert.ok(html.includes(surface))
        assert.ok(html.includes(filter))
        assert.ok(html.includes('6200'))
        assert.ok(html.includes('67'))
        assert.equal(html.match(/QA-campaign-/g)?.length, 20)
        assert.ok(html.includes('QA-campaign-19'))
        assert.ok(!html.includes('filter_locations'))
    })
}
