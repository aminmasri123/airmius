<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ConfirmationModal from '@/Components/ConfirmationModal.vue'
import { Head } from '@inertiajs/vue3'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })
const props = defineProps({ athletes: { type: Array, default: () => [] } })
const { locale } = useI18n()
const search = ref('')
const selectedAthlete = computed(() => props.athletes.find(person => person.id === athlete.value))
const filteredAthletes = computed(() => props.athletes.filter(person =>
    (person.name || '').toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase()),
))
const athlete = ref('')
const rows = ref([])
const form = ref(null)
const ending = ref(null)
const busy = ref(false)
const error = ref('')
const statuses = { available: 'Verfügbar', limited: 'Eingeschränkt verfügbar', unavailable: 'Nicht verfügbar', injured: 'Verletzt', ill: 'Krank' }
const scopes = { private: 'Privat', trainer: 'Trainerteam', team: 'Team' }
const fieldClass = 'mt-1 block w-full min-w-0 rounded-lg border border-border bg-inputBg p-2'
const statusClass = {
    available: 'bg-success/10 text-readable-emerald',
    limited: 'bg-warning/10 text-readable-amber',
    unavailable: 'bg-error/10 text-readable-red',
    injured: 'bg-error/10 text-readable-red',
    ill: 'bg-warning/10 text-readable-amber',
}
const dateLabel = value => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(value))
const displayedRows = computed(() => [...rows.value].sort((a, b) => Number(b.is_active) - Number(a.is_active)))

function selectAthlete(id) {
    if (busy.value || athlete.value === id) return
    athlete.value = id
    form.value = null
    load()
}

async function load() {
    rows.value = []
    await run(async () => {
        const { data } = await window.axios.get(route('auth.training.availability.statuses.index'), {
            params: athlete.value ? { user_id: athlete.value } : {},
        })
        rows.value = data.data.history
    })
}

async function run(action) {
    busy.value = true
    error.value = ''
    try {
        await action()
    } catch (failure) {
        const data = failure.response?.data
        error.value = Object.values(data?.errors || {}).flat().join(' ') || data?.message || 'Die Anfrage ist fehlgeschlagen.'
    } finally {
        busy.value = false
    }
}

function edit(row = {}) {
    form.value = {
        id: row.id, status: row.status || 'available', visibility: row.visibility || 'private',
        starts_on: row.starts_on || '', ends_on: row.ends_on || '', note: row.note || '',
    }
}

async function save() {
    await run(async () => {
        const { id, ...payload } = form.value
        if (id) await window.axios.put(route('auth.training.availability.statuses.update', id), payload)
        else await window.axios.post(route('auth.training.availability.statuses.store'), payload)
        form.value = null
        await load()
    })
}

async function endStatus() {
    await run(async () => {
        await window.axios.delete(route('auth.training.availability.statuses.destroy', ending.value.id))
        ending.value = null
        await load()
    })
}

onMounted(load)
</script>

