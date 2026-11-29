const colors = require('tailwindcss/colors')
const tokens = require('./design-tokens.json').themes
const families = ['red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose']

const luminance = hex => {
    const c = hex.slice(1).match(/../g).map(v => parseInt(v, 16) / 255)
        .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]
}
const contrast = (a, b) => (Math.max(luminance(a), luminance(b)) + .05) / (Math.min(luminance(a), luminance(b)) + .05)
const onColor = background => contrast('#000000', background) > contrast('#ffffff', background) ? '#000000' : '#ffffff'
const tones = dark => Object.fromEntries(families.map(name => [`--readable-${name}`, colors[name][dark ? 50 : 950]]))

// Foreground utilities are separate from decorative accent/background colors.
// Explicit dark banners and white panels establish their own local context.
function contrastPlugin({ addBase, addUtilities }) {
    const base = { ':root': tones(true) }
    for (const [name, theme] of Object.entries(tokens)) {
        base[`.theme-${name}`] = {
            ...tones(name === 'dark'),
            ...Object.fromEntries(families.map(family => [`--theme-readable-${family}`, colors[family][name === 'dark' ? 50 : 950]])),
            '--on-accent': onColor(theme.accent),
            '--readable-accent': name === 'dark' ? colors.sky[100] : colors.sky[950],
            '--theme-readable-accent': name === 'dark' ? colors.sky[100] : colors.sky[950],
        }
    }
    base[':root'] = { ...base[':root'], ...base['.theme-dark'] }
    for (const family of [...families, 'slate', 'gray', 'zinc', 'neutral', 'stone']) {
        for (const shade of [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]) {
            const foreground = onColor(colors[family][shade])
            base[`.bg-${family}-${shade}`] = {
                ...Object.fromEntries(families.map(name => [`--readable-${name}`, foreground])),
                '--readable-accent': foreground,
            }
        }
    }
    base['.bg-black'] = { ...tones(true), '--readable-accent': colors.sky[100] }
    base['.bg-white'] = { ...tones(false), '--readable-accent': colors.sky[950] }
    base['.contrast-dark'] = { ...tones(true), '--readable-accent': colors.sky[100] }
    base['.contrast-light'] = { ...tones(false), '--readable-accent': colors.sky[950] }
    base['.bg-card, .bg-bg, .bg-inputBg, .bg-muted, .surface-card'] = {
        ...Object.fromEntries(families.map(name => [`--readable-${name}`, `var(--theme-readable-${name})`])),
        '--readable-accent': 'var(--theme-readable-accent)',
    }
    for (const [selector, foreground] of [['.bg-air-blue', 'var(--on-accent)'], ['.bg-buttonPrimary', 'var(--buttonTextPrimary)']]) {
        base[selector] = {
            ...Object.fromEntries(families.map(name => [`--readable-${name}`, foreground])),
            '--readable-accent': foreground,
        }
    }
    addBase(base)
    addUtilities({
        ...Object.fromEntries(families.map(name => [`.text-readable-${name}`, { color: `var(--readable-${name})` }])),
        '.text-on-accent': { color: 'var(--on-accent)' },
        '.text-readable-accent': { color: 'var(--readable-accent)' },
    })
}
module.exports = { families, luminance, contrast, onColor, tones, contrastPlugin }
