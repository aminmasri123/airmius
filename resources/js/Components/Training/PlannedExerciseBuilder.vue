<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    exerciseLibrary: { type: Array, default: () => [] },
    sportLabel: { type: Function, default: (value) => value },
})

const emit = defineEmits(['update:modelValue'])

const { locale } = useI18n()
const search = ref('')
const expandedKeys = ref(new Set())

const copy = {
    de: {
        title: 'Aufgaben & Übungen',
        subtitle: 'Lege konkrete Übungen mit Sätzen, Zielwerten und Pausenzeit fest.',
        placeholder: 'Übung suchen oder frei eingeben (z. B. Kniebeuge, 400m Intervall)',
        add: 'Hinzufügen',
        suggestions: 'Aus Übungsbibliothek übernehmen',
        empty: 'Noch keine Übung hinzugefügt. Wähle eine Vorlage oder tippe oben eine Übung ein.',
        mode: 'Messart',
        modes: { reps: 'Wiederholungen', time: 'Zeit', distance: 'Distanz', rounds: 'Runden' },
        set: 'Satz',
        reps: 'Wdh.',
        weight: 'Gewicht (kg)',
        duration: 'Dauer (Min.)',
        distance: 'Distanz (km)',
        rounds: 'Runden',
        rest: 'Pause (s)',
        restQuick: 'Pause alle Sätze',
        addSet: '+ Satz',
        copyFirstSet: 'Alle wie Satz 1',
        duplicate: 'Duplizieren',
        moveUp: 'Nach oben',
        moveDown: 'Nach unten',
        remove: 'Entfernen',
        removeSet: 'Satz entfernen',
        notes: 'Hinweis zur Übung (optional)',
        notesPlaceholder: 'z. B. Tempo 3-1-1, RPE 8, saubere Technik',
        limitReached: 'Maximal 20 Übungen bzw. 40 Sätze pro Einheit.',
        expandAll: 'Alle aufklappen',
        collapseAll: 'Alle einklappen',
        expand: 'Übung aufklappen',
        collapse: 'Übung einklappen',
        setsPlural: 'Sätze',
    },
    en: {
        title: 'Tasks & Exercises',
        subtitle: 'Define structured exercises with sets, target values, and rest periods.',
        placeholder: 'Search or enter exercise (e.g. Squat, 400m Interval)',
        add: 'Add',
        suggestions: 'Quick-add from library',
        empty: 'No exercises added yet. Pick a template or enter an exercise above.',
        mode: 'Tracking',
        modes: { reps: 'Reps', time: 'Time', distance: 'Distance', rounds: 'Rounds' },
        set: 'Set',
        reps: 'Reps',
        weight: 'Weight (kg)',
        duration: 'Duration (min)',
        distance: 'Distance (km)',
        rounds: 'Rounds',
        rest: 'Rest (s)',
        restQuick: 'Rest all sets',
        addSet: '+ Set',
        copyFirstSet: 'Match set 1',
        duplicate: 'Duplicate',
        moveUp: 'Move up',
        moveDown: 'Move down',
        remove: 'Remove',
        removeSet: 'Remove set',
        notes: 'Exercise notes (optional)',
        notesPlaceholder: 'e.g. Tempo 3-1-1, RPE 8, controlled form',
        limitReached: 'Maximum 20 exercises or 40 sets per session.',
        expandAll: 'Expand all',
        collapseAll: 'Collapse all',
        expand: 'Expand exercise',
        collapse: 'Collapse exercise',
        setsPlural: 'sets',
    },
    fr: {
        title: 'Exercices & Séries',
        subtitle: 'Définissez des exercices avec séries, objectifs et temps de repos.',
        placeholder: 'Rechercher ou saisir un exercice (ex. Squat, 400m)',
        add: 'Ajouter',
        suggestions: 'Ajouter depuis la bibliothèque',
        empty: 'Aucun exercice ajouté. Choisissez un modèle ou saisissez un exercice ci-dessus.',
        mode: 'Mode',
        modes: { reps: 'Répétitions', time: 'Temps', distance: 'Distance', rounds: 'Tours' },
        set: 'Série',
        reps: 'Rép.',
        weight: 'Poids (kg)',
        duration: 'Durée (min)',
        distance: 'Distance (km)',
        rounds: 'Tours',
        rest: 'Repos (s)',
        restQuick: 'Repos toutes séries',
        addSet: '+ Série',
        copyFirstSet: 'Copier série 1',
        duplicate: 'Dupliquer',
        moveUp: 'Monter',
        moveDown: 'Descendre',
        remove: 'Supprimer',
        removeSet: 'Supprimer la série',
        notes: 'Note sur l’exercice (optionnel)',
        notesPlaceholder: 'ex. Tempo 3-1-1, RPE 8',
        limitReached: 'Maximum 20 exercices ou 40 séries par séance.',
        expandAll: 'Tout déplier',
        collapseAll: 'Tout replier',
        expand: 'Déplier l’exercice',
        collapse: 'Replier l’exercice',
        setsPlural: 'séries',
    },
    ar: {
        title: 'التمارين والمجموعات',
        subtitle: 'حدد تمارين منظمة مع المجموعات والأهداف ووقت الراحة.',
        placeholder: 'ابحث أو اكتب تمريناً (مثال: سكوات، جري 400م)',
        add: 'إضافة',
        suggestions: 'إضافة سريعة من المكتبة',
        empty: 'لم تتم إضافة تمارين بعد. اختر نموذجاً أو اكتب تمريناً أعلاه.',
        mode: 'القياس',
        modes: { reps: 'تكرارات', time: 'وقت', distance: 'مسافة', rounds: 'جولات' },
        set: 'مجموعة',
        reps: 'تكرار',
        weight: 'الوزن (كغ)',
        duration: 'المدة (د)',
        distance: 'المسافة (كم)',
        rounds: 'الجولات',
        rest: 'الراحة (ث)',
        restQuick: 'راحة كل المجموعات',
        addSet: '+ مجموعة',
        copyFirstSet: 'تطبيق المجموعة 1',
        duplicate: 'نسخ',
        moveUp: 'أعلى',
        moveDown: 'أسفل',
        remove: 'حذف',
        removeSet: 'حذف المجموعة',
        notes: 'ملاحظات التمرين (اختياري)',
        notesPlaceholder: 'مثال: إيقاع بطيء، RPE 8',
        limitReached: 'الحد الأقصى 20 تمريناً أو 40 مجموعة لكل جلسة.',
        expandAll: 'عرض الكل',
        collapseAll: 'طي الكل',
        expand: 'عرض التمرين',
        collapse: 'طي التمرين',
        setsPlural: 'مجموعات',
    },
}

