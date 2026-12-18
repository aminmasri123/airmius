<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { formTextLimits, textLimitMessage, trimFormText } from '@/utils/formTextLimits'
import { useDraftLeave } from '@/composables/useDraftLeave'
import { confirmDialog } from '@/composables/useConfirmDialog'
import copy from './gymCopy.json'
import { DAY, LIMIT, asExercise, canSync, clock, count, fromPlan, logPayload, nextSet, recentWorkouts, remaining, replaceExercise, visited, volume } from './gymSession'

const props = defineProps({ owner: { type: Number, required: true } })
const emit = defineEmits(['saved'])
const { locale } = useI18n()
const vTextLimit = formTextLimits(locale)
const notes = ref(null)
const c = computed(() => copy[locale.value.split(/[-_]/)[0]] || copy.en)
const dialog = ref(null)
const workout = ref(null)
const notesTooLong = computed(() => !workout.value?.payload && Array.from(trimFormText(workout.value?.notes)).length > 5000)
const history = ref([])
const screen = ref('start')
const name = ref('')
const amount = ref(3)
const error = ref('')
const storageError = ref(false)
const confirmLeave = useDraftLeave(() => !!trimFormText(name.value) || (storageError.value && !!workout.value), locale)
let minimized = false
const sending = ref(false)
const now = ref(Date.now())
const key = 'airmius:gym:v1:' + props.owner
const exercise = computed(() => workout.value?.exercises[workout.value.i])
const current = computed(() => exercise.value?.sets[workout.value.j])
const previous = computed(() => history.value.flat().find(ex => ex.title === exercise.value?.title)?.sets[workout.value.j])
const sets = computed(() => workout.value?.exercises.flatMap(ex => ex.sets) || [])
const done = computed(() => sets.value.filter(set => set.completed).length)
const elapsed = computed(() => clock(Math.max(0, Math.floor(((workout.value?.finished || now.value) - workout.value.started) / 1000))))
const rest = computed(() => remaining(workout.value?.until || 0, now.value))
const fields = { reps: [1, 10000, 1], weight_kg: [0, 2000, 2.5], duration_minutes: [0, 14400, 1], distance_km: [0, 10000, 0.1], rounds: [1, 10000, 1], rest_seconds: [0, 3600, 15] }
const visibleFields = computed(() => Object.keys(fields).filter(field => current.value?.[field] != null))
const savedNames = computed(() => [...new Set([...history.value.flat().map(ex => ex.title), ...['bench','squat','row','pull','lift','press'].map(k => c.value[k])])].slice(0, 16))
let ticker
let retryTimer
let disposed = false

function persist() {
    try {
        if (workout.value) sessionStorage.setItem(key, JSON.stringify(workout.value))
        else sessionStorage.removeItem(key)
        storageError.value = false
    } catch { storageError.value = true }
}
watch(workout, persist, { deep: true, flush: 'sync' })

