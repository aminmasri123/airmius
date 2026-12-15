import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { transformSync } from 'esbuild'

const source = readFileSync(new URL('../resources/js/services/partialReload.js', import.meta.url), 'utf8')
const { code } = transformSync(source, { format: 'cjs' })

function setup() {
    const calls = []
    const results = []
    const router = {
        reload(options) {
            const call = { ...options, cancelled: false }
            calls.push(call)
            options.onCancelToken({ cancel() { call.cancelled = true } })
        },
    }
    const module = { exports: {} }
    runInNewContext(code, { module, require: () => ({ router }) })
    const loader = module.exports.createPartialReloader({
        only: ['notificationCenter'], minInterval: 0, onSuccess: page => results.push(page),
    })
    return { calls, results, loader }
}

test('cancelling an old notification page cannot finish or overwrite the new read', () => {
    const { calls, results, loader } = setup()
    loader.refresh()
    loader.refresh()
    assert.equal(calls.length, 1)
    loader.cancel({ abort: true })
    assert.ok(calls[0].cancelled)
    loader.refresh()
    calls[0].onSuccess('old')
    calls[0].onFinish()
    loader.refresh()
    assert.equal(calls.length, 2)
    calls[1].onSuccess('new')
    calls[1].onFinish()
    assert.deepEqual(results, ['new'])
    assert.equal(calls.length, 3)
})

test('default cancel still only drops queued refreshes', () => {
    const { calls, results, loader } = setup()
    loader.refresh()
    loader.refresh()
    loader.cancel()
    assert.equal(calls[0].cancelled, false)
    calls[0].onSuccess('active')
    calls[0].onFinish()
    assert.deepEqual(results, ['active'])
    assert.equal(calls.length, 1)
})
