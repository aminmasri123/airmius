import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { compile } from '@vue/compiler-dom'
import * as Vue from 'vue'
import { renderToString } from '@vue/server-renderer'

for (const path of ['Components/Auth/Feed/FeedPostEngagementBar.vue', 'Pages/Auth/Dashboard/Feed/Index.vue']) {
    test(`${path}: helpful has a distinct selected state and resets when deselected`, async () => {
        const source = readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8')
        const template = [...source.matchAll(/<button\b[\s\S]*?<\/button>/g)].map(match => match[0]).find(button => button.includes(':aria-pressed="Boolean(post.helpful_by_me)"'))
        assert.ok(template)
        const render = new Function('Vue', compile(template, { mode: 'function', prefixIdentifiers: true }).code)(Vue)
        const html = active => renderToString(Vue.createSSRApp({ data: () => ({ post: { id: 1, helpful_by_me: active }, pendingReactions: new Set(), tx: key => key, emit() {}, toggleReaction() {} }), render }))
        const selected = await html(true)
        const idle = await html(false)
        assert.match(selected, /aria-pressed="true"/)
        assert.match(selected, /ring-2/)
        assert.match(selected, /la-check-double/)
        assert.match(idle, /aria-pressed="false"/)
        assert.doesNotMatch(idle, /ring-2|la-check-double/)
    })
}
