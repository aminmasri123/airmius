const { test } = require('node:test')
const { readFileSync } = require('node:fs')
const assert = require('node:assert/strict')
const { resolve } = require('node:path')

test('GPS ignores stale callbacks and releases the timer on start failure', () => {
    const source = readFileSync(resolve(__dirname, '../../resources/js/composables/useSportMapTrackingSession.js'), 'utf8')
    const callbacks = []
    const timers = new Set()
    const cleared = []
    const geo = {
        watchPosition(ok, fail) {
            callbacks.push({ ok, fail })
            return callbacks.length - 1
        },
        clearWatch(id) { cleared.push(id) },
    }
    const clock = {
        setInterval(fn) { timers.add(fn); return fn },
        clearInterval(fn) { timers.delete(fn) },
    }
    // Exercise the session without the Vite alias, Inertia transport or real location.
    const factory = new Function('navigator', 'window', 'ref', 'computed', 'useForm',
        source.slice(source.indexOf('export function')).replace('export function', 'return function'))
    const start = factory({ geolocation: geo }, clock, value => ({ value }),
        fn => ({ get value() { return fn() } }), value => value)
    const s = start({ defaultTrackTitle: () => 'Test', t: key => key, manualMapPointStatus: { value: '' } })
    const point = { coords: { latitude: 1, longitude: 2, accuracy: 3 } }
    s.startTracking()
    callbacks[0].ok(point)
    s.stopTracking()
    s.startTracking()
    callbacks[0].ok(point)
    callbacks[0].fail()
    assert.equal(s.trackingPoints.value.length, 1)
    assert.equal(s.isTracking.value, true)
    callbacks[1].fail()
    assert.equal(s.isTracking.value, false)
    assert.equal(timers.size, 0)
    assert.deepEqual(cleared, [0, 1])
    s.startTracking()
    assert.equal(callbacks.length, 2, 'a visible gap must not silently become part of the track')
    s.resetTrackPoints()
    s.startTracking()
    callbacks[2].ok({ ...point, timestamp: Date.now() })
    callbacks[2].ok({ ...point, timestamp: Date.now() - 15000 })
    callbacks[2].ok({ coords: {latitude: NaN, longitude: 9} })
    assert.equal(s.trackingPoints.value.length, 1)
    assert.equal(s.isTracking.value, false)
    assert.deepEqual(cleared, [0, 1, 2])
    s.resetTrackPoints()
    geo.watchPosition = () => { throw new Error('denied') }
    s.startTracking()
    assert.equal(s.isTracking.value, false)
    assert.equal(timers.size, 0)
    assert.equal(s.trackingError.value, 'sport_map.tracks.location_error')
})