<template>
    <Head :title="$t('Verfügbarkeit')" />
    <main class="mx-auto max-w-6xl space-y-5">
        <header class="rounded-2xl border border-border bg-card p-5 sm:p-6">
            <h1 class="text-2xl font-semibold">{{ $t('Verfügbarkeit') }}</h1>
            <p class="mt-1 text-sm text-secondary">{{ $t('Verfügbarkeit für die Trainingsplanung festlegen oder geteilte Zeiträume ansehen.') }}</p>
        </header>
        <div class="grid items-start gap-5" :class="{ 'lg:grid-cols-[16rem_minmax(0,1fr)]': athletes.length }">
        <aside v-if="athletes.length" class="space-y-4 rounded-2xl border border-border bg-card p-4">
            <button type="button" class="min-h-11 w-full rounded-xl border border-border px-3 text-start font-semibold"
                :class="{ 'bg-air-blue/10 text-readable-accent': !athlete }" :aria-pressed="!athlete" :disabled="busy"
                @click="selectAthlete('')">{{ $t('Meine Verfügbarkeit') }}</button>
            <label class="block text-sm font-semibold">{{ $t('Sportler suchen') }}
                <input v-model="search" type="search" :class="fieldClass" />
            </label>
            <ul class="max-h-60 space-y-1 overflow-y-auto">
                <li v-for="person in filteredAthletes" :key="person.id">
                    <button type="button" class="min-h-11 w-full rounded-lg px-3 text-start text-sm hover:bg-muted"
                        :class="{ 'bg-air-blue/10 font-semibold text-readable-accent': athlete === person.id }"
                        :aria-pressed="athlete === person.id" :disabled="busy" @click="selectAthlete(person.id)">{{ person.name }}</button>
                </li>
            </ul>
            <p v-if="!filteredAthletes.length" class="text-sm text-secondary">{{ $t('Keine Sportler gefunden') }}</p>
        </aside>
        <section class="min-w-0 space-y-4" :aria-busy="busy">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="break-words text-lg font-semibold">{{ selectedAthlete?.name || $t('Meine Verfügbarkeit') }}</h2>
                <p v-if="selectedAthlete" class="text-sm text-secondary">{{ $t('Geteilte Verfügbarkeit') }}</p>
            </div>
            <button v-if="!athlete && !form" type="button" class="min-h-11 rounded-xl bg-buttonPrimary px-4 py-2 text-buttonTextPrimary" :disabled="busy" @click="edit()">+ {{ $t('Status setzen') }}</button>
        </div>
        <template v-if="form">
            <form class="grid gap-3 rounded-xl border border-border bg-card p-4 sm:grid-cols-2" @submit.prevent="save">
                <h3 class="font-semibold sm:col-span-2">{{ form.id ? $t('Status bearbeiten') : $t('Neuer Status') }}</h3>
                <label>{{ $t('Status') }}<select v-model="form.status" :class="fieldClass"><option v-for="(label, key) in statuses" :key="key" :value="key">{{ $t(label) }}</option></select></label>
                <label>{{ $t('Sichtbarkeit') }}<select v-model="form.visibility" :class="fieldClass"><option v-for="(label, key) in scopes" :key="key" :value="key">{{ $t(label) }}</option></select></label>
                <label>{{ $t('Startdatum') }}<input v-model="form.starts_on" type="date" required :class="fieldClass" /></label>
                <label>{{ $t('Enddatum') }}<input v-model="form.ends_on" type="date" :min="form.starts_on || undefined" :class="fieldClass" /></label>
                <label class="sm:col-span-2">{{ $t('Private Notiz') }}<textarea v-model="form.note" maxlength="1000" :class="fieldClass"></textarea></label>
                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <button :disabled="busy" class="rounded-xl bg-buttonPrimary px-4 py-2 text-buttonTextPrimary">{{ $t('Speichern') }}</button>
                    <button type="button" :disabled="busy" class="px-4 py-2" @click="form = null">{{ $t('Abbrechen') }}</button>
                </div>
            </form>
        </template>
        <p v-if="error" role="alert" class="text-readable-red">{{ error }}</p>
        <p v-if="busy && !rows.length" role="status" class="text-sm text-secondary">{{ $t('Wird geladen …') }}</p>
        <p v-if="!busy && !error && !rows.length && !form" class="rounded-xl border border-dashed border-border p-6 text-sm text-secondary">{{ athlete ? $t('Für diesen Sportler sind keine geteilten Zeiträume vorhanden.') : $t('Du hast noch keine Verfügbarkeit eingetragen.') }}</p>
        <article v-for="row in displayedRows" :key="row.id" class="flex flex-wrap items-start justify-between gap-4 rounded-2xl border border-border bg-card p-4" :class="{ 'ring-1 ring-air-blue/50': row.is_active }">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="rounded-full px-3 py-1 text-sm font-semibold" :class="statusClass[row.status]">{{ $t(statuses[row.status]) }}</h3>
                    <span v-if="row.is_active || row.cleared_at" class="text-xs font-semibold text-secondary">{{ row.is_active ? $t('Aktuell') : $t('Beendet') }}</span>
                </div>
                <p class="mt-2 text-sm text-secondary">{{ dateLabel(row.starts_on) }} – {{ row.ends_on ? dateLabel(row.ends_on) : $t('Ohne Enddatum') }} · {{ $t(scopes[row.visibility]) }}</p>
                <p v-if="row.note" class="whitespace-pre-wrap break-words text-sm">{{ row.note }}</p>
            </div>
            <div v-if="!athlete && !row.cleared_at" class="flex flex-wrap gap-2">
                <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2" @click="edit(row)">{{ $t('Bearbeiten') }}</button>
                <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2" @click="ending = row">{{ $t('Status beenden') }}</button>
            </div>
        </article>
        </section>
        </div>
        <ConfirmationModal :show="Boolean(ending)" :closeable="!busy" @close="ending = null">
            <template #title>{{ $t('Status beenden') }}</template>
            <template #content>{{ $t('Möchtest du diesen Status beenden?') }}</template>
            <template #footer>
                <button type="button" :disabled="busy" class="px-3 py-2" @click="ending = null">{{ $t('Abbrechen') }}</button>
                <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2 text-readable-red" @click="endStatus">{{ $t('Status beenden') }}</button>
            </template>
        </ConfirmationModal>
    </main>
</template>
