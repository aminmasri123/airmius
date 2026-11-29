import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'

const root = new URL('../../', import.meta.url)
const chatPage = await readFile(new URL('resources/js/Pages/Auth/Dashboard/Chat/Index.vue', root), 'utf8')
const appLayout = await readFile(new URL('resources/js/Components/Auth/Layouts/AppLayout.vue', root), 'utf8')

test('web chat fills the available shell viewport without page scrolling', () => {
    assert.match(chatPage, /<AppLayout[^>]*viewport-locked>/)
    assert.match(chatPage, /grid[^\"]*h-full[^\"]*min-h-0[^\"]*overflow-hidden/)
    assert.match(chatPage, /flex-1 overflow-y-auto/)
    assert.match(appLayout, /viewportLocked/)
    assert.match(appLayout, /viewportLocked \? 'h-dvh overflow-hidden' : 'min-h-dvh'/)
    assert.match(appLayout, /viewportLocked \? 'min-h-0 overflow-hidden' : 'overflow-x-hidden'/)
})