const c = (key) => copy[locale.value]?.[key] ?? copy.de[key]
const modeLabel = (mode) => (copy[locale.value]?.modes ?? copy.de.modes)[mode] ?? mode

const exercises = computed(() => Array.isArray(props.modelValue) ? props.modelValue : [])
const totalSets = computed(() => exercises.value.reduce((sum, item) => sum + (item.sets?.length || 0), 0))
const canAddExercise = computed(() => exercises.value.length < 20 && totalSets.value < 40)

function keyFor(exercise, index) {
    return exercise.exercise_key || `idx-${index}`
}

function isExpanded(exercise, index) {
    return expandedKeys.value.has(keyFor(exercise, index))
}

function toggleExpanded(exercise, index) {
    const key = keyFor(exercise, index)
    const next = new Set(expandedKeys.value)
    if (next.has(key)) next.delete(key)
    else next.add(key)
    expandedKeys.value = next
}

const allExpanded = computed(() =>
    exercises.value.length > 0 && exercises.value.every((ex, idx) => expandedKeys.value.has(keyFor(ex, idx)))
)

function toggleAllExpanded() {
    if (allExpanded.value) {
        expandedKeys.value = new Set()
    } else {
        expandedKeys.value = new Set(exercises.value.map((ex, idx) => keyFor(ex, idx)))
    }
}

