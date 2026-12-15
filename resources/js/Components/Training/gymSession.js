export const LIMIT = 40
export const DAY = 86400000
export function canSync(session, owner, now) {
    return session.owner === owner && session.payload?.gym_user_id === owner
        && typeof session.id === 'string' && session.id.trim().length > 0
        && Number.isSafeInteger(session.finished) && session.finished <= now
        && now - session.finished < DAY - 60000
}
export const remaining = (deadline, now) => Math.max(0, Math.ceil((deadline - now) / 1000))
export const clock = seconds => [Math.floor(seconds / 60), seconds % 60].map(n => String(n).padStart(2, '0')).join(':')
export const count = exercises => exercises.reduce((n, exercise) => n + exercise.sets.length, 0)
export const visited = set => set.completed || Boolean(set.skip_reason)
export const volume = exercises => exercises.reduce((sum, ex) => sum + ex.sets.reduce(
    (total, set) => set.completed ? total + Number(set.reps || 0) * Number(set.weight_kg || 0) : total, 0), 0)

export function nextSet(exercises, i, j) {
    const positions = exercises.flatMap((ex, index) => ex.sets.map((set, k) => ({ index, k, set })))
    const start = positions.findIndex(p => p.index === i && p.k === j)
    for (let step = 1; step <= positions.length; step++) {
        const p = positions[(start + step) % positions.length]
        if (!visited(p.set)) return [p.index, p.k]
    }
    return null
}

export function asExercise(source, index = 0) {
    const mode = source.tracking_mode || 'reps'
    const sets = source.sets?.length ? source.sets : [{ reps: 10, weight_kg: 0 }]
    return {
        title: source.title, exercise_key: source.exercise_key || 'gym-' + index,
        tracking_mode: mode, notes: source.notes || '',
        sets: sets.map(set => ({
            ...(mode === 'reps' ? { reps: Number(set.reps ?? 10), weight_kg: Number(set.weight_kg ?? 0) }
                : { duration_minutes: Number(set.duration_minutes ?? 0) }),
            ...(mode === 'distance' && { distance_km: Number(set.distance_km ?? 0) }),
            ...(mode === 'rounds' && { rounds: Number(set.rounds ?? 1) }),
            rest_seconds: Number(set.rest_seconds ?? 90), completed: false, skip_reason: null,
        })),
    }
}

export function fromPlan(item) {
    const planned = item.metrics?.planned_exercises
    if (Array.isArray(planned) && planned.length) return planned.map(asExercise)
    if (!/gym|strength|kraft|fitness|musculation/i.test(item.sport_type || '')) return []
    return [asExercise({ title: item.title })]
}

export function recentWorkouts(logs, owner) {
    const workouts = []
    for (const log of logs) {
        if (Number(log.user_id) !== owner || !['completed', 'partial'].includes(log.status)) continue
        const groups = new Map()
        for (const entry of log.entries || []) {
            const m = entry.metrics || {}
            if (m.completed === false || m.skip_reason || !entry.reps || (m.tracking_mode && m.tracking_mode !== 'reps')) continue
            const key = m.exercise_key || entry.title
            if (!groups.has(key)) groups.set(key, { title: entry.title, sets: [] })
            const times = m.exercise_key ? 1 : Math.min(LIMIT, entry.sets || 1)
            for (let i = 0; i < times; i++) groups.get(key).sets.push({ ...entry, rest_seconds: m.rest_seconds })
        }
        const exercises = [...groups.values()].map(asExercise)
        if (count(exercises) > 0 && count(exercises) <= LIMIT) workouts.push(exercises)
    }
    return workouts
}

export function replaceExercise(exercises, i, replacement) {
    const source = exercises[i]
    const kept = source.sets.filter(visited)
    const next = [...exercises]
    const swap = { ...replacement, substituted_for: source.substituted_for || source.exercise_key }
    next.splice(i, 1, ...(kept.length ? [{ ...source, sets: kept }] : []), swap)
    if (count(next) > LIMIT) return null
    return { exercises: next, i: kept.length ? i + 1 : i, j: 0 }
}

export function logPayload(session, now) {
    const entries = session.exercises.flatMap(ex => ex.sets.map((set, index) => ({
        title: ex.title, exercise_key: ex.exercise_key, tracking_mode: ex.tracking_mode,
        substituted_for: ex.substituted_for || null, sets: 1, set_index: index + 1,
        completed: set.completed, skip_reason: set.skip_reason,
        ...(set.completed && {
            reps: set.reps, weight_kg: set.weight_kg, rest_seconds: set.rest_seconds,
            duration_minutes: set.duration_minutes, distance_km: set.distance_km, rounds: set.rounds,
        }),
    })))
    return {
        gym_user_id: session.owner, title: session.title, sport_type: session.sport,
        training_plan_item_id: session.itemId, privacy_scope: 'private',
        status: entries.every(set => set.completed) ? 'completed' : 'partial',
        performed_at: new Date(session.started).toISOString(),
        duration_minutes: Math.max(1, Math.ceil((now - session.started) / 60000)),
        entries: entries.filter(visited), notes: session.notes || null,
    }
}
