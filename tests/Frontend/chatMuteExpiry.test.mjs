import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { ref, computed } from 'vue'

const source = readFileSync(new URL('../../resources/js/Pages/Auth/Dashboard/Chat/Index.vue', import.meta.url), 'utf8')
const logic = source.slice(source.indexOf('const muteClock ='), source.indexOf('const canManageSelectedGroup ='))

test('mute state for selected chat and list expires reactively at the deadline', () => {
    const end = Date.now() + 3600000
    const conversation = { users: [{ id: 1, pivot: { muted_until: new Date(end).toISOString() } }] }
    const state = new Function('ref', 'computed', 'props', 'isCurrentUser', `${logic}; return { muteClock, isConversationMuted, isSelectedConversationMuted }`)(ref, computed, { selectedConversation: conversation }, id => id === 1)
    state.muteClock.value = end - 1
    assert.equal(state.isSelectedConversationMuted.value, true)
    assert.equal(state.isConversationMuted(conversation), true)
    state.muteClock.value = end
    assert.equal(state.isSelectedConversationMuted.value, false)
    assert.equal(state.isConversationMuted(conversation), false)
    assert.equal(state.isConversationMuted({ users: [{ id: 2, pivot: conversation.users[0].pivot }] }), false)
})
