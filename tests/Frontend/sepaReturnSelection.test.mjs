import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'

const source = readFileSync(new URL('../../resources/js/Components/ClubMemberships/ClubSepaReturnImport.vue', import.meta.url), 'utf8')
const choose = source.slice(source.indexOf('function choose('), source.indexOf('async function readColumns'))

for (const size of [0, 1, 2097152, 2097153]) {
    test('return file change resets existing approval, bytes ' + size, () => {
        const selected = { size }
        const state = { event: { target: { files: [selected], value: 'sample.csv' } }, c: key => key }
        for (const key of ['file', 'columns', 'mapping', 'ignoreConfirmed', 'fileFormat', 'report', 'confirmed', 'confirmUnlinked', 'saved', 'error']) {
            state[key] = { value: true }
        }
        runInNewContext(choose + 'choose(event)', state)
        const valid = size > 0 && size <= 2097152
        assert.equal(state.file.value, valid ? selected : null)
        assert.equal(state.event.target.value, valid ? 'sample.csv' : '')
        assert.equal(state.error.value, valid ? '' : size === 0 ? 'emptyFile' : 'largeFile')
        assert.equal(state.report.value, null)
        assert.equal(state.confirmed.value, false)
        assert.equal(state.confirmUnlinked.value, false)
    })
}
