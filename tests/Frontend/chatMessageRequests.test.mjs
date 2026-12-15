import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { parse, compileScript } from '@vue/compiler-sfc'
import { createSSRApp } from 'vue'
import { renderToString } from '@vue/server-renderer'
import { createI18n } from 'vue-i18n'

const source = await readFile(new URL('../../resources/js/Components/Chat/ChatMessageRequestPanel.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)
const script = compileScript(descriptor, { id: 'request-panel', inlineTemplate: true }).content
    .replace(/from ['"]vue['"]/g, `from '${import.meta.resolve('vue')}'`)
    .replace(/from ['"]vue-i18n['"]/g, `from '${import.meta.resolve('vue-i18n')}'`)
const Component = (await import(`data:text/javascript;base64,${Buffer.from(script).toString('base64')}`)).default

test('only pending incoming requests offer decisions, with translated labels and disabled pending submission', async () => {
    for (const locale of ['de', 'en', 'fr', 'ar']) {
        const translations = JSON.parse(await readFile(new URL(`../../resources/js/lang/${locale}.json`, import.meta.url), 'utf8')).chat_request
        for (const [status, incoming, busy] of [['pending', true, false], ['pending', true, true], ['pending', false, false], ['declined', true, false]]) {
            const app = createSSRApp(Component, { status, incoming, busy })
            app.use(createI18n({ legacy: false, locale, messages: { [locale]: { chat_request: translations } } }))
            const html = await renderToString(app)
            assert.equal((html.match(/<button/g) || []).length, incoming && status === 'pending' ? 2 : 0)
            assert.ok(html.includes(translations.title))
            assert.ok(html.includes(status === 'declined' ? translations.declined : incoming ? translations.hint : translations.waiting))
            if (incoming && status === 'pending') assert.match(html, /flex-wrap/)
            if (busy) assert.equal((html.match(/ disabled/g) || []).length, 2)
        }
    }
})
