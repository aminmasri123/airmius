export function normalizeSecurityCode(value) {
    return value.replace(/[٠-٩۰-۹]/g, digit => String(digit.charCodeAt(0) % 16))
}