function exerciseSummary(exercise) {
    const sets = exercise.sets || []
    const mode = exercise.tracking_mode || 'reps'
    const first = sets[0] || {}
    const parts = [`${sets.length} ${sets.length === 1 ? c('set') : c('setsPlural')}`]
    if (mode === 'reps') {
        if (first.reps != null) parts.push(`${first.reps} ${c('reps')}`)
        if (first.weight_kg != null) parts.push(`${first.weight_kg} kg`)
    } else if (mode === 'time') {
        if (first.duration_minutes != null) parts.push(`${first.duration_minutes} min`)
    } else if (mode === 'distance') {
        if (first.distance_km != null) parts.push(`${first.distance_km} km`)
        if (first.duration_minutes != null) parts.push(`${first.duration_minutes} min`)
    } else if (mode === 'rounds') {
        if (first.rounds != null) parts.push(`${first.rounds} ${c('rounds')}`)
        if (first.duration_minutes != null) parts.push(`${first.duration_minutes} min`)
    }
    if (first.rest_seconds != null) parts.push(`${first.rest_seconds}s`)
    return parts.join(' · ')
}

const filteredLibrary = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = props.exerciseLibrary || []
    if (!q) return list.slice(0, 12)
    return list.filter((entry) =>
        `${entry.title || ''} ${entry.focus || ''} ${entry.sport_type || ''} ${(entry.sport_types || []).join(' ')} ${entry.description || ''} ${entry.equipment || ''}`.toLowerCase().includes(q)
    ).slice(0, 12)
})

function updateExercises(next) {
    emit('update:modelValue', next.map((exercise, index) => ({
        ...exercise,
        exercise_key: exercise.exercise_key || `exercise-${index + 1}`,
        tracking_mode: exercise.tracking_mode || 'reps',
        sets: (exercise.sets?.length ? exercise.sets : [{ reps: 10, rest_seconds: 60 }]).map((set, setIndex) => ({
            ...set,
            set_index: setIndex + 1,
        })),
    })))
}

function defaultSetForMode(mode) {
    if (mode === 'time') return { duration_minutes: 5, rest_seconds: 60 }
    if (mode === 'distance') return { distance_km: 0.4, duration_minutes: null, rest_seconds: 90 }
    if (mode === 'rounds') return { rounds: 1, duration_minutes: 3, rest_seconds: 60 }
    return { reps: 10, weight_kg: null, rest_seconds: 60 }
}

function addFromInput() {
    const title = search.value.trim()
    if (!title || !canAddExercise.value) return
    const key = `exercise-${Date.now()}-${exercises.value.length + 1}`
    const next = [
        ...exercises.value,
        {
            exercise_key: key,
            title,
            tracking_mode: 'reps',
            notes: '',
            sets: [defaultSetForMode('reps')],
        },
    ]
    search.value = ''
    expandedKeys.value = new Set([key])
    updateExercises(next)
}

function addFromTemplate(template) {
    if (!canAddExercise.value) return
    const mode = template.tracking_mode || (template.distance_km ? 'distance' : 'reps')
    const setCount = Math.min(20, Math.max(1, Number(template.metrics?.['Sätze'] || 3)))
    const baseSet = mode === 'distance'
        ? { distance_km: Number(template.distance_km || 0.4), duration_minutes: null, rest_seconds: 90 }
        : { reps: Number(String(template.metrics?.['Wiederholungen'] || '10').replace(/[^\d].*$/, '')) || 10, weight_kg: null, rest_seconds: 90 }
    const sets = Array.from({ length: Math.min(setCount, Math.max(1, 40 - totalSets.value)) }, (_, i) => ({
        ...baseSet,
        set_index: i + 1,
    }))
    const key = `exercise-${Date.now()}-${exercises.value.length + 1}`
    expandedKeys.value = new Set([key])
    updateExercises([
        ...exercises.value,
        {
            exercise_key: key,
            title: template.title,
            tracking_mode: mode,
            notes: template.notes || template.focus || '',
            sets,
        },
    ])
}

function moveExercise(index, delta) {
    const target = index + delta
    if (target < 0 || target >= exercises.value.length) return
    const next = [...exercises.value]
    const [moved] = next.splice(index, 1)
    next.splice(target, 0, moved)
    updateExercises(next)
}

