<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { router, useForm } from '@inertiajs/vue3'
import { confirmDialog } from '@/composables/useConfirmDialog'

const props = defineProps({ item: { type: Object, required: true } })
const editing = ref(false)
const form = useForm({ title: '', description: '', waypoints: [] })
const deletion = useForm({})
const { locale } = useI18n({ useScope: 'global' })
const copyLabels = { de: 'Duplizieren', en: 'Duplicate', fr: 'Dupliquer', ar: 'نسخ' }
const failures = { de: 'Route konnte nicht kopiert werden.', en: 'Could not duplicate route.', fr: 'Impossible de dupliquer le parcours.', ar: 'تعذّر نسخ المسار.' }
const copying = ref(false)
const copyError = ref('')
let originalPoints = ''

async function duplicate() {
    if (copying.value) return
    copying.value = true
    copyError.value = ''
    try {
        await window.axios.post('/api/v1/sport-routes/' + props.item.id + '/duplicate')
        router.reload({ only: ['routes'], onFinish: () => { copying.value = false } })
    } catch (error) {
        copying.value = false
        copyError.value = error.response?.data?.message || failures[locale.value] || failures.en
    }
}

function edit() {
    form.clearErrors()
    form.title = props.item.title
    form.description = props.item.description ?? ''
    form.waypoints = (props.item.waypoints ?? []).map(point => ({ ...point }))
    originalPoints = JSON.stringify(form.waypoints)
    editing.value = true
}

function save() {
    form.transform(data => JSON.stringify(data.waypoints) === originalPoints
        ? { title: data.title, description: data.description }
        : data
    ).put(route('auth.sport-routes.update', props.item.id), {
        preserveScroll: true,
        onSuccess: () => { editing.value = false },
    })
}

async function remove(label) {
    if (await confirmDialog(label + ' – ' + props.item.title + '?')) {
        deletion.delete(route('auth.sport-routes.destroy', props.item.id), { preserveScroll: true })
    }
}
</script>

<template>
    <div v-if="item.can_edit" class="mt-3 border-t border-border pt-3">
        <form v-if="editing" class="grid gap-3" @submit.prevent="save">
            <label>{{ $t('sport_map.form.title') }}
                <input v-model="form.title" required maxlength="160" class="block w-full rounded-lg bg-card">
            </label>
            <label>{{ $t('sport_map.form.description') }}
                <textarea v-model="form.description" maxlength="4000" class="block w-full rounded-lg bg-card" />
            </label>
            <fieldset v-for="(point, index) in form.waypoints" :key="index" class="grid gap-2 sm:grid-cols-2">
                <legend>{{ $t('sport_map.routes.point_name', { number: index + 1 }) }}</legend>
                <label>{{ $t('sport_map.form.latitude') }}
                    <input v-model.number="point.latitude" required type="number" step="any" min="-90" max="90" class="w-full rounded-lg bg-card">
                </label>
                <label>{{ $t('sport_map.form.longitude') }}
                    <input v-model.number="point.longitude" required type="number" step="any" min="-180" max="180" class="w-full rounded-lg bg-card">
                </label>
            </fieldset>
            <p v-for="(message, key) in form.errors" :key="key" role="alert">{{ message }}</p>
            <div class="flex flex-wrap gap-3">
                <button :disabled="form.processing" class="min-h-11 rounded-lg bg-buttonPrimary px-4 text-buttonTextPrimary">{{ $t('sport_map.routes.save') }}</button>
                <button type="button" :disabled="form.processing" @click="editing = false">{{ $t('sport_map.routes.cancel') }}</button>
            </div>
        </form>
        <div v-else class="flex flex-wrap gap-4">
            <button type="button" class="min-h-11 font-semibold" :disabled="deletion.processing" @click="edit">{{ $t('sport_map.routes.edit') }}</button>
            <button type="button" class="min-h-11 font-semibold" :disabled="deletion.processing || copying" @click="duplicate">{{ copyLabels[locale] || copyLabels.en }}</button>
            <p v-if="copyError" role="alert" class="text-sm text-readable-red">{{ copyError }}</p>
            <button type="button" class="min-h-11 text-readable-red" :disabled="deletion.processing" @click="remove($t('sport_map.routes.delete'))">{{ $t('sport_map.routes.delete') }}</button>
        </div>
    </div>
</template>
