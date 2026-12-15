// Optional settings only. Browser policy and quota errors must never block
// rendering, language changes or a completed sign-out.
export function readLocalPreference(key) {
    try { return window.localStorage.getItem(key) }
    catch { return null }
}

export function writeLocalPreference(key, value) {
    try {
        window.localStorage.setItem(key, value)
        return true
    } catch { return false }
}
