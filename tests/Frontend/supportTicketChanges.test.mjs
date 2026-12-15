import test from 'node:test'
import assert from 'node:assert/strict'
import { ticketChanges } from '../../resources/js/Pages/Auth/Dashboard/Support/ticketChanges.js'

const ticket = {
    status: 'waiting_user', priority: 'normal', assignee: { id: 8 },
    form: { status: 'closed', assigned_to: null, priority: 'high', admin_note: '', escalated: false },
}

test('only permitted ticket changes are sent', () => {
    assert.deepEqual(ticketChanges(ticket), {})
    assert.deepEqual(ticketChanges({ ...ticket, can_assign: true }), { assigned_to: null })
    assert.deepEqual(ticketChanges({ ...ticket, can_edit: true }), { priority: 'high' })
    assert.deepEqual(ticketChanges({ ...ticket, can_resolve: true }), { status: 'closed' })
    assert.deepEqual(ticketChanges({ ...ticket, can_resolve: true, withdrawn_at: '2026-12-14' }), {})
})

test('note update leaves status and assignment untouched', () => {
    const form = { ...ticket.form, priority: 'normal', status: ticket.status, assigned_to: 8, admin_note: 'Reviewed' }
    assert.deepEqual(ticketChanges({ ...ticket, form, can_edit: true, can_assign: true }), { admin_note: 'Reviewed' })
})
