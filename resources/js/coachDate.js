const dateFormatter = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' })
const clock = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit' })

export function displayDate(value, withTime = false) {
    if (!value) return '–'
    const dayOnly = /^\d{4}-\d{2}-\d{2}$/.test(value)
    const date = new Date(dayOnly ? value + 'T12:00:00' : value)
    if (Number.isNaN(date.getTime())) return '–'
    return dateFormatter.format(date) + (withTime && !dayOnly ? ', ' + clock.format(date) : '')
}