function duplicateExercise(index) {
    const source = exercises.value[index]
    if (!source || exercises.value.length >= 20 || totalSets.value + source.sets.length > 40) return
    const key = `exercise-${Date.now()}-${exercises.value.length + 1}`
    const clone = {
        ...source,
        exercise_key: key,
        sets: source.sets.map((s) => ({ ...s })),
    }
    const next = [...exercises.value]
    next.splice(index + 1, 0, clone)
    expandedKeys.value = new Set([key])
    updateExercises(next)
}

function removeExercise(index) {
    const next = [...exercises.value]
    next.splice(index, 1)
    updateExercises(next)
}

function changeMode(index, mode) {
    const next = exercises.value.map((ex, i) => {
        if (i !== index) return ex
        return {
            ...ex,
            tracking_mode: mode,
            sets: ex.sets.map((s) => ({
                ...defaultSetForMode(mode),
                rest_seconds: s.rest_seconds ?? 60,
            })),
        }
    })
    updateExercises(next)
}

function addSet(index) {
    if (totalSets.value >= 40) return
    const next = exercises.value.map((ex, i) => {
        if (i !== index || ex.sets.length >= 20) return ex
        const last = ex.sets[ex.sets.length - 1] || defaultSetForMode(ex.tracking_mode)
        return { ...ex, sets: [...ex.sets, { ...last }] }
    })
    updateExercises(next)
}

function removeSet(exIndex, setIndex) {
    const next = exercises.value.map((ex, i) => {
        if (i !== exIndex || ex.sets.length <= 1) return ex
        return { ...ex, sets: ex.sets.filter((_, sIdx) => sIdx !== setIndex) }
    })
    updateExercises(next)
}

function copyFirstSetToAll(index) {
    const next = exercises.value.map((ex, i) => {
        if (i !== index || ex.sets.length < 2) return ex
        const first = ex.sets[0]
        return { ...ex, sets: ex.sets.map(() => ({ ...first })) }
    })
    updateExercises(next)
}

function setAllRestSeconds(index, seconds) {
    const next = exercises.value.map((ex, i) => {
        if (i !== index) return ex
        return { ...ex, sets: ex.sets.map((s) => ({ ...s, rest_seconds: seconds })) }
    })
    updateExercises(next)
}

function updateField(index, field, value) {
    const next = exercises.value.map((ex, i) => (i === index ? { ...ex, [field]: value } : ex))
    emit('update:modelValue', next)
}

function updateSetField(exIndex, setIndex, field, value) {
    const next = exercises.value.map((ex, i) => {
        if (i !== exIndex) return ex
        return {
            ...ex,
            sets: ex.sets.map((s, sIdx) => (sIdx === setIndex ? { ...s, [field]: value === '' ? null : value } : s)),
        }
    })
    emit('update:modelValue', next)
}
</script>

