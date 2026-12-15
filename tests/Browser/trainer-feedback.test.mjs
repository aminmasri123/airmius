import test from 'node:test'
import assert from 'node:assert/strict'
import { openFeedback } from '../../resources/js/Pages/Auth/Dashboard/TrainerCockpit/openFeedback.mjs'

test('feedback stays with its log and cannot switch during submission', async () => {
    const replying = { value: 7 }
    const form = {
        body: 'Technik', error: 'Fehler',
        reset() { this.body = '' },
        clearErrors() { this.error = '' },
    }
    const focused = []
    const open = id => openFeedback(id, replying, form, async () => {}, id => focused.push(id))
    await open(7)
    assert.equal(form.body, 'Technik')
    form.processing = true
    await open(8)
    assert.equal(replying.value, 7)
    form.processing = false
    await open(8)
    assert.equal(form.body, '')
    assert.equal(form.error, '')
    assert.deepEqual(focused, [7, 8])
})
