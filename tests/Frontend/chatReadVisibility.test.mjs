import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../../resources/js/Pages/Auth/Dashboard/Chat/Index.vue', import.meta.url), 'utf8')
const logic = source.slice(source.indexOf('const markSelectedConversationAsRead ='), source.indexOf('let chatSubscribed ='))

test('only an actively viewed chat sends read receipts', async () => {
    for (const [hidden, focused, bottom, width, mobileOpen, expected, pending = false, messages = [{ id: 8 }, { id: 3 }, { id: "local-99" }]] of [
        [true, true, true, 1200, true, 0],
        [false, false, true, 1200, true, 0],
        [false, true, false, 1200, true, 0],
        [false, true, true, 400, false, 0],
        [false, true, true, 1200, false, 1],
        [false, true, true, 400, true, 1],
        [false, true, true, 400, true, 0, true],
        [false, true, true, 1200, true, 0, false, []],
        [false, true, true, 1200, true, 0, false, [{ id: 'local-99' }]],
    ]) {
        let reads = 0
        const run = new Function('selectedMessages', 'isMessageRequest', 'props', 'document', 'window', 'isPinnedToBottom', 'showChatOnMobile', 'route', 'router', `${logic}; return markSelectedConversationAsRead`)(
            { value: messages }, () => pending, { selectedConversation: { id: 1 } }, { hidden, hasFocus: () => focused },
            { innerWidth: width, axios: { post: (_, data) => { assert.deepEqual(data, { conversation_id: 1, through_message_id: 8 }); reads++; return Promise.resolve() } } },
            { value: bottom }, { value: mobileOpen }, () => '/read', { reload() {} },
        )
        run()
        await Promise.resolve()
        assert.equal(reads, expected)
    }
})
