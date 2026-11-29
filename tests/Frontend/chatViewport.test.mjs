import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'

const root = new URL('../../', import.meta.url)
const chatPage = await readFile(new URL('resources/js/Pages/Auth/Dashboard/Chat/Index.vue', root), 'utf8')

test('web chat fills the available shell viewport without page scrolling', () => {
    assert.match(chatPage, /h-\[calc\(100dvh-10\.75rem\)\]/)
    assert.match(chatPage, /sm:h-\[calc\(100dvh-6rem\)\]/)
    assert.match(chatPage, /lg:h-\[calc\(100dvh-7rem\)\]/)
    assert.match(chatPage, /grid[^\"]*min-h-0[^\"]*overflow-hidden/)
    assert.match(chatPage, /flex-1 overflow-y-auto/)
})
