import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { compileScript, parse } from '@vue/compiler-sfc'
import { computed, nextTick, reactive, ref, watch } from 'vue'

const source = await readFile(new URL('../../resources/js/Pages/Auth/Dashboard/Admin/MailCenter/Index.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)
compileScript(descriptor, { id: 'mail-retry', inlineTemplate: true })

function actions() {
    const sender = { category: 'billing' }
    const props = reactive({
        senders: [sender], categories: ['system', 'billing'],
        queue: { queue_name: 'billing', jobs_pagination: { current_page: 2 }, groups_pagination: { current_page: 3 }, failures_pagination: { current_page: 4 } },
        deliveries: { current_page: 6 }, filters: { status: 'failed' }, audit_pagination: { current_page: 2 },
    })
    const calls = []
    const capture = (url, data, options) => calls.push({ url, data, options })
    const script = descriptor.scriptSetup.content
    const forms = script.slice(script.indexOf('const resendCategories ='), script.indexOf('const clearFilters ='))
    const commands = script.slice(script.indexOf('const pendingAction ='), script.indexOf('const statusLabel ='))
    const init = new Function('ref', 'reactive', 'computed', 'watch', 'props', 'router', 'route', forms + commands +
        'return { queueSearch, applyQueue, senderForms, saveSender, testSender, resendCategories, resendDelivery, resolveDelivery, pendingAction, feedback }')
    return { sender, calls, props, ...init(ref, reactive, computed, watch, props, { get: capture, post: capture, put: capture }, name => name) }
}

test('Mail center guards duplicate tests and retries, and assigns errors to the correct card', () => {
    const ui = actions()
    const row = { id: 21, resendable: true, resolvable: true, fallback_category: 'unknown' }
    ui.testSender(ui.sender)
    ui.testSender(ui.sender)
    ui.resendDelivery(row)
    assert.equal(ui.calls.length, 1)
    ui.calls[0].options.onError({ sender_test: 'Test failed' })
    ui.calls[0].options.onFinish()
    assert.deepEqual(ui.feedback, { target: 'billing', error: 'Test failed' })
    ui.resendDelivery({ ...row, resendable: false })
    ui.resendCategories[21] = 'system'
    ui.resendDelivery(row)
    ui.resendDelivery(row)
    ui.resolveDelivery(row)
    assert.equal(ui.calls.length, 2)
    assert.deepEqual(ui.calls[1].data, { category: 'system' })
    assert.deepEqual(ui.feedback, { target: 21, error: '' })
    ui.calls[1].options.onError({ resend: ['Retry failed'] })
    ui.calls[1].options.onFinish()
    assert.equal(ui.pendingAction.value, '')
    assert.deepEqual(ui.feedback, { target: 21, error: 'Retry failed' })
})

test('Mail center submits the exact replacement password once and omits blanks', () => {
    const ui = actions()
    const form = ui.senderForms.billing
    form.new_password = '  synthetic  '
    ui.saveSender(ui.sender)
    ui.saveSender(ui.sender)
    assert.equal(ui.calls.length, 1)
    assert.equal(ui.calls[0].data.new_password, '  synthetic  ')
    assert.equal(form.new_password, '')
    ui.calls[0].options.onError({ host: 'Invalid address' })
    ui.calls[0].options.onFinish()
    form.new_password = '   '
    ui.saveSender(ui.sender)
    assert.equal(Object.hasOwn(ui.calls[1].data, 'new_password'), false)
    assert.equal(form.new_password, '')
})

test('Mail center queue search resets only queue pages and counts Unicode characters', async () => {
    const ui = actions()
    ui.queueSearch.value = '🏀'.repeat(121)
    ui.applyQueue()
    assert.equal(ui.calls.length, 0)
    ui.queueSearch.value = '  ' + '🏀'.repeat(120) + '  '
    ui.applyQueue()
    assert.deepEqual(ui.calls[0].data, { queue_name: '🏀'.repeat(120), status: 'failed', page: 6, audit_page: 2 })
    ui.props.queue.queue_name = 'Neu'
    await nextTick()
    assert.equal(ui.queueSearch.value, 'Neu')
    ui.applyQueue(true)
    assert.deepEqual(ui.calls[1].data, { status: 'failed', page: 6, audit_page: 2 })
})
