import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const config = require('tailwindcss/loadConfig')(fileURLToPath(new URL('../../tailwind.config.js', import.meta.url)))
const themes = JSON.parse(readFileSync(new URL('../../resources/design-tokens.json', import.meta.url))).themes
const luminance = hex => {
    const [r, g, b] = hex.slice(1).match(/../g).map(value => parseInt(value, 16) / 255)
        .map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4)
    return .2126 * r + .7152 * g + .0722 * b
}
for (const [name, tokens] of Object.entries(themes)) {
    test(`${name}: primary button text meets 4.5:1 in normal and hover states`, () => {
        const palette = config.theme.extend.colors[name]
        for (const key of ['buttonPrimary', 'buttonPrimaryHover', 'buttonTextPrimary']) {
            assert.equal(tokens[key], palette[key], `${name}.${key}: token parity`)
        }
        for (const colors of [tokens, palette]) {
            for (const [foreground, background] of [
                [colors.buttonTextPrimary, colors.buttonPrimary],
                [colors.buttonTextPrimary, colors.buttonPrimaryHover],
                [colors.buttonTextPrimaryHover ?? colors.buttonTextPrimary, colors.buttonPrimaryHover],
            ]) {
                const a = luminance(foreground), b = luminance(background)
                const ratio = (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
                assert.ok(ratio >= 4.5, `${name}: ${foreground} on ${background} = ${ratio}`)
            }
        }
    })
}
