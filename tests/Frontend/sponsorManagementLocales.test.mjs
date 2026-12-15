import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { createI18n } from 'vue-i18n'

const messages = JSON.parse(await readFile(new URL('../../resources/js/i18n/sponsorsAdminLocalization.json', import.meta.url), 'utf8'))
for (const locale of ['de', 'en', 'fr', 'ar']) {
    test(`sponsor editor renders the complete ${locale} catalogue including the email address`, () => {
        const { global } = createI18n({ legacy: false, locale, fallbackLocale: false, messages })
        for (const key of Object.keys(messages.de)) {
            assert.ok(global.te(key), key)
            assert.ok(global.t(key, { count: 101, name: 'Test', from: 1, to: 25, total: 501 }), key)
        }
        assert.equal(global.t('email_placeholder'), 'sponsor@example.com')
        assert.match(global.t('results', { count: 101 }), /101/)
    })
}
