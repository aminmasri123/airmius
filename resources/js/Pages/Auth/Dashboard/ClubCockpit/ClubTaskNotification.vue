<script setup>
import { computed, onMounted, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'

const props = defineProps({ club: Object, switching: Boolean })
defineEmits(['switch'])
const page = usePage()
const note = ref(null)
const active = computed(() => page.props.workspaceContext?.current)
const copy = computed(() => ({
    de: ['Aufgabe aus deiner Benachrichtigung', 'Aktiver Verein', 'Verein wechseln', 'Diese Aufgabe ist nicht verfügbar. Prüfe, ob du das passende Konto und den richtigen Verein verwendest.'],
    en: ['Task from your notification', 'Active club', 'Switch club', 'This task is unavailable. Check that you are using the right account and club.'],
    fr: ['Tâche de votre notification', 'Club actif', 'Changer de club', 'Cette tâche est indisponible. Vérifiez le compte et le club sélectionnés.'],
    ar: ['المهمة الواردة في إشعارك', 'النادي النشط', 'تبديل النادي', 'هذه المهمة غير متاحة. تحقق من استخدام الحساب والنادي الصحيحين.'],
})[page.props.locale] ?? ['Task from your notification', 'Active club', 'Switch club', 'This task is unavailable. Check your account and club.'])
onMounted(() => {
    if (!props.club) return
    const card = note.value.closest('article')
    card?.focus({ preventScroll: true })
    note.value.scrollIntoView({ block: 'center' })
})
</script>

<template>
    <p ref="note" role="status" class="mb-3 flex flex-wrap items-center gap-2 rounded-lg bg-card p-3 text-sm text-primary">
        <template v-if="club">
            <strong>{{ copy[0] }} · <bdi>{{ club.name }}</bdi></strong>
            <template v-if="active && active.id !== club.id">
                <span>{{ copy[1] }} · <bdi>{{ active.name }}</bdi></span>
                <button type="button" class="min-h-11 rounded-lg bg-buttonPrimary px-3 font-semibold text-buttonTextPrimary"
                    :disabled="switching" @click="$emit('switch')">{{ copy[2] }}</button>
            </template>
        </template>
        <template v-else>{{ copy[3] }}</template>
    </p>
</template>
