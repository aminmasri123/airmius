import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { ref, computed } from 'vue'
import { sortChats } from '../../resources/js/utils/chatMute.js'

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

test('muted chats keep their sort timestamp until expiry or unmute, also after reload', () => {
    const now = Date.parse('2026-11-29T12:00:00Z')
    const chats = [
        { id: 1, messages_max_created_at: '2026-11-29T11:00:00Z' },
        { id: 2, messages_max_created_at: '2026-11-29T12:00:00Z', users: [{ id: 7, pivot: {
            muted_until: '2026-11-29T13:00:00Z', mute_sort_at: '2026-11-29T10:00:00Z',
        } }] },
    ]
    assert.deepEqual(sortChats(JSON.parse(JSON.stringify(chats)), 7, now).map(c => c.id), [1, 2])
    assert.deepEqual(sortChats(chats, 7, now + 3600000).map(c => c.id), [2, 1])
    assert.deepEqual(sortChats(chats, 8, now).map(c => c.id), [2, 1])
    chats[1].users[0].pivot.muted_until = null
    assert.deepEqual(sortChats(chats, 7, now).map(c => c.id), [2, 1])
})

test('a message after muting sorts above the muted group across timezone offsets', () => {
    const chats = [
        { id: 226, messages_max_created_at: '2026-11-29T19:49:00Z', users: [{ id: 220, pivot: {
            muted_until: '2026-11-29T21:00:00Z', mute_sort_at: '2026-11-29T19:20:27Z',
        } }] },
        { id: 223, messages_max_created_at: '2026-11-29T21:07:04+01:00' },
    ]
    assert.deepEqual(sortChats(chats, 220, Date.parse('2026-11-29T20:08:00Z')).map(c => c.id), [223, 226])
})