async function loadHistory() {
    try {
        const { data } = await window.axios.get('/api/v1/training/logs', { params: { per_page: 30 }, formFeedback: false })
        history.value = recentWorkouts(data.data, props.owner)
    } catch { /* History is optional, including when offline. */ }
}
function tick() {
    now.value = Date.now()
    if (workout.value?.until && !rest.value) {
        workout.value.until = 0
        if (!document.hidden) navigator.vibrate?.(150)
    }
}
function startTimer() {
    clearInterval(ticker)
    tick()
    ticker = setInterval(tick, 1000)
}
onMounted(() => {
    try {
        const data = JSON.parse(sessionStorage.getItem(key))
        if (data?.owner === props.owner && data.started > Date.now() - DAY && data.exercises?.[data.i]?.sets?.[data.j]) {
            workout.value = data
            startTimer()
            if (data.payload) sync()
        } else if (data) sessionStorage.removeItem(key)
    } catch { storageError.value = true }
    window.addEventListener('online', sync)
    document.addEventListener('visibilitychange', tick)
})
onUnmounted(() => {
    disposed = true
    clearInterval(ticker)
    clearTimeout(retryTimer)
    window.removeEventListener('online', sync)
    document.removeEventListener('visibilitychange', tick)
})
function begin(exercises, item) {
    if (!exercises.length || count(exercises) > LIMIT) { error.value = c.value.limit; return }
    if ([item?.title, ...exercises.map(ex => ex.title)].some(text => Array.from(trimFormText(text)).length > 160)) {
        error.value = textLimitMessage(locale.value, 160)
        return
    }
    workout.value = {
        owner: props.owner, id: crypto.randomUUID(), started: Date.now(), until: 0,
        title: item?.title || 'Airmius Gym', itemId: item?.id || null, sport: item?.sport_type || 'gym',
        exercises: JSON.parse(JSON.stringify(exercises)), i: 0, j: 0, notes: '',
    }
    startTimer()
    screen.value = 'live'
}
function minimize() {
    minimized = true
    dialog.value.close()
}
function open(item) {
    if (minimized && (!item || workout.value)) {
        minimized = false
        dialog.value.showModal()
        return
    }
    if (minimized && !confirmLeave()) return
    minimized = false
    amount.value = 3
    name.value = ''
    if (!workout.value?.payload) error.value = ''
    screen.value = workout.value ? (workout.value.payload ? 'summary' : 'live') : 'start'
    if (item && !workout.value) begin(fromPlan(item), item)
    dialog.value.showModal()
    loadHistory()
}
defineExpose({ open })
function backToWorkout() {
    if (name.value && !confirmLeave()) return
    screen.value = 'live'
    name.value = ''
    error.value = ''
}
function repeatLast() {
    if (name.value && !confirmLeave()) return
    name.value = ''
    begin(history.value[0])
}
function choose(title) {
    const text = trimFormText(title)
    if (!text) return
    if (text !== trimFormText(name.value) && name.value && !confirmLeave()) return
    if (Array.from(text).length > 160) { error.value = textLimitMessage(locale.value, 160); return }
    const ex = asExercise({ title: text, exercise_key: crypto.randomUUID(), sets: Array(amount.value).fill({}) })
    for (const set of ex.sets) set.fresh = true
    if (!workout.value) begin([ex])
    else {
        const w = workout.value
        if (screen.value === 'swap') {
            const result = replaceExercise(w.exercises, w.i, ex)
            if (!result) { error.value = c.value.limit; return }
            Object.assign(w, result)
        } else {
            if (sets.value.length + amount.value > LIMIT) { error.value = c.value.limit; return }
            w.exercises.push(ex)
            select(w.exercises.length - 1)
        }
        screen.value = 'live'
    }
    name.value = ''
    error.value = ''
}
function select(i, j) {
    const w = workout.value
    w.i = i
    w.j = j ?? Math.max(0, w.exercises[i].sets.findIndex(set => !visited(set)))
    error.value = ''
}
function adjust(field, sign) {
    current.value.edited = true
    const [min, max, step] = fields[field]
    current.value[field] = Number(Math.min(max, Math.max(min, Number(current.value[field]) + sign * step)).toFixed(2))
}
function finishSet(skip = false) {
    const set = current.value
    if (!skip && visibleFields.value.some(k => !Number.isFinite(set[k]) || set[k] < fields[k][0] || set[k] > fields[k][1]
        || (['reps', 'rounds', 'rest_seconds'].includes(k) && !Number.isInteger(set[k])))) {
        error.value = c.value.invalid
        return
    }
    // Free workouts start with identical placeholders. Only carry actual values
    // forward while the following sets are still untouched.
    if (!skip && !workout.value.itemId && set.fresh) {
        for (const following of exercise.value.sets.slice(workout.value.j + 1)) {
            if (!following.fresh || following.edited || visited(following)) continue
            Object.assign(following, { reps: set.reps, weight_kg: set.weight_kg, rest_seconds: set.rest_seconds })
        }
    }
    set.completed = !skip
    set.edited = true
    set.skip_reason = skip ? c.value.skipped : null
    const w = workout.value
    const next = nextSet(w.exercises, w.i, w.j)
    tick()
    w.until = next && !skip && set.rest_seconds ? now.value + set.rest_seconds * 1000 : 0
    if (next) select(...next)
    else error.value = ''
}
function extra() {
    if (sets.value.length >= LIMIT) return
    exercise.value.sets.push({ ...current.value, completed: false, skip_reason: null })
    select(workout.value.i, exercise.value.sets.length - 1)
}
function reset() {
    minimized = false
    clearInterval(ticker)
    clearTimeout(retryTimer)
    workout.value = null
    dialog.value.close()
}
async function discard() {
    if (!sending.value && await confirmDialog(c.value.confirm)) reset()
}
async function sync() {
    const w = workout.value
    if (!w?.payload || sending.value || disposed) return
    clearTimeout(retryTimer)
    if (!canSync(w, props.owner, Date.now())) {
        error.value = c.value.retryLimit
        return
    }
    error.value = ''
    sending.value = true
    try {
        const result = await window.axios.post('/api/v1/training/logs', w.payload, {
            headers: { 'Idempotency-Key': w.id, Accept: 'application/json' }, timeout: 15000, formFeedback: false,
        })
        if (!result.data?.data?.id) throw new Error('Invalid response')
        if (disposed) return
        reset()
        emit('saved')
    } catch (e) {
        if (disposed) return
        const status = e.response?.status
        if (status === 422) {
            w.payload = null
            w.finished = null
            w.id = crypto.randomUUID()
        }
        if (!status || status >= 500 || status === 429 || status === 409) {
            error.value = storageError.value ? c.value.noStorage : c.value.waiting
            if (Date.now() - w.finished < DAY - 60000) retryTimer = setTimeout(sync, 30000)
        } else error.value = c.value.failed
    } finally { sending.value = false }
}
function save() {
    const w = workout.value
    if (!done.value || sending.value) return
    if (!w.payload) {
        if (notesTooLong.value) { notes.value?.focus(); return }
        w.until = 0
        w.finished = Date.now()
        w.payload = logPayload(w, w.finished)
    }
    sync()
}
</script>

