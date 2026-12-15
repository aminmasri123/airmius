import { ref } from 'vue'
import { writeLocalPreference } from './localPreferences.js'

const isDark = ref(false)
const themes = ['air', 'dark', 'system', 'womanly', 'champion', 'sprint', 'arena', 'pulse', 'trail', 'bazaar', 'vital']
let systemScheme = null

const applyColors = () => {
    const root = document.documentElement
    const selected = root.dataset.theme
    const resolved = selected === 'system' ? (systemScheme?.matches ? 'dark' : 'air') : selected
    root.classList.remove(...themes.map(theme => `theme-${theme}`))
    root.classList.add(`theme-${resolved}`)
    isDark.value = resolved === 'dark'
}

const setTheme = (theme) => {
    const nextTheme = themes.includes(theme) ? theme : 'air'
    systemScheme?.removeEventListener('change', applyColors)
    systemScheme = nextTheme === 'system' ? window.matchMedia?.('(prefers-color-scheme: dark)') : null
    systemScheme?.addEventListener('change', applyColors)
    document.documentElement.dataset.theme = nextTheme
    applyColors()
    writeLocalPreference('theme', nextTheme)
}

const initTheme = (initialTheme) => {
    setTheme(initialTheme)
}

export function useTheme() {
    return {
        isDark,
        setTheme,
        initTheme,
    }
}