<template>
    <div class="rounded-2xl border border-border bg-inputBg/30 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h4 class="text-base font-semibold text-primary">{{ c('title') }}</h4>
                <p class="mt-0.5 text-xs text-secondary">{{ c('subtitle') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="exercises.length > 0"
                    type="button"
                    class="rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-primary transition hover:border-air-blue"
                    @click="toggleAllExpanded"
                >
                    {{ allExpanded ? c('collapseAll') : c('expandAll') }}
                </button>
                <span class="rounded-full border border-border bg-card px-2.5 py-1 text-xs font-semibold text-secondary">
                    {{ exercises.length }}/20 · {{ totalSets }}/40 {{ c('set') }}
                </span>
            </div>
        </div>

        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <input
                v-model="search"
                type="text"
                maxlength="160"
                :placeholder="c('placeholder')"
                class="min-w-0 flex-1 rounded-xl border border-border bg-inputBg px-3 py-2.5 text-sm text-primary"
                @keydown.enter.prevent="addFromInput"
            />
            <button
                type="button"
                :disabled="!search.trim() || !canAddExercise"
                class="rounded-xl bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                @click="addFromInput"
            >
                + {{ c('add') }}
            </button>
        </div>

        <div v-if="filteredLibrary.length" class="mt-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ c('suggestions') }}</p>
            <div class="mt-1.5 flex flex-wrap gap-1.5">
                <button
                    v-for="entry in filteredLibrary"
                    :key="entry.title"
                    type="button"
                    :disabled="!canAddExercise"
                    class="rounded-lg border border-border bg-card px-2.5 py-1.5 text-left text-xs text-primary transition hover:border-air-blue disabled:opacity-50"
                    @click="addFromTemplate(entry)"
                >
                    <span class="font-semibold">+ {{ entry.title }}</span>
                    <span v-if="entry.focus" class="ms-1 text-secondary">· {{ entry.focus }}</span>
                </button>
            </div>
        </div>

        <p v-if="!canAddExercise" class="mt-2 text-xs text-readable-amber">{{ c('limitReached') }}</p>

        <div v-if="!exercises.length" class="mt-4 rounded-xl border border-dashed border-border p-4 text-center text-sm text-secondary">
            {{ c('empty') }}
        </div>

        <ol v-else class="mt-4 space-y-2.5">
            <li
                v-for="(exercise, i) in exercises"
                :key="keyFor(exercise, i)"
                class="rounded-2xl border border-border bg-card p-3 shadow-sm"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :aria-expanded="isExpanded(exercise, i)"
                        :aria-label="isExpanded(exercise, i) ? c('collapse') : c('expand')"
                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-border bg-inputBg text-xs font-bold text-primary transition hover:border-air-blue"
                        @click="toggleExpanded(exercise, i)"
                    >
                        <i :class="isExpanded(exercise, i) ? 'las la-angle-up' : 'las la-angle-down'"></i>
                    </button>
                    <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-air-blue/15 text-xs font-bold text-readable-accent">
                        {{ i + 1 }}
                    </span>
                    <button
                        v-if="!isExpanded(exercise, i)"
                        type="button"
                        class="min-w-0 flex-1 text-left"
                        @click="toggleExpanded(exercise, i)"
                    >
                        <span class="block truncate text-sm font-semibold text-primary">{{ exercise.title || '–' }}</span>
                        <span class="block truncate text-xs text-secondary">{{ exerciseSummary(exercise) }}</span>
                    </button>
                    <template v-else>
                        <input
                            :value="exercise.title"
                            type="text"
                            maxlength="160"
                            required
                            class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-2.5 py-1.5 text-sm font-semibold text-primary"
                            @input="updateField(i, 'title', $event.target.value)"
                        />
                        <select
                            :value="exercise.tracking_mode || 'reps'"
                            :aria-label="c('mode')"
                            class="rounded-lg border border-border bg-inputBg px-2.5 py-1.5 text-xs font-semibold text-primary"
                            @change="changeMode(i, $event.target.value)"
                        >
                            <option value="reps">{{ modeLabel('reps') }}</option>
                            <option value="time">{{ modeLabel('time') }}</option>
                            <option value="distance">{{ modeLabel('distance') }}</option>
                            <option value="rounds">{{ modeLabel('rounds') }}</option>
                        </select>
                    </template>
                    <div class="flex items-center gap-1">
                        <button type="button" :title="c('moveUp')" :aria-label="c('moveUp')" :disabled="i === 0" class="rounded-lg border border-border px-2 py-1 text-xs text-primary disabled:opacity-35" @click="moveExercise(i, -1)">↑</button>
                        <button type="button" :title="c('moveDown')" :aria-label="c('moveDown')" :disabled="i === exercises.length - 1" class="rounded-lg border border-border px-2 py-1 text-xs text-primary disabled:opacity-35" @click="moveExercise(i, 1)">↓</button>
                        <button type="button" :title="c('duplicate')" :aria-label="c('duplicate')" :disabled="!canAddExercise" class="rounded-lg border border-border px-2 py-1 text-xs text-primary disabled:opacity-35" @click="duplicateExercise(i)">⧉</button>
                        <button type="button" :title="c('remove')" :aria-label="c('remove')" class="rounded-lg border border-error/40 px-2 py-1 text-xs text-readable-red" @click="removeExercise(i)">✕</button>
                    </div>
                </div>

                <template v-if="isExpanded(exercise, i)">
                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="text-secondary">{{ c('restQuick') }}:</span>
                    <button
                        v-for="sec in [30, 60, 90, 120]"
                        :key="sec"
                        type="button"
                        class="rounded-full border border-border bg-inputBg px-2.5 py-0.5 font-semibold text-primary hover:border-air-blue"
                        @click="setAllRestSeconds(i, sec)"
                    >
                        {{ sec }}s
                    </button>
                </div>

                <div class="mt-3 space-y-2">
                    <div
                        v-for="(set, sIdx) in exercise.sets"
                        :key="sIdx"
                        class="grid grid-cols-[auto_1fr_auto] items-end gap-2 rounded-xl border border-border/70 bg-inputBg/40 p-2.5 sm:grid-cols-[3.5rem_repeat(3,minmax(0,1fr))_auto]"
                    >
                        <span class="self-center text-xs font-bold text-secondary">{{ c('set') }} {{ sIdx + 1 }}</span>

                        <template v-if="(exercise.tracking_mode || 'reps') === 'reps'">
                            <label class="block text-xs text-secondary">{{ c('reps') }}
                                <input :value="set.reps" type="number" min="0" max="10000" step="1" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'reps', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                            <label class="block text-xs text-secondary">{{ c('weight') }}
                                <input :value="set.weight_kg" type="number" min="0" max="2000" step="0.5" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'weight_kg', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                        </template>

                        <template v-else-if="exercise.tracking_mode === 'time'">
                            <label class="block text-xs text-secondary sm:col-span-2">{{ c('duration') }}
                                <input :value="set.duration_minutes" type="number" min="0" max="14400" step="0.5" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'duration_minutes', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                        </template>

                        <template v-else-if="exercise.tracking_mode === 'distance'">
                            <label class="block text-xs text-secondary">{{ c('distance') }}
                                <input :value="set.distance_km" type="number" min="0" max="10000" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'distance_km', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                            <label class="block text-xs text-secondary">{{ c('duration') }}
                                <input :value="set.duration_minutes" type="number" min="0" max="14400" step="0.5" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'duration_minutes', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                        </template>

                        <template v-else>
                            <label class="block text-xs text-secondary">{{ c('rounds') }}
                                <input :value="set.rounds" type="number" min="0" max="10000" step="1" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'rounds', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                            <label class="block text-xs text-secondary">{{ c('duration') }}
                                <input :value="set.duration_minutes" type="number" min="0" max="14400" step="0.5" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'duration_minutes', $event.target.value === '' ? null : Number($event.target.value))" />
                            </label>
                        </template>

                        <label class="block text-xs text-secondary">{{ c('rest') }}
                            <input :value="set.rest_seconds" type="number" min="0" max="3600" step="5" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-2 py-1.5 text-sm text-primary" @input="updateSetField(i, sIdx, 'rest_seconds', $event.target.value === '' ? null : Number($event.target.value))" />
                        </label>

                        <button
                            type="button"
                            :disabled="exercise.sets.length <= 1"
                            :aria-label="c('removeSet')"
                            class="mb-1 rounded-lg px-2 py-1.5 text-sm text-secondary hover:text-readable-red disabled:opacity-30"
                            @click="removeSet(i, sIdx)"
                        >
                            ×
                        </button>
                    </div>
                </div>

                <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :disabled="exercise.sets.length >= 20 || totalSets >= 40"
                            class="rounded-lg border border-border bg-inputBg px-3 py-1.5 text-xs font-semibold text-primary hover:border-air-blue disabled:opacity-40"
                            @click="addSet(i)"
                        >
                            {{ c('addSet') }}
                        </button>
                        <button
                            v-if="exercise.sets.length > 1"
                            type="button"
                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-secondary hover:text-primary"
                            @click="copyFirstSetToAll(i)"
                        >
                            {{ c('copyFirstSet') }}
                        </button>
                    </div>
                    <input
                        :value="exercise.notes || ''"
                        type="text"
                        maxlength="500"
                        :placeholder="c('notesPlaceholder')"
                        :aria-label="c('notes')"
                        class="min-w-[14rem] flex-1 rounded-lg border border-border bg-inputBg px-2.5 py-1.5 text-xs text-primary sm:max-w-xs"
                        @input="updateField(i, 'notes', $event.target.value)"
                    />
                </div>
                </template>
            </li>
        </ol>
    </div>
</template>
