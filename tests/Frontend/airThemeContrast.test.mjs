import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const loadConfig = require('tailwindcss/loadConfig')
const config = loadConfig(fileURLToPath(new URL('../../tailwind.config.js', import.meta.url)))

const tokens = JSON.parse(readFileSync(new URL('../../resources/design-tokens.json', import.meta.url))).themes.air
const palette = config.theme.extend.colors.air
const luminance = hex => {
    const [r, g, b] = hex.slice(1).match(/../g).map(value => parseInt(value, 16) / 255)
        .map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4)
    return .2126 * r + .7152 * g + .0722 * b
}
const contrast = (a, b) => {
    const values = [luminance(a), luminance(b)].sort((a, b) => b - a)
    return (values[0] + .05) / (values[1] + .05)
}

test('Air button labels remain readable in normal and hover states, including controls without hover text overrides', () => {
    for (const colors of [tokens, palette]) {
        for (const background of [colors.buttonPrimary, colors.buttonPrimaryHover]) {
            const ratio = contrast(colors.buttonTextPrimary, background)
            assert.ok(ratio >= 4.5, `${colors.buttonTextPrimary} on ${background}: ${ratio}`)
        }
    }
    assert.ok(contrast(palette.buttonTextPrimaryHover, palette.buttonPrimaryHover) >= 4.5)
    assert.equal(tokens.buttonTextPrimary, palette.buttonTextPrimary)
})
