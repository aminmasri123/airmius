import { test } from 'node:test'
import assert from 'node:assert/strict'
import { eventsOnDay } from '../../resources/js/Components/Events/calendarWindow.js'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'

test('calendar includes all ongoing events until local midnight', () => {
    const rows = Array.from({ length: 10 }, (_, id) => ({
        id, start_time: '2026-10-24T23:00:00', end_time: '2026-11-01T00:00:00',
    }))
    assert.deepEqual(eventsOnDay(rows, new Date(2026, 9, 25)), rows)
    assert.deepEqual(eventsOnDay(rows, new Date(2026, 9, 31)), rows)
    assert.deepEqual(eventsOnDay(rows, new Date(2026, 10, 1)), [])
})

test('events without an end belong only to their start day', () => {
    const rows = [{ start_time: '2026-03-29T23:30:00' }]
    assert.deepEqual(eventsOnDay(rows, new Date(2026, 2, 29)), rows)
    assert.deepEqual(eventsOnDay(rows, new Date(2026, 2, 30)), [])
})

test('both event views agree on month boundaries, midnight and clock changes', () => {
    const ongoing = { start_time: '2027-01-31T23:00:00', end_time: '2027-02-01T01:00:00' }
    const rows = [ongoing, { ...ongoing, end_time: '2027-02-01T00:00:00' }, { start_time: ongoing.start_time }]
    for (const file of ['composables/useEventsWorkspace.js', 'Pages/Auth/Dashboard/Events/Index.vue']) {
        const code = readFileSync(new URL('../../resources/js/' + file, import.meta.url), 'utf8')
        const block = code.slice(code.indexOf('const calendarDays ='), code.indexOf('const moveCalendarMonth ='))
        const state = {
            computed: run => ({ get value() { return run() } }),
            calendarCursor: { value: new Date(2027, 1, 1) },
            selectedCalendarDate: { value: '2027-02-01' },
            calendarEventItems: { value: rows },
            dateKey: d => [d.getFullYear(), d.getMonth() + 1, d.getDate()].join('-'),
            eventsOnDay,
        }
        const [days, selected] = runInNewContext(block + '\n;[calendarDays.value, selectedCalendarEvents.value]', state)
        assert.equal(days.length, 42)
        assert.deepEqual(days[0].events, [ongoing])
        assert.deepEqual(selected, [ongoing])

        const longEvent = { start_time: '2020-01-01', end_time: '2030-01-01' }
        state.calendarEventItems.value = [longEvent]
        for (const [month, firstMonday] of [[2, new Date(2026, 1, 23)], [9, new Date(2026, 8, 28)]]) {
            state.calendarCursor.value = new Date(2026, month, 31)
            const grid = runInNewContext(block + '\n;calendarDays.value', { ...state })
            assert.equal(grid.length, 42)
            for (const [index, day] of grid.entries()) {
                const expected = new Date(2026, firstMonday.getMonth(), firstMonday.getDate() + index)
                assert.equal(day.key, state.dateKey(expected), file)
                assert.equal(day.date.getHours(), 0, file)
                assert.deepEqual(day.events, [longEvent], file)
            }
        }
    }
})
