import { strict as assert } from 'node:assert'
import test from 'node:test'
import { asExercise, count, fromPlan, logPayload, nextSet, recentWorkouts, remaining, replaceExercise, volume } from '../../resources/js/Components/Training/gymSession.js'

const plan = () => fromPlan({ metrics: { planned_exercises: [
    { title: 'Row', exercise_key: 'row', sets: [{ reps: 10, weight_kg: 50 }, { reps: 9, weight_kg: 55 }] },
    { title: 'Bench', exercise_key: 'bench', sets: [{ reps: 6, weight_kg: 52.5 }] },
] } })

test('finishing out of order wraps and never implicitly adds a set', () => {
    const exercises = plan()
    assert.equal(volume(exercises), 0)
    exercises[1].sets[0].completed = true
    assert.deepEqual(nextSet(exercises, 1, 0), [0, 0])
    exercises[0].sets[0].completed = true
    exercises[0].sets[1].skip_reason = 'equipment'
    assert.equal(nextSet(exercises, 0, 1), null)
    assert.equal(count(exercises), 3)
    assert.equal(volume(exercises), 815)
})

test('replacing open work retains completed sets and does not submit untouched targets', () => {
    const source = plan()
    source[0].sets[0].completed = true
    const { exercises, i, j } = replaceExercise(source, 0, asExercise({ title: 'Squat' }))
    assert.equal(exercises[i].substituted_for, 'row')
    exercises[i].sets[j].completed = true
    const payload = logPayload({ owner: 5, exercises, started: 100 }, 61000)
    assert.equal(payload.privacy_scope, 'private')
    assert.equal(payload.gym_user_id, 5)
    assert.equal(payload.status, 'partial')
    assert.equal(payload.duration_minutes, 2)
    assert.deepEqual(payload.entries.map(e => e.title), ['Row', 'Squat'])
    assert.equal(volume(exercises), 500)
    assert.equal(replaceExercise(source, 0, asExercise({ title: 'Squat', sets: Array(40).fill({}) })), null)
})

test('repeat uses only own completed strength sets and resets all completion flags', () => {
    const log = { user_id: 8, status: 'partial', entries: [
        { title: 'Row', reps: 5, weight_kg: 42.5, metrics: { completed: true } },
        { title: 'Bench', reps: 15, metrics: { completed: false } },
    ] }
    const history = recentWorkouts([log, { ...log, user_id: 9 }, { ...log, status: 'planned' }], 8)
    assert.equal(history.length, 1)
    assert.equal(count(history[0]), 1)
    assert.equal(history[0][0].sets[0].weight_kg, 42.5)
    assert.equal(volume(history[0]), 0)
})

test('rest is based on the deadline even after a suspended tab', () => {
    assert.equal(remaining(91000, 1000), 90)
    assert.equal(remaining(91000, 66700), 25)
    assert.equal(remaining(91000, 150000), 0)
})
