import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { parse, compileScript } from '@vue/compiler-sfc'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'

const source = await readFile(new URL('../../resources/js/Components/Commerce/OrderShipments.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)
const script = compileScript(descriptor, { id: 'order-shipments', inlineTemplate: true }).content
    .replace(/from ['"]vue['"]/g, `from '${import.meta.resolve('vue')}'`)
const OrderShipments = (await import(`data:text/javascript;base64,${Buffer.from(script).toString('base64')}`)).default
const statusLabel = status => ({ open: 'Offen', prepared: 'Wird vorbereitet', shipped: 'Versendet', delivered: 'Zugestellt' })[status || 'open']
const render = (orderStatus, summaryStatus, shipments) => renderToString(createSSRApp(OrderShipments, {
    orderStatus, summaryStatus, shipments, statusLabel,
}))

test('cancelled orders hide open shipping in the history and order summary while retaining the item names', async () => {
    const items = [{ id: 1, title: 'Trikot', shipping_status: 'open' }, { id: 2, title: 'Hose', shipping_status: null }]
    for (const summary of [undefined, 'open']) {
        const html = await render('cancelled', summary, items)
        assert.doesNotMatch(html, /Versand:|Offen/)
        assert.match(html, /Trikot/)
        assert.match(html, /Hose/)
    }
    const pending = await render('pending', 'open', items)
    assert.match(pending, /Versand: Offen/)
    assert.equal((pending.match(/· Offen/g) || []).length, 2)
})

test('cancellation retains recorded shipment states and tracking, including mixed deliveries', async () => {
    const html = await render('cancelled', 'shipped', [
        { id: 1, title: 'Trikot', shipping_status: 'open', tracking_number: 'QA-1' },
        { id: 2, title: 'Hose', shipping_status: 'prepared' },
        { id: 3, title: 'Schuhe', shipping_status: 'shipped', tracking_url: 'https://example.test/qa', tracking_number: 'QA-3' },
        { id: 4, title: 'Ball', shipping_status: 'delivered' },
    ])
    assert.doesNotMatch(html, /Offen/)
    assert.match(html, /Versand: Versendet/)
    for (const text of ['QA-1', 'Wird vorbereitet', '· Versendet', 'Zugestellt', 'QA-3', 'href="https://example.test/qa"']) {
        assert.ok(html.includes(text), text)
    }
})
