import assert from 'node:assert/strict'
import test from 'node:test'
import { createRequire } from 'node:module'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
const require = createRequire(import.meta.url)
const colors = require('tailwindcss/colors')
const themes = require('../../resources/design-tokens.json').themes
const { families, contrast, onColor, tones, contrastPlugin } = require('../../resources/contrast-colors.cjs')
const blend = (foreground, background, alpha) => '#' + foreground.slice(1).match(/../g).map((value, i) =>
    Math.round(parseInt(value, 16) * alpha + parseInt(background.slice(1 + i * 2, 3 + i * 2), 16) * (1 - alpha)).toString(16).padStart(2, '0')).join('')

for (const [name, theme] of Object.entries(themes)) {
    test(`${name}: readable labels on neutral and tinted surfaces including hover`, () => {
        for (const family of families) {
            const foreground = tones(name === 'dark')[`--readable-${family}`]
            for (const surface of [theme.bg, theme.card, theme.inputBg, theme.muted, theme.table]) {
                for (const shade of [300, 400, 500]) {
                    for (const opacity of [0, .1, .15, .2, .25, .3]) {
                        const background = blend(colors[family][shade], surface, opacity)
                        assert.ok(contrast(foreground, background) >= 4.5, `${family} / ${background} = ${contrast(foreground, background)}`)
                    }
                }
            }
        }
        assert.ok(contrast(onColor(theme.accent), theme.accent) >= 4.5)
    })
}
test('explicit surfaces reset inherited readable colors, including cards inside dark banners', () => {
    let base, utilities
    contrastPlugin({ addBase: value => { base = value }, addUtilities: value => { utilities = value } })
    assert.equal(base['.bg-slate-950']['--readable-sky'], '#ffffff')
    assert.equal(base['.bg-white']['--readable-sky'], colors.sky[950])
    assert.equal(base['.bg-card, .bg-bg, .bg-inputBg, .bg-muted, .surface-card']['--readable-sky'], 'var(--theme-readable-sky)')
    assert.equal(utilities['.text-on-accent'].color, 'var(--on-accent)')
    for (const family of families) for (const shade of [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]) {
        assert.ok(contrast(base[`.bg-${family}-${shade}`]['--readable-sky'], colors[family][shade]) >= 4.5)
    }
})
test('training type active buttons have readable foregrounds', () => {
    const source = readFileSync(new URL('../../resources/js/Pages/Auth/Dashboard/Training/LogCreate.vue', import.meta.url), 'utf8')
    const catalog = source.match(/const trainingTypeThemes = ([\s\S]*?)\n}\r?\n/)[1]
    const entries = [...catalog.matchAll(/active: '([^']+)'/g)]
    assert.equal(entries.length, 7)
    for (const [, classes] of entries) {
        const background = classes.match(/\bbg-(\w+)-(\d+)\b/)
        const foreground = classes.match(/\btext-(black|white|slate-950)\b/)[1]
        const hex = foreground === 'black' ? '#000000' : foreground === 'white' ? '#ffffff' : colors.slate[950]
        assert.ok(contrast(hex, colors[background[1]][background[2]]) >= 4.5, classes)
    }
})

test('Tailwind emits theme contexts and readable foreground utilities', async () => {
    const config = require('tailwindcss/loadConfig')(fileURLToPath(new URL('../../tailwind.config.js', import.meta.url)))
    const result = await require('postcss')([require('tailwindcss')({
        ...config,
        content: [{ raw: 'theme-air theme-dark bg-card bg-slate-950 bg-air-blue text-readable-amber text-readable-sky text-on-accent hover:text-on-accent', extension: 'html' }],
    })]).process('@tailwind base; @tailwind utilities;', { from: undefined })
    const declarations = selector => {
        const values = {}
        result.root.walkRules(rule => { if (rule.selector === selector) rule.walkDecls(d => { values[d.prop] = d.value }) })
        return values
    }
    assert.equal(declarations('.theme-air')['--readable-amber'], colors.amber[950])
    assert.equal(declarations('.theme-dark')['--readable-amber'], colors.amber[50])
    assert.equal(declarations('.text-readable-amber').color, 'var(--readable-amber)')
    assert.equal(declarations('.text-on-accent').color, 'var(--on-accent)')
    assert.equal(declarations('.bg-slate-950')['--readable-sky'], '#ffffff')
})
