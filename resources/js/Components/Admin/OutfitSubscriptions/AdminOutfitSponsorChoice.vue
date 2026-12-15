<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    sponsors: { type: Array, required: true },
    modelValue: { type: [Number, String], default: '' },
    original: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue'])
const { locale } = useI18n()
const copy = {
    de: ['Sponsor suchen', 'Kein Sponsor', 'Sponsor', 'Keine Treffer'],
    en: ['Search sponsors', 'No sponsor', 'Sponsor', 'No results'],
    fr: ['Rechercher un sponsor', 'Aucun sponsor', 'Sponsor', 'Aucun résultat'],
    ar: ['البحث عن راعٍ', 'بلا راعٍ', 'الراعي', 'لا نتائج'],
}
const labels = computed(() => copy[locale.value] || copy.de)
const query = ref('')
const choices = computed(() => {
    const term = query.value.trim().toLowerCase()
    return props.sponsors.filter(sponsor => !term || sponsor.name.toLowerCase().includes(term) || String(sponsor.id).includes(term))
})
// Preserve a current selection even while filtering or when an older plan
// references a sponsor no longer offered for new assignments.
const current = computed(() => {
    if (!props.modelValue || choices.value.some(item => item.id === props.modelValue)) return null
    return props.sponsors.find(item => item.id === props.modelValue) ?? props.original ?? { id: props.modelValue }
})
</script>

<template>
    <div class="min-w-0 space-y-2">
        <input v-model="query" type="search" :aria-label="labels[0]" :placeholder="labels[0]"
            class="w-full rounded-lg border-border bg-inputBg text-primary" />
        <select :value="modelValue" :aria-label="labels[2]" class="w-full rounded-lg border-border bg-inputBg text-primary"
            @change="emit('update:modelValue', $event.target.value === '' ? '' : Number($event.target.value))">
            <option value="">{{ labels[1] }}</option>
            <option v-if="current" :value="current.id">{{ current.name || labels[2] }} · #{{ current.id }}</option>
            <option v-for="sponsor in choices" :key="sponsor.id" :value="sponsor.id">{{ sponsor.name }} · #{{ sponsor.id }}</option>
        </select>
        <p v-if="query && !choices.length" role="status" class="text-sm text-secondary">{{ labels[3] }}</p>
    </div>
</template>
