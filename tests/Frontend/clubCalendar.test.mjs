import { test } from 'node:test'
import { confirmationMissing, pendingSubmission, submissionRetryHint } from '../../resources/js/utils/pendingSubmission.js'
import { resolveWorkspaceClubId } from '../../resources/js/support/clubWorkspace.js'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { runInNewContext } from 'node:vm'
import { computed, ref, reactive, watch } from 'vue'
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc'

const source = await readFile(new URL('../../resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)

function calendar(locale = 'de', clubs = []) {
    const page = reactive({ props: { locale }, url: '/club-cockpit?panel=calendar&club_id=7&task_scope=all' })
    const visits = []
    // Execute the actual SFC state with external services stubbed; no network calls.
    return runInNewContext(`${descriptor.scriptSetup.content.replace(/^import .*$/gm, '')}
        ;({ clubCalendarView, clubCalendarCursor, clubTasks, clubTaskMeta,
            calendarBuckets, calendarTitle, moveClubCalendar, weekDays, formatDate,
            visibleCalendarItems, toggleCalendarBucket,
            activeCockpitView, activeWorkPanel, selectCockpitView, selectWorkPanel,
            selectedClubId, showAllClubTasks, page, visits })`, {
        Date, Intl, URL, URLSearchParams, computed, reactive, ref, AppLayout: {}, visits,
        confirmationMissing, pendingSubmission, submissionRetryHint,
        resolveWorkspaceClubId, useClubSwitch: () => ({}),
        watch: (source, callback) => {
            if (typeof source === 'function' && source() === page.url) watch(source, callback, { flush: 'sync' })
        },
        window: { location: { origin: 'http://localhost' } },
        router: { push: (visit) => { visits.push(visit); page.url = visit.url } },
        defineOptions: () => {}, defineProps: () => ({ clubs }),
        usePage: () => page, useRemember: value => reactive(value),
        useI18n: () => ({ t: value => value }), usePermissions: () => ({ can: () => true }),
    })
}

test('retry only reuses the pending operation in its own form and language', () => {
    const attempt = pendingSubmission()
    const first = attempt.forPayload({ body: 'Ready' })
    assert.match(first, /^[a-f0-9]{32}$/)
    assert.equal(first, attempt.forPayload({ body: 'Ready' }))
    assert.notEqual(first, pendingSubmission().forPayload({ body: 'Ready' }))
    assert.notEqual(first, attempt.forPayload({ body: 'Changed' }))
    attempt.clear()
    const confirmed = attempt.forPayload({ body: 'Ready' })
    attempt.clear()
    assert.notEqual(confirmed, attempt.forPayload({ body: 'Ready' }))
    for (const status of [0, 408, 503]) assert.ok(confirmationMissing({ response: { status } }))
    for (const status of [403, 404, 409, 422]) assert.equal(confirmationMissing({ response: { status } }), false)
    assert.match(submissionRetryHint('de-DE'), /Bestätigung fehlt/)
    assert.equal(new Set(['de', 'fr', 'ar', 'en'].map(submissionRetryHint)).size, 4)
})

test('work panel navigation preserves filters and follows browser history state', () => {
    const c = calendar()
    assert.equal(c.activeWorkPanel.value, 'calendar')
    c.selectWorkPanel('tasks')
    assert.equal(c.activeWorkPanel.value, 'tasks')
    const destination = new URL(c.visits[0].url, 'http://localhost')
    assert.equal(destination.searchParams.get('club_id'), '7')
    assert.equal(destination.searchParams.get('task_scope'), 'all')
    assert.equal(c.visits[0].preserveState, true)
    assert.equal(c.visits[0].preserveScroll, false)
    c.page.url = '/club-cockpit?panel=calendar&club_id=7'
    assert.equal(c.activeWorkPanel.value, 'calendar')
})

test('club cockpit separates overview, tasks and calendar into focused views', () => {
    const c = calendar('de', [{ id: 7 }])
    assert.equal(c.activeCockpitView.value, 'calendar')

    c.selectCockpitView('overview')
    assert.equal(c.activeCockpitView.value, 'overview')
    assert.equal(new URL(c.visits.at(-1).url, 'http://localhost').searchParams.has('panel'), false)

    c.selectCockpitView('tasks')
    assert.equal(c.activeCockpitView.value, 'tasks')
    assert.equal(new URL(c.visits.at(-1).url, 'http://localhost').searchParams.get('panel'), 'tasks')

    assert.match(descriptor.template.content, /sticky top-16/)
    assert.match(descriptor.template.content, /activeCockpitView === 'overview'/)
    assert.match(descriptor.template.content, /activeCockpitView !== 'overview'/)
})

test('history restores the selected club and task scope as well as the panel', () => {
    const c = calendar('de', [{ id: 7 }, { id: 9 }])
    c.selectedClubId.value = 9
    c.showAllClubTasks.value = false
    c.selectWorkPanel('tasks')
    assert.equal(c.selectedClubId.value, 9)
    assert.equal(c.showAllClubTasks.value, false)
    c.page.url = '/club-cockpit?club_id=7&panel=calendar&task_scope=all'
    assert.equal(c.selectedClubId.value, 7)
    assert.equal(c.showAllClubTasks.value, true)
    assert.equal(c.activeWorkPanel.value, 'calendar')
    c.page.url = '/club-cockpit?club_id=999&panel=tasks'
    assert.equal(c.selectedClubId.value, null)
    assert.equal(c.showAllClubTasks.value, false)
    c.page.url = '/club-cockpit?club_id=9&panel=calendar'
    assert.equal(c.selectedClubId.value, 9)
    assert.equal(c.activeWorkPanel.value, 'calendar')
})

test('history without an explicit club ID defaults to the first available club', () => {
    const c = calendar('de', [{ id: 9 }, { id: 7 }])
    assert.equal(c.selectedClubId.value, 7)
    c.page.url = '/club-cockpit?panel=calendar'
    assert.equal(c.selectedClubId.value, 9)
})

test('calendar SFC compiles and exposes day/week/month/year controls', () => {
    const script = compileScript(descriptor, { id: 'club-calendar' })
    const template = compileTemplate({ source: descriptor.template.content, filename: 'Index.vue', id: 'club-calendar', compilerOptions: { bindingMetadata: script.bindings } })
    assert.deepEqual(template.errors, [])
    assert.match(descriptor.template.content, /\['day', 'week', 'month', 'year'\]/)
})

test('all views format successfully in every supported locale', () => {
    for (const locale of ['de', 'en', 'fr', 'ar']) {
        const c = calendar(locale)
        c.clubCalendarCursor.value = new Date(2028, 1, 29)
        for (const [view, count] of [['day', 1], ['week', 7], ['month', 29], ['year', 12]]) {
            c.clubCalendarView.value = view
            assert.equal(c.calendarBuckets.value.length, count)
            assert.ok(c.calendarTitle.value)
            assert.ok(c.calendarBuckets.value.every(bucket => bucket.label))
        }
    }
})

test('month and year navigation clamp month ends and leap days in both directions', () => {
    const c = calendar()
    for (const [view, start, delta, expected] of [
        ['month', [2027, 0, 31], 1, [2027, 1, 28]],
        ['month', [2028, 0, 31], 1, [2028, 1, 29]],
        ['month', [2028, 2, 31], -1, [2028, 1, 29]],
        ['month', [2027, 11, 31], 1, [2028, 0, 31]],
        ['month', [2028, 0, 31], -1, [2027, 11, 31]],
        ['year', [2028, 1, 29], 1, [2029, 1, 28]],
        ['year', [2028, 1, 29], -1, [2027, 1, 28]],
        ['day', [2026, 11, 31], 1, [2027, 0, 1]],
        ['week', [2026, 11, 31], 1, [2027, 0, 7]],
    ]) {
        c.clubCalendarView.value = view
        c.clubCalendarCursor.value = new Date(...start)
        c.moveClubCalendar(delta)
        const date = c.clubCalendarCursor.value
        assert.deepEqual([date.getFullYear(), date.getMonth(), date.getDate()], expected)
    }
})

test('weeks remain Monday through Sunday across year and DST boundaries', () => {
    const c = calendar()
    for (const date of [new Date(2027, 0, 1), new Date(2026, 2, 29), new Date(2026, 9, 25)]) {
        const days = c.weekDays(date)
        assert.equal(days[0].getDay(), 1)
        assert.equal(days[6].getDay(), 0)
        assert.equal(new Set(days.map(day => day.toDateString())).size, 7)
        assert.ok(days.every(day => day.getHours() === 0))
    }
})

test('month and year buckets group tasks and events without losing the selected date', () => {
    const c = calendar()
    const cursor = new Date(2028, 1, 29)
    c.clubCalendarCursor.value = cursor
    c.clubTasks.value = [
        { id: 1, title: 'Leap deadline', due_at: '2028-02-29' },
        { id: 2, title: 'Other month', due_at: '2028-03-01' },
        { id: 3, title: 'Invalid', due_at: 'invalid' },
    ]
    c.clubTaskMeta.value = { calendar_events: [
        { id: 4, title: 'Leap event', start_time: '2028-02-29T12:00:00' },
        { id: 5, title: 'Other year', start_time: '2027-02-28T12:00:00' },
    ] }
    c.clubCalendarView.value = 'month'
    assert.equal(c.calendarBuckets.value.at(-1).items.length, 2)
    assert.equal(c.calendarBuckets.value.reduce((sum, bucket) => sum + bucket.items.length, 0), 2)
    c.clubCalendarView.value = 'year'
    assert.equal(c.calendarBuckets.value[1].items.length, 2)
    assert.equal(c.calendarBuckets.value[2].items.length, 1)
    c.clubCalendarView.value = 'day'
    assert.equal(c.calendarBuckets.value[0].items.length, 2)
    assert.equal(c.clubCalendarCursor.value.getTime(), cursor.getTime())
    assert.equal(c.formatDate(cursor), c.formatDate('2028-02-29'))
})

test('busy calendar days reveal every entry on demand', () => {
    const c = calendar()
    const day = new Date(2028, 1, 29)
    c.clubCalendarCursor.value = day
    c.clubCalendarView.value = 'day'
    c.clubTasks.value = Array.from({ length: 10 }, (_, index) => ({
        id: index + 1, title: `Task ${index + 1}`, due_at: '2028-02-29',
    }))
    const bucket = c.calendarBuckets.value[0]
    assert.equal(c.visibleCalendarItems(bucket).length, 8)
    c.toggleCalendarBucket(bucket.key)
    assert.equal(c.visibleCalendarItems(bucket).length, 10)
    c.toggleCalendarBucket(bucket.key)
    assert.equal(c.visibleCalendarItems(bucket).length, 8)
    assert.match(descriptor.template.content, /:aria-expanded="expandedCalendarBuckets\.includes\(bucket\.key\)"/)
})

test('calendar isolates clubs and includes every local day until the exclusive end of an event', () => {
    const c = calendar('de', [{ id: 7 }, { id: 8 }])
    c.clubCalendarCursor.value = new Date(2028, 2, 25)
    c.clubCalendarView.value = 'month'
    c.clubTasks.value = [
        { id: 1, title: 'Shown', club_id: 7, due_at: '2028-03-26' },
        { id: 2, title: 'Other', club_id: 8, due_at: '2028-03-26' },
    ]
    c.clubTaskMeta.value = { calendar_events: [
        { id: 1, title: 'Night', start_time: '2028-03-25T22:00:00', end_time: '2028-03-27T00:00:00' },
        { id: 2, title: 'Trip', start_time: '2028-03-31T23:00:00', end_time: '2028-04-01T10:00:00' },
    ] }
    const ids = i => Array.from(c.calendarBuckets.value[i - 1].items, item => item.id)
    assert.deepEqual(ids(25), ['event-1'])
    assert.deepEqual(ids(26), ['event-1', 'task-1'])
    assert.deepEqual(ids(27), [])
    c.clubCalendarView.value = 'year'
    assert.deepEqual(ids(3), ['event-1', 'task-1', 'event-2'])
    assert.deepEqual(ids(4), ['event-2'])
})
