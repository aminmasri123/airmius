<script setup>
import translations from '@/i18n/clubGuardianRelationships.json'
import { confirmDialog } from '@/services/dialogService'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    clubId: { type: Number, required: true },
    childId: { type: Number, required: true },
})
const { locale } = useI18n()
const labels = computed(() => translations[locale.value] || translations.en)
const assignments = ref(null)
const loading = ref(false)
const revoking = ref(false)
const error = ref('')
const routeParams = computed(() => ({ club: props.clubId, child: props.childId }))

async function load(event) {
    if (!event.currentTarget.open || loading.value || revoking.value) return
    loading.value = true
    error.value = ''
    try {
        const { data } = await window.axios.get(route('auth.clubs.members.guardians.index', routeParams.value))
        assignments.value = data.data.relationships
    } catch {
        assignments.value = null
        error.value = labels.value.loadError
    } finally {
        loading.value = false
    }
}

async function revoke(assignment) {
    if (revoking.value) return
    revoking.value = true
    error.value = ''
    try {
        const confirmed = await confirmDialog({
            title: labels.value.revoke,
            message: labels.value.confirmation,
            confirmLabel: labels.value.revoke,
            danger: true,
        })
        if (!confirmed) return

        const { data } = await window.axios.post(route('auth.clubs.members.guardians.revoke', {
            ...routeParams.value, relationship: assignment.id,
        }))
        assignments.value = assignments.value.map(item => item.id === assignment.id ? data.data : item)
    } catch {
        error.value = labels.value.revokeError
    } finally {
        revoking.value = false
    }
}
</script>

<template>
    <details class="mt-3 rounded-lg border border-border px-3 py-2 text-sm text-primary" @toggle="load">
        <summary class="cursor-pointer font-semibold">{{ labels.title }}</summary>
        <p v-if="loading" role="status" class="mt-3 text-secondary">{{ labels.loading }}</p>
        <p v-if="error" role="alert" class="mt-3 text-readable-red">{{ error }}</p>
        <p v-if="assignments?.length === 0" class="mt-3 text-secondary">{{ labels.empty }}</p>
        <ul v-if="assignments?.length" class="mt-2 divide-y divide-border" :aria-busy="loading || revoking">
            <li v-for="assignment in assignments" :key="assignment.id" class="flex flex-wrap items-center gap-2 py-2">
                <span class="min-w-0 flex-1 break-words">{{ assignment.guardian?.name || assignment.guardian_email }}</span>
                <span role="status" class="text-secondary">{{ labels.status[assignment.status] }}</span>
                <button v-if="assignment.status === 'accepted' || assignment.status === 'invited'"
                    type="button" class="rounded-lg border border-error/40 px-3 py-2 font-semibold text-readable-red"
                    :disabled="loading || revoking" @click="revoke(assignment)">{{ labels.revoke }}</button>
            </li>
        </ul>
    </details>
</template>
