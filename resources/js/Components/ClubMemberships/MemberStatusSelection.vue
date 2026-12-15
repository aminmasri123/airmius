<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    clubId: { type: Number, required: true },
    targets: { type: Array, required: true },
    statuses: { type: Array, required: true },
    statusLabel: { type: Function, required: true },
})
const emit = defineEmits(['clear', 'saved', 'busy'])
const { locale } = useI18n()
const messages = {
    de: ['Ausgewählt', 'Status ändern', 'Änderungen prüfen', 'Auswahl aufheben', 'Zurück', 'Bestätigen', 'Geändert', 'Unverändert', 'Zwischenzeitlich geändert', 'Nicht verfügbar', 'Status konnte nicht geändert werden. Bitte aktualisieren und erneut prüfen.', 'Schließen'],
    en: ['Selected', 'Change status', 'Review changes', 'Clear selection', 'Back', 'Confirm', 'Updated', 'Unchanged', 'Changed meanwhile', 'Unavailable', 'Could not change status. Refresh and review again.', 'Close'],
    fr: ['Sélection', 'Changer le statut', 'Vérifier', 'Désélectionner', 'Retour', 'Confirmer', 'Modifié', 'Sans changement', 'Modifié entre-temps', 'Indisponible', 'Échec de la modification. Actualisez et vérifiez à nouveau.', 'Fermer'],
    ar: ['المحددون', 'تغيير الحالة', 'مراجعة التغييرات', 'إلغاء التحديد', 'رجوع', 'تأكيد', 'تم التغيير', 'بلا تغيير', 'تغيرت الحالة', 'غير متاح', 'تعذر التعديل. حدّث الصفحة وراجع الاختيار.', 'إغلاق'],
}
const labels = computed(() => messages[locale.value] || messages.en)
const resultLabel = result => labels.value[{updated:6, unchanged:7, stale:8, unavailable:9}[result] ?? 9]
const status = ref('')
const review = ref([])
const results = ref([])
const saving = ref(false)
const failed = ref(false)

watch(() => props.targets, () => {
    review.value = []
    failed.value = false
    if (props.targets.length) results.value = []
})
function preview() {
    review.value = props.targets.map(item => ({ ...item }))
}

async function submit() {
    if (saving.value || !status.value || !review.value.length) return
    const reviewed = review.value
    saving.value = true
    emit('busy', true)
    failed.value = false
    try {
        const { data } = await window.axios.put(route('api.v1.clubs.members.statuses', props.clubId), {
            membership_status: status.value,
            members: reviewed.map(({ id, type, previous_status }) => ({ id, type, previous_status })),
        }, { headers: { Accept: 'application/json' } })
        results.value = reviewed.map(({ name }, i) => ({ name, result: data.data[i].result }))
        status.value = ''
        review.value = []
        emit('saved')
    } catch {
        failed.value = true
    } finally {
        saving.value = false
        emit('busy', false)
    }
}
</script>

<template>
    <div v-if="targets.length || results.length" class="mt-4 rounded-lg border border-border bg-bg p-3 text-sm text-primary" data-member-selection>
        <div v-if="targets.length" class="flex flex-wrap items-center gap-2">
            <strong>{{ labels[0] }} · {{ targets.length }} / 100</strong>
            <select v-model="status" :disabled="saving || !!review.length" :aria-label="labels[1]" class="rounded-lg border border-border bg-inputBg text-sm">
                <option value="" disabled>{{ labels[1] }}</option>
                <option v-for="value in statuses" :key="value" :value="value">{{ statusLabel(value) }}</option>
            </select>
            <button v-if="!review.length" type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-buttonTextPrimary disabled:opacity-50" :disabled="!status" @click="preview">{{ labels[2] }}</button>
            <button v-else type="button" :disabled="saving" class="rounded-lg border border-border px-3 py-2" @click="review = []">{{ labels[4] }}</button>
            <button type="button" :disabled="saving" class="p-2 underline" @click="emit('clear')">{{ labels[3] }}</button>
        </div>
        <ul v-if="review.length" class="my-3 max-h-56 divide-y divide-border overflow-auto">
            <li v-for="entry in review" :key="entry.type + entry.id" class="break-words py-2">
                <strong>{{ entry.name }}</strong> · {{ statusLabel(entry.previous_status) }} → {{ statusLabel(status) }}
            </li>
        </ul>
        <button v-if="review.length" type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-buttonTextPrimary disabled:opacity-50" :disabled="saving" @click="submit">{{ labels[5] }}</button>
        <p v-if="failed" role="alert" class="mt-2 text-readable-red">{{ labels[10] }}</p>
        <div v-if="results.length" role="status">
            <ul class="max-h-56 overflow-auto">
                <li v-for="(row, index) in results" :key="index" class="break-words py-1" :class="{ 'text-readable-red': !['updated', 'unchanged'].includes(row.result) }">
                    {{ row.name }} · {{ resultLabel(row.result) }}
                </li>
            </ul>
            <button type="button" class="mt-1 underline" @click="results = []">{{ labels[11] }}</button>
        </div>
    </div>
</template>
