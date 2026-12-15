import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import vm from 'node:vm'

const source = readFileSync(new URL('../../resources/js/services/formFeedback.js', import.meta.url), 'utf8')

test('success expires after 4.5 seconds; replacement errors remain and closing cancels timers', () => {
    let now = 0, next = 0
    const timers = new Map()
    const win = {
        setTimeout(fn, delay) { timers.set(++next, { fn, at: now + delay }); return next },
        clearTimeout(id) { timers.delete(id) },
    }
    const advance = ms => {
        now += ms
        for (const [id, timer] of timers) if (timer.at <= now) { timers.delete(id); timer.fn() }
    }
    const element = () => ({ dataset: {}, children: [], isConnected: true, setAttribute() {}, append(...children) { this.children.push(...children) }, prepend() {} })
    const context = vm.createContext({ win, doc: { createElement: element }, global: element(), text: key => key })
    vm.runInContext(source.slice(source.indexOf('    const states ='), source.indexOf('    const dirty =')) + '\n' + source.slice(source.indexOf('    const status ='), source.indexOf('    const start =')) + '\nthis.show = status', context)
    const state = context.show(null, 'success', 'Saved')
    advance(4499)
    assert.equal(state.box.hidden, false)
    advance(1)
    assert.equal(state.box.hidden, true)
    context.show(null, 'success', 'Saved again')
    advance(2000)
    context.show(null, 'error', 'Please correct the form')
    advance(7000)
    assert.equal(state.box.hidden, false)
    assert.equal(state.content.textContent, 'Please correct the form')
    context.show(null, 'success', 'Saved')
    state.box.children[1].onclick()
    assert.equal(state.box.hidden, true)
    assert.equal(timers.size, 0)
})