<template>
    <button v-if="workout" type="button" class="fixed bottom-20 end-4 z-40 rounded-full bg-primary px-4 py-3 text-sm font-bold text-card shadow-lg sm:bottom-5" @click="open()">
        <i class="las la-dumbbell" aria-hidden="true"></i> {{ workout.payload ? c.retry : c.resume }} · <bdi dir="ltr">{{ rest ? clock(rest) : elapsed }}</bdi>
    </button>
    <dialog ref="dialog" class="gym bg-card text-primary" :aria-label="c.brand" @cancel.prevent="minimize">
        <div class="flex items-center justify-between gap-2 border-b border-border p-3">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-widest text-readable-accent">{{ c.brand }}</p>
                <h2 class="truncate text-lg font-bold">{{ workout?.itemId ? workout.title : c.start }}</h2>
            </div>
            <strong v-if="workout" class="tabular-nums">{{ elapsed }}</strong>
            <button type="button" :aria-label="c.hide" @click="minimize"><i class="las la-minus text-xl"></i></button>
        </div>
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
            <p v-if="storageError" role="alert">{{ c.noStorage }}</p>
            <p v-if="error" role="alert" class="rounded-xl border border-warning p-3">{{ error }}</p>
            <template v-if="['start','add','swap'].includes(screen)">
                <button v-if="!workout && history.length" type="button" class="primary w-full" @click="repeatLast">{{ c.repeat }}</button>
                <h3 class="font-bold">{{ screen === 'swap' ? c.swap : c.add }}</h3>
                <div class="flex flex-wrap items-center gap-1">
                    <span class="me-1 text-sm font-bold">{{ c.sets }}</span>
                    <button v-for="n in 5" :key="n" type="button" :class="{ primary: amount === n }" :aria-pressed="amount === n" @click="amount=n">{{ n }}</button>
                </div>
                <form class="flex gap-2" @submit.prevent="choose(name)">
                    <input v-model="name" class="min-w-0 flex-1 rounded-xl border-border bg-inputBg" :placeholder="c.name" :aria-label="c.name" required v-text-limit="160" />
                    <button class="primary" :aria-label="c.add">+</button>
                </form>
                <div class="grid grid-cols-2 gap-2">
                    <button v-for="title in savedNames" :key="title" type="button" class="break-words text-start" @click="choose(title)">{{ title }}</button>
                </div>
            </template>
            <template v-else-if="workout">
                <div>
                    <div class="flex flex-wrap justify-between gap-2 text-sm font-semibold">
                        <span>{{ done }} / {{ sets.length }} {{ c.sets }}</span>
                        <span>{{ c.volume }} · {{ volume(workout.exercises).toLocaleString(locale) }} {{ c.kg }}</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-label="c.sets" :aria-valuenow="done" :aria-valuemax="sets.length">
                        <div class="h-full rounded-full bg-emerald-500" :style="{ width: (100 * done / sets.length) + '%' }"></div>
                    </div>
                </div>
                <template v-if="screen === 'live'">
                    <div v-if="rest" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-air-blue/10 p-2">
                        <strong class="tabular-nums">{{ c.rest }} · {{ clock(rest) }}</strong>
                        <button type="button" @click="workout.until += 30000">{{ c.plus30 }}</button>
                        <button type="button" @click="workout.until = 0">{{ c.stop }}</button>
                    </div>
                    <select class="w-full truncate rounded-xl border-border bg-inputBg text-lg font-bold" :aria-label="c.choose" :value="workout.i" @change="select(Number($event.target.value))">
                        <option v-for="(ex, i) in workout.exercises" :key="i" :value="i">{{ i+1 }} · {{ ex.title }} ({{ ex.sets.filter(visited).length }}/{{ ex.sets.length }})</option>
                    </select>
                    <p v-if="exercise.notes" class="break-words text-sm">{{ exercise.notes }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="(set, j) in exercise.sets" :key="j" type="button" :aria-pressed="workout.j === j" :class="{ primary: workout.j === j }" @click="select(workout.i,j)">{{ set.completed ? '✓ ' : set.skip_reason ? '↷ ' : '' }}{{ j+1 }}</button>
                        <button type="button" :disabled="sets.length >= LIMIT" @click="extra">+ {{ c.extra }}</button>
                    </div>
                    <button v-if="previous && exercise.tracking_mode === 'reps' && !visited(current)" type="button" class="w-full text-readable-accent" @click="current.edited=true; current.reps = previous.reps; current.weight_kg = previous.weight_kg">{{ c.previous }} · {{ previous.reps }} × {{ previous.weight_kg }} {{ c.kg }} ↵</button>
                    <div v-for="k in visibleFields" :key="k" class="field" @input="current.edited = true">
                        <label :for="'gym-'+k">{{ c[k] }}</label>
                        <button type="button" :disabled="visited(current)" :aria-label="c[k] + ' −'" @click="adjust(k,-1)">−</button>
                        <input :id="'gym-'+k" v-model.number="current[k]" :readonly="visited(current)" type="number" :step="['reps','rounds','rest_seconds'].includes(k) ? 1 : 'any'" :min="fields[k][0]" :max="fields[k][1]" inputmode="decimal" class="min-w-0 w-full rounded-xl border-border bg-inputBg text-center text-lg font-bold" />
                        <button type="button" :disabled="visited(current)" :aria-label="c[k] + ' +'" @click="adjust(k,1)">+</button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" :disabled="sets.length >= LIMIT" @click="screen='add'">+ {{ c.add }}</button>
                        <button v-if="exercise.sets.some(set => !visited(set))" type="button" @click="screen='swap'">{{ c.swap }}</button>
                        <button class="discard" type="button" @click="discard">{{ c.discard }}</button>
                    </div>
                </template>
                <template v-else>
                    <div v-for="(ex,i) in workout.exercises" :key="i" class="break-words border-b border-border pb-3">
                        <strong>{{ ex.title }}</strong>
                        <p v-for="(set,j) in ex.sets" :key="j" class="text-sm text-secondary">{{ j+1 }} · {{ set.completed ? (ex.tracking_mode === 'reps' ? set.reps+' × '+set.weight_kg+' '+c.kg : set.duration_minutes+' '+c.min) : '—' }}</p>
                    </div>
                    <textarea ref="notes" v-model="workout.notes" :disabled="!!workout.payload" :aria-label="c.note" :placeholder="c.note" :aria-invalid="notesTooLong" v-text-limit="5000" class="w-full rounded-xl border-border bg-inputBg"></textarea>
                    <p v-if="notesTooLong" role="alert" class="text-sm text-readable-red">{{ textLimitMessage(locale, 5000) }}</p>
                    <button v-if="workout.payload" type="button" :disabled="sending" @click="discard">{{ c.discard }}</button>
                </template>
            </template>
        </div>
        <footer v-if="workout" class="border-t border-border p-3">
            <div class="flex flex-wrap gap-2">
                <template v-if="screen === 'live'">
                    <button v-if="!visited(current)" type="button" class="primary w-full sm:order-2 sm:w-auto sm:flex-1" @click="finishSet()">✓ {{ c.done }}</button>
                    <button v-if="!visited(current)" type="button" class="grow sm:grow-0" @click="finishSet(true)">{{ c.skip }}</button>
                    <button v-else type="button" @click="current.completed=false; current.skip_reason=null">{{ c.undo }}</button>
                    <button type="button" class="grow sm:order-3 sm:grow-0" :class="{ 'primary flex-1': visited(current) }" :disabled="!done" @click="screen='summary'">{{ c.summary }}</button>
                </template>
                <template v-else>
                    <button v-if="!workout.payload" type="button" @click="backToWorkout">{{ c.back }}</button>
                    <button v-if="screen === 'summary'" type="button" class="primary flex-1" :disabled="sending" @click="save">{{ sending ? c.pending : workout.payload ? c.retry : c.save }}</button>
                </template>
            </div>
            <p v-if="!storageError" class="mt-1 text-center text-xs text-secondary">{{ c.local }}</p>
        </footer>
    </dialog>
</template>

<style scoped>
.gym { margin: auto; width: min(100%, 36rem); max-width: 100%; max-height: 94dvh; padding: 0; border-radius: 1.25rem; }
.gym[open] { display: flex; flex-direction: column; }
.gym::backdrop { background: rgb(5 12 28 / .7); }
.gym button { min-width: 44px; min-height: 46px; padding: .5rem .75rem; border: 1px solid color-mix(in srgb, currentColor 28%, transparent); border-radius: .85rem; font-size: .875rem; font-weight: 600; overflow-wrap: anywhere; }
.gym button.discard { border-color: transparent; text-decoration: underline; text-underline-offset: .25rem; }
.gym button:enabled:hover { box-shadow: inset 0 0 0 1px currentColor; }
.gym button:disabled { opacity: .45; }
.gym button.primary { background: #0369a1; color: white; border-color: transparent; }
.field { display: grid; align-items: center; grid-template-columns: minmax(0, 1fr) 46px minmax(5rem, 7rem) 46px; gap: .5rem; }
.field button { font-size: 1.25rem; background: color-mix(in srgb, #0284c7 10%, transparent); }
.gym input[type=number] { appearance: textfield; }
.gym input::-webkit-inner-spin-button { appearance: none; }
@media (max-width: 640px) {
    .gym { height: 100dvh; max-height: 100dvh; border-radius: 0; padding-block: env(safe-area-inset-top) env(safe-area-inset-bottom); }
    .field { font-size: .875rem; grid-template-columns: minmax(0, 1fr) 44px 5rem 44px; gap: .25rem; overflow-wrap: anywhere; }
}
</style>
