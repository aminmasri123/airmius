import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'

const source = readFileSync(new URL('../../resources/js/Pages/Auth/Dashboard/ClubStaffScheduling/Index.vue', import.meta.url), 'utf8')

test('shift creation clears private drafts and rejects club changes during requests', async () => {
    let requested
    const state = {
        ref: value => ({ value }),
        selectedClubId: { value: 1 },
        requestedClubId: 1,
        focusId: { value: 0 },
        switching: { value: false },
        selectedClub: { value: {} },
        t: text => text,
        window: {
            scrollTo: () => {},
            axios: { get: async url => {
                requested = url
                throw new Error('offline')
            } },
        },
    }
    state.watch = (_, handler) => { state.change = handler }
    const section = (start, end) => source.slice(source.indexOf(start), source.indexOf(end, source.indexOf(start)))
    runInNewContext([
        section('const emptyPlanner =', 'const groups ='),
        section('const resetForm =', 'const editGroup ='),
        section('watch(selectedClubId', '</script>'),
        'Object.assign(this, { planner, loading, saving, form, showForm, selectCreateClub, commentDrafts, externalSelections, alternativeSelections, errorMessage })',
    ].join('\n'), state)
    for (const flag of [state.loading, state.saving, state.switching]) {
        flag.value = true
        state.selectCreateClub(2)
        assert.equal(state.selectedClubId.value, 1)
        flag.value = false
    }
    const drafts = [state.commentDrafts, state.externalSelections, state.alternativeSelections]
    for (const draft of drafts) draft.value.secret = 'Alpha'
    state.planner.value.can_manage = true
    state.showForm.value = true
    state.form.value.note = 'Alpha'
    state.selectCreateClub(2)
    assert.equal(state.selectedClubId.value, 2)
    const changed = state.change(2, 1)
    assert.equal(requested, '/api/v1/clubs/2/staff-scheduling')
    assert.equal(state.planner.value.can_manage, false)
    assert.equal(state.showForm.value, false)
    assert.equal(state.form.value.note, '')
    for (const draft of drafts) assert.deepEqual(Object.keys(draft.value), [])
    await changed
    assert.ok(state.errorMessage.value)
    assert.equal(state.showForm.value, false)
    state.window.axios.get = async () => ({ data: { data: { can_manage: true } } })
    state.selectCreateClub(1)
    await state.change(1, 2)
    assert.equal(state.showForm.value, true)
    assert.equal(state.form.value.note, '')
})
