export function eventsOnDay(events, date) {
    const day = new Date(date.getFullYear(), date.getMonth(), date.getDate())
    const tomorrow = new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1)
    return events.filter(event => {
        const start = Date.parse(event.start_time)
        return start < tomorrow && (start >= day || Date.parse(event.end_time) > day)
    })
}
