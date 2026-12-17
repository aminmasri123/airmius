const dateOnlyPattern = /^(\d{4})-(\d{2})-(\d{2})$/

const parseCockpitDate = (value) => {
    if (!value) return null

    const raw = String(value).trim()
    const dateOnly = raw.match(dateOnlyPattern)
    const date = dateOnly
        ? new Date(Number(dateOnly[1]), Number(dateOnly[2]) - 1, Number(dateOnly[3]))
        : new Date(raw)

    return Number.isNaN(date.getTime()) ? null : date
}

const dateFormatter = new Intl.DateTimeFormat('de-DE', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
})

export const formatCockpitDate = (value) => {
    const date = parseCockpitDate(value)

    return date ? dateFormatter.format(date) : ''
}

export const formatCockpitDateTime = (value, locale = 'de') => {
    const date = parseCockpitDate(value)

    if (!date) return ''

    if (dateOnlyPattern.test(String(value).trim())) {
        return dateFormatter.format(date)
    }

    const time = new Intl.DateTimeFormat(locale, {
        hour: '2-digit',
        minute: '2-digit',
    }).format(date)

    return `${dateFormatter.format(date)} ${time}`
}
