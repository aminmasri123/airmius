// Laravel TrimStrings uses Str::trim, including invisible characters at either edge.
// Keep joiners, accents and spaces inside the text. Do not normalize the user's spelling.
const edge = /[\s\u0000\u0085\u00ad\u034f\u061c\u115f\u1160\u17b4\u17b5\u180e\u200b-\u200f\u2060-\u2065\u206a-\u206f\u2800\u3164\uffa0\u{1d159}\u{1d173}-\u{1d17a}\u{e0020}]/u
export function trimFormText(value) {
    const points = Array.from(value ?? '')
    let first = 0, end = points.length
    while (first < end && edge.test(points[first])) first++
    while (first < end && edge.test(points[end - 1])) end--
    return points.slice(first, end).join('')
}

export function textLimitMessage(language, limit) {
    return ({
        de: 'Bitte gib höchstens ' + limit + ' Zeichen ein.',
        fr: 'Saisis au maximum ' + limit + ' caractères.',
        ar: 'الحد الأقصى هو ' + limit + ' حرفًا.',
    })[language.split(/[-_]/)[0]] ?? 'Enter no more than ' + limit + ' characters.'
}

// Vue directive for native fields. maxlength counts UTF-16 units and silently truncates a paste.
export function formTextLimits(locale, missing) {
    function validate(element, { value: limit }) {
        const text = trimFormText(element.value)
        const required = missing?.() ?? ({
            de: 'Bitte fülle dieses Feld aus.',
            fr: 'Remplis ce champ.',
            ar: 'يرجى ملء هذا الحقل.',
        })[locale.value.split(/[-_]/)[0]] ?? 'Please complete this field.'
        element.setCustomValidity(!text && element.required ? required
            : Array.from(text).length > limit ? textLimitMessage(locale.value, limit) : '')
    }
    return { mounted: validate, updated: validate }
}
