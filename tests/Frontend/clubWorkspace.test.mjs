import { test } from 'node:test'
import assert from 'node:assert/strict'
import { resolveWorkspaceClubId, workspaceTransition } from '../../resources/js/support/clubWorkspace.js'

const clubs = [{ id: 8 }, { id: 12 }]
const selected = { current: { id: 12 } }
const resolve = (query, workspace = selected) => resolveWorkspaceClubId(clubs, new URLSearchParams(query), workspace)

test('workspace selection respects links and never falls back from an unavailable request', () => {
    assert.equal(resolve(''), 12)
    assert.equal(resolve('club_id=8'), 8)
    for (const id of ['', '08', '91', 'invalid', '0']) assert.equal(resolve('club_id=' + id), null)
    assert.equal(resolve('', { current: { id: 1 } }), null)
    assert.equal(resolve('', { current: null }), 8)
    assert.equal(resolveWorkspaceClubId([], new URLSearchParams(), selected), null)
})

test('switches preserve only the selected module view, never an old record or team', () => {
    assert.deepEqual(workspaceTransition('/club-cockpit?club_id=8&panel=tasks&task_scope=all&task_id=13'), {
        workspace_page: 'club-cockpit', panel: 'tasks',
    })
    assert.deepEqual(workspaceTransition('/club-memberships?tab=invoices&invoice_id=5&member=99&finance_view=open'), {
        workspace_page: 'club-memberships', tab: 'invoices', finance_view: 'open',
    })
    assert.deepEqual(workspaceTransition('/club-staff-scheduling?shift_id=8&tab=/unsafe'), { workspace_page: 'club-staff-scheduling' })
    assert.deepEqual(workspaceTransition('/settings?tab=profile'), {})
})
