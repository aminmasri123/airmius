<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ eventId: { type: Number, required: true }, members: { type: Array, required: true } })
const { locale, t } = useI18n()
const messages = {
    de: ['Änderungsverlauf', 'Noch keine Änderungen.', 'Verlauf konnte nicht geladen werden.', 'Wird geladen …'],
    en: ['Change history', 'No changes yet.', 'Could not load history.', 'Loading …'],
    fr: ['Historique des modifications', 'Aucune modification.', 'Impossible de charger l’historique.', 'Chargement …'],
    ar: ['سجل التعديلات', 'لا توجد تعديلات بعد.', 'تعذر تحميل السجل.', 'جارٍ التحميل …'],
}
const copy = computed(() => messages[locale.value.split('-')[0]] || messages.en)
const status = value => t(({ present: 'Anwesend', late: 'Verspätet', excused: 'Entschuldigt', absent: 'Unentschuldigt' })[value] || 'Offen')
const names = computed(() => new Map(props.members.map(member => [member.id, member.name])))
const expanded = ref(false)
const loading = ref(false)
const failed = ref(false)
const changes = ref([])
const toggle = async () => {
    expanded.value = !expanded.value
    if (!expanded.value || loading.value) return
    failed.value = false
    loading.value = true
    try {
        const { data } = await window.axios.get(`/api/v1/events/${props.eventId}/attendance/corrections`)
        changes.value = data.data.filter(item => item.before_state?.attendance_status !== item.after_state?.attendance_status)
    } catch {
        failed.value = true
    } finally {
        loading.value = false
    }
}
</script>

<template>
    <div class="mt-3">
        <button type="button" class="w-full rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary"
            :aria-expanded="expanded" aria-controls="attendance-changes" @click="toggle">
            {{ copy[0] }}
            <i aria-hidden="true" class="las" :class="expanded ? 'la-angle-up' : 'la-angle-down'"></i>
        </button>
        <div v-if="expanded" id="attendance-changes" aria-live="polite" class="mt-2 max-h-80 overflow-y-auto break-words text-sm text-secondary">
            <p v-if="loading">{{ copy[3] }}</p>
            <p v-else-if="failed" role="alert">{{ copy[2] }}</p>
            <p v-else-if="!changes.length">{{ copy[1] }}</p>
            <ol v-else class="divide-y divide-border">
                <li v-for="change in changes" :key="change.id" class="py-2">
                    <strong class="text-primary">{{ names.get(change.user_id) }}</strong>
                    <p>{{ status(change.before_state?.attendance_status) }} → {{ status(change.after_state?.attendance_status) }}</p>
                    <small>{{ [change.actor?.name, new Date(change.created_at).toLocaleString(locale)].filter(Boolean).join(' · ') }}</small>
                </li>
            </ol>
        </div>
    </div>
</template>
