<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ConfirmationModal from '@/Components/ConfirmationModal.vue'
import { Head } from '@inertiajs/vue3'
import { onMounted, ref } from 'vue'

defineOptions({ layout: AppLayout })
defineProps({ athletes: { type: Array, default: () => [] } })
const athlete = ref('')
const rows = ref([])
const form = ref(null)
const ending = ref(null)
const busy = ref(false)
const error = ref('')
const statuses = { available: 'Verfügbar', limited: 'Eingeschränkt verfügbar', unavailable: 'Nicht verfügbar', injured: 'Verletzt', ill: 'Krank' }
const scopes = { private: 'Privat', trainer: 'Trainerteam', team: 'Team' }
const fieldClass = 'mt-1 block w-full min-w-0 rounded-lg border border-border bg-inputBg p-2'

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
    <main class="mx-auto max-w-4xl space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $t('Verfügbarkeit') }}</h1>
            <button v-if="!athlete && !form" type="button" class="rounded-xl bg-buttonPrimary px-4 py-2 text-buttonTextPrimary" :disabled="busy" @click="edit()">{{ $t('Status setzen') }}</button>
        </header>
        <label v-if="athletes.length" class="block text-sm font-semibold">{{ $t('Sportler auswählen') }}
            <select v-model="athlete" :class="fieldClass" :disabled="busy" @change="form = null; load()">
                <option value="">{{ $t('Meine Verfügbarkeit') }}</option>
                <option v-for="person in athletes" :key="person.id" :value="person.id">{{ person.name }}</option>
            </select>
        </label>
        <template v-if="form">
            <form class="grid gap-3 rounded-xl border border-border bg-card p-4 sm:grid-cols-2" @submit.prevent="save">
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
        <p v-if="!busy && !error && !rows.length" class="text-secondary">{{ $t('Keine Einträge') }}</p>
        <article v-for="row in rows" :key="row.id" class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-border bg-card p-4">
            <div class="min-w-0">
                <h2 class="font-semibold">{{ $t(statuses[row.status]) }}</h2>
                <p class="text-sm text-secondary">{{ row.starts_on }} – {{ row.ends_on || $t('Offen') }} · {{ $t(scopes[row.visibility]) }} <span v-if="row.cleared_at">· {{ $t('Beendet') }}</span></p>
                <p v-if="row.note" class="whitespace-pre-wrap break-words text-sm">{{ row.note }}</p>
            </div>
            <div v-if="!athlete && !row.cleared_at" class="flex flex-wrap gap-2">
                <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2" @click="edit(row)">{{ $t('Bearbeiten') }}</button>
                <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2" @click="ending = row">{{ $t('Status beenden') }}</button>
            </div>
        </article>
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
