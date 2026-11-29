import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
const require = createRequire(import.meta.url)
const themes = require('../../resources/design-tokens.json').themes
const { contrast } = require('../../resources/contrast-colors.cjs')
test('marketplace vertical navigation uses an opaque palette surface and readable labels', () => {
 const source = readFileSync(new URL('../../resources/js/Components/Guest/Subnav.vue', import.meta.url), 'utf8')
 const panel = source.match(/id="guest-mobile-subnav"\s+class="([^"]+)"/)[1]
 assert.ok(panel.split(/\s+/).includes('bg-card'))
 assert.ok(!/bg-card\/|from-card\/|to-bg\/|backdrop-blur/.test(panel))
 assert.ok(source.includes('md:p-2 md:text-primary'))
 assert.ok(source.includes('md:text-sm'))
 for (const [name, theme] of Object.entries(themes)) assert.ok(contrast(theme.primary, theme.card) >= 4.5, name)
})
